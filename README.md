# Laparin 🍽️

**Aplikasi Pemesanan Makanan untuk Tenant Food Court**

Laparin adalah aplikasi web pemesanan makanan yang dirancang untuk memudahkan pelanggan melakukan pemesanan dari tenant food court. Aplikasi ini menyediakan pengelolaan tenant dan menu, keranjang belanja, checkout, serta pengelolaan status pesanan.

Proyek ini dikembangkan sebagai bagian dari tugas besar mata kuliah **Komputasi Awan** dengan studi kasus **K04 – Laparin**.

## Fitur Utama

- **Manajemen Tenant** — Mengelola data tenant.
- **Manajemen Menu** — Mengelola menu, harga, dan stok harian.
- **Keranjang Belanja** — Menambahkan menu ke keranjang sebelum melakukan pemesanan.
- **Checkout** — Memproses pesanan dan menghitung total harga di sisi server.
- **Manajemen Status Order** — Mengatur perubahan status pesanan secara berurutan.
- **Pengelolaan Stok** — Mengurangi stok saat checkout dan mengembalikan stok ketika pesanan berstatus PENDING dibatalkan.
- **Multi-role Access** — Membatasi akses berdasarkan peran admin, tenant, dan pelanggan.
- **Health Check** — Memeriksa kondisi aplikasi dan koneksi database melalui endpoint `/health`.

## Teknologi yang Digunakan

| Teknologi | Kegunaan |
|---|---|
| Laravel | Framework aplikasi backend |
| PHP 8.3 | Bahasa pemrograman backend |
| MySQL 8.4 | Database |
| Docker | Containerization aplikasi dan database |
| Docker Compose | Mengelola service container |
| PHPUnit | Pengujian otomatis |
| Jenkins | Otomatisasi CI/CD |
| GitHub Webhook | Memicu pipeline ketika ada perubahan pada repository |
| Docker Hub | Penyimpanan Docker image |

## Persyaratan

Untuk menjalankan dan mengembangkan proyek ini, siapkan:

- PHP 8.3
- Composer
- Node.js dan NPM
- MySQL 8.4
- Docker Desktop
- Docker Compose
- Git

## Instalasi dan Menjalankan Aplikasi

### 1. Clone Repository

```bash
git clone https://github.com/AzizWira/laparin.git
cd laparin
```

### 2. Instal Dependency

```bash
composer install
npm install
```

### 3. Konfigurasi Environment

Salin file environment:

```bash
cp .env.example .env
```

Buat application key:

```bash
php artisan key:generate
```

Sesuaikan konfigurasi database pada file `.env` dengan database lokal yang digunakan.

### 4. Migrasi Database

```bash
php artisan migrate
```

### 5. Jalankan Aplikasi

Jalankan backend Laravel:

```bash
php artisan serve
```

Jalankan frontend development server pada terminal terpisah:

```bash
npm run dev
```

Aplikasi dapat diakses melalui:

```text
http://127.0.0.1:8000
```

> Pastikan konfigurasi database dan dependency sudah sesuai sebelum menjalankan aplikasi.

## Docker Environment

Laparin menggunakan Docker Compose untuk menjalankan dua service utama:

- **app** — Aplikasi Laravel dengan PHP 8.3 dan Apache.
- **db** — Database MySQL 8.4.

Database ditempatkan pada internal backend network agar tidak diakses langsung dari luar network aplikasi. Data database dan file upload menggunakan named volume agar tetap tersimpan.

Proyek menyediakan file `.env.docker.example` sebagai contoh konfigurasi environment Docker.

Untuk deployment, konfigurasi environment dipisahkan antara staging dan production:

| Environment | Port |
|---|---:|
| Staging | 8101 |
| Production | 8100 |

Kedua environment menggunakan nama project Docker Compose, file environment, dan database yang terpisah.

## Quality Assurance & Automated Testing

Pengujian otomatis menggunakan **PHPUnit** untuk memastikan fitur dan aturan bisnis berjalan sesuai kebutuhan.

Pengujian dibagi menjadi Unit Test dan Feature Test.

### Daftar Pengujian

| No. | Test File | Jenis | Tujuan Pengujian |
|---|---|---|---|
| 1 | `OrderStatusTest` | Unit | Memastikan transisi status order berjalan sesuai aturan. |
| 2 | `OrderStatusTransitionTest` | Feature | Menguji validasi transisi status, pembatalan order, pengembalian stok, dan batas akses tenant. |
| 3 | `CheckoutTest` | Feature | Menguji checkout, pengurangan stok, perhitungan total harga, dan pencegahan checkout duplikat. |
| 4 | `TenantCatalogTest` | Feature | Menguji CRUD tenant dan menu, validasi stok, serta pengarsipan tenant. |
| 5 | `HealthTest` | Feature | Menguji endpoint `/health` ketika database tersedia maupun tidak tersedia. |
| 6 | `AccountAccessTest` | Feature | Menguji autentikasi, hak akses berdasarkan peran, login throttling, dan logout. |
| 7 | `ExampleTest` | Feature | Menguji halaman utama dan katalog publik. |

### Menjalankan Pengujian

Pengujian dapat dijalankan menggunakan PHPUnit:

```bash
php artisan test
```

Dalam pipeline CI/CD proyek ini, pengujian dijalankan secara otomatis di dalam container test sebelum proses build image dilakukan.

### Quality Gate

Laparin menerapkan Quality Gate pada tahap **Test** di Jenkins.

Jika pengujian gagal, pipeline akan dihentikan sehingga proses Build Image, Push Image, dan Deploy tidak dilanjutkan. Dengan demikian, perubahan kode yang tidak memenuhi aturan bisnis tidak diteruskan ke environment deployment.

## ⚙️ CI/CD Pipeline

Laparin menggunakan Jenkins untuk mengotomatisasi proses Continuous Integration dan Continuous Deployment (CI/CD).

GitHub Webhook akan memicu Jenkins ketika terdapat perubahan yang masuk ke branch `main`.

Urutan pipeline:

1. **Checkout** — Mengambil source code terbaru dari repository.
2. **Test** — Menjalankan pengujian otomatis menggunakan PHPUnit di dalam container.
3. **Build Image** — Membuat Docker image aplikasi.
4. **Push Image** — Mengirim Docker image ke Docker Hub.
5. **Deploy** — Menjalankan aplikasi menggunakan Docker Compose sesuai environment yang dipilih.
6. **Smoke Test** — Memastikan aplikasi berhasil berjalan setelah deployment melalui endpoint `/health`.

Pipeline menyediakan parameter `TARGET` dengan dua pilihan environment:

- `staging`
- `production`

### Health Check

Laparin menyediakan endpoint:

```http
GET /health
```

Respons ketika aplikasi dan database berjalan normal:

```json
{
  "status": "ok",
  "database": "connected"
}
```

Endpoint ini digunakan untuk memeriksa kondisi aplikasi setelah deployment.

## Pembagian Peran Tim

| Anggota | Peran | Tanggung Jawab |
|---|---|---|
| Ahmad Aziz Wira Widodo | Backend Engineer | Struktur project Laravel, endpoint, aturan bisnis, migrasi, dan seeder. |
| Citra Fadillah Agung | Container Engineer | Dockerfile, Docker Compose, konfigurasi environment, dan healthcheck. |
| Danang Fahrurrozi | DevOps Engineer | Jenkins, GitHub Webhook, Ngrok, Jenkins Credentials, dan Jenkinsfile. |
| Dwi Oktavia Ramadhini | QA Engineer & Tech Writer | Unit Test, Feature Test, skenario uji gagal–pulih, README, diagram, dan dokumentasi laporan. |

## Repository

Source code proyek dapat diakses melalui:

[GitHub — AzizWira/laparin](https://github.com/AzizWira/laparin)

## Project Information

- **Project:** Laparin
- **Case Study:** K04 – Pemesanan Makanan & Status Order
- **Course:** Komputasi Awan
- **Class:** IS-07-02
- **Semester:** Ganjil 2026–2027
- **Team:** Kelompok 4

---

**Laparin — Food Court Ordering Application**
