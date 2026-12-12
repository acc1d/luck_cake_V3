<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Support\MonthFilter;
use App\Support\ReferenceGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    private const WITH = [
        'customer:id,name,customer_type',
        'salesOrder:id,reference,customer_id,invoice_status,total_amount',
        'salesOrder.lines.product',
    ];

    public function index(Request $request): JsonResponse
    {
        $query = Invoice::with(self::WITH)->orderBy('id');
        foreach (['state', 'payment_state', 'customer_id', 'sales_order_id'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }
        if ($range = MonthFilter::range($request)) {
            $query->whereBetween('invoice_date', $range);
        }

        return response()->json($query->get());
    }

    /** Create Invoice sebagai Draft dari Sales Order yang masih To Invoice. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sales_order_id' => ['required', 'integer', 'exists:sales_orders,id'],
            'invoice_date' => ['sometimes', 'nullable', 'date'],
            'payment_terms' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);

        $invoice = DB::transaction(function () use ($data) {
            $salesOrder = SalesOrder::lockForUpdate()->findOrFail($data['sales_order_id']);
            if ($salesOrder->state !== 'Sales Order') {
                $this->fail('sales_order_id', 'Invoice hanya bisa dibuat dari Sales Order yang sudah dikonfirmasi.');
            }
            if ($salesOrder->invoice_status !== 'To Invoice') {
                $this->fail('sales_order_id', 'Sales Order ini tidak berstatus To Invoice atau sudah dibuatkan Invoice.');
            }

            $invoice = Invoice::create([
                'sales_order_id' => $salesOrder->id,
                'customer_id' => $salesOrder->customer_id,
                'invoice_date' => $data['invoice_date'] ?? now()->toDateString(),
                'payment_terms' => $data['payment_terms'] ?? $salesOrder->payment_terms,
                'state' => 'Draft',
                'payment_state' => 'Not Paid',
                'untaxed_amount' => $salesOrder->untaxed_amount,
                'tax_amount' => $salesOrder->tax_amount,
                'total_amount' => $salesOrder->total_amount,
                'amount_due' => $salesOrder->total_amount,
            ]);

            $salesOrder->update(['invoice_status' => 'Fully Invoiced']);

            return $invoice;
        });

        return response()->json($invoice->load(self::WITH), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(Invoice::with(self::WITH)->findOrFail($id));
    }

    /** Confirm Draft menjadi Posted dan menetapkan nomor INV/YYYY/00001. */
    public function confirm(string $id): JsonResponse
    {
        $invoice = DB::transaction(function () use ($id) {
            $invoice = Invoice::lockForUpdate()->findOrFail($id);
            if ($invoice->state !== 'Draft') {
                $this->fail('state', 'Hanya Invoice Draft yang bisa dikonfirmasi.');
            }

            $year = ($invoice->invoice_date ?? now())->format('Y');
            $prefix = "INV/{$year}/";
            $invoice->reference = ReferenceGenerator::next('invoices', $prefix, 5);
            $invoice->state = 'Posted';
            $invoice->save();

            return $invoice;
        });

        return response()->json($invoice->fresh()->load(self::WITH));
    }

    /** Hanya Draft yang boleh dihapus; Sales Order dikembalikan ke To Invoice. */
    public function destroy(string $id): JsonResponse
    {
        $salesOrderId = Invoice::whereKey($id)->value('sales_order_id');
        abort_if($salesOrderId === null, 404);

        DB::transaction(function () use ($id, $salesOrderId) {
            // Urutan lock sama dengan pembuatan Invoice: Sales Order lalu Invoice.
            $salesOrder = SalesOrder::lockForUpdate()->findOrFail($salesOrderId);
            $invoice = Invoice::lockForUpdate()->findOrFail($id);
            if ((int) $invoice->sales_order_id !== (int) $salesOrder->id) {
                $this->fail('sales_order_id', 'Relasi Sales Order pada Invoice berubah. Coba ulangi.');
            }
            if ($invoice->state !== 'Draft') {
                $this->fail('state', 'Hanya Invoice Draft yang bisa dihapus.');
            }

            $invoice->delete();
            $salesOrder->update(['invoice_status' => 'To Invoice']);
        });

        return response()->json(null, 204);
    }

    /** Pembayaran pelunasan penuh, dengan toleransi selisih maksimal Rp1. */
    public function payments(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'payment_journal' => ['required', 'string', 'max:255'],
            'payment_date' => ['required', 'date'],
            'payment_memo' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ]);

        $invoice = DB::transaction(function () use ($id, $data) {
            $invoice = Invoice::lockForUpdate()->findOrFail($id);
            if ($invoice->state !== 'Posted') {
                $this->fail('state', 'Invoice harus berstatus Posted sebelum pembayaran.');
            }
            if ($invoice->payment_state === 'Paid') {
                $this->fail('payment_state', 'Invoice ini sudah lunas.');
            }
            if (abs((float) $data['amount'] - (float) $invoice->amount_due) > 1.0) {
                $this->fail('amount', 'Jumlah pembayaran harus sama dengan amount_due (toleransi Rp1).');
            }

            $invoice->update([
                'payment_journal' => $data['payment_journal'],
                'payment_date' => $data['payment_date'],
                'payment_memo' => $data['payment_memo'] ?? null,
                'payment_state' => 'Paid',
                'amount_due' => 0,
            ]);

            return $invoice;
        });

        return response()->json($invoice->fresh()->load(self::WITH));
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
