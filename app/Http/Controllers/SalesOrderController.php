<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use App\Support\ReferenceGenerator;
use App\Support\TaxCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesOrderController extends Controller
{
    private const WITH = [
        'customer:id,name,customer_type',
        'lines.product:id,reference,name,unit,track_inventory,qty_on_hand,sales_price',
        'delivery',
        'invoices:id,sales_order_id,reference,state,payment_state,amount_due',
    ];

    public function index(Request $request): JsonResponse
    {
        $query = SalesOrder::with(self::WITH)->orderBy('id');
        foreach (['state', 'invoice_status', 'customer_id'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"));
            });
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(false));

        $salesOrder = DB::transaction(function () use ($data) {
            $customer = Customer::findOrFail($data['customer_id']);
            $salesOrder = SalesOrder::create([
                'reference' => ReferenceGenerator::next('sales_orders', 'S'),
                'customer_id' => $customer->id,
                'order_date' => $data['order_date'] ?? now()->toDateString(),
                'payment_terms' => $data['payment_terms'] ?? $customer->payment_terms ?? 'Immediate Payment',
                'state' => 'Quotation',
                'invoice_status' => 'Nothing to Invoice',
            ]);

            $this->saveLines($salesOrder, $data['lines']);

            return $salesOrder;
        });

        return response()->json($salesOrder->load(self::WITH), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(SalesOrder::with(self::WITH)->findOrFail($id));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate($this->rules(true));

        $salesOrder = DB::transaction(function () use ($id, $data) {
            $salesOrder = SalesOrder::with('lines')->lockForUpdate()->findOrFail($id);
            if ($salesOrder->state === 'Sales Order') {
                $this->fail('state', 'Sales Order yang sudah dikonfirmasi tidak bisa diedit.');
            }

            $nextState = $data['state'] ?? $salesOrder->state;
            if ($nextState !== $salesOrder->state) {
                $current = array_search($salesOrder->state, SalesOrder::STATES, true);
                $target = array_search($nextState, SalesOrder::STATES, true);
                if ($current === false || $target === false || $target < $current) {
                    $this->fail('state', 'Status tidak boleh mundur.');
                }
            }

            foreach (['customer_id', 'order_date', 'payment_terms'] as $field) {
                if (array_key_exists($field, $data)) {
                    $salesOrder->{$field} = $data[$field];
                }
            }

            if (isset($data['lines'])) {
                $salesOrder->lines()->delete();
                $this->saveLines($salesOrder, $data['lines']);
            }

            if ($nextState === 'Sales Order' && $salesOrder->state !== 'Sales Order') {
                $salesOrder->state = 'Sales Order';
                $salesOrder->invoice_status = 'To Invoice';
                $salesOrder->confirmation_date = now()->toDateString();
                $salesOrder->save();

                Delivery::create([
                    'reference' => ReferenceGenerator::next('deliveries', 'WH/OUT/'),
                    'sales_order_id' => $salesOrder->id,
                    'customer_id' => $salesOrder->customer_id,
                    'scheduled_date' => now()->toDateString(),
                    'state' => 'Ready',
                ]);
            } else {
                $salesOrder->state = $nextState;
                $salesOrder->save();
            }

            return $salesOrder;
        });

        return response()->json($salesOrder->fresh()->load(self::WITH));
    }

    public function destroy(string $id): JsonResponse
    {
        DB::transaction(function () use ($id) {
            $salesOrder = SalesOrder::lockForUpdate()->findOrFail($id);
            if ($salesOrder->state === 'Sales Order') {
                $this->fail('state', 'Sales Order yang sudah dikonfirmasi tidak bisa dihapus.');
            }
            $salesOrder->delete();
        });

        return response()->json(null, 204);
    }

    private function saveLines(SalesOrder $salesOrder, array $lines): void
    {
        $products = Product::whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        // Accumulate monetary amounts in integer cents to avoid float drift.
        $untaxedCents = 0;
        $taxableCents = 0;

        foreach ($lines as $line) {
            $product = $products->get($line['product_id']);
            if (! $product) {
                $this->fail('lines', 'Produk pada baris Sales Order tidak ditemukan.');
            }

            $price = $line['unit_price'] ?? $product->sales_price;
            $subtotal = round((float) $line['quantity'] * (float) $price, 2, PHP_ROUND_HALF_UP);
            $subtotalCents = TaxCalculator::toCents($subtotal);
            $tax = array_key_exists('tax', $line) ? ($line['tax'] ?: null) : SalesOrderLine::DEFAULT_TAX;

            $salesOrder->lines()->create([
                'product_id' => $product->id,
                'quantity' => $line['quantity'],
                'unit_price' => $price,
                'tax' => $tax,
                'subtotal' => $subtotal,
            ]);

            $untaxedCents += $subtotalCents;
            if ($tax !== null) {
                $taxableCents += $subtotalCents;
            }
        }

        // 11/12 x 12% is exactly 11%; use cents to round half-up reliably.
        $taxCents = TaxCalculator::nonLuxuryTaxCents($taxableCents);

        $salesOrder->update([
            'untaxed_amount' => TaxCalculator::formatCents($untaxedCents),
            'tax_amount' => TaxCalculator::formatCents($taxCents),
            'total_amount' => TaxCalculator::formatCents($untaxedCents + $taxCents),
        ]);
    }

    private function rules(bool $updating): array
    {
        return [
            'customer_id' => [$updating ? 'sometimes' : 'required', 'integer', 'exists:customers,id'],
            'order_date' => ['sometimes', 'nullable', 'date'],
            'payment_terms' => ['sometimes', 'nullable', 'string', 'max:50'],
            'state' => ['sometimes', 'required', 'in:'.implode(',', SalesOrder::STATES)],
            'lines' => [$updating ? 'sometimes' : 'required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'lines.*.unit_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'lines.*.tax' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
