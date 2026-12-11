<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Transaksi penjualan historis sebelum Tugas 10 (S00002 dan S00003), sama seperti di Odoo.
 *
 * Sumber data:
 * - PPT Tugas 10 slide 5 dan 55, PPT Tugas 11 slide 32 dan 52: nomor, tanggal 16/11/2026,
 *   customer, untaxed amount, total, status Sales Order / Fully Invoiced / Paid.
 * - PPT Tugas 10 slide 56: stok produk setelah S00004–S00006 (84, 75, 80), sehingga
 *   stok sebelum S00004 = 94 / 95 / 95.
 * - Konfirmasi pemilik project (11 Des 2026): isi baris produk (Opsi A), Delivery
 *   WH/OUT/00002 dan WH/OUT/00003, pembayaran Journal Cash tanggal 16/11/2026.
 *
 * Setelah seeder ini: Quotation berikutnya S00004, Delivery WH/OUT/00004, Invoice INV/2026/00003.
 *
 * Aman dijalankan berulang: kalau nomor Sales Order sudah ada, transaksi dilewati
 * (tidak ditimpa, tidak dobel, stok tidak dikurangi lagi).
 */
class HistoricalSalesSeeder extends Seeder
{
    private const DATE = '2026-11-16';

    public function run(): void
    {
        $transactions = [
            [
                'reference' => 'S00002',
                'customer' => 'Toko Roti Bahagia',
                'delivery' => 'WH/OUT/00002',
                'invoice' => 'INV/2026/00001',
                // kode produk => quantity (harga dari sales_price produk)
                'lines' => ['FG-001' => 5, 'FG-002' => 5, 'FG-003' => 5], // 425.000 + 46.750 = 471.750
            ],
            [
                'reference' => 'S00003',
                'customer' => 'Bayu bin Jaya',
                'delivery' => 'WH/OUT/00003',
                'invoice' => 'INV/2026/00002',
                'lines' => ['FG-001' => 1], // 45.000 + 4.950 = 49.950
            ],
        ];

        foreach ($transactions as $transaction) {
            $this->seedTransaction($transaction);
        }
    }

    private function seedTransaction(array $t): void
    {
        if (SalesOrder::where('reference', $t['reference'])->exists()) {
            $this->command?->line("  {$t['reference']} sudah ada, dilewati.");

            return;
        }

        foreach (['deliveries' => $t['delivery'], 'invoices' => $t['invoice']] as $table => $reference) {
            if (DB::table($table)->where('reference', $reference)->exists()) {
                $this->command?->warn("  {$reference} sudah dipakai transaksi lain, {$t['reference']} tidak dibuat. Periksa data secara manual.");

                return;
            }
        }

        $customer = Customer::where('name', $t['customer'])->first();
        $products = Product::whereIn('reference', array_keys($t['lines']))->get()->keyBy('reference');

        if (! $customer || $products->count() !== count($t['lines'])) {
            $this->command?->warn("  Customer/produk untuk {$t['reference']} belum ada. Jalankan DatabaseSeeder lengkap terlebih dahulu.");

            return;
        }

        DB::transaction(function () use ($t, $customer, $products) {
            $salesOrder = SalesOrder::create([
                'reference' => $t['reference'],
                'customer_id' => $customer->id,
                'order_date' => self::DATE,
                'payment_terms' => $customer->payment_terms,
                'state' => 'Sales Order',
                'invoice_status' => 'Fully Invoiced',
                'confirmation_date' => self::DATE,
            ]);

            $untaxed = 0.0;
            foreach ($t['lines'] as $productRef => $quantity) {
                $product = $products->get($productRef);
                $subtotal = round($quantity * (float) $product->sales_price, 2);
                $salesOrder->lines()->create([
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $product->sales_price,
                    'tax' => SalesOrderLine::DEFAULT_TAX,
                    'subtotal' => $subtotal,
                ]);
                $untaxed += $subtotal;
            }

            // Rumus pajak sama dengan SalesOrderController: subtotal × 11/12 × 12%.
            $tax = round($untaxed * 11 / 12 * 0.12, 2);
            $total = round($untaxed + $tax, 2);
            $salesOrder->update(['untaxed_amount' => $untaxed, 'tax_amount' => $tax, 'total_amount' => $total]);

            Delivery::create([
                'reference' => $t['delivery'],
                'sales_order_id' => $salesOrder->id,
                'customer_id' => $customer->id,
                'scheduled_date' => self::DATE,
                'effective_date' => self::DATE,
                'state' => 'Done',
            ]);

            // Delivery Done = barang sudah keluar, stok produk berkurang (sama seperti Validate).
            foreach ($t['lines'] as $productRef => $quantity) {
                $product = Product::lockForUpdate()->find($products->get($productRef)->id);
                if ($product->track_inventory) {
                    $product->qty_on_hand = round((float) $product->qty_on_hand - $quantity, 4);
                    $product->save();
                }
            }

            Invoice::create([
                'reference' => $t['invoice'],
                'sales_order_id' => $salesOrder->id,
                'customer_id' => $customer->id,
                'invoice_date' => self::DATE,
                'payment_terms' => $salesOrder->payment_terms,
                'state' => 'Posted',
                'payment_state' => 'Paid',
                'untaxed_amount' => $untaxed,
                'tax_amount' => $tax,
                'total_amount' => $total,
                'amount_due' => 0,
                'payment_journal' => 'Cash',
                'payment_date' => self::DATE,
                'payment_memo' => $t['invoice'],
            ]);
        });

        $this->command?->info("  {$t['reference']} / {$t['delivery']} / {$t['invoice']} dibuat.");
    }
}
