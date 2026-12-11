# Dokumentasi API — Lucky Cake House ERP

Disusun dari source code final (routes/api.php dan controller). Base URL: `http://localhost:8000/api`.
Semua respons JSON tanpa pembungkus `data`. Nama field JSON = nama kolom tabel. Kolom desimal dikirim sebagai string (mis. `"0.0015"`, `"111000.00"`).
Kirim header `Accept: application/json`.

## Format error (seragam)

| Status | Kapan | Bentuk |
|---|---|---|
| 422 | Validasi / aturan bisnis ditolak | `{"message": "...", "errors": {"field": ["pesan"]}}` |
| 404 | ID tidak ditemukan | `{"message": "..."}` |
| 409 | Data tidak bisa dihapus karena dipakai data lain (Product/Material/Vendor/Customer/BoM) | `{"message": "..."}` |
| 422 | Hapus MO Done / PO yang sudah Purchase Order | `{"message": "..."}` |

## Rute

| Method | URL | Keterangan |
|---|---|---|
| GET/POST | `/products`, `/materials`, `/vendors`, `/customers` | list / buat |
| GET/PUT/PATCH/DELETE | `/products/{id}`, `/materials/{id}`, `/vendors/{id}`, `/customers/{id}` | detail / ubah / hapus |
| GET/POST | `/boms` ; GET/PUT/PATCH/DELETE `/boms/{id}` | resep + `lines` |
| GET/POST | `/manufacturing-orders` ; GET/PUT/PATCH/DELETE `/manufacturing-orders/{id}` | MO |
| GET/POST | `/purchase-orders` ; GET/PUT/PATCH/DELETE `/purchase-orders/{id}` | RFQ/PO + `lines` |
| POST | `/purchase-orders/{id}/receive` | terima barang (tanpa body) |
| GET/POST | `/bills` ; GET/PUT/PATCH/DELETE `/bills/{id}` | Vendor Bill |
| GET/POST | `/sales-orders` ; GET/PUT/PATCH/DELETE `/sales-orders/{id}` | Quotation / Sales Order + `lines` |
| GET | `/deliveries`, `/deliveries/{id}` | daftar / detail Delivery |
| POST | `/deliveries/{id}/validate` | validasi pengiriman dan kurangi stok produk |
| GET/POST | `/invoices`, GET/DELETE `/invoices/{id}` | Customer Invoice |
| POST | `/invoices/{id}/confirm` | Confirm Draft menjadi Posted |
| POST | `/invoices/{id}/payments` | pelunasan Customer Invoice
| POST | `/bills/{id}/post` | Post Bill (tanpa body) |
| POST | `/bills/{id}/payments` | Register + Validate Payment |

Filter query: products `search,status`; materials `search,status`; vendors `search,status,vendor_type`; customers `search,status,customer_type`; boms `product_id`; manufacturing-orders `state`; purchase-orders `state,billing_status`; bills dan invoices `state,payment_state,month` (`month=YYYY-MM`, bulan 01–12; format lain → 422); sales-orders `state,invoice_status,customer_id,search`; deliveries `state,customer_id,sales_order_id`.
Semua list mengembalikan array biasa (tidak ada pagination).

## Products / Materials / Vendors / Customers

Update boleh parsial (`PUT`/`PATCH` hanya field yang diubah). Field wajib tetap wajib bila dikirim (tidak boleh kosong/null).
Kolom ber-default DB: kalau dikirim `null`, nilainya diabaikan (default dipertahankan).

| Resource | Wajib saat create | Catatan validasi |
|---|---|---|
| products | `reference` (unik, ≤50), `name` | `qty_on_hand` 0–99999999, `sales_price` ≥ 0 |
| materials | `reference` (unik), `name` | `vendor_id` boleh kosong, harus ada di vendors; `cost` ≥ 0 |
| vendors | `name` | `vendor_type` Company/Individual; `parent_id` ada di vendors dan ≠ dirinya; respons memuat `parent` dan `contacts` |
| customers | `name` | `street` dan `email` boleh kosong; `customer_type` Company/Individual (default Company); `payment_terms` Immediate Payment / 15 Days / 30 Days; `status` Active/Inactive; `country` default Indonesia |

Contoh `POST /api/customers`
```json
{ "name": "Toko Roti Bahagia", "street": "Jl. Ijen No. 25", "email": "toko@example.com", "customer_type": "Company", "payment_terms": "15 Days" }
```
Respons `201`: seluruh kolom customers + `id`, `created_at`, `updated_at`, `image_url`.

### Upload gambar
`multipart/form-data`, field `image` (png/jpg/jpeg/webp, maks 2048 KB). Respons memuat `image_path` dan `image_url`.
Update dengan file: `POST /{resource}/{id}` + field `_method=PUT`. Hapus gambar: `remove_image=1`. File gambar lama baru dihapus setelah update database berhasil; jika update gagal, file lama tetap aman dan file baru dibersihkan. Jalankan `php artisan storage:link`.

## BoM
`POST /boms` `{ "product_id":1, "quantity":1, "lines":[{"material_id":1,"quantity":0.3}] }` — `reference` opsional (otomatis `BOM/00001`), `material_id` tidak boleh kembar dalam satu BoM. `PUT` dengan `lines` mengganti seluruh resep. Hapus BoM yang dipakai MO → 409.

## Manufacturing Order
`POST /manufacturing-orders` `{ "product_id":1, "bom_id":1, "quantity_to_produce":10, "planned_date":"2026-11-10", "responsible":"Acid" }` → 201, `state: "Draft"`, `reference: "MO/00001"`.
`PUT /manufacturing-orders/{id}` `{ "state": "Confirmed" }`. Urutan Draft → Confirmed → In Progress → Done, maju satu langkah.
Done: material (yang `track_inventory`) berkurang = qty BoM × (quantity_to_produce ÷ bom.quantity), dijumlahkan per material; stok Product (jika `track_inventory`) bertambah. Stok kurang → 422 pada `errors.state`, tidak ada perubahan. MO Done tidak bisa diubah/dihapus (422), jadi Done kedua kali tidak memproses ulang.

## Purchase Order
`POST /purchase-orders`
```json
{ "vendor_id":1, "vendor_reference":"SO-123", "order_date":"2026-11-02",
  "lines":[{"material_id":1,"quantity":20,"unit_price":14000}] }
```
- `tax` per baris: tidak dikirim → `Non-Luxury Good 12%`; `null`/kosong → tanpa pajak; string tidak kosong apa pun diperlakukan sebagai kena pajak 12%.
- subtotal = qty × harga; pajak = total subtotal kena pajak × 11/12 × 12%; total = untaxed + pajak. Nilai total dari klien diabaikan.
- Respons contoh: `"untaxed_amount":"280000.00","tax_amount":"30800.00","total_amount":"310800.00"`.
- `PUT {"state":"RFQ Sent"}` lalu `{"state":"Purchase Order"}` → `billing_status="Nothing to Bill"`, `receipt_status="Not Received"`, `confirmation_date`=hari ini. Setelah Purchase Order: edit dan hapus ditolak (422).

`POST /purchase-orders/{id}/receive` → 200 PO terbaru (dengan `lines.material`): `receipt_status="Fully Received"`, `receipt_date`=hari ini, `billing_status="Waiting Bills"`, stok material `track_inventory` bertambah per baris. 422 bila state bukan Purchase Order, sudah Fully Received, atau tanpa baris.

## Bill
`POST /bills` `{ "purchase_order_id":1, "bill_reference":"INV-1", "bill_date":"2026-11-07", "accounting_date":"2026-11-07", "payment_terms":"Immediate" }` → 201 `state:"Draft"`, `payment_state:"Not Paid"`, vendor dan total disalin dari PO, `amount_due`=total; PO menjadi `Fully Billed`. 422 bila PO belum Purchase Order / belum di-Receive / sudah ditagih (satu Bill per PO).
`PUT /bills/{id}` hanya Draft. `DELETE /bills/{id}` hanya Draft, PO kembali `Waiting Bills`.
`POST /bills/{id}/post` → `state:"Posted"`, `reference:"BILL/2026/11/0001"` (periode dari `bill_date`, urut per bulan). Post ulang → 422.
`POST /bills/{id}/payments` `{ "payment_journal":"Bank", "payment_date":"2026-11-10", "payment_memo":"Lunas" }` (journal dan date wajib) → `payment_state:"Paid"`, `amount_due:"0.00"`. Bill harus Posted; sudah Paid → 422. Tidak ada field nominal: pembayaran selalu pelunasan penuh (sesuai skema yang ada).


## Sales Order (Tugas 10)

`POST /sales-orders`
```json
{
  "customer_id": 1,
  "order_date": "2026-12-11",
  "lines": [{"product_id": 1, "quantity": 10}]
}
```

- `reference` otomatis `S00001`, `state` awal `Quotation`, `invoice_status` awal `Nothing to Invoice`.
- `unit_price` boleh dikirim; jika tidak, backend memakai `products.sales_price`.
- `tax` tidak dikirim = `Non-Luxury Good 12%`; `null`/kosong = tanpa pajak.
- Subtotal = quantity × unit_price; pajak = subtotal kena pajak × 11/12 × 12%; total = subtotal + pajak.
- Ubah state berurutan melalui `PUT/PATCH /sales-orders/{id}`: `Quotation` → `Quotation Sent` → `Sales Order`.
- Saat menjadi `Sales Order`, backend mengisi `invoice_status=To Invoice`, `confirmation_date`, dan otomatis membuat satu Delivery `WH/OUT/00001` berstatus `Ready`.
- Sales Order yang sudah dikonfirmasi tidak bisa diedit atau dihapus (422).

## Delivery (Tugas 10)

- `GET /deliveries` dan `GET /deliveries/{id}` menampilkan Delivery beserta customer dan baris Sales Order.
- `POST /deliveries/{id}/validate` tidak membutuhkan body.
- Validasi mengunci Delivery dan produk dalam transaksi. Stok produk `track_inventory=true` dikurangi sesuai total quantity per produk.
- Jika stok tidak cukup, respons 422 menyebut produk yang kurang dan tidak ada stok/status yang berubah.
- Jika berhasil, `state=Done` dan `effective_date` diisi tanggal hari ini. Delivery yang sudah Done tidak dapat divalidasi ulang.

## Customer Invoice dan Payment (Tugas 10–11)

`POST /invoices` body: `{"sales_order_id": 1, "invoice_date": "2026-12-11"}`.

- Hanya Sales Order berstatus `Sales Order` dan `invoice_status=To Invoice` yang bisa dibuatkan Invoice.
- Invoice dibuat sebagai `Draft`, tanpa nomor `reference`; total disalin dari Sales Order dan `amount_due=total_amount`. Sales Order menjadi `Fully Invoiced`.
- `POST /invoices/{id}/confirm` mengubah Draft menjadi Posted dan membuat nomor `INV/YYYY/00001` berdasarkan tahun invoice.
- `DELETE /invoices/{id}` hanya untuk Draft; Sales Order dikembalikan ke `To Invoice`. Posted tidak dapat dihapus.
- `POST /invoices/{id}/payments` body:
```json
{
  "payment_journal": "Bank",
  "payment_date": "2026-12-11",
  "payment_memo": "Pelunasan invoice",
  "amount": 499500
}
```
- Invoice harus Posted dan belum Paid. `amount` harus sama dengan `amount_due` dengan toleransi Rp1. Jika valid, `payment_state=Paid` dan `amount_due=0.00`.

## Rekap Invoicing (Tugas 12)

Tidak ada endpoint rekap khusus karena spesifikasi memperbolehkan frontend menghitung dari `GET /bills` dan `GET /invoices`. Kedua endpoint mendukung filter `month=YYYY-MM` berdasarkan `bill_date` atau `invoice_date` (tanggal 1 s.d. tanggal terakhir bulan itu, aman untuk Februari, tanggal 29–31, dan pergantian tahun; `month` tidak valid seperti `2026-13`, `2026-00`, `2026-1` → HTTP 422 dengan error pada field `month`), dan mengembalikan `total_amount`, `payment_state`, serta `amount_due`. Frontend dapat menghitung jumlah dokumen, total nilai, jumlah Paid/Not Paid, dan total amount_due per bulan.
