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
- **Metode & Path**: `GET /api/staff/products` (daftar semua produk aktif & nonaktif, `admin` & `owner`)
- **Metode & Path**: `POST /api/staff/products` (tambah produk, `admin` & `owner`)
- **Metode & Path**: `PUT /api/staff/products/{id}` (ubah produk, `admin` & `owner`)
- **Metode & Path**: `POST /api/staff/products/{id}/image` (unggah/ganti gambar produk, `admin` & `owner`)
- **Metode & Path**: `DELETE /api/staff/products/{id}/image` (hapus gambar produk, `admin` & `owner`)
- **Metode & Path**: `DELETE /api/owner/products/{id}` (hapus produk, **hanya `owner`**; rute `/api/owner/products` lainnya tetap alias sementara untuk `owner`)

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

---

## Kontrak API & Skema Database — Tahap 9 (Warna & Ukuran per Kategori, Panduan Ukuran)

### A. Kategori (`categories`) & Detail Kategori

#### 1. Daftar Kategori (Diperluas)
- **Metode & Path**: `GET /api/categories`
- **Peran yang Diizinkan**: Publik (Tamu tanpa token, Customer, Admin, Owner)
- **Tambahan Field per Item**:
  - `color_count` (`int`): jumlah warna pada kategori tersebut.
  - `size_count` (`int`): jumlah ukuran pada kategori tersebut.
  - `catatan_ukuran` (`string | null`): catatan panduan ukuran kategori (maks 120 karakter).
- **Contoh Respons `200 OK`**:
```json
{
  "data": [
    {
      "id": "1",
      "nama": "Kaos Custom",
      "product_count": 5,
      "color_count": 6,
      "size_count": 5,
      "catatan_ukuran": "Toleransi kesalahan ±1 cm"
    }
  ]
}
```

#### 2. Detail Kategori (BARU)
- **Metode & Path**: `GET /api/categories/{id}`
- **Peran yang Diizinkan**: Publik (Tamu tanpa token, Customer, Admin, Owner)
- **Respons `200 OK`**:
```json
{
  "data": {
    "id": "1",
    "nama": "Kaos Custom",
    "product_count": 5,
    "catatan_ukuran": "Toleransi kesalahan ±1 cm",
    "colors": [
      { "id": "10", "nama": "Hitam", "hex": "#111827" }
    ],
    "sizes": [
      {
        "id": "20",
        "label": "M",
        "lebar_badan": 49,
        "panjang_badan": 70,
        "lengan_pendek": 21,
        "lengan_panjang": null,
        "lebar_bawah": null
      }
    ]
  }
}
```
- **Kode Error**: `404` (kategori tidak ditemukan).

#### 3. Tambah & Ubah Kategori (Diperluas)
- **Metode & Path**:
  - `POST /api/owner/categories`
  - `PUT /api/owner/categories/{id}`
- **Peran yang Diizinkan**: `OWNER`
- **Body (`application/json`)**:
```json
{
  "nama": "Kaos Custom",
  "catatan_ukuran": "Toleransi kesalahan ±1 cm"
}
```
- **Validasi**: `catatan_ukuran` opsional (`nullable`, maks 120 karakter).
- **[PERLU KONFIRMASI]**: Apakah mengirim `"catatan_ukuran": null` atau string kosong `""` pada `PUT` akan menghapus catatan ukuran yang sebelumnya terisi?

---

### B. Warna Kategori (`category_colors`)

#### 1. Tambah Warna Kategori
- **Metode & Path**: `POST /api/owner/categories/{id}/colors`
- **Peran yang Diizinkan**: `OWNER`
- **Body**: `{ "nama": "Merah Marun", "hex": "#800000" }`
- **Validasi**: `nama` wajib (2–40 karakter, unik per kategori case-insensitive), `hex` wajib format `#RRGGBB`.
- **Respons `201 Created`**: `{ "data": { "id": "11", "nama": "Merah Marun", "hex": "#800000" } }`
- **Kode Error**: `401`, `403`, `404`, `422` (validasi per kolom: `nama`, `hex`).

#### 2. Ubah Warna Kategori
- **Metode & Path**: `PUT /api/owner/categories/{id}/colors/{colorId}`
- **Peran yang Diizinkan**: `OWNER`
- **Body**: `{ "nama": "Merah Marun", "hex": "#800000" }`
- **Respons `200 OK`**: `{ "data": { "id": "11", "nama": "Merah Marun", "hex": "#800000" } }`
- **Kode Error**: `401`, `403`, `404`, `422`.

#### 3. Hapus Warna Kategori
- **Metode & Path**: `DELETE /api/owner/categories/{id}/colors/{colorId}`
- **Peran yang Diizinkan**: `OWNER`
- **Aturan**: Ditolak jika masih dipakai oleh produk mana pun. Pesanan lama tidak terpengaruh.
- **Respons `200 OK`**: `{ "message": "Warna kategori berhasil dihapus" }`
- **Kode Error**:
  - `401`, `403`, `404`
  - `409 Conflict` (`CATEGORY_COLOR_IN_USE`):
    ```json
    {
      "message": "Warna tidak dapat dihapus karena masih digunakan oleh 3 produk.",
      "code": "CATEGORY_COLOR_IN_USE",
      "product_count": 3
    }
    ```

---

### C. Ukuran Kategori (`category_sizes`)

#### 1. Tambah Ukuran Kategori
- **Metode & Path**: `POST /api/owner/categories/{id}/sizes`
- **Peran yang Diizinkan**: `OWNER`
- **Body**:
```json
{
  "label": "M",
  "lebar_badan": 49,
  "panjang_badan": 70,
  "lengan_pendek": 21,
  "lengan_panjang": null,
  "lebar_bawah": null
}
```
- **Validasi**:
  - `label`: wajib, salah satu dari `S, M, L, XL, 2XL, 3XL, 4XL, 5XL, XXL, XXXL` (huruf besar), unik per kategori.
  - `lebar_badan`, `panjang_badan`: wajib, integer 10–200 (cm).
  - `lengan_pendek`, `lengan_panjang`, `lebar_bawah`: opsional (`nullable`), integer 10–200 (cm).
- **Respons `201 Created`**: `{ "data": { "id": "20", "label": "M", "lebar_badan": 49, "panjang_badan": 70, "lengan_pendek": 21, "lengan_panjang": null, "lebar_bawah": null } }`
- **Kode Error**: `401`, `403`, `404`, `422` (error per kolom: `label`, `lebar_badan`, `panjang_badan`, `lengan_pendek`, `lengan_panjang`, `lebar_bawah`).

#### 2. Ubah Ukuran Kategori
- **Metode & Path**: `PUT /api/owner/categories/{id}/sizes/{sizeId}`
- **Peran yang Diizinkan**: `OWNER`
- **Body & Validasi**: sama seperti Tambah Ukuran Kategori (unik `label` kecuali dirinya sendiri).
- **Respons `200 OK`**: `{ "data": { ... } }`
- **Kode Error**: `401`, `403`, `404`, `422`.

#### 3. Hapus Ukuran Kategori
- **Metode & Path**: `DELETE /api/owner/categories/{id}/sizes/{sizeId}`
- **Peran yang Diizinkan**: `OWNER`
- **Aturan**: Ditolak jika masih dipakai oleh produk mana pun. Pesanan lama tidak terpengaruh.
- **Respons `200 OK`**: `{ "message": "Ukuran kategori berhasil dihapus" }`
- **Kode Error**:
  - `401`, `403`, `404`
  - `409 Conflict` (`CATEGORY_SIZE_IN_USE`):
    ```json
    {
      "message": "Ukuran tidak dapat dihapus karena masih digunakan oleh 2 produk.",
      "code": "CATEGORY_SIZE_IN_USE",
      "product_count": 2
    }
    ```

---

### D. Produk & Pemesanan (Diperluas)

#### 1. Respons Produk (`GET /api/products`, `GET /api/products/{id}`, `GET /api/owner/products`, `POST /api/owner/products`, `PUT /api/owner/products/{id}`)
- `colors`: `[{ "id": "10", "nama": "Hitam", "hex": "#111827" }]` (`id` = `category_colors.id`)
- `sizes`: `[{ "id": "20", "label": "M", "extra_price": 0, "lebar_badan": 49, "panjang_badan": 70, "lengan_pendek": 21, "lengan_panjang": null, "lebar_bawah": null }]` (`id` = `category_sizes.id`)
- Kategori produk juga menyertakan `catatan_ukuran` (atau di objek `category` pada respons produk).
- **[PERLU KONFIRMASI]**: Pada respons produk (`GET /api/products/{id}`), apakah `catatan_ukuran` diletakkan di `category.catatan_ukuran` atau langsung di root produk?

#### 2. Request Tambah/Ubah Produk (`POST /api/owner/products`, `PUT /api/owner/products/{id}`)
- Menggantikan `colors` dan `sizes` bebas lama dengan:
  - `color_ids`: `["10", "11"]` (minimal 1, semua harus milik `category_id` produk).
  - `sizes`: `[{ "size_id": "20", "extra_price": 0 }]` (minimal 1, semua `size_id` harus milik `category_id` produk, `extra_price >= 0`).
- **Kode Error**: `422` jika kosong atau ada `color_id`/`size_id` yang bukan milik `category_id` produk.

#### 3. Pemesanan (`POST /api/orders`, `POST /api/staff/orders`)
- `color_id` dan `size_id` pada item pesanan harus milik produk yang dipesan (aturan lama tetap berlaku).
- `order_items` tetap menyimpan salinan `nama_produk`, `bahan`, `warna`, `ukuran`, `jumlah`, `harga_satuan`.

---

### E. Catatan Migrasi Database (Backend)
1. Tambah kolom `catatan_ukuran` (`VARCHAR(120) NULL`) pada tabel `categories`.
2. Buat tabel `category_colors` (`id`, `category_id`, `nama`, `hex`, `created_at`, `updated_at`) dengan unique index `(category_id, nama)`.
3. Buat tabel `category_sizes` (`id`, `category_id`, `label`, `lebar_badan`, `panjang_badan`, `lengan_pendek`, `lengan_panjang`, `lebar_bawah`, `created_at`, `updated_at`) dengan unique index `(category_id, label)`.
4. Migrasi data: untuk tiap kategori, buat entri di `category_colors` dan `category_sizes` dari gabungan warna dan ukuran produk di kategori tersebut (nama/label yang sama digabung menjadi satu entri; pengukuran ukuran lama boleh kosong/default sampai diisi owner, atau `[PERLU KONFIRMASI]` nilai sementara `lebar_badan`/`panjang_badan` saat migrasi awal karena kolom wajib).
5. Hubungkan `product_colors` dan `product_sizes` ke `category_color_id` dan `category_size_id`.
6. Pesanan lama (`order_items`) tidak diubah.

---

## Kontrak API & Skema Database — Tahap 10 (Verifikasi Email OTP & Lupa Kata Sandi)

Memakai prefix rute autentikasi yang sudah ada: `/api/` (sejajar dengan `POST /api/login`, `POST /api/register`, dan `POST /api/logout`).

### A. Perubahan Endpoint Autentikasi yang Sudah Ada

#### 1. Register (`POST /api/register`) — Diperbarui
- **Peran yang Diizinkan**: Publik (Tamu tanpa token)
- **Body (`application/json`)**: `{ "name": "...", "email": "...", "phone": "...", "password": "..." }` *(tetap seperti sebelumnya)*
- **Perilaku**:
  - Membuat akun baru dengan peran `customer` dan `email_verified_at = null` (belum terverifikasi).
  - Mengirim kode OTP 6 digit ke email pendaftar (berlaku 10 menit, batas kirim ulang 60 detik).
  - **Tidak** mengembalikan token sesi.
- **Respons `201 Created`**:
```json
{
  "success": true,
  "message": "Pendaftaran berhasil. Silakan verifikasi email Anda.",
  "data": {
    "email_masked": "b***@example.com",
    "resend_after": 60
  }
}
```
- **Kode Error**: `422` (validasi kolom `name`, `email`, `phone`, `password`), `429` (rate limit umum), `503` (`EMAIL_SEND_FAILED` jika gagal kirim email).
- **[PERLU KONFIRMASI]**: Format nilai `resend_after` pada `data` — apakah berupa jumlah detik tersisa dari sekarang (mis. `60`), UNIX timestamp (detik/milidetik), atau string ISO-8601?

#### 2. Login (`POST /api/login`) — Diperbarui
- **Peran yang Diizinkan**: Publik (Tamu tanpa token)
- **Body (`application/json`)**: `{ "login": "...", "password": "..." }` *(tetap seperti sebelumnya)*
- **Perilaku bila kredensial benar tetapi `email_verified_at == null`**:
  - Menolak login dan **tidak** mengembalikan token sesi.
  - Jika belum ada kode OTP aktif dan batas kirim ulang (60 detik) sudah lewat, server mengirim kode OTP baru ke email akun tersebut.
- **Respons `403 Forbidden`** (belum terverifikasi):
```json
{
  "success": false,
  "message": "Email belum terverifikasi.",
  "code": "EMAIL_NOT_VERIFIED",
  "data": {
    "email_masked": "b***@example.com",
    "resend_after": 60
  }
}
```
- **Kode Error Lain**: `401` / `422` (kredensial salah), `403` (akun nonaktif), `429` (rate limit umum), `503` (`EMAIL_SEND_FAILED` jika pengiriman OTP otomatis gagal).
- **[PERLU KONFIRMASI]**: Jika pengguna login menggunakan nomor HP (`login` berisi nomor HP, bukan email) dan terkena `403 EMAIL_NOT_VERIFIED`, aplikasi tidak memiliki alamat email asli di memori untuk dikirim ke `/api/email/verify` dan `/api/email/resend`. Apakah `data` pada `403 EMAIL_NOT_VERIFIED` tetap hanya berisi `email_masked` (lalu `/email/verify` & `/email/resend` menerima `login` atau `email`), atau ada mekanisme lain?

---

### B. Endpoint Baru Tahap 10

#### 1. Verifikasi Email dengan OTP (`POST /api/email/verify`)
- **Peran yang Diizinkan**: Publik (Tamu tanpa token)
- **Body (`application/json`)**:
```json
{
  "email": "budi@example.com",
  "code": "123456"
}
```
- **Validasi**: `email` wajib format email valid; `code` wajib tepat 6 digit angka.
- **Perilaku**:
  - Memeriksa kode OTP aktif untuk tujuan verifikasi email (maksimal 5 kali percobaan salah, masa berlaku 10 menit, sekali pakai).
  - Jika cocok: mengisi `email_verified_at = now()`, menandai OTP terpakai. **Tidak** mengembalikan token sesi (pengguna diarahkan kembali ke Login).
- **Respons `200 OK`**:
```json
{
  "success": true,
  "message": "Email berhasil diverifikasi. Silakan masuk."
}
```
- **Kode Error**:
  - `422 Unprocessable Entity`:
    - `code: "OTP_INVALID"` — kode OTP salah.
    - `code: "OTP_EXPIRED"` — kode OTP sudah kedaluwarsa (> 10 menit) atau tidak ada kode aktif.
    - Atau error validasi kolom (`errors.email`, `errors.code`).
  - `429 Too Many Requests`:
    - `code: "OTP_TOO_MANY_ATTEMPTS"` — melebihi batas 5 kali salah percobaan.
    - Atau pembatasan umum (`429`).

#### 2. Kirim Ulang OTP Verifikasi Email (`POST /api/email/resend`)
- **Peran yang Diizinkan**: Publik (Tamu tanpa token)
- **Body (`application/json`)**:
```json
{
  "email": "budi@example.com"
}
```
- **Perilaku**:
  - Memeriksa jeda kirim ulang minimal 60 detik sejak pengiriman terakhir.
  - Jika lolos, membuat/memperbarui OTP 6 digit baru (berlaku 10 menit) dan mengirimkannya ke email.
- **Respons `200 OK`** (pesan generik):
```json
{
  "success": true,
  "message": "Jika email terdaftar dan belum terverifikasi, kode OTP telah dikirim."
}
```
- **[PERLU KONFIRMASI]**: Apakah respons `200 OK` pada `POST /api/email/resend` juga mengembalikan `data: { "email_masked": "...", "resend_after": ... }` untuk memperbarui hitung mundur di UI?
- **Kode Error**:
  - `429 Too Many Requests` (`OTP_RESEND_TOO_SOON`):
    ```json
    {
      "success": false,
      "message": "Tunggu sebelum mengirim ulang kode.",
      "code": "OTP_RESEND_TOO_SOON",
      "retry_after": 45
    }
    ```
    *(Field `retry_after` berupa bilangan bulat detik sisa tunggu.)*
  - `429 Too Many Requests` — pembatasan umum (rate limit).
  - `503 Service Unavailable` (`EMAIL_SEND_FAILED`) — gagal mengirim email (SMTP).

#### 3. Permintaan Lupa Kata Sandi (`POST /api/password/forgot`)
- **Peran yang Diizinkan**: Publik (Tamu tanpa token)
- **Body (`application/json`)**:
```json
{
  "email": "budi@example.com"
}
```
- **Perilaku**:
  - Jika email terdaftar, membuat kode OTP 6 digit untuk reset kata sandi (berlaku 10 menit, sekali pakai, maksimal 5 kali salah) dan mengirimkannya ke email.
  - Selalu mengembalikan respons `200 OK` dengan pesan generik yang sama baik email terdaftar maupun tidak terdaftar (mencegah enumerasi akun).
- **Respons `200 OK`**:
```json
{
  "success": true,
  "message": "Jika email terdaftar, kode verifikasi telah dikirim ke email Anda."
}
```
- **Kode Error**:
  - `422 Unprocessable Entity` (jika format `email` tidak valid).
  - `429 Too Many Requests` (pembatasan umum / rate limit).
  - `503 Service Unavailable` (`EMAIL_SEND_FAILED`) jika pengiriman email gagal.
- **[PERLU KONFIRMASI]**:
  1. Apakah `POST /api/password/forgot` juga menerapkan `429 OTP_RESEND_TOO_SOON` dengan `retry_after`, atau tetap mengembalikan `200 OK` generik agar tidak membocorkan status pendaftaran email?
  2. Bagaimana perlakuan jika `email` terdaftar tetapi akunnya belum terverifikasi (`email_verified_at == null`)?

#### 4. Atur Ulang Kata Sandi (`POST /api/password/reset`)
- **Peran yang Diizinkan**: Publik (Tamu tanpa token)
- **Body (`application/json`)**:
```json
{
  "email": "budi@example.com",
  "code": "123456",
  "password": "PasswordBaru1",
  "password_confirmation": "PasswordBaru1"
}
```
- **Validasi**:
  - `email`: wajib format email valid.
  - `code`: wajib tepat 6 digit angka.
  - `password`: wajib, minimal 8 karakter, mengandung huruf dan angka.
  - `password_confirmation`: wajib sama dengan `password`.
- **Perilaku**:
  - Memvalidasi OTP reset kata sandi (maksimal 5 kali salah, berlaku 10 menit, sekali pakai).
  - Jika valid: memperbarui `users.password` (hash baru), menandai OTP terpakai, dan mencabut seluruh `personal_access_tokens` milik pengguna tersebut (menutup semua sesi lain di server).
  - **Tidak** mengembalikan token sesi (pengguna kembali ke Login).
- **Respons `200 OK`**:
```json
{
  "success": true,
  "message": "Kata sandi berhasil diatur ulang. Silakan masuk dengan kata sandi baru."
}
```
- **Kode Error**:
  - `422 Unprocessable Entity`:
    - `code: "OTP_INVALID"` atau `code: "OTP_EXPIRED"`.
    - Validasi per kolom (`errors.email`, `errors.code`, `errors.password`, `errors.password_confirmation`).
  - `429 Too Many Requests`:
    - `code: "OTP_TOO_MANY_ATTEMPTS"` atau pembatasan umum (`429`).

---

### C. Ringkasan Kode Error Baru (Tahap 10)
| HTTP | `code` | Kondisi | Field Tambahan |
|---|---|---|---|
| `403` | `EMAIL_NOT_VERIFIED` | Login berhasil secara kredensial tetapi email belum terverifikasi | `data: { email_masked, resend_after }` |
| `422` | `OTP_INVALID` | Kode OTP salah | - |
| `422` | `OTP_EXPIRED` | Kode OTP kedaluwarsa (> 10 menit) atau sudah tidak berlaku | - |
| `429` | `OTP_TOO_MANY_ATTEMPTS` | Salah memasukkan kode OTP 5 kali | - |
| `429` | `OTP_RESEND_TOO_SOON` | Meminta kirim ulang sebelum jeda 60 detik selesai | `retry_after` (detik) |
| `429` | *(opsional / umum)* | Pembatasan laju permintaan umum (rate limit) | `retry_after` (opsional) |
| `503` | `EMAIL_SEND_FAILED` | Gagal mengirim email melalui server SMTP | - |

---

### D. Catatan Migrasi Database (Backend)
1. **Tabel `users`**:
   - Pastikan kolom `email_verified_at` (`TIMESTAMP NULL`) tersedia.
   - **Migrasi akun lama**: seluruh akun yang sudah ada sebelum Tahap 10 diisi `email_verified_at = NOW()` agar dianggap sudah terverifikasi.
   - Akun baru dari `POST /api/register` dan `POST /api/owner/admins` dibuat dengan `email_verified_at = NULL`.
   - **[PERLU KONFIRMASI]**: Apakah `POST /api/owner/admins` langsung mengirim email OTP saat akun dibuat oleh Owner, atau OTP baru dikirim saat admin mencoba login pertama kali (`403 EMAIL_NOT_VERIFIED`)?
2. **Penyimpanan OTP (`email_otps` / `password_reset_tokens`)**:
   - Menyimpan hash kode OTP 6 digit (bukan teks polos), tujuan (`email_verification` / `password_reset`), jumlah percobaan gagal (`attempts`, maks 5), waktu kedaluwarsa (`expires_at`, +10 menit), waktu kirim terakhir (cooldown 60 detik), dan penanda sudah dipakai (`used_at` / hapus baris setelah terpakai).


---

## Tahap 13C — Edit Profil & Foto Profil

Semua endpoint di bawah ini wajib login (`auth:sanctum`) dan memakai throttle `api-auth`. Pengguna selalu diambil dari token (tidak ada ID pengguna di URL atau body).

### 1. `GET /api/me` (pembaruan respons)
Menambahkan field `avatar_path` (`string|null`, path relatif di disk `public`, contoh `avatars/xxxx.jpg`).

### 2. `PUT /api/profile`
Memperbarui nama dan nomor HP pengguna yang sedang login.
- **Body (JSON):**
  - `name` (string, wajib, 2–100 karakter, tanpa tag HTML)
  - `phone` (string, wajib, dinormalisasi ke `08...`, 10–14 digit, unik terhadap `users.phone` kecuali milik sendiri)
  - Field terlarang (`email`, `role`, `is_active`, `password`, `email_verified_at`) diabaikan.
- **Respons 200:** Bentuk sama dengan `GET /api/me` (`success: true`, `data: { id, name, email, phone, role, avatar_path }`).
- **Respons 401:** Unauthenticated.
- **Respons 422:** Validasi gagal (`name` atau `phone` tidak valid / sudah digunakan akun lain).

### 3. `POST /api/profile/avatar`
Mengunggah atau mengganti foto profil (`multipart/form-data`).
- **Body:** `image` (file, wajib, `jpg`/`jpeg`/`png`/`webp`, diperiksa dari isi file/MIME, maks 5 MB / 5120 KB).
- **Perilaku:** Disimpan dengan nama acak di `storage/app/public/avatars/`, foto lama dihapus jika ada.
- **Respons 200:** Bentuk sama dengan `GET /api/me`.
- **Respons 401 / 422:** Unauthenticated / file bukan gambar atau > 5 MB.

### 4. `DELETE /api/profile/avatar`
Menghapus foto profil dari storage dan mengatur `users.avatar_path` menjadi `null`.
- **Respons 200:** `{ "success": true, "message": "Foto profil berhasil dihapus." }`
- **Respons 401:** Unauthenticated.

### Migrasi
- `2026_12_13_000002_add_avatar_path_to_users_table.php`: menambah kolom `users.avatar_path` (`string`, nullable, setelah `phone`).

## Tahap 14: Notifikasi Dalam Aplikasi
Semua endpoint memerlukan `auth:sanctum` dan `throttle:api-auth`, serta hanya mengakses notifikasi milik pengguna dari token.

### 1. `GET /api/notifications`
Mengambil daftar notifikasi milik pengguna (terbaru dulu, maksimal 50) beserta jumlah yang belum dibaca.
- **Respons 200:**
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 1,
        "type": "ORDER_STATUS",
        "data": { "order_code": "ORD-20261214-001", "status": "SEDANG_DIPROSES" },
        "order_id": 12,
        "read_at": null,
        "created_at": "2026-12-14T01:00:00.000000Z"
      }
    ],
    "unread_count": 1
  }
  ```
- **Respons 401:** Unauthenticated.

### 2. `POST /api/notifications/{id}/read`
Menandai satu notifikasi milik pengguna sebagai sudah dibaca.
- **Respons 200:** `{ "success": true, "message": "Notifikasi ditandai sudah dibaca." }`
- **Respons 404:** Notifikasi tidak ditemukan atau milik pengguna lain.
- **Respons 401:** Unauthenticated.

### 3. `POST /api/notifications/read-all`
Menandai semua notifikasi milik pengguna yang belum dibaca sebagai sudah dibaca.
- **Respons 200:** `{ "success": true, "message": "Semua notifikasi ditandai sudah dibaca." }`
- **Respons 401:** Unauthenticated.

### Migrasi
- `2026_12_14_000001_create_notifications_table.php`: membuat tabel `notifications` (`id`, `user_id`, `type`, `data`, `order_id`, `read_at`, `timestamps`, index `(user_id, read_at)`).

---

## Tahap 16 (7E): Push Notifikasi FCM (`device_tokens`)
Semua endpoint memerlukan `auth:sanctum` dan `throttle:api-auth`. Token perangkat tidak dicatat di log dan tidak dikembalikan di respons.

### 1. `POST /api/device-tokens`
Mendaftarkan atau memperbarui token perangkat FCM milik pengguna yang sedang login.
- **Body (`application/json`):**
  ```json
  {
    "token": "<fcm-registration-token>",
    "platform": "android"
  }
  ```
- **Validasi:**
  - `token`: wajib, string, maks 512 karakter.
  - `platform`: wajib, string, nilai harus `"android"`.
- **Perilaku:**
  - Upsert berdasarkan `token`. Jika `token` sebelumnya milik pengguna lain, kepemilikan dipindahkan ke pengguna saat ini.
  - Memperbarui `last_used_at` ke waktu sekarang.
  - Maksimal 10 token per pengguna; jika melebihi, token dengan `last_used_at` paling lama dihapus.
- **Respons `200 OK`:**
  ```json
  {
    "success": true,
    "message": "Token perangkat disimpan."
  }
  ```
- **Kode Error:** `401` (belum login), `422` (validasi gagal).

### 2. `DELETE /api/device-tokens`
Menghapus token perangkat milik pengguna yang sedang login.
- **Body (`application/json`):**
  ```json
  {
    "token": "<fcm-registration-token>"
  }
  ```
- **Validasi:** `token` wajib, string, maks 512 karakter.
- **Perilaku:** Hanya menghapus jika `token` milik pengguna dari bearer token. Tetap mengembalikan `200 OK` jika token tidak ditemukan atau milik pengguna lain.
- **Respons `200 OK`:**
  ```json
  {
    "success": true,
    "message": "Token perangkat dihapus."
  }
  ```
- **Kode Error:** `401` (belum login), `422` (validasi gagal).

### Perilaku Tambahan
- **Logout (`POST /api/logout`)**: menghapus semua `device_tokens` milik pengguna tersebut.
- **Penonaktifan Admin (`PUT /api/owner/admins/{id}` dengan `is_active: false`)**: menghapus semua `device_tokens` milik admin tersebut.
- **Format Push FCM v1 (Data-Only, tanpa blok `notification`):**
  - `ORDER_NEW`: `type`, `order_code`, `order_id`, `notification_id`
  - `ORDER_STATUS`: `type`, `order_code`, `order_id`, `status`, `notification_id`
  - `ORDER_CANCELLED`: `type`, `order_code`, `order_id`, `status`, `notification_id`
  - `STOCK_LOW`: `type`, `item_name`, `jumlah`, `notification_id`
  - Semua nilai `data` berupa string; `android.priority = "HIGH"`, `android.ttl = "86400s"`.
  - Token yang ditolak FCM dengan `UNREGISTERED` atau `NOT_FOUND` dihapus otomatis dari `device_tokens`.
  - Bila `FIREBASE_CREDENTIALS` atau `FIREBASE_PROJECT_ID` kosong atau file tidak ada, pengiriman dilewati diam-diam.

### Migrasi
- `2026_12_24_000001_create_device_tokens_table.php`: membuat tabel `device_tokens` (`id`, `user_id` FK cascade ke `users`, `token` string(512) unik, `platform` string(16), `last_used_at` nullable, `timestamps`, index `(user_id, last_used_at)`).

---

## Gelombang 1 — Sesi Perangkat, Hapus Akun Pelanggan, Aturan Nomor HP Workshop

### 1. Login (`POST /api/login`) — Tambahan Field Opsional
- Field opsional baru pada body: `device_name` (`nullable|string|max:60`, tanpa HTML, bawaan `"Android"`), dipakai sebagai nama token Sanctum.
- Bentuk respons login tidak berubah.

### 2. Daftar Sesi Perangkat (`GET /api/sessions`)
- **Peran:** Semua peran yang login (`auth:sanctum`, `throttle:api-auth`).
- **Respons `200 OK`:**
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 12,
        "device_name": "Pixel 8 Pro",
        "last_used_at": "2026-12-25T07:00:00.000000Z",
        "is_current": true
      }
    ]
  }
  ```
- **Kode Error:** `401` (tanpa token).

### 3. Cabut Satu Sesi (`DELETE /api/sessions/{id}`)
- **Peran:** Semua peran yang login (`auth:sanctum`, `throttle:api-auth`).
- **Perilaku:** Mencabut satu sesi milik pengguna selain sesi saat ini.
- **Respons `200 OK`:** `{ "success": true, "message": "Sesi perangkat berhasil dicabut." }`
- **Kode Error:** `401`, `404` (tidak ditemukan / milik orang lain), `422` (`CANNOT_REVOKE_CURRENT_SESSION` jika `{id}` adalah sesi saat ini).

### 4. Cabut Semua Sesi Lain (`DELETE /api/sessions`)
- **Peran:** Semua peran yang login (`auth:sanctum`, `throttle:api-auth`).
- **Respons `200 OK`:**
  ```json
  {
    "success": true,
    "message": "Semua sesi perangkat lain berhasil dicabut.",
    "data": {
      "revoked_count": 2
    }
  }
  ```
- **Kode Error:** `401`.

### 5. Hapus Akun Pelanggan (`DELETE /api/me`)
- **Peran:** Hanya `customer` (`admin` dan `owner`: `403`).
- **Body (`application/json`):** `{ "password": "<kata-sandi-saat-ini>" }`
- **Perilaku:**
  - Ditolak `409 Conflict` bila masih ada pesanan berstatus selain `SELESAI` dan `DIBATALKAN`:
    ```json
    {
      "success": false,
      "message": "Akun tidak dapat dihapus karena masih memiliki 2 pesanan aktif.",
      "code": "ACCOUNT_HAS_ACTIVE_ORDERS",
      "active_orders_count": 2
    }
    ```
  - Bila lolos: mengatur `orders.user_id = null` (pesanan lama tetap ada dengan salinan nama dan no HP), menghapus `notifications`, `email_otps`, `device_tokens`, `personal_access_tokens`, file avatar di disk `public`, dan baris `users`.
- **Respons `200 OK`:** `{ "success": true, "message": "Akun berhasil dihapus." }`
- **Kode Error:** `401`, `403`, `409` (`ACCOUNT_HAS_ACTIVE_ORDERS`), `422` (`password` kosong atau salah).

### 6. Aturan Nomor HP Workshop
- `POST /api/register` dan `PUT /api/profile` (hanya `customer`): bila nomor HP setelah normalisasi (`InvalidPhone::normalize`) sama dengan `workshop_settings.no_whatsapp`, ditolak `422`:
  ```json
  {
    "success": false,
    "message": "Nomor HP ini tidak dapat digunakan untuk akun pelanggan.",
    "code": "PHONE_RESERVED",
    "errors": {
      "phone": ["Nomor HP ini tidak dapat digunakan untuk akun pelanggan."]
    }
  }
  ```
- Akun `admin` dan `owner` boleh menggunakan nomor WhatsApp workshop.
- `PUT /api/staff/workshop-contact`: bila `no_whatsapp` setelah normalisasi sama dengan nomor HP akun `customer` mana pun, ditolak `422`:
  ```json
  {
    "success": false,
    "message": "Nomor WhatsApp ini sedang digunakan oleh akun pelanggan.",
    "code": "PHONE_IN_USE_BY_ACCOUNT",
    "errors": {
      "no_whatsapp": ["Nomor WhatsApp ini sedang digunakan oleh akun pelanggan."]
    }
  }
  ```

### Migrasi Baru
- `2026_12_25_000001_make_orders_user_id_nullable_null_on_delete.php`: mengubah `orders.user_id` menjadi `nullable` dengan foreign key `ON DELETE SET NULL` (`nullOnDelete`).

---

## Gelombang 2 — Ukuran Sablon (`print_sizes`)

Ukuran sablon hanyalah **informasi** pesanan dan **tidak** memengaruhi perhitungan harga (client maupun server).

### 1. Daftar Ukuran Sablon Aktif (`GET /api/print-sizes`)
- **Peran:** Semua peran yang login (`auth:sanctum`, `throttle:api-auth`).
- **Perilaku:** Mengembalikan hanya ukuran sablon dengan `aktif = true`, diurutkan berdasarkan `urutan` menaik.
- **Respons `200 OK`:**
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 1,
        "nama": "Kecil",
        "keterangan": null,
        "urutan": 1,
        "aktif": true,
        "created_at": "2026-12-26T00:00:00.000000Z",
        "updated_at": "2026-12-26T00:00:00.000000Z"
      }
    ]
  }
  ```
- **Kode Error:** `401` (tanpa token).

### 2. Daftar Semua Ukuran Sablon (`GET /api/owner/print-sizes`)
- **Peran:** Hanya `owner` (`auth:sanctum`, `throttle:api-auth`, `role:owner`).
- **Perilaku:** Mengembalikan seluruh ukuran sablon (aktif dan nonaktif), diurutkan berdasarkan `urutan` menaik.
- **Kode Error:** `401`, `403`.

### 3. Tambah Ukuran Sablon (`POST /api/owner/print-sizes`)
- **Peran:** Hanya `owner`.
- **Body (`application/json`):**
  ```json
  {
    "nama": "Jumbo",
    "keterangan": "Opsional maks 80 karakter",
    "aktif": true
  }
  ```
- **Validasi:**
  - `nama`: wajib, string, 2–30 karakter, tanpa HTML, unik tanpa membedakan huruf besar-kecil.
  - `keterangan`: opsional (`nullable`), string, maks 80 karakter, tanpa HTML.
  - `aktif`: opsional (`boolean`, bawaan `true`).
- **Respons `201 Created`:** Mengembalikan objek `data` ukuran sablon yang baru dibuat.
- **Kode Error:** `401`, `403`, `422` (validasi kolom `errors` dan `error_codes`).

### 4. Ubah Urutan Ukuran Sablon (`PUT /api/owner/print-sizes/reorder`)
- **Catatan rute:** Didaftarkan **sebelum** `PUT /api/owner/print-sizes/{printSize}`.
- **Peran:** Hanya `owner`.
- **Body (`application/json`):**
  ```json
  {
    "ids": [3, 1, 2]
  }
  ```
- **Validasi:** `ids` wajib array minimal 1 item; setiap elemen integer unik (`distinct`) dan ada di `print_sizes.id`.
- **Respons `200 OK`:** Mengembalikan seluruh daftar ukuran sablon yang sudah terurut.
- **Kode Error:** `401`, `403`, `422`.

### 5. Ubah Ukuran Sablon (`PUT /api/owner/print-sizes/{id}`)
- **Peran:** Hanya `owner`.
- **Body (`application/json`):** Sama seperti tambah (`nama` wajib; `keterangan`, `aktif` opsional).
- **Aturan:** Menonaktifkan ukuran aktif terakhir ditolak `422` dengan:
  ```json
  {
    "success": false,
    "message": "Minimal harus ada satu ukuran sablon aktif.",
    "code": "LAST_ACTIVE_PRINT_SIZE"
  }
  ```
- **Respons `200 OK`:** Mengembalikan objek `data` yang diperbarui.
- **Kode Error:** `401`, `403`, `404`, `422` (validasi atau `LAST_ACTIVE_PRINT_SIZE`).

### 6. Hapus Ukuran Sablon (`DELETE /api/owner/print-sizes/{id}`)
- **Peran:** Hanya `owner`.
- **Aturan:**
  - Menghapus ukuran aktif terakhir ditolak `422` (`code: LAST_ACTIVE_PRINT_SIZE`).
  - Menghapus ukuran yang sudah dipakai pesanan diperbolehkan: `order_items.print_size_id` berubah menjadi `null` (`nullOnDelete`), sedangkan `order_items.ukuran_sablon` tetap menyimpan salinan nama.
- **Respons `200 OK`:** `{ "success": true, "message": "Ukuran sablon berhasil dihapus." }`
- **Kode Error:** `401`, `403`, `404`, `422` (`LAST_ACTIVE_PRINT_SIZE`).

### 7. Perubahan Pemesanan (`POST /api/orders` & `POST /api/staff/orders`)
- **Field wajib baru pada body:** `print_size_id` (`required|integer`, harus ada di `print_sizes.id` dengan `aktif = true`).
- **Validasi gagal:** `422` dengan `errors.print_size_id` dan `error_codes.print_size_id` (`required` / `integer` / `exists`).
- **Harga:** TIDAK berubah (`harga dasar + tambahan ukuran baju + tambahan bahan`).
- **Respons pesanan & detail (`GET /api/orders`, `GET /api/orders/{id}`):** Setiap item menyertakan `print_size_id` (nullable) dan `ukuran_sablon` (nullable, salinan nama). Pesanan lama bernilai `null`.
- **Catatan rilis:** API dan aplikasi harus diperbarui bersamaan, karena aplikasi lama belum mengirim `print_size_id`.

### Migrasi Baru
- `2026_12_26_000001_create_print_sizes_table.php`:
  - Membuat tabel `print_sizes` (`id`, `nama` string 30 unik, `keterangan` string 80 nullable, `urutan` unsigned int, `aktif` boolean, `timestamps`, index `(aktif, urutan)`).
  - Seed awal: `Kecil`, `Sedang`, `Besar` (`keterangan = null`, `urutan = 1, 2, 3`, `aktif = true`).
  - Menambah kolom `order_items.print_size_id` (nullable FK ke `print_sizes.id`, `nullOnDelete`) dan `order_items.ukuran_sablon` (string 30 nullable).
