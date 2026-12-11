<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Filter bulan `month=YYYY-MM` yang dipakai bersama oleh Bill dan Invoice (rekap Tugas 12).
 *
 * Kenapa '!Y-m': tanpa '!' Carbon mengisi hari/jam dari tanggal hari ini. Kalau hari ini
 * tanggal 31 dan bulan yang diminta hanya punya 30 hari, tanggalnya "meluber" ke bulan
 * berikutnya (mis. 2026-11 terbaca 1 Desember). Dengan '!' semua field yang tidak disebut
 * di-reset ke awal, jadi hasilnya selalu tanggal 1 bulan yang diminta pukul 00:00.
 */
class MonthFilter
{
    public const PATTERN = '/^\d{4}-(0[1-9]|1[0-2])$/';

    /**
     * @return array{0: string, 1: string}|null  [tanggal awal, tanggal akhir] format Y-m-d, atau null jika tidak ada filter.
     */
    public static function range(Request $request, string $key = 'month'): ?array
    {
        $month = $request->query($key);

        // Parameter kosong (?month=) diperlakukan sama seperti tanpa filter, seperti perilaku sebelumnya.
        if ($month === null || $month === '') {
            return null;
        }

        if (! is_string($month) || ! preg_match(self::PATTERN, $month)) {
            throw ValidationException::withMessages([
                $key => ['Format month harus YYYY-MM dengan bulan 01 sampai 12, contoh 2026-11.'],
            ]);
        }

        $start = Carbon::createFromFormat('!Y-m', $month, config('app.timezone'));

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }
}
