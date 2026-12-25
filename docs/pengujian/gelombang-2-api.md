# Pengujian Black Box — Gelombang 2 API (GeCe Sablon)

Dokumen ini memuat skenario pengujian black box berbasis *equivalence partitioning* dan *boundary value analysis* untuk fitur Gelombang 2: ukuran sablon (`print_sizes`) yang dikelola owner dan integrasinya pada pemesanan.

| ID | Fitur / Endpoint | Kelas Uji | Input / Kondisi | Ekspektasi HTTP | Ekspektasi Respons / Perilaku |
|---|---|---|---|---|---|
| PS-01 | Migrasi `print_sizes` | Equivalence (seed awal) | Menjalankan migrasi pada database baru | - | 3 data awal: `Kecil`, `Sedang`, `Besar` (`keterangan = null`, `urutan = 1,2,3`, `aktif = true`) |
| PS-02 | `GET /api/print-sizes` | Equivalence (tanpa token) | Tanpa header `Authorization` | `401` | Unauthenticated |
| PS-03 | `GET /api/print-sizes` | Equivalence (semua peran login) | Token `customer`, `admin`, atau `owner` | `200` | Hanya ukuran dengan `aktif = true`, urut berdasarkan `urutan` menaik |
| PS-04 | `GET/POST/PUT/DELETE /api/owner/print-sizes*` | Equivalence (tanpa token) | Tanpa header `Authorization` | `401` | Unauthenticated |
| PS-05 | `GET/POST/PUT/DELETE /api/owner/print-sizes*` | Equivalence (peran salah) | Token `customer` atau `admin` | `403` | Akses ditolak |
| PS-06 | `GET /api/owner/print-sizes` | Equivalence (owner) | Token `owner` dengan data aktif dan nonaktif | `200` | Mengembalikan seluruh ukuran sablon (aktif & nonaktif), urut `urutan` |
| PS-07 | `POST /api/owner/print-sizes` | Boundary (nama di bawah batas) | `nama = "A"` (1 karakter) | `422` | `errors.nama` |
| PS-08 | `POST /api/owner/print-sizes` | Boundary (nama batas bawah valid) | `nama = "XS"` (2 karakter), `keterangan = "   "` | `201` | Tersimpan dengan `nama = "XS"`, `keterangan = null` |
| PS-09 | `POST /api/owner/print-sizes` | Boundary (nama batas atas valid) | `nama` 30 karakter, `keterangan` 80 karakter | `201` | Diterima dan tersimpan |
| PS-10 | `POST /api/owner/print-sizes` | Boundary (nama di atas batas) | `nama` 31 karakter | `422` | `errors.nama` |
| PS-11 | `POST /api/owner/print-sizes` | Boundary (keterangan di atas batas) | `keterangan` 81 karakter | `422` | `errors.keterangan` |
| PS-12 | `POST /api/owner/print-sizes` | Equivalence (duplikat case-insensitive) | `nama = "kEcIl"` saat `"Kecil"` sudah ada | `422` | `errors.nama` |
| PS-13 | `POST /api/owner/print-sizes` | Equivalence (invalid HTML) | `nama = "<b>Jumbo</b>"`, `keterangan = "<script>x</script>"` | `422` | `errors.nama`, `errors.keterangan` |
| PS-14 | `PUT /api/owner/print-sizes/reorder` | Equivalence (valid) | `{ "ids": [idBesar, idSedang, idKecil] }` | `200` | Rute tidak tertangkap `/{id}`; `urutan` diperbarui menjadi `1,2,3` dalam satu transaksi |
| PS-15 | `PUT /api/owner/print-sizes/reorder` | Equivalence (invalid duplikat) | `{ "ids": [idBesar, idBesar] }` | `422` | `errors["ids.0"]`, `errors["ids.1"]` |
| PS-16 | `PUT /api/owner/print-sizes/{id}` | Boundary (ukuran aktif terakhir) | Nonaktifkan satu-satunya ukuran aktif (`aktif = false`) | `422` | `code: "LAST_ACTIVE_PRINT_SIZE"`, status tetap aktif |
| PS-17 | `DELETE /api/owner/print-sizes/{id}` | Boundary (ukuran aktif terakhir) | Hapus satu-satunya ukuran aktif | `422` | `code: "LAST_ACTIVE_PRINT_SIZE"`, baris tetap ada |
| PS-18 | `DELETE /api/owner/print-sizes/{id}` | Equivalence (nonaktif) | Hapus ukuran nonaktif saat masih ada 1 ukuran aktif | `200` | Baris terhapus |
| PS-19 | `POST /api/orders` & `/api/staff/orders` | Equivalence (tanpa `print_size_id`) | Field `print_size_id` tidak dikirim | `422` | `error_codes.print_size_id` berisi `required` |
| PS-20 | `POST /api/orders` & `/api/staff/orders` | Equivalence (nonaktif / tidak ada) | `print_size_id` nonaktif atau `99999` | `422` | `error_codes.print_size_id` berisi `exists` |
| PS-21 | `POST /api/orders` & `/api/staff/orders` | Equivalence (valid, harga tetap) | Pesanan identik dengan `Kecil`, `Sedang`, `Besar` | `201` | `total_price` dan `unit_price` identik; `items[0].ukuran_sablon` berisi salinan nama |
| PS-22 | `PUT / DELETE /api/owner/print-sizes/{id}` | Equivalence (salinan historis) | Ubah nama atau hapus ukuran yang sudah dipakai pesanan | `200` | `order_items.ukuran_sablon` tetap nama lama; saat dihapus, `print_size_id` menjadi `null` |
| PS-23 | `GET /api/orders` & `GET /api/orders/{id}` | Equivalence (pesanan lama) | Pesanan sebelum migrasi (`print_size_id = null`, `ukuran_sablon = null`) | `200` | Tetap terbaca tanpa error dengan nilai `null` |

## Catatan Kompatibilitas
- API dan aplikasi mobile harus diperbarui bersamaan, karena versi aplikasi lama belum mengirim `print_size_id` saat membuat pesanan.
- Import `docs/postman/gece-smoke.postman_collection.json` dan `docs/postman/gece-smoke.postman_environment.json` untuk menjalankan smoke test.
