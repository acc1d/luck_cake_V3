<?php

namespace App\Http\Controllers;

use App\Models\Bom;
use App\Models\ManufacturingOrder;
use App\Models\Material;
use App\Models\Product;
use App\Support\ReferenceGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManufacturingOrderController extends Controller
{
    private const WITH = ['product:id,reference,name,unit', 'bom:id,reference,product_id,quantity'];

    public function index(Request $request): JsonResponse
    {
        $query = ManufacturingOrder::with(self::WITH)->orderBy('id');

        if ($state = $request->query('state')) {
            $query->where('state', $state);
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'bom_id' => ['required', 'integer', 'exists:boms,id'],
            'quantity_to_produce' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'planned_date' => ['nullable', 'date'],
            'responsible' => ['nullable', 'string', 'max:255'],
        ]);

        $this->assertBomMatchesProduct($data['bom_id'], $data['product_id']);

        $mo = DB::transaction(function () use ($data) {
            return ManufacturingOrder::create($data + [
                'reference' => ReferenceGenerator::next('manufacturing_orders', 'MO/'),
                'state' => 'Draft',
            ]);
        });

        return response()->json($mo->load(self::WITH), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(ManufacturingOrder::with(self::WITH)->findOrFail($id));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['sometimes', 'required', 'integer', 'exists:products,id'],
            'bom_id' => ['sometimes', 'required', 'integer', 'exists:boms,id'],
            'quantity_to_produce' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:99999999'],
            'planned_date' => ['nullable', 'date'],
            'responsible' => ['nullable', 'string', 'max:255'],
            'state' => ['sometimes', 'required', 'in:'.implode(',', ManufacturingOrder::STATES)],
        ]);

        $mo = DB::transaction(function () use ($id, $data) {
            $mo = ManufacturingOrder::lockForUpdate()->findOrFail($id);

            if ($mo->state === 'Done') {
                $this->fail('state', 'MO yang sudah Done tidak bisa diubah lagi.');
            }

            $newState = $data['state'] ?? $mo->state;
            unset($data['state']);

            $mo->fill($data);
            $this->assertBomMatchesProduct($mo->bom_id, $mo->product_id);

            if ($newState !== $mo->state) {
                // Hanya boleh maju satu langkah: Draft -> Confirmed -> In Progress -> Done
                $current = array_search($mo->state, ManufacturingOrder::STATES, true);
                $target = array_search($newState, ManufacturingOrder::STATES, true);

                if ($target !== $current + 1) {
                    $this->fail('state', "Status tidak bisa berubah dari {$mo->state} ke {$newState}. Urutannya: Draft → Confirmed → In Progress → Done.");
                }

                if ($newState === 'Done') {
                    $this->consumeAndProduce($mo);
                }

                $mo->state = $newState;
            }

            $mo->save();

            return $mo;
        });

        return response()->json($mo->fresh(self::WITH));
    }

    public function destroy(string $id): JsonResponse
    {
        $mo = ManufacturingOrder::findOrFail($id);

        if ($mo->state === 'Done') {
            return response()->json(['message' => 'MO yang sudah Done tidak bisa dihapus.'], 422);
        }

        $mo->delete();

        return response()->json(null, 204);
    }

    /**
     * Saat MO Done: stok bahan berkurang, stok produk bertambah.
     *
     * Kebutuhan dijumlahkan per material_id dulu. Sebelumnya tiap baris BoM memuat model
     * Material sendiri-sendiri, jadi kalau satu material muncul di dua baris, simpanan baris
     * kedua menimpa hasil baris pertama (stok 5, butuh 2+2 → tersisa 3, seharusnya 1).
     * Fungsi ini selalu dipanggil di dalam DB::transaction milik update(), sehingga kalau
     * ada kegagalan di tengah jalan, tidak ada stok yang berubah sebagian.
     */
    private function consumeAndProduce(ManufacturingOrder $mo): void
    {
        $bom = Bom::with('lines')->findOrFail($mo->bom_id);
        $produce = (float) $mo->quantity_to_produce;
        $factor = $produce / (float) $bom->quantity; // BoM berlaku untuk "bom.quantity" produk

        // 1) Total kebutuhan per material.
        $required = [];
        foreach ($bom->lines as $line) {
            $required[$line->material_id] = ($required[$line->material_id] ?? 0.0) + (float) $line->quantity * $factor;
        }

        // 2) Kunci semua material sekaligus (urut id agar konsisten dan aman dari deadlock).
        $materials = Material::whereIn('id', array_keys($required))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        // 3) Periksa stok berdasarkan total kebutuhan.
        $shortages = [];
        foreach ($required as $materialId => $needed) {
            $material = $materials->get($materialId);
            if (! $material) {
                $this->fail('bom_id', "Material dengan ID {$materialId} pada BoM tidak ditemukan.");
            }
            if (! $material->track_inventory) {
                continue;
            }
            $needed = round($needed, 4);
            if ((float) $material->qty_on_hand < $needed) {
                $shortages[] = "{$material->name}: butuh {$needed} {$material->unit}, stok {$material->qty_on_hand}";
            }
        }

        if ($shortages) {
            $this->fail('state', 'Stok bahan tidak cukup — '.implode('; ', $shortages));
        }

        // 4) Kurangi stok satu kali per material.
        foreach ($required as $materialId => $needed) {
            $material = $materials->get($materialId);
            if (! $material->track_inventory) {
                continue;
            }
            $material->qty_on_hand = round((float) $material->qty_on_hand - round($needed, 4), 4);
            $material->save();
        }

        // 5) Tambah stok produk jadi (logika lama dipertahankan).
        $product = Product::lockForUpdate()->findOrFail($mo->product_id);
        if ($product->track_inventory) {
            $product->qty_on_hand = round((float) $product->qty_on_hand + $produce, 4);
            $product->save();
        }
    }

    private function assertBomMatchesProduct(int|string $bomId, int|string $productId): void
    {
        if (! Bom::where('id', $bomId)->where('product_id', $productId)->exists()) {
            $this->fail('bom_id', 'BoM yang dipilih bukan untuk produk ini.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
