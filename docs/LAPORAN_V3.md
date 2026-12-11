# Lucky Cake House ERP — Laporan Perubahan V3

Tanggal pengerjaan: 11 Desember 2026

## Ringkasan

V3 melanjutkan source project yang sudah ada. Tidak membuat ulang proyek Laravel, tidak mengubah `.env`, tidak menghapus `vendor` atau `composer.lock`, tidak menjalankan server, dan tidak menjalankan migration ke database development.

Modul Customer yang sudah tersedia sebelumnya dipertahankan dan diperbaiki validasinya. Modul Sales Order, Delivery, Customer Invoice, pembayaran Invoice, dan dukungan filter bulanan untuk rekap ditambahkan sesuai spesifikasi Tugas 9–12.

## Fitur yang ditambahkan/diperbaiki

### Tugas 9 — Customer

- Route `apiResource('customers', CustomerController::class)` tersedia.
- `CustomerSeeder` dipanggil dari `DatabaseSeeder` dan tetap menggunakan `firstOrCreate` agar data customer yang telah diedit tidak ditimpa.
- Model Customer memiliki default `customer_type=Company`, `country=Indonesia`, `payment_terms=Immediate Payment`, dan `status=Active`.
- Field `street` dan `email` dibuat opsional sesuai nullable pada migration; `name` tetap wajib.
- Relasi Customer ke Sales Order, Delivery, dan Invoice ditambahkan.

### Tugas 10 — Sales Order

- Migration `sales_orders` dan `sales_order_lines`.
- Model, relasi, nilai default, controller, validasi, filter, dan endpoint API.
- Nomor otomatis `S00001` dan seterusnya.
- Alur `Quotation → Quotation Sent → Sales Order`; hanya boleh maju satu tahap.
- Harga default diambil dari `products.sales_price` jika `unit_price` tidak dikirim.
- Subtotal, pajak 11% efektif (rumus spesifikasi `subtotal × 11/12 × 12%`), dan total dihitung backend.
- Ketika menjadi Sales Order: `invoice_status=To Invoice`, `confirmation_date` diisi, dan Delivery dibuat otomatis.
- Sales Order terkonfirmasi tidak bisa diedit atau dihapus.

### Tugas 10 — Delivery

- Migration `deliveries` dengan unique `sales_order_id` (satu Sales Order satu Delivery).
- Nomor otomatis `WH/OUT/00001` dan seterusnya.
- Endpoint GET list/detail dan POST validate.
- Validasi stok menggabungkan quantity jika satu produk muncul pada beberapa baris.
- Stok produk yang `track_inventory=true` dikurangi dalam transaksi.
- Jika stok tidak cukup, API mengembalikan 422 dengan nama produk yang kurang; stok dan status tetap.
- Jika berhasil, status `Done` dan `effective_date` diisi.

### Tugas 10–11 — Customer Invoice dan Payment

- Migration `invoices`, model, relasi, default, controller, dan endpoint.
- Invoice hanya dapat dibuat dari Sales Order terkonfirmasi dengan `invoice_status=To Invoice`.
- Invoice dibuat Draft tanpa nomor; nilai total disalin dari Sales Order dan `amount_due` diisi.
- Sales Order berubah menjadi `Fully Invoiced` setelah Draft dibuat.
- Confirm menghasilkan nomor `INV/YYYY/00001` dan status `Posted`.
- Draft dapat dihapus; Sales Order dikembalikan ke `To Invoice`. Posted tidak dapat dihapus.
- Payment mewajibkan Invoice Posted, belum Paid, dan amount sama dengan `amount_due` (toleransi Rp1). Hasilnya `payment_state=Paid` dan `amount_due=0`.

### Tugas 12 — Rekap Invoicing

- Tidak dibuat endpoint rekap baru karena spesifikasi menyatakan endpoint khusus tidak wajib.
- `GET /api/bills?month=YYYY-MM` dan `GET /api/invoices?month=YYYY-MM` dapat dipakai frontend untuk mengambil dokumen bulanan.
- Response berisi `total_amount`, `payment_state`, dan `amount_due`; frontend dapat menghitung jumlah dokumen, total, Paid/Not Paid, dan saldo belum dibayar.

### Perbaikan lintas modul

- `CrudController::required()` kini mengembalikan array rule `['sometimes', 'required']` saat update; Product, Material, dan Vendor menggunakan spread array tersebut. Ini menangani bug validasi update yang tercantum di checklist.
- Dokumentasi API diperbarui dan koleksi Postman ditambah folder Sales Orders, Deliveries, dan Customer Invoices.

## File utama yang ditambahkan

- `app/Models/SalesOrder.php`
- `app/Models/SalesOrderLine.php`
- `app/Models/Delivery.php`
- `app/Models/Invoice.php`
- `app/Http/Controllers/SalesOrderController.php`
- `app/Http/Controllers/DeliveryController.php`
- `app/Http/Controllers/InvoiceController.php`
- `database/migrations/2026_12_11_000001_create_sales_orders_table.php`
- `database/migrations/2026_12_11_000002_create_deliveries_table.php`
- `database/migrations/2026_12_11_000003_create_invoices_table.php`
- `tests/Feature/SalesWorkflowTest.php`

## File yang dimodifikasi

- `routes/api.php`
- `app/Models/Customer.php`
- `app/Models/Product.php`
- `app/Http/Controllers/CustomerController.php`
- `app/Http/Controllers/CrudController.php`
- `app/Http/Controllers/ProductController.php`
- `app/Http/Controllers/MaterialController.php`
- `app/Http/Controllers/VendorController.php`
- `app/Http/Controllers/BillController.php`
- `docs/API.md`
- `docs/LuckyCakeHouseERP.postman_collection.json`

## Verifikasi yang berhasil

- `php -l` pada file PHP di `app`, `database/migrations`, `database/seeders`, `routes`, dan `tests`: lulus.
- `php artisan route:list --path=api --except-vendor`: berhasil; 57 route terdaftar, termasuk seluruh route Customer, Sales Order, Delivery, Invoice, Payment, dan Bill.
- `git diff --check`: bersih.
- `docs/LuckyCakeHouseERP.postman_collection.json`: berhasil dibaca sebagai JSON.

## Pengujian yang belum dapat dijalankan

`php artisan test --compact` berhenti sebelum menjalankan test karena PHP CLI pada lingkungan pengerjaan tidak memiliki ekstensi `dom`, `mbstring`, dan `xmlwriter`. Ekstensi PDO MySQL juga tidak tersedia di lingkungan ini. Karena itu:

- Feature test baru dan test lama belum dieksekusi.
- Migration dan seeder belum dijalankan.
- Belum ada klaim bahwa automated test atau alur end-to-end sudah lulus.
- Pengujian wajib dilanjutkan di XAMPP (Windows) dengan PHP 8.3, ekstensi PHP yang diperlukan, dan database khusus `lucky_cake_house_test`.

> **Pembaruan V4:** seluruh test sudah dijalankan (79 test lulus) dan data historis sudah dilengkapi. Lihat `docs/LAPORAN_V4.md`.

## Data awal yang perlu dilengkapi

Spesifikasi menyebut transaksi awal `S00002` dan `S00003` sudah Paid dengan invoice `INV/2026/00001` dan `INV/2026/00002`, agar transaksi baru mulai dari `S00004`, Delivery `WH/OUT/00004`, dan Invoice `INV/2026/00003`. Namun spesifikasi yang tersedia tidak menyertakan detail customer, baris produk, quantity, nilai, tanggal, dan payment journal untuk dua transaksi historis tersebut. V3 tidak membuat transaksi historis palsu atau nominal rekaan. *(Sudah diselesaikan di V4 dari PPT Tugas 10–11 dan konfirmasi pemilik project — lihat `docs/LAPORAN_V4.md`.)* Test workflow menyiapkan dua referensi historis sebagai fixture pengujian untuk memverifikasi bahwa generator menghasilkan nomor berikutnya sesuai contoh.

Dokumentasi Tugas 9 yang disebut sebagai sumber telepon, email, dan tags customer juga tidak ada di antara lampiran yang tersedia. Seeder Customer yang sudah ada dipertahankan; detail kontaknya perlu dicocokkan dengan dokumentasi tersebut jika harus identik. *(V4: sudah dicocokkan dengan PPT Tugas 9 — identik.)*

## Langkah uji di XAMPP Windows (jangan jalankan ke database development)

1. Pastikan konfigurasi PHPUnit menunjuk ke database terpisah `lucky_cake_house_test`.
2. Buat database test tersebut lewat phpMyAdmin XAMPP (http://localhost/phpmyadmin → New → `lucky_cake_house_test`).
3. Pastikan PHP CLI XAMPP (`C:\xampp\php\php.exe -v`) versi 8.3 dan memiliki ekstensi yang dibutuhkan PHPUnit dan PDO MySQL.
4. Jalankan `php artisan test` setelah memastikan `.env.testing` atau konfigurasi PHPUnit hanya menunjuk database test.
5. Jalankan migration pada database test saja, lalu uji alur Sales Order → Delivery → Invoice → Payment.

Jangan gunakan `migrate:fresh` pada database development/operasional.
