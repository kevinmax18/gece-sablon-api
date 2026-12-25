# Pengujian Black Box — Gelombang 1 API (GeCe Sablon)

Dokumen ini memuat skenario pengujian black box berbasis *equivalence partitioning* dan *boundary value analysis* untuk fitur Gelombang 1: sesi perangkat, hapus akun pelanggan, aturan nomor HP workshop, dan teks surel kata sandi diubah.

| ID | Fitur / Endpoint | Kelas Uji | Input / Kondisi | Ekspektasi HTTP | Ekspektasi Respons / Perilaku |
|---|---|---|---|---|---|
| S-01 | `POST /api/login` | Equivalence (valid default) | Kredensial benar tanpa `device_name` | `200` | Token dibuat dengan nama `"Android"`, respons login tidak berubah |
| S-02 | `POST /api/login` | Equivalence (valid kustom) | `device_name = "Pixel 8 Pro"` | `200` | Token dibuat dengan nama `"Pixel 8 Pro"` |
| S-03 | `POST /api/login` | Boundary (batas atas) | `device_name` panjang tepat 60 karakter | `200` | Diterima dan disimpan |
| S-04 | `POST /api/login` | Boundary (melebihi batas) | `device_name` panjang 61 karakter | `422` | `errors.device_name` |
| S-05 | `POST /api/login` | Equivalence (invalid HTML) | `device_name = "<script>bad</script>"` | `422` | `errors.device_name` |
| S-06 | `GET /api/sessions` | Equivalence (tanpa token) | Tanpa header `Authorization` | `401` | Unauthenticated |
| S-07 | `GET /api/sessions` | Equivalence (valid semua peran) | Customer / Admin / Owner dengan token valid | `200` | Array berisi `{ id, device_name, last_used_at, is_current }` tanpa field `token` |
| S-08 | `DELETE /api/sessions/{id}` | Equivalence (milik sendiri, bukan saat ini) | Token lain milik user yang sama | `200` | Token terhapus; akses berikutnya dengan token itu `401` |
| S-09 | `DELETE /api/sessions/{id}` | Boundary (sesi saat ini) | `id` sama dengan token yang dipakai | `422` | `code: "CANNOT_REVOKE_CURRENT_SESSION"`, sesi tetap aktif |
| S-10 | `DELETE /api/sessions/{id}` | Equivalence (milik orang lain) | `id` token milik akun lain | `404` | Token milik akun lain tetap aktif |
| S-11 | `DELETE /api/sessions` | Equivalence (valid) | Punya 2 sesi lain + 1 sesi saat ini | `200` | `data.revoked_count = 2`; sesi saat ini & sesi user lain tetap aktif |
| D-01 | `DELETE /api/me` | Equivalence (tanpa token) | Tanpa header `Authorization` | `401` | Unauthenticated |
| D-02 | `DELETE /api/me` | Equivalence (peran salah) | Token `admin` atau `owner` | `403` | Akun tidak terhapus |
| D-03 | `DELETE /api/me` | Equivalence (password salah) | Token `customer`, password salah | `422` | `errors.password`, akun tidak terhapus |
| D-04 | `DELETE /api/me` | Boundary (pesanan aktif) | Punya pesanan `DITERIMA`/`PRESSING` + `SELESAI`/`DIBATALKAN` | `409` | `code: "ACCOUNT_HAS_ACTIVE_ORDERS"`, `active_orders_count` = jumlah pesanan aktif saja |
| D-05 | `DELETE /api/me` | Equivalence (hanya selesai/batal) | Hanya pesanan `SELESAI`/`DIBATALKAN`, password benar | `200` | Token, `device_tokens`, `notifications`, `email_otps`, avatar, dan user terhapus; pesanan lama tetap ada dengan `user_id = null` dan salinan nama/no HP |
| P-01 | `POST /api/register` | Equivalence (nomor sama persis) | `phone` sama dengan WA workshop | `422` | `code: "PHONE_RESERVED"` |
| P-02 | `POST /api/register` | Equivalence (format `+62`) | `phone = "+62 812-..."` yang sama setelah normalisasi | `422` | `code: "PHONE_RESERVED"` |
| P-03 | `PUT /api/profile` | Equivalence (pelanggan) | `phone` sama persis / `+62` dengan WA workshop | `422` | `code: "PHONE_RESERVED"` |
| P-04 | `PUT /api/profile` | Equivalence (admin/owner) | `phone` sama dengan WA workshop | `200` | Diperbolehkan |
| P-05 | `PUT /api/staff/workshop-contact` | Equivalence (dipakai pelanggan) | `no_whatsapp` sama persis / `+62` dengan nomor akun `customer` | `422` | `code: "PHONE_IN_USE_BY_ACCOUNT"` |
| P-06 | `PUT /api/staff/workshop-contact` | Equivalence (dipakai staf) | `no_whatsapp` sama dengan nomor akun `admin`/`owner` | `200` | Diperbolehkan |
| M-01 | `PasswordChangedMail` | Equivalence (customer) | Render email untuk peran `customer` | - | Mengandung `"Lupa Kata Sandi"` dan `"semua perangkat otomatis keluar"`; tidak mengandung `"owner"` atau `"workshop"` |
| M-02 | `PasswordChangedMail` | Equivalence (admin) | Render email untuk peran `admin` (normal & reset owner) | - | Mengandung `"hubungi Owner"` |
| M-03 | `PasswordChangedMail` | Equivalence (owner) | Render email untuk peran `owner` | - | Mengandung `"Lupa Kata Sandi"` dan `"keamanan email Anda"` |

## Catatan Eksekusi Postman
- Import `docs/postman/gece-smoke.postman_collection.json` dan `docs/postman/gece-smoke.postman_environment.json`.
- Isi placeholder `base_url`, akun uji, dan kata sandi secara lokal di Postman (jangan di-commit).
- Koleksi telah dicocokkan dengan rute aktif `php artisan route:list --path=api`.
