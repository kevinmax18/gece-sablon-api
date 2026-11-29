# Kontrak API & Skema Database — GeCe Sablon (Tahap 7C)

Dokumen ini mendefinisikan kontrak REST API dan skema database untuk fitur Tahap 7C:
1. Kategori Produk (`categories`)
2. Gambar Produk (`products.image_path`)
3. Info Kontak Workshop (`workshop_settings`)
4. Slide Halaman Welcome (`welcome_slides`)

## Aturan Umum
- **Autentikasi**: Bearer Token (`Authorization: Bearer <token>`) dari Laravel Sanctum.
- **Format Respons Sukses**: JSON object `{ "data": ... }` atau `{ "message": "...", "data": ... }`.
- **Format Respons Error**: JSON object `{ "message": "...", "code": "ERROR_CODE", "errors": { ... } }` dengan status HTTP yang sesuai (`400`, `401`, `403`, `404`, `422`, `409`).
- **Path Gambar**: Server mengembalikan path relatif (mis. `products/abc.jpg`), app memakai `BASE_URL + "storage/" + path`.
- **Validasi File Gambar**: Format yang diterima `jpg`, `jpeg`, `png`, `webp`. Ukuran maksimal `10 MB` (10.240 KB). Server memeriksa MIME type dari isi file (bukan hanya ekstensi), membuat nama file acak/unik, dan menghapus file lama saat gambar diganti atau dihapus.

---

## 1. Kategori Produk (`categories`)

### 1.1 Daftar Kategori
- **Metode & Path**: `GET /api/categories`
- **Peran yang Diizinkan**: Publik (Tamu, Customer, Admin, Owner)
- **Query Params (opsional)**:
  - `active_only=true` (untuk filter Katalog pelanggan: hanya mengembalikan kategori yang memiliki minimal 1 produk aktif).
- **Catatan**: `product_count` adalah jumlah SEMUA produk (aktif maupun nonaktif) pada kategori tersebut, sedangkan `active_only=true` hanya memfilter kategori yang memiliki minimal 1 produk aktif.
- **Respons `200 OK`**:
```json
{
  "data": [
    { "id": "1", "nama": "Kaos Custom", "product_count": 5 },
    { "id": "2", "nama": "Kaos Oversize", "product_count": 3 },
    { "id": "3", "nama": "Baju Polo", "product_count": 2 }
  ]
}
```

### 1.2 Tambah Kategori
- **Metode & Path**: `POST /api/owner/categories`
- **Peran yang Diizinkan**: `OWNER`
- **Body (`application/json`)**:
```json
{
  "nama": "Hoodie Custom"
}
```
- **Validasi**: `nama` wajib, panjang 2–40 karakter, unik tanpa membedakan huruf besar-kecil (`case-insensitive`).
- **Respons `201 Created`**:
```json
{
  "data": { "id": "4", "nama": "Hoodie Custom", "product_count": 0 }
}
```
- **Kode Error**: `401` (belum login), `403` (bukan Owner), `422` (validasi gagal / nama sudah ada).

### 1.3 Ubah Kategori
- **Metode & Path**: `PUT /api/owner/categories/{id}`
- **Peran yang Diizinkan**: `OWNER`
- **Body (`application/json`)**:
```json
{
  "nama": "Kaos Lengan Panjang"
}
```
- **Validasi**: `nama` wajib, 2–40 karakter, unik case-insensitive (kecuali dirinya sendiri). ID tetap stabil.
- **Respons `200 OK`**:
```json
{
  "data": { "id": "1", "nama": "Kaos Lengan Panjang", "product_count": 5 }
}
```
- **Kode Error**: `401`, `403`, `404` (kategori tidak ditemukan), `422`.

### 1.4 Hapus Kategori
- **Metode & Path**: `DELETE /api/owner/categories/{id}`
- **Peran yang Diizinkan**: `OWNER`
- **Aturan**: Ditolak jika masih ada produk yang menggunakan `category_id` ini.
- **Respons `200 OK`**:
```json
{
  "message": "Kategori berhasil dihapus"
}
```
- **Kode Error**:
  - `401`, `403`, `404`
  - `409 Conflict` (`CATEGORY_IN_USE`): jika masih dipakai produk, sertakan jumlah produk:
    ```json
    {
      "message": "Kategori tidak dapat dihapus karena masih digunakan oleh 5 produk.",
      "code": "CATEGORY_IN_USE",
      "product_count": 5
    }
    ```

---

## 2. Gambar Produk (`products.image_path`)

### 2.1 Unggah / Ganti Gambar Produk
- **Metode & Path**: `POST /api/owner/products/{id}/image`
- **Peran yang Diizinkan**: `OWNER`
- **Body (`multipart/form-data`)**:
  - `image`: file gambar (`jpg`, `png`, `webp`, maks 10 MB).
- **Perilaku**: Server memvalidasi tipe file dari isinya, menyimpan ke storage (mis. `products/<random>.jpg`), menghapus file gambar lama jika ada, lalu memperbarui `products.image_path`.
- **Respons `200 OK`**:
```json
{
  "data": {
    "id": "1",
    "image_path": "products/abc123.jpg"
  }
}
```
- **Kode Error**: `401`, `403`, `404` (produk tidak ditemukan), `422` (format tidak didukung atau ukuran > 10 MB).

### 2.2 Hapus Gambar Produk
- **Metode & Path**: `DELETE /api/owner/products/{id}/image`
- **Peran yang Diizinkan**: `OWNER`
- **Perilaku**: Menghapus file gambar dari storage dan mengatur `products.image_path = null`.
- **Respons `200 OK`**:
```json
{
  "message": "Gambar produk berhasil dihapus"
}
```
- **Kode Error**: `401`, `403`, `404`.

*(Catatan: Endpoint `GET /api/products`, `GET /api/products/{id}`, `POST /api/owner/products`, dan `PUT /api/owner/products/{id}` menyertakan `category_id` pada body/respons serta `category_name` (nama kategori) dan `image_path` (path relatif atau `null`) pada respons. Konfigurasi PHP `upload_max_filesize` harus `>= 12M` dan `post_max_size` harus `>= 16M`.)*

---

## 3. Info Kontak Workshop (`workshop_settings`)

### 3.1 Baca Info Kontak Workshop
- **Metode & Path**: `GET /api/workshop-contact`
- **Peran yang Diizinkan**: Publik (Tamu, Customer, Admin, Owner)
- **Catatan**: `workshop_settings` diisi nilai awal default saat migrasi sehingga `GET` tidak pernah mengembalikan field wajib kosong.
- **Respons `200 OK`**:
```json
{
  "data": {
    "nama_workshop": "GeCe Screen Printing",
    "no_whatsapp": "081234567890",
    "alamat": "Jl. Contoh No. 123, Makassar",
    "jam_operasional": "Senin - Sabtu, 09.00 - 17.00 WITA",
    "email": "gece.sablon@example.com",
    "tautan_peta": "https://maps.google.com/?q=...",
    "instagram": "@gecesablon"
  }
}
```

### 3.2 Ubah Info Kontak Workshop
- **Metode & Path**: `PUT /api/staff/workshop-contact`
- **Peran yang Diizinkan**: `ADMIN`, `OWNER`
- **Body (`application/json`)**:
```json
{
  "nama_workshop": "GeCe Screen Printing",
  "no_whatsapp": "081234567890",
  "alamat": "Jl. Contoh No. 123, Makassar",
  "jam_operasional": "Senin - Sabtu, 09.00 - 17.00 WITA",
  "email": "gece.sablon@example.com",
  "tautan_peta": "https://maps.google.com/?q=...",
  "instagram": "@gecesablon"
}
```
- **Validasi**:
  - `nama_workshop`: wajib, maks 100 karakter.
  - `no_whatsapp`: wajib, dinormalisasi & divalidasi (awalan `0`, 10–14 digit angka).
  - `alamat`: wajib, maks 255 karakter.
  - `jam_operasional`: wajib, maks 100 karakter.
  - `email`: opsional, format email valid jika diisi.
  - `tautan_peta`: opsional, format URL valid jika diisi.
  - `instagram`: opsional, maks 60 karakter.
- **Respons `200 OK`**: Mengembalikan objek `data` yang sama seperti `GET /api/workshop-contact`.
- **Kode Error**: `401`, `403` (Customer ditolak), `422`.

---

## 4. Slide Halaman Welcome (`welcome_slides`)

### 4.1 Daftar Slide Aktif (Publik)
- **Metode & Path**: `GET /api/welcome-slides`
- **Peran yang Diizinkan**: Publik (Tamu, Customer, Admin, Owner)
- **Perilaku**: Mengembalikan slide dengan `aktif = true`, diurutkan berdasarkan `urutan` menaik (maksimal 6 slide aktif).
- **Respons `200 OK`**:
```json
{
  "data": [
    {
      "id": "1",
      "image_path": "welcome_slides/slide1.jpg",
      "judul": "Sablon DTF Berkualitas",
      "urutan": 1,
      "aktif": true
    }
  ]
}
```

### 4.2 Daftar Semua Slide (Staff)
- **Metode & Path**: `GET /api/staff/welcome-slides`
- **Peran yang Diizinkan**: `ADMIN`, `OWNER`
- **Respons `200 OK`**: Mengembalikan semua slide (aktif maupun nonaktif) diurutkan berdasarkan `urutan` menaik.

### 4.3 Tambah Slide
- **Metode & Path**: `POST /api/staff/welcome-slides`
- **Peran yang Diizinkan**: `ADMIN`, `OWNER`
- **Body (`multipart/form-data`)**:
  - `image`: file gambar wajib (`jpg`, `png`, `webp`, maks 10 MB).
  - `judul`: string opsional (maks 60 karakter).
  - `aktif`: boolean opsional (default `true`; jika jumlah slide aktif sudah 6, selalu ditolak dengan `422` `MAX_ACTIVE_SLIDES_REACHED`).
- **Respons `201 Created`**: Mengembalikan data slide yang baru dibuat.
- **Kode Error**: `401`, `403`, `422` (gambar tidak valid, judul > 60, atau batas maksimal 6 slide aktif tercapai).

### 4.4 Ubah Slide (Judul / Status Aktif)
- **Metode & Path**: `PUT /api/staff/welcome-slides/{id}`
- **Peran yang Diizinkan**: `ADMIN`, `OWNER`
- **Body (`application/json`)**:
```json
{
  "judul": "Promo Kaos Komunitas",
  "aktif": true
}
```
- **Aturan**: Jika mengaktifkan slide padahal sudah ada 6 slide aktif, kembalikan `422` dengan kode `MAX_ACTIVE_SLIDES_REACHED`.
- **Respons `200 OK`**: Mengembalikan data slide yang diperbarui.
- **Kode Error**: `401`, `403`, `404`, `422`.

### 4.5 Ubah Urutan Slide
- **Metode & Path**: `PUT /api/staff/welcome-slides/reorder` *(Catatan: rute `reorder` wajib didaftarkan sebelum `/{id}` di Laravel agar tidak tertangkap sebagai parameter `{id}`.)*
- **Peran yang Diizinkan**: `ADMIN`, `OWNER`
- **Body (`application/json`)**:
```json
{
  "slide_ids": ["3", "1", "2"]
}
```
- **Perilaku**: Memperbarui kolom `urutan` sesuai posisi pada array `slide_ids`.
- **Respons `200 OK`**: Mengembalikan daftar semua slide yang sudah terurut.
- **Kode Error**: `401`, `403`, `422`.

### 4.6 Hapus Slide
- **Metode & Path**: `DELETE /api/staff/welcome-slides/{id}`
- **Peran yang Diizinkan**: `ADMIN`, `OWNER`
- **Perilaku**: Menghapus file gambar dari storage dan menghapus baris dari `welcome_slides`.
- **Respons `200 OK`**:
```json
{
  "message": "Slide berhasil dihapus"
}
```
- **Kode Error**: `401`, `403`, `404`.

---

## Skema Database

### 1. Tabel `categories` (BARU)
| Kolom | Tipe | Nullable | Default | Unique | Keterangan |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` (PK, AI) | Tidak | - | Ya | Primary key |
| `nama` | `VARCHAR(40)` | Tidak | - | Ya (case-insensitive) | Nama kategori |
| `created_at` | `TIMESTAMP` | Ya | `NULL` | Tidak | |
| `updated_at` | `TIMESTAMP` | Ya | `NULL` | Tidak | |

- **Indeks**: `UNIQUE INDEX idx_categories_nama (nama)` (atau `LOWER(nama)` / collation `utf8mb4_unicode_ci`).

### 2. Tabel `products` (PERUBAHAN)
- Menambah kolom `category_id` dan menghapus kolom enum `category` lama.
- Menambah/memastikan kolom `image_path`:
  - `image_path`: `VARCHAR(255)`, Nullable: `Ya`, Default: `NULL`.
  - `category_id`: `BIGINT UNSIGNED`, Nullable: `Tidak`, Foreign Key -> `categories(id)` dengan `ON DELETE RESTRICT` (mencegah penghapusan kategori yang masih dipakai produk).
- **Indeks**: `INDEX idx_products_category_active (category_id, is_active)` (menggantikan indeks lama pada `products`).

#### Urutan Migrasi Data `categories`:
1. Buat tabel `categories` (`id`, `nama`, `created_at`, `updated_at`).
2. Seed data awal ke `categories`: `Kaos Custom`, `Kaos Oversize`, `Baju Polo`.
3. Tambahkan kolom `category_id` (`BIGINT UNSIGNED`, **nullable**) ke tabel `products`.
4. Isi `products.category_id` dari kolom enum `category` lama:
   - `kaos_custom` -> ID dari `Kaos Custom`
   - `kaos_oversize` -> ID dari `Kaos Oversize`
   - `baju_polo` -> ID dari `Baju Polo`
5. Ubah kolom `products.category_id` menjadi **NOT NULL** dan pasang Foreign Key `FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT`.
6. Hapus kolom enum `category` lama dari tabel `products`.

### 3. Tabel `workshop_settings` (BARU)
| Kolom | Tipe | Nullable | Default | Unique | Keterangan |
|---|---|---|---|---|---|
| `key` | `VARCHAR(64)` (PK) | Tidak | - | Ya | Kunci pengaturan (mis. `nama_workshop`, `no_whatsapp`, `alamat`, `jam_operasional`, `email`, `tautan_peta`, `instagram`) |
| `value` | `TEXT` | Ya | `NULL` | Tidak | Nilai pengaturan |
| `updated_at` | `TIMESTAMP` | Ya | `NULL` | Tidak | |

### 4. Tabel `welcome_slides` (BARU)
| Kolom | Tipe | Nullable | Default | Unique | Keterangan |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` (PK, AI) | Tidak | - | Ya | Primary key |
| `image_path` | `VARCHAR(255)` | Tidak | - | Tidak | Path relatif gambar slide |
| `judul` | `VARCHAR(60)` | Ya | `NULL` | Tidak | Judul opsional |
| `urutan` | `INT UNSIGNED` | Tidak | `0` | Tidak | Urutan tampil |
| `aktif` | `BOOLEAN` | Tidak | `TRUE` | Tidak | Status aktif |
| `created_at` | `TIMESTAMP` | Ya | `NULL` | Tidak | |
| `updated_at` | `TIMESTAMP` | Ya | `NULL` | Tidak | |

- **Indeks**: `INDEX idx_welcome_slides_aktif_urutan (aktif, urutan)`.
