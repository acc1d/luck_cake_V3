# Lucky Cake House ERP — Laporan Perubahan V4 (Perbaikan Hasil Audit)

Tanggal pengerjaan: 11 Desember 2026
Dasar: source V3 (`lucky-cake-house-erp-v3.zip`), laporan audit, spesifikasi backend Tugas 1–12,
PPT Tugas 9, 10, dan 11 (folder `Lucky Cake`).

Prinsip: melanjutkan source V3 (tidak membuat ulang), tidak menghapus migration, `composer.lock`, atau `vendor`,
tidak menjalankan `composer update`, tidak mengubah versi dependency, tidak menyentuh database XAMPP milik pemilik
project. Semua pengujian dijalankan di database terpisah (`lucky_cake_house_test` dan `lucky_cake_house_audit`).

## 1. Ringkasan perbaikan

| No | Temuan | Perbaikan | File yang Diubah | Hasil Test | Status |
|---|---|---|---|---|---|
| 1 | Filter bulan salah (tgl 29–31 meluber ke bulan berikutnya; `2026-13` diterima HTTP 200; `month[]=…` HTTP 500) | Helper bersama `MonthFilter`: validasi regex `YYYY-MM` bulan 01–12 → 422 dengan pesan jelas; rentang dibuat dengan `Carbon::createFromFormat('!Y-m')` → tanggal 1 s.d. akhir bulan (Y-m-d). Dipakai Bill dan Invoice. `?month=` kosong tetap dianggap tanpa filter (perilaku lama) | `app/Support/MonthFilter.php` (baru), `BillController.php`, `InvoiceController.php`, `tests/Feature/MonthFilterTest.php` (baru) | 16 test (8 skenario × Bill & Invoice) lulus; di kode lama 12 di antaranya gagal | Selesai |
| 2 | Bug stok MO: material di dua baris BoM → stok 5, butuh 4, tersisa 3 | Kebutuhan dijumlahkan per `material_id`, material dikunci sekali (urut id), stok dicek terhadap total, dikurangi sekali. Tetap di dalam `DB::transaction` milik `update()`. Logika produk jadi dipertahankan | `ManufacturingOrderController.php`, `tests/Feature/ManufacturingOrderTest.php` | 12 test MO lulus (4 baru); test lama `same_material_on_two_bom_lines` yang sebelumnya gagal (3 ≠ 1) kini lulus | Selesai |
| 3 | Timezone UTC (transaksi 00:00–06:59 WIB tercatat tanggal kemarin) | `config/app.php`: `'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta')`; `.env.example` + `APP_TIMEZONE=Asia/Jakarta`. Format tanggal API tidak berubah (`Y-m-d`) | `config/app.php`, `.env.example`, `tests/Feature/TimezoneTest.php` (baru) | 4 test lulus: order/confirmation/scheduled/effective/invoice/receipt/bill date = tanggal WIB, filter rekap ikut WIB, nilai bisa diubah via env | Selesai |
| 4 | `config/view.php` hilang, folder storage tidak ada, `/` HTTP 500, `ExampleTest` gagal | Penyebab sebenarnya: folder `storage/framework/views` tidak ada (error *Please provide a valid cache path*). Laravel 13 sudah menyediakan default `config/view.php` dari framework, jadi file itu **tidak perlu** ditambahkan. Dibuat `storage/framework/{cache/data,sessions,views}` dan `storage/logs` dengan `.gitignore` standar Laravel agar folder kosong ikut tersimpan di Git/ZIP. `ExampleTest` tidak diubah | `storage/framework/cache/.gitignore`, `storage/framework/cache/data/.gitignore`, `storage/framework/sessions/.gitignore`, `storage/framework/views/.gitignore`, `storage/logs/.gitignore` | `ExampleTest` lulus; `GET /` pada `php artisan serve` → 200 | Selesai |
| 5 | Dokumentasi masih Laragon, README belum ada panduan XAMPP | README ditulis ulang untuk Windows + XAMPP (versi PHP, ekstensi, `.env`, phpMyAdmin, migration/seeder, server, PHPUnit + DB test, masalah umum). Referensi Laragon di `LAPORAN_V3.md` diganti XAMPP | `README.md`, `docs/LAPORAN_V3.md`, `docs/API.md` | `grep -i laragon` → tidak ada lagi | Selesai |
| 6 | Data historis S00002, S00003, INV/2026/00001–00002 belum ada | `HistoricalSalesSeeder` (dipanggil `DatabaseSeeder`). Header dari PPT; isi baris, nomor Delivery, dan pembayaran dari konfirmasi pemilik project. Idempoten, tanpa manipulasi counter: nomor berikutnya murni hasil `ReferenceGenerator` | `database/seeders/HistoricalSalesSeeder.php` (baru), `database/seeders/DatabaseSeeder.php`, `tests/Feature/HistoricalSalesSeederTest.php` (baru) | Seeder 2× tanpa duplikasi; alur API berikutnya menghasilkan S00004 → WH/OUT/00004 → INV/2026/00003 → Paid, stok Chocolate Cake 94 → 84 (sama dengan Odoo) | Selesai |
| 7 | Kesesuaian Customer, Material, Product, BoM belum terverifikasi | Dicocokkan dengan spesifikasi + PPT Tugas 9: semua sudah sesuai, tidak ada data yang perlu diubah. Ditambah test otomatis | `tests/Feature/HistoricalSalesSeederTest.php` | Test customer (10 field × 5), stok 15 material, 3 BoM × 10 baris lulus | Selesai |
| + | Risiko tambahan: PHPUnit (`RefreshDatabase`) bisa menghapus database development kalau config ter-cache / `.env` salah | `tests/TestCase.php` membatalkan test bila nama database tidak diakhiri `_test`; `phpunit.xml` memakai `force="true"` untuk koneksi DB test | `tests/TestCase.php`, `phpunit.xml` | Dicoba dengan `config:cache` ke `lucky_cake_house`: test dibatalkan sebelum menyentuh tabel | Selesai |
| + | Seeder ulang mengembalikan stok produk/bahan ke angka awal (menimpa hasil MO/Receive/Delivery) | `qty_on_hand` hanya diisi saat record pertama kali dibuat; atribut master lain tetap di-`updateOrCreate` | `database/seeders/DatabaseSeeder.php` | `test_reseeding_keeps_stock_changed_by_transactions` lulus | Selesai |

## 2. Sumber data historis (item 6)

| Data | Nilai | Sumber |
| --- | --- | --- |
| S00002 | Toko Roti Bahagia, 16/11/2026, untaxed 425.000, total 471.750, Sales Order, Fully Invoiced | PPT T10 slide 5 & 55, PPT T11 slide 32 & 52 |
| S00003 | Bayu bin Jaya, 16/11/2026, untaxed 45.000, total 49.950, Sales Order, Fully Invoiced | idem |
| INV/2026/00001, 00002 | Invoice date 16/11/2026, Posted, Paid, amount due 0 | PPT T11 slide 32 & 52 |
| Stok sebelum S00004 | Chocolate Cake 94, Butter Croissant 95, Milk Bread 95 (Odoo: 84/75/80 setelah S00004–S00006) | PPT T10 slide 56 |
| Isi baris S00002 | 5 Chocolate Cake + 5 Butter Croissant + 5 Milk Bread @ sales price | **Konfirmasi pemilik project** (cocok dengan total & stok) |
| Isi baris S00003 | 1 Chocolate Cake @ 45.000 | **Konfirmasi pemilik project** |
| Delivery | WH/OUT/00002 dan WH/OUT/00003, Done, 16/11/2026 | **Konfirmasi pemilik project** |
| Pembayaran | Journal Cash, 16/11/2026, memo = nomor invoice | **Konfirmasi pemilik project** |

Hitungan pajak (rumus spesifikasi subtotal × 11/12 × 12%): 425.000 → 46.750 → 471.750; 45.000 → 4.950 → 49.950. Identik dengan Odoo.

## 3. Hasil pengujian

Log lengkap tiap perintah ada di `docs/hasil-test/`.

Lingkungan uji: PHP 8.3.6 CLI (Linux) + MariaDB 10.11, database terpisah. **Bukan** komputer XAMPP pemilik
project (lihat bagian 6).

### Sebelum perbaikan (source V3 asli)

```
Tests: 49, Assertions: 425, Failures: 2.
 ✘ ExampleTest: The application returns a successful response  (500: Please provide a valid cache path)
 ✘ ManufacturingOrderTest: Same material on two bom lines is consumed once for total  (3.0 ≠ 1)
```

Test baru V4 dijalankan terhadap kode V3 asli untuk membuktikan test menangkap bug: **19 dari 73 gagal**
(semua skenario filter bulan, timezone, MO baris ganda, ExampleTest).

### Sesudah perbaikan

| Pemeriksaan | Hasil |
| --- | --- |
| `composer validate --no-check-publish` | `./composer.json is valid` |
| `composer check-platform-reqs` | semua `success` (php 8.3.6) |
| `php -l` (81 file di app, config, database, routes, tests) | 0 error |
| `php artisan route:list --path=api --except-vendor` | 57 route |
| `php artisan migrate` (database audit kosong) | 15 migration Ran |
| `php artisan db:seed` 2× | jumlah data identik: 11 vendor, 15 material, 3 produk, 3 BoM/30 baris, 5 customer, 2 SO/4 baris, 2 delivery, 2 invoice |
| Smoke test HTTP (`php artisan serve`) | `GET /` 200; `?month=2026-11` 200; `?month=2026-13` 422; `?month=2026-00` 422 |
| **PHPUnit lengkap** | **OK (79 tests, 659 assertions)** |

Rincian test per area (semuanya lulus):

| Area | Test |
| --- | --- |
| Manufacturing Order | `ManufacturingOrderTest` (12) |
| Filter bulan Bill & Invoice | `MonthFilterTest` (16) |
| Timezone | `TimezoneTest` (4) |
| Sales Order → Delivery → Invoice → Payment | `SalesWorkflowTest` (4), `HistoricalSalesSeederTest::test_next_numbers_continue_from_history_s00004_flow` |
| Receive Material | `PurchaseOrderReceiveTest` (6), `PurchaseOrderTaxAndReceiveEdgeTest` (6) |
| Vendor Bill → Payment | `BillPaymentTest` (7) |
| Upload gambar | `ImageUploadTest` (3) |
| Seeder & data awal | `CustomerSeederTest` (3), `HistoricalSalesSeederTest` (6) |
| CRUD / validasi / penomoran | `CrudValidationTest`, `ReferenceGeneratorTest` |

## 4. Fitur yang dipertahankan (regression)

Products, Materials, Vendors, BoM + BoM Lines, Manufacturing Order, RFQ, Purchase Order, Receive Material,
Vendor Bill, Vendor Bill Payment, Customer, Sales Order, Delivery, Customer Invoice, Customer Payment, Monthly Recap
(`?month=`). Tidak ada perubahan pada: nama field JSON, endpoint/route (tetap 57), migration, rumus pajak, alur status,
fitur upload gambar, format tanggal API (`Y-m-d`), `composer.json`, `composer.lock`, `vendor`.

Perubahan perilaku yang disengaja (perlu diketahui frontend):

- `month` tidak valid kini dijawab **422** (sebelumnya 200 dengan hasil salah, atau 500). `?month=` kosong tetap tanpa filter.
- Tanggal otomatis kini memakai WIB.
- `php artisan db:seed` tidak lagi mereset stok produk/bahan yang sudah ada.

## 5. File yang diubah / ditambah

Diubah: `.env.example`, `README.md`, `config/app.php`, `phpunit.xml`,
`app/Http/Controllers/BillController.php`, `app/Http/Controllers/InvoiceController.php`,
`app/Http/Controllers/ManufacturingOrderController.php`, `database/seeders/DatabaseSeeder.php`,
`tests/TestCase.php`, `tests/Feature/ManufacturingOrderTest.php`, `docs/API.md`, `docs/LAPORAN_V3.md`.

Ditambah: `app/Support/MonthFilter.php`, `database/seeders/HistoricalSalesSeeder.php`,
`tests/Feature/MonthFilterTest.php`, `tests/Feature/TimezoneTest.php`, `tests/Feature/HistoricalSalesSeederTest.php`,
`docs/LAPORAN_V4.md`, serta `.gitignore` di `storage/framework/cache`, `storage/framework/cache/data`,
`storage/framework/sessions`, `storage/framework/views`, `storage/logs`.

## 6. Yang belum selesai / perlu dicek di komputer XAMPP

| Hal | Status | Langkah |
| --- | --- | --- |
| Uji di XAMPP Windows asli | Belum bisa diverifikasi | Ikuti README bagian 3, jalankan `php artisan test` |
| Versi PHP XAMPP | Belum bisa diverifikasi | Project butuh PHP ≥ 8.3; installer XAMPP 8.2.12 membawa PHP 8.2. Cek `php -v` (README bagian 1) |
| MariaDB XAMPP (10.4) vs uji (10.11) | Belum bisa diverifikasi | Tidak ada fitur SQL khusus versi baru yang dipakai; konfirmasi dengan `php artisan test` |
| Database development yang sudah berisi transaksi coba-coba | Perlu dicek | Jika `S00002`/`WH/OUT/00002`/`INV/2026/00001` dst. sudah terpakai transaksi lain, `db:seed` menampilkan peringatan dan tidak mengubah apa pun. Cek di phpMyAdmin sebelum seeding |

Tidak ada data historis yang masih ditunggu dari pemilik project.


## Addendum — Perbaikan pembulatan pajak half-up (12 Desember 2026)

### Temuan

Pengujian `PurchaseOrderTaxAndReceiveEdgeTest::test_half_cent_tax_is_rounded_up_without_float_error` menemukan kasus subtotal `1.50`:

- Pajak sesuai rumus spesifikasi: `1.50 × 11/12 × 12% = 0.165`.
- Hasil yang diharapkan setelah pembulatan half-up: `0.17`.
- Perhitungan floating-point pada implementasi lama dapat menghasilkan `0.16499999…` dan tersimpan sebagai `0.16`.

### Perbaikan

Ditambahkan `app/Support/TaxCalculator.php` untuk melakukan agregasi nominal dalam integer cents. Rumus pajak `subtotal × 11/12 × 12%` dihitung sebagai bentuk rasional yang setara, yaitu `subtotal × 11%`, lalu dibulatkan half-up menggunakan integer arithmetic.

Perhitungan bersama ini digunakan oleh:
- `PurchaseOrderController::saveLines`
- `SalesOrderController::saveLines`

Nilai subtotal tiap baris tetap disimpan sebagai dua angka desimal. Total untaxed, taxable, tax, dan total dokumen dijumlahkan dalam integer cents sebelum dikonversi ke format DECIMAL(15,2). Dengan demikian, pembulatan pajak konsisten pada Purchase Order dan Sales Order. Bill dan Invoice tetap mengambil total dari dokumen sumbernya.

### Regression test

- Test Purchase Order yang sudah ada tetap memeriksa kasus `1.50 → tax 0.17 → total 1.67`.
- Ditambahkan test Sales Order untuk kasus half-cent yang sama.
- Pemeriksaan aritmetika langsung menghasilkan `tax = 0.17`, `total = 1.67`, dan untuk taxable subtotal `280000.00` menghasilkan pajak `30800.00`.

### Dampak terhadap struktur project

- Tidak ada migration baru.
- Tidak ada perubahan tabel atau kolom database.
- Tidak ada perubahan route, seeder, status transaksi, atau alur stok.
- Tidak ada perubahan formula tarif pajak; hanya cara aritmetika dan pembulatannya yang dibuat deterministik.
- PHPUnit penuh belum dijalankan pada lingkungan pembuatan patch karena PHP CLI di lingkungan tersebut tidak memiliki PDO database driver. Jalankan suite di XAMPP menggunakan database test terpisah sebelum merge.
