<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

trait HandlesImages
{
    /** Aturan upload gambar: PNG/JPG/WEBP, maks 2 MB. */
    protected function imageRules(): array
    {
        return [
            'image' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Simpan gambar baru (kalau ada) dan kembalikan image_path yang harus ditulis.
     * Mengembalikan false kalau image_path tidak perlu diubah.
     */
    protected function resolveImagePath(Request $request, string $dir, ?string $currentPath): string|null|false
    {
        if ($request->hasFile('image')) {
            // Jangan hapus file lama di sini. Pemanggil baru menghapusnya setelah
            // perubahan database berhasil disimpan.
            return $request->file('image')->store($dir, 'public');
        }

        if ($request->boolean('remove_image')) {
            return null;
        }

        return false;
    }

    protected function deleteImage(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
