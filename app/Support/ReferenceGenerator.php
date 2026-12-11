<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ReferenceGenerator
{
    /**
     * Nomor urut berikutnya, mis. next('manufacturing_orders', 'MO/') => MO/00001.
     * Panggil di dalam DB::transaction supaya aman dari nomor kembar.
     */
    public static function next(string $table, string $prefix, int $pad = 5): string
    {
        // Ambil semua nomor dengan prefix yang sama, lalu cari suffix numerik terbesar.
        // Mengurutkan berdasarkan ID salah ketika record dibuat dalam urutan berbeda
        // dengan reference (misalnya import/seed atau transaksi yang diproses belakangan).
        $references = DB::table($table)
            ->where('reference', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('reference');

        $number = 0;
        foreach ($references as $reference) {
            $suffix = substr((string) $reference, strlen($prefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $number = max($number, (int) $suffix);
            }
        }

        return $prefix.str_pad((string) ($number + 1), $pad, '0', STR_PAD_LEFT);
    }
}
