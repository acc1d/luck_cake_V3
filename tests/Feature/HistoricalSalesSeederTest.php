<?php

namespace Tests\Feature;

use App\Models\Bom;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use App\Models\Vendor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Data awal dan transaksi historis dibandingkan dengan spesifikasi + PPT Tugas 9–11.
 */
class HistoricalSalesSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_historical_sales_match_odoo(): void
    {
        $this->seed(DatabaseSeeder::class);

        $s2 = SalesOrder::with('lines.product', 'delivery', 'invoice', 'customer')->where('reference', 'S00002')->firstOrFail();
        $this->assertSame('Toko Roti Bahagia', $s2->customer->name);
        $this->assertSame('2026-11-16', $s2->order_date->toDateString());
        $this->assertSame(['Sales Order', 'Fully Invoiced'], [$s2->state, $s2->invoice_status]);
        $this->assertSame(['425000.00', '46750.00', '471750.00'], [$s2->untaxed_amount, $s2->tax_amount, $s2->total_amount]);
        $this->assertEqualsCanonicalizing(
            ['FG-001' => 5.0, 'FG-002' => 5.0, 'FG-003' => 5.0],
            $s2->lines->mapWithKeys(fn ($l) => [$l->product->reference => (float) $l->quantity])->all()
        );
        $this->assertSame(['WH/OUT/00002', 'Done', '2026-11-16'], [$s2->delivery->reference, $s2->delivery->state, $s2->delivery->effective_date->toDateString()]);
        $this->assertSame('INV/2026/00001', $s2->invoice->reference);
        $this->assertSame(['Posted', 'Paid', '0.00', 'Cash'], [$s2->invoice->state, $s2->invoice->payment_state, $s2->invoice->amount_due, $s2->invoice->payment_journal]);

        $s3 = SalesOrder::with('lines.product', 'delivery', 'invoice', 'customer')->where('reference', 'S00003')->firstOrFail();
        $this->assertSame('Bayu bin Jaya', $s3->customer->name);
        $this->assertSame(['45000.00', '4950.00', '49950.00'], [$s3->untaxed_amount, $s3->tax_amount, $s3->total_amount]);
        $this->assertSame('WH/OUT/00003', $s3->delivery->reference);
        $this->assertSame(['INV/2026/00002', 'Paid', '49950.00'], [$s3->invoice->reference, $s3->invoice->payment_state, $s3->invoice->total_amount]);

        // Stok sebelum S00004 di Odoo: 94 / 95 / 95.
        $this->assertSame(
            ['FG-001' => 94.0, 'FG-002' => 95.0, 'FG-003' => 95.0],
            Product::orderBy('reference')->get()->mapWithKeys(fn ($p) => [$p->reference => (float) $p->qty_on_hand])->all()
        );
    }

    public function test_seeding_twice_does_not_duplicate_or_change_stock_again(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, SalesOrder::count());
        $this->assertSame(4, SalesOrderLine::count());
        $this->assertSame(2, Delivery::count());
        $this->assertSame(2, Invoice::count());
        $this->assertSame(5, Customer::count());
        $this->assertSame(11, Vendor::count());
        $this->assertSame(15, Material::count());
        $this->assertSame(3, Bom::count());
        $this->assertEquals(94, (float) Product::where('reference', 'FG-001')->value('qty_on_hand'));
        $this->assertEquals(8, (float) Material::where('reference', 'RM-001')->value('qty_on_hand'));
    }

    public function test_reseeding_keeps_stock_changed_by_transactions(): void
    {
        $this->seed(DatabaseSeeder::class);
        Material::where('reference', 'RM-001')->update(['qty_on_hand' => 38]); // mis. setelah Receive 30 kg
        Product::where('reference', 'FG-002')->update(['qty_on_hand' => 75]);

        $this->seed(DatabaseSeeder::class);

        $this->assertEquals(38, (float) Material::where('reference', 'RM-001')->value('qty_on_hand'));
        $this->assertEquals(75, (float) Product::where('reference', 'FG-002')->value('qty_on_hand'));
    }

    /** Alur Tugas 10–11: S00004 Kafe Kopi Senja, 10 Chocolate Cake, total 499.500 sampai Paid. */
    public function test_next_numbers_continue_from_history_s00004_flow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-21 08:12:00', 'Asia/Jakarta'));
        $this->seed(DatabaseSeeder::class);

        $customer = Customer::where('name', 'Kafe Kopi Senja')->firstOrFail();
        $cake = Product::where('reference', 'FG-001')->firstOrFail();

        $so = $this->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'lines' => [['product_id' => $cake->id, 'quantity' => 10]],
        ])->assertCreated()
            ->assertJsonPath('reference', 'S00004')
            ->assertJsonPath('untaxed_amount', '450000.00')
            ->assertJsonPath('tax_amount', '49500.00')
            ->assertJsonPath('total_amount', '499500.00')
            ->json('id');

        $this->putJson("/api/sales-orders/{$so}", ['state' => 'Quotation Sent'])->assertOk();
        $delivery = $this->putJson("/api/sales-orders/{$so}", ['state' => 'Sales Order'])
            ->assertOk()
            ->assertJsonPath('invoice_status', 'To Invoice')
            ->assertJsonPath('delivery.reference', 'WH/OUT/00004')
            ->json('delivery.id');

        $this->postJson("/api/deliveries/{$delivery}/validate")->assertOk()->assertJsonPath('state', 'Done');
        $this->assertEquals(84, (float) $cake->fresh()->qty_on_hand); // sama seperti Odoo

        $invoice = $this->postJson('/api/invoices', ['sales_order_id' => $so])->assertCreated()->json('id');
        $this->postJson("/api/invoices/{$invoice}/confirm")->assertOk()->assertJsonPath('reference', 'INV/2026/00003');
        $this->postJson("/api/invoices/{$invoice}/payments", [
            'payment_journal' => 'Cash', 'payment_date' => '2026-11-27', 'payment_memo' => 'INV/2026/00003', 'amount' => 499500,
        ])->assertOk()->assertJsonPath('payment_state', 'Paid')->assertJsonPath('amount_due', '0.00');

        // Rekap November: 3 invoice, semuanya Paid.
        $this->getJson('/api/invoices?month=2026-11&payment_state=Paid')->assertOk()->assertJsonCount(3);
    }

    public function test_customers_match_ppt_tugas_9(): void
    {
        $this->seed(DatabaseSeeder::class);

        $expected = [
            'Toko Roti Bahagia' => ['Company', 'Jl. Ijen No. 25', '65119', '(0341) 555-0201 / 0812-3456-0201', 'tokorotibahagia@example.com', 'Toko Roti', 'Immediate Payment'],
            'Kafe Kopi Senja' => ['Company', 'Jl. Soekarno Hatta No. 8', '65141', '(0341) 555-0202 / 0812-3456-0202', 'kafekopisenja@example.com', 'Kafe', 'Immediate Payment'],
            'CV Catering Berkah Rasa' => ['Company', 'Jl. Sulfat No. 14', '65123', '(0341) 555-0203 / 0812-3456-0203', 'berkahrasa@example.com', 'Catering', '15 Days'],
            'Bayu bin Jaya' => ['Individual', 'Jl. Bunga Kumis Kucing No. 7', '65142', '+62 812-3456-0204', 'bayu.binjaya@example.com', 'Pelanggan Perorangan', 'Immediate Payment'],
            'Samuel Ace' => ['Individual', 'Jl. Kawi Atas No. 3', '65116', '+62 813-4567-0205', 'samuel.ace@example.com', 'Reseller', 'Immediate Payment'],
        ];

        foreach ($expected as $name => [$type, $street, $zip, $phone, $email, $tags, $terms]) {
            $c = Customer::where('name', $name)->firstOrFail();
            $this->assertSame(
                [$type, $street, 'Malang', 'Jawa Timur', $zip, 'Indonesia', $phone, $email, $tags, $terms],
                [$c->customer_type, $c->street, $c->city, $c->state, $c->zip, $c->country, $c->phone, $c->email, $c->tags, $c->payment_terms],
                $name
            );
        }
    }

    public function test_materials_and_boms_match_specification(): void
    {
        $this->seed(DatabaseSeeder::class);

        $stocks = ['RM-001' => 8, 'RM-002' => 9, 'RM-003' => 50, 'RM-004' => 6.5, 'RM-005' => 6.5, 'RM-006' => 9, 'RM-007' => 1.2,
            'RM-008' => 0.6, 'RM-009' => 1.6, 'RM-010' => 11, 'RM-011' => 2.5, 'RM-012' => 4.65, 'RM-013' => 493.5, 'RM-014' => 4, 'RM-015' => 2.7];
        foreach ($stocks as $ref => $stock) {
            $this->assertEquals($stock, (float) Material::where('reference', $ref)->value('qty_on_hand'), $ref);
        }
        $this->assertNull(Material::where('reference', 'RM-013')->value('vendor_id')); // Air: internal

        $lineCounts = Bom::with('product')->withCount('lines')->get()->mapWithKeys(fn ($b) => [$b->product->reference => $b->lines_count])->all();
        $this->assertEquals(['FG-001' => 10, 'FG-002' => 10, 'FG-003' => 10], $lineCounts);

        // Tabel BoM spesifikasi (bahan untuk 1 produk).
        $spec = [
            'FG-001' => ['RM-001' => 0.3, 'RM-002' => 0.15, 'RM-003' => 1, 'RM-004' => 0.04, 'RM-006' => 0.1,
                'RM-005' => 0.025, 'RM-007' => 0.008, 'RM-008' => 0.004, 'RM-009' => 0.004, 'RM-010' => 0.02],
            'FG-002' => ['RM-001' => 0.12, 'RM-002' => 0.015, 'RM-003' => 0.5, 'RM-004' => 0.05, 'RM-006' => 0.04,
                'RM-011' => 0.003, 'RM-012' => 0.002, 'RM-013' => 0.03, 'RM-014' => 0.005, 'RM-015' => 0.002],
            'FG-003' => ['RM-001' => 0.1, 'RM-002' => 0.015, 'RM-003' => 0.5, 'RM-004' => 0.015, 'RM-006' => 0.04,
                'RM-011' => 0.002, 'RM-012' => 0.0015, 'RM-013' => 0.025, 'RM-014' => 0.005, 'RM-015' => 0.001],
        ];
        foreach ($spec as $productRef => $lines) {
            $bom = Bom::whereHas('product', fn ($q) => $q->where('reference', $productRef))->with('lines.material')->firstOrFail();
            $this->assertEquals(1, (float) $bom->quantity);
            $recipe = $bom->lines->mapWithKeys(fn ($l) => [$l->material->reference => (float) $l->quantity])->all();
            ksort($recipe);
            ksort($lines);
            $this->assertEquals($lines, $recipe, $productRef);
        }
    }
}
