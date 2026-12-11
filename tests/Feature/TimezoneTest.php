<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Material;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Transaksi antara 00:00–06:59 WIB (= 17:00–23:59 UTC hari sebelumnya) harus tercatat
 * pada tanggal WIB, bukan tanggal UTC.
 */
class TimezoneTest extends TestCase
{
    use RefreshDatabase;

    /** 20 Nov 2026 18:30 UTC = 21 Nov 2026 01:30 WIB. */
    private const MOMENT_UTC = '2026-11-20 18:30:00';
    private const WIB_DATE = '2026-11-21';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse(self::MOMENT_UTC, 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_application_timezone_is_asia_jakarta(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
        $this->assertSame(self::WIB_DATE.' 01:30:00', now()->format('Y-m-d H:i:s'));
    }

    public function test_timezone_can_be_changed_through_env(): void
    {
        $previous = getenv('APP_TIMEZONE');
        putenv('APP_TIMEZONE=Asia/Makassar');
        $_ENV['APP_TIMEZONE'] = $_SERVER['APP_TIMEZONE'] = 'Asia/Makassar';

        try {
            $config = require base_path('config/app.php');
            $this->assertSame('Asia/Makassar', $config['timezone']);
        } finally {
            $previous === false ? putenv('APP_TIMEZONE') : putenv("APP_TIMEZONE={$previous}");
            unset($_ENV['APP_TIMEZONE'], $_SERVER['APP_TIMEZONE']);
        }
    }

    public function test_sales_dates_follow_wib(): void
    {
        $customer = Customer::create(['name' => 'Kafe Kopi Senja']);
        $product = Product::create(['reference' => 'FG-TZ', 'name' => 'Cake', 'qty_on_hand' => 50, 'sales_price' => 45000, 'track_inventory' => true]);

        $soId = $this->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'lines' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated()->assertJsonPath('order_date', self::WIB_DATE)->json('id');

        $this->putJson("/api/sales-orders/{$soId}", ['state' => 'Quotation Sent'])->assertOk();
        $so = $this->putJson("/api/sales-orders/{$soId}", ['state' => 'Sales Order'])
            ->assertOk()
            ->assertJsonPath('confirmation_date', self::WIB_DATE)
            ->assertJsonPath('delivery.scheduled_date', self::WIB_DATE);

        $this->postJson('/api/deliveries/'.$so->json('delivery.id').'/validate')
            ->assertOk()
            ->assertJsonPath('effective_date', self::WIB_DATE);

        $invoiceId = $this->postJson('/api/invoices', ['sales_order_id' => $soId])
            ->assertCreated()
            ->assertJsonPath('invoice_date', self::WIB_DATE)
            ->json('id');

        $this->postJson("/api/invoices/{$invoiceId}/confirm")->assertOk()->assertJsonPath('reference', 'INV/2026/00001');

        // Rekap bulan November harus memuat invoice ini.
        $this->getJson('/api/invoices?month=2026-11')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/invoices?month=2026-12')->assertOk()->assertJsonCount(0);
    }

    public function test_purchase_dates_follow_wib(): void
    {
        $vendor = Vendor::create(['name' => 'PT Sumber Bahan Bakery']);
        $material = Material::create(['reference' => 'RM-TZ', 'name' => 'Tepung', 'qty_on_hand' => 5]);

        $poId = $this->postJson('/api/purchase-orders', [
            'vendor_id' => $vendor->id,
            'lines' => [['material_id' => $material->id, 'quantity' => 30, 'unit_price' => 14000]],
        ])->assertCreated()->assertJsonPath('order_date', self::WIB_DATE)->json('id');

        $this->putJson("/api/purchase-orders/{$poId}", ['state' => 'RFQ Sent'])->assertOk();
        $this->putJson("/api/purchase-orders/{$poId}", ['state' => 'Purchase Order'])
            ->assertOk()
            ->assertJsonPath('confirmation_date', self::WIB_DATE);

        $this->postJson("/api/purchase-orders/{$poId}/receive")
            ->assertOk()
            ->assertJsonPath('receipt_date', self::WIB_DATE);

        $billId = $this->postJson('/api/bills', ['purchase_order_id' => $poId])
            ->assertCreated()
            ->assertJsonPath('bill_date', self::WIB_DATE)
            ->json('id');

        $this->postJson("/api/bills/{$billId}/post")->assertOk()->assertJsonPath('reference', 'BILL/2026/11/0001');
        $this->getJson('/api/bills?month=2026-11')->assertOk()->assertJsonCount(1);
    }
}
