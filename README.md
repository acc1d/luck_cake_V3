# Lucky Cake House — Backend ERP

Backend API (Laravel 13 + MySQL/MariaDB) untuk ERP Lucky Cake House, Tugas 1–12:
Vendor, Bahan Baku, Produk, BoM, Manufacturing Order, RFQ / Purchase Order, Receive, Vendor Bill + Payment,
Customer, Quotation / Sales Order, Delivery, Customer Invoice + Payment, dan rekap Invoicing per bulan.

Frontend (React) mengambil data dari API ini. **Nama field di JSON = nama kolom di tabel.**

Dokumentasi lain:

- `docs/API.md` — daftar endpoint dan contoh body
- `docs/POSTMAN.md` + `docs/LuckyCakeHouseERP.postman_collection.json` — koleksi Postman
- `docs/LAPORAN_V4.md` — perubahan terbaru (perbaikan hasil audit); log pengujian di `docs/hasil-test/`

---

## 1. Kebutuhan (Windows + XAMPP)

| Komponen | Versi | Keterangan |
| --- | --- | --- |
| PHP | **8.3 atau lebih baru** | Wajib. `composer.json` meminta `php ^8.3` (Laravel 13). |
| Composer | 2.x | https://getcomposer.org/download/ |
| MySQL / MariaDB | bawaan XAMPP | Dijalankan dari XAMPP Control Panel |
| phpMyAdmin | bawaan XAMPP | Untuk membuat database |

### Cek versi PHP XAMPP dulu

Buka **Command Prompt / PowerShell**:

```bat
C:\xampp\php\php.exe -v
php -v
```

- Kedua perintah harus menunjukkan **PHP 8.3.x** (atau 8.4.x). Kalau `php -v` menunjukkan versi lain,
  berarti PATH Windows mengarah ke PHP lain — atur PATH agar `C:\xampp\php` ada di urutan pertama,
  lalu buka terminal baru.
- Installer XAMPP for Windows yang umum beredar (8.2.12) membawa **PHP 8.2**, yang **tidak cukup** untuk project ini.
  Kalau `php -v` menunjukkan 8.2, ganti PHP di XAMPP:
  1. Stop Apache & MySQL di XAMPP Control Panel.
  2. Rename folder `C:\xampp\php` menjadi `C:\xampp\php82_backup`.
  3. Unduh PHP 8.3 **Thread Safe x64** dari https://windows.php.net/download/ lalu ekstrak ke `C:\xampp\php`.
  4. Salin `php.ini-development` menjadi `php.ini` di folder itu, lalu aktifkan ekstensi (lihat di bawah).
     Set juga `extension_dir = "ext"`.
  5. Jalankan `php -v` lagi untuk memastikan.

### Ekstensi PHP yang harus aktif

Buka `C:\xampp\php\php.ini`, pastikan baris berikut **tidak** diawali `;`:

```ini
extension=curl
extension=fileinfo      ; validasi file gambar (PNG/JPG/WEBP)
extension=gd            ; dipakai test upload gambar (UploadedFile::fake()->image)
extension=mbstring
extension=openssl
extension=pdo_mysql     ; koneksi Laravel ke MySQL
extension=zip           ; mempercepat composer install
```

Ekstensi berikut biasanya sudah aktif bawaan PHP Windows: `ctype`, `dom`, `filter`, `hash`, `iconv`, `json`,
`libxml`, `pcre`, `session`, `tokenizer`, `xml`, `xmlwriter` (PHPUnit butuh `dom`, `mbstring`, `xml`, `xmlwriter`).

Cek hasilnya:

```bat
php -m
composer check-platform-reqs
```

Semua baris `composer check-platform-reqs` harus `success`.

---

## 2. Instalasi dari awal

> Jangan menghapus `composer.lock` atau folder `vendor`, dan jangan menjalankan `composer update`.
> `composer install` saja sudah memakai versi yang terkunci di `composer.lock`.

1. Ekstrak project, misalnya ke `C:\xampp\htdocs\lucky-cake-house-erp` (boleh di folder lain).
2. Buka terminal di folder project:

   ```bat
   cd C:\xampp\htdocs\lucky-cake-house-erp
   composer install
   copy .env.example .env
   php artisan key:generate
   ```

   (Kalau folder `vendor` sudah ada dari ZIP, `composer install` hanya memeriksa dan melengkapi.)

### Konfigurasi `.env`

Bagian yang perlu dicek (nilai default XAMPP: user `root`, password kosong):

```env
APP_URL=http://localhost:8000
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lucky_cake_house
DB_USERNAME=root
DB_PASSWORD=
```

- Jika MySQL XAMPP Anda memakai password, isi `DB_PASSWORD` di `.env` milik Anda sendiri.
  **Jangan** menulis password ke README, dokumentasi, atau file yang dikirim ke orang lain.
- Jika port MySQL bukan 3306 (lihat XAMPP Control Panel → MySQL → Port), sesuaikan `DB_PORT`.
- `APP_TIMEZONE` menentukan tanggal transaksi (order_date, confirmation_date, receipt_date, effective_date,
  invoice_date, payment default). Default `Asia/Jakarta` (WIB). Kalau `.env` lama belum punya baris ini,
  aplikasi tetap memakai `Asia/Jakarta`.

### Buat database lewat phpMyAdmin

1. Buka XAMPP Control Panel → **Start** Apache dan MySQL.
2. Buka http://localhost/phpmyadmin
3. Klik **New** (menu kiri) → isi nama database `lucky_cake_house` → collation `utf8mb4_unicode_ci` → **Create**.
4. Ulangi untuk database test: `lucky_cake_house_test` (dipakai PHPUnit, **terpisah** dari data development).

Atau lewat tab **SQL** phpMyAdmin:

```sql
CREATE DATABASE IF NOT EXISTS lucky_cake_house      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS lucky_cake_house_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### Migration dan seeder

**Database baru (kosong):**

```bat
php artisan migrate
php artisan db:seed
php artisan storage:link
```

**Database yang sudah berisi data** (mis. sudah pernah `migrate` versi sebelumnya):

```bat
php artisan migrate:status    :: lihat migration yang belum jalan
php artisan migrate           :: hanya menjalankan migration baru, data lama tidak dihapus
php artisan db:seed           :: aman diulang, lihat catatan di bawah
```

> **Jangan** menjalankan `php artisan migrate:fresh` atau `migrate:refresh` di database development —
> perintah itu menghapus semua tabel beserta datanya.

Catatan seeder (`php artisan db:seed`):

- Mengisi 11 vendor, 15 bahan baku, 3 produk, 3 BoM (30 baris), 5 customer, dan transaksi historis
  **S00002 / S00003** (Delivery WH/OUT/00002–00003, Invoice INV/2026/00001–00002, Paid).
- Aman dijalankan berulang: tidak membuat data dobel.
- Stok awal produk/bahan hanya diisi saat record pertama kali dibuat; menjalankan seeder lagi
  **tidak** mengembalikan stok ke angka awal.
- Customer yang sudah ada tidak ditimpa. Transaksi historis dilewati kalau nomor `S00002`/`S00003` sudah ada.
  Kalau nomor `WH/OUT/00002`/`INV/2026/00001` dst. sudah dipakai transaksi lain (mis. hasil coba-coba),
  seeder hanya menampilkan peringatan dan tidak mengubah apa pun — periksa data itu secara manual.
- Setelah seeding di database baru, transaksi berikutnya bernomor **S00004**, **WH/OUT/00004**, **INV/2026/00003**.

### Jalankan server

```bat
php artisan serve
```

API: http://localhost:8000/api (contoh: http://localhost:8000/api/products).
Halaman http://localhost:8000/ juga harus tampil (HTTP 200).

---

## 3. Menjalankan PHPUnit (database test terpisah)

PHPUnit memakai `RefreshDatabase`, yang **menghapus semua tabel** sebelum test. Karena itu test diarahkan ke
database `lucky_cake_house_test`, bukan `lucky_cake_house`.

1. Pastikan database `lucky_cake_house_test` sudah dibuat (langkah phpMyAdmin di atas) dan MySQL XAMPP menyala.
2. Bersihkan cache config dulu (config yang ter-cache bisa menunjuk database development):

   ```bat
   php artisan config:clear
   ```

3. Jalankan test:

   ```bat
   php artisan test
   ```

   Atau satu kelompok saja, misalnya:

   ```bat
   php artisan test --filter=ManufacturingOrderTest
   php artisan test --filter=MonthFilterTest
   php artisan test --filter=TimezoneTest
   php artisan test --filter=SalesWorkflowTest
   php artisan test --filter=HistoricalSalesSeederTest
   ```

Cara memastikan test **tidak** memakai database development:

- `phpunit.xml` memaksa `DB_DATABASE=lucky_cake_house_test` (`force="true"`), jadi isi `.env` tidak berpengaruh.
- `tests/TestCase.php` punya pengaman: kalau nama database tidak diakhiri `_test`, test **dibatalkan sebelum
  menyentuh tabel** dengan pesan `Test dibatalkan: database "..." bukan database test`.
- Kalau MySQL test memakai user/password lain, ubah `DB_USERNAME` / `DB_PASSWORD` di `phpunit.xml`
  di komputer Anda saja (jangan di-commit kalau berisi password).
- Setelah test, buka phpMyAdmin: data di `lucky_cake_house` tidak berubah.

---

## 4. Endpoint ringkas

Response JSON biasa (tanpa pembungkus `data`). Angka desimal dikirim sebagai string, mis. `"0.0015"`.
Validasi gagal → `422`. Menghapus data yang masih dipakai → `409`.

| Endpoint | Keterangan |
| --- | --- |
| `/api/products`, `/api/materials`, `/api/vendors`, `/api/customers` | apiResource. Upload gambar field `image` (PNG/JPG/WEBP, maks 2 MB) |
| `/api/boms` | Resep + `lines` |
| `/api/manufacturing-orders` | `MO/00001`. Draft → Confirmed → In Progress → Done (stok bahan −, produk +) |
| `/api/purchase-orders` | `P00001`. RFQ → RFQ Sent → Purchase Order |
| `POST /api/purchase-orders/{id}/receive` | Stok bahan +, `Fully Received`, `Waiting Bills` |
| `/api/bills`, `POST /api/bills/{id}/post`, `POST /api/bills/{id}/payments` | Vendor Bill `BILL/YYYY/MM/0001` |
| `/api/sales-orders` | `S00001`. Quotation → Quotation Sent → Sales Order (Delivery dibuat otomatis) |
| `GET /api/deliveries`, `POST /api/deliveries/{id}/validate` | `WH/OUT/00001`. Stok produk − |
| `/api/invoices`, `POST /api/invoices/{id}/confirm`, `POST /api/invoices/{id}/payments` | `INV/YYYY/00001` |

Rekap Tugas 12: `GET /api/bills?month=YYYY-MM` dan `GET /api/invoices?month=YYYY-MM`.
`month` harus `YYYY-MM` dengan bulan `01`–`12` (mis. `2026-11`); selain itu `422`. Filter mencakup tanggal 1 sampai
akhir bulan, termasuk Februari dan pergantian tahun.

Detail body dan aturan: `docs/API.md`.

---

## 5. Struktur kode

- `app/Http/Controllers` — `CrudController` (dasar Product/Material/Vendor/Customer), BoM, MO, Purchase Order, Bill,
  Sales Order, Delivery, Invoice
- `app/Support/ReferenceGenerator.php` — penomoran otomatis; `app/Support/MonthFilter.php` — filter bulan rekap
- `database/migrations` — skema tabel (migration lama tidak dihapus)
- `database/seeders` — `DatabaseSeeder`, `CustomerSeeder`, `HistoricalSalesSeeder`
- `tests/Feature` — test API (MySQL `lucky_cake_house_test`)

## 6. Masalah umum

| Gejala | Penyebab & solusi |
| --- | --- |
| `Your Composer dependencies require a PHP version ">= 8.3.0"` | PHP XAMPP masih 8.2 → lihat bagian 1 |
| `could not find driver` | `extension=pdo_mysql` belum aktif di `php.ini` |
| `SQLSTATE[HY000] [2002]` | MySQL XAMPP belum Start, atau `DB_PORT` salah |
| `Unknown database 'lucky_cake_house_test'` | Buat database test di phpMyAdmin |
| `Please provide a valid cache path` | Folder `storage/framework/views` hilang; ekstrak ulang ZIP atau buat folder `storage/framework/{cache/data,sessions,views}` dan `storage/logs` |
| Test gagal di upload gambar: `GD extension is not installed` | Aktifkan `extension=gd` |
| Tanggal transaksi selisih 1 hari | Cek `APP_TIMEZONE=Asia/Jakarta`, lalu `php artisan config:clear` |
