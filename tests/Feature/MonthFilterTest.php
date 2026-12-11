<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Filter month=YYYY-MM pada GET /api/bills dan GET /api/invoices (rekap Tugas 12).
 * Setiap skenario dijalankan untuk Bill dan Invoice agar perilakunya konsisten.
 */
class MonthFilterTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public static function endpoints(): array
    {
        return ['bills' => ['bills'], 'invoices' => ['invoices']];
    }

    /** Buat satu dokumen (Bill atau Invoice) bertanggal $date. */
    private function document(string $endpoint, string $date): void
    {
        $this->sequence++;

        if ($endpoint === 'bills') {
            $vendor = Vendor::firstOrCreate(['name' => 'Vendor Filter']);
            $po = PurchaseOrder::create([
                'reference' => 'PF'.str_pad((string) $this->sequence, 4, '0', STR_PAD_LEFT),
                'vendor_id' => $vendor->id,
                'state' => 'Purchase Order',
            ]);
            Bill::create(['purchase_order_id' => $po->id, 'vendor_id' => $vendor->id, 'bill_date' => $date]);

            return;
        }

        $customer = Customer::firstOrCreate(['name' => 'Customer Filter']);
        $so = SalesOrder::create([
            'reference' => 'SF'.str_pad((string) $this->sequence, 4, '0', STR_PAD_LEFT),
            'customer_id' => $customer->id,
            'state' => 'Sales Order',
        ]);
        Invoice::create(['sales_order_id' => $so->id, 'customer_id' => $customer->id, 'invoice_date' => $date]);
    }

    private function dates(string $endpoint, string $month): array
    {
        $field = $endpoint === 'bills' ? 'bill_date' : 'invoice_date';

        return collect($this->getJson("/api/{$endpoint}?month={$month}")->assertOk()->json())
            ->pluck($field)
            ->sort()
            ->values()
            ->all();
    }

    #[DataProvider('endpoints')]
    public function test_february_covers_whole_month_even_when_today_is_the_30th(string $endpoint): void
    {
        Carbon::setTestNow('2026-01-30 10:00:00'); // tanpa '!' Februari bisa meluber ke Maret
        foreach (['2026-01-31', '2026-02-01', '2026-02-28', '2026-03-01'] as $date) {
            $this->document($endpoint, $date);
        }

        $this->assertSame(['2026-02-01', '2026-02-28'], $this->dates($endpoint, '2026-02'));
    }

    #[DataProvider('endpoints')]
    public function test_february_leap_year_includes_the_29th(string $endpoint): void
    {
        Carbon::setTestNow('2028-01-31 08:00:00');
        foreach (['2028-02-01', '2028-02-29', '2028-03-01'] as $date) {
            $this->document($endpoint, $date);
        }

        $this->assertSame(['2028-02-01', '2028-02-29'], $this->dates($endpoint, '2028-02'));
    }

    #[DataProvider('endpoints')]
    public function test_november_is_not_read_as_december_on_the_31st(string $endpoint): void
    {
        Carbon::setTestNow('2026-12-31 23:30:00');
        foreach (['2026-10-31', '2026-11-01', '2026-11-16', '2026-11-30', '2026-12-01'] as $date) {
            $this->document($endpoint, $date);
        }

        $this->assertSame(['2026-11-01', '2026-11-16', '2026-11-30'], $this->dates($endpoint, '2026-11'));
    }

    #[DataProvider('endpoints')]
    public function test_result_is_the_same_on_day_29_30_and_31(string $endpoint): void
    {
        foreach (['2026-11-01', '2026-11-30', '2026-12-01'] as $date) {
            $this->document($endpoint, $date);
        }

        foreach (['2026-12-29', '2026-12-30', '2026-12-31'] as $today) {
            Carbon::setTestNow("{$today} 12:00:00");
            $this->assertSame(['2026-11-01', '2026-11-30'], $this->dates($endpoint, '2026-11'), "Gagal saat hari ini {$today}");
        }
    }

    #[DataProvider('endpoints')]
    public function test_year_transition(string $endpoint): void
    {
        Carbon::setTestNow('2026-12-31 22:00:00');
        foreach (['2026-12-01', '2026-12-31', '2027-01-01', '2027-01-31'] as $date) {
            $this->document($endpoint, $date);
        }

        $this->assertSame(['2026-12-01', '2026-12-31'], $this->dates($endpoint, '2026-12'));
        $this->assertSame(['2027-01-01', '2027-01-31'], $this->dates($endpoint, '2027-01'));
    }

    #[DataProvider('endpoints')]
    public function test_month_00_and_13_are_rejected(string $endpoint): void
    {
        foreach (['2026-00', '2026-13'] as $month) {
            $this->getJson("/api/{$endpoint}?month={$month}")
                ->assertStatus(422)
                ->assertJsonValidationErrors('month');
        }
    }

    #[DataProvider('endpoints')]
    public function test_invalid_formats_are_rejected(string $endpoint): void
    {
        foreach (['2026-1', '26-11', '2026/11', '2026-11-01', 'November', 'abcd-ef', '2026-1a'] as $month) {
            $this->getJson("/api/{$endpoint}?month=".urlencode($month))
                ->assertStatus(422)
                ->assertJsonValidationErrors('month');
        }
        $this->getJson("/api/{$endpoint}?month[]=2026-11")->assertStatus(422)->assertJsonValidationErrors('month');
    }

    #[DataProvider('endpoints')]
    public function test_without_month_returns_all_documents(string $endpoint): void
    {
        $this->document($endpoint, '2026-10-15');
        $this->document($endpoint, '2026-11-15');

        $this->getJson("/api/{$endpoint}")->assertOk()->assertJsonCount(2);
        $this->getJson("/api/{$endpoint}?month=")->assertOk()->assertJsonCount(2);
    }
}
