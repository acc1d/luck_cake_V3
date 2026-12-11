<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryController extends Controller
{
    private const WITH = [
        'customer:id,name',
        'salesOrder:id,reference,customer_id,state',
        'salesOrder.lines.product:id,reference,name,unit,track_inventory,qty_on_hand',
    ];

    public function index(Request $request): JsonResponse
    {
        $query = Delivery::with(self::WITH)->orderBy('id');
        foreach (['state', 'customer_id', 'sales_order_id'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }

        return response()->json($query->get());
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(Delivery::with(self::WITH)->findOrFail($id));
    }

    public function validateDelivery(string $id): JsonResponse
    {
        $delivery = DB::transaction(function () use ($id) {
            $delivery = Delivery::lockForUpdate()->findOrFail($id);
            if ($delivery->state !== 'Ready') {
                $this->fail('state', 'Hanya Delivery berstatus Ready yang bisa divalidasi.');
            }

            $salesOrder = $delivery->salesOrder()->with('lines')->firstOrFail();
            if ($salesOrder->state !== 'Sales Order') {
                $this->fail('sales_order_id', 'Delivery hanya bisa divalidasi untuk Sales Order yang sudah dikonfirmasi.');
            }

            $quantities = $salesOrder->lines
                ->groupBy('product_id')
                ->map(fn ($lines) => $lines->sum(fn ($line) => (float) $line->quantity));

            $products = Product::whereIn('id', $quantities->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $shortages = [];
            foreach ($quantities as $productId => $quantity) {
                $product = $products->get($productId);
                if (! $product) {
                    $this->fail('sales_order_id', "Produk dengan ID {$productId} tidak ditemukan.");
                }
                if ($product->track_inventory && (float) $product->qty_on_hand < $quantity) {
                    $shortages[] = "{$product->name}: butuh ".number_format($quantity, 4, ',', '.')." {$product->unit}, stok ".number_format((float) $product->qty_on_hand, 4, ',', '.');
                }
            }

            if ($shortages !== []) {
                $this->fail('stock', 'Stok produk tidak mencukupi — '.implode('; ', $shortages));
            }

            foreach ($quantities as $productId => $quantity) {
                $product = $products->get($productId);
                if ($product->track_inventory) {
                    $product->qty_on_hand = round((float) $product->qty_on_hand - $quantity, 4);
                    $product->save();
                }
            }

            $delivery->state = 'Done';
            $delivery->effective_date = now()->toDateString();
            $delivery->save();

            return $delivery;
        });

        return response()->json($delivery->fresh()->load(self::WITH));
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
