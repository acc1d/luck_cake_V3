# Laporan Audit dan Perbaikan — Lucky Cake House ERP

Tanggal pengerjaan: 11 Desember 2026

## Perubahan pada tahap ini

1. `app/Support/ReferenceGenerator.php`
   - Penomoran mencari suffix numerik terbesar, bukan reference dari record dengan ID terbesar.
2. `app/Http/Controllers/BillController.php`
   - Create Bill menolak PO yang belum berstatus `Fully Received`.
   - Penomoran Bill mencari nomor terbesar dalam periode `YYYY/MM`.
3. `app/Http/Controllers/PurchaseOrderController.php`
   - Receive hanya menambah stok material yang `track_inventory`-nya aktif.
   - Material dikunci saat stok diperbarui.
4. `app/Http/Controllers/Concerns/HandlesImages.php` dan `app/Http/Controllers/CrudController.php`
   - File lama tidak dihapus sebelum update database berhasil.
   - File upload baru dibersihkan jika operasi database gagal.
   - File lama dihapus setelah perubahan database sukses.
5. `routes/api.php`
   - Mendaftarkan `apiResource('customers', CustomerController::class)`.
6. `database/seeders/DatabaseSeeder.php`
   - Memanggil `CustomerSeeder`.
7. `app/Models/Customer.php`
   - Menambahkan default model untuk `customer_type`, `country`, `payment_terms`, dan `status`.
8. `phpunit.xml`
   - Mengarahkan pengujian ke MySQL `lucky_cake_house_test`.
9. `tests/Feature/BillPaymentTest.php`
   - Menambahkan regression test agar Bill tidak dapat dibuat sebelum PO diterima.

## Pemeriksaan yang berhasil

- PHP syntax check untuk seluruh PHP di `app`, `routes`, dan `database/seeders`.
- `php artisan route:list --path=api`: berhasil; route Customer muncul.
- `git diff --check`: tidak menemukan whitespace error.

## Pemeriksaan yang belum dapat dijalankan

- PHPUnit: tidak dapat berjalan karena runtime tidak memiliki ekstensi PHP `dom`, `mbstring`, dan `xmlwriter` yang dibutuhkan PHPUnit.
- Driver PDO MySQL juga tidak tersedia di runtime ini.
- Composer validation: executable `composer` tidak tersedia di runtime.

Karena itu, belum ada klaim bahwa automated test telah lulus. Jalankan test setelah PHP CLI lokal memiliki ekstensi yang diperlukan dan MySQL test database `lucky_cake_house_test` tersedia.

## Batasan

- Tidak menjalankan server.
- Tidak menjalankan migration atau seeder.
- Tidak mengubah `.env`.
- Tidak menjalankan `migrate:fresh`.
- Perubahan Composer yang sudah ada pada source ZIP dipertahankan dan tidak diubah dalam tahap ini.
