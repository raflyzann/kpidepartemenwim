# KPI Departemen Wahdah Islamiyah — Arsitektur MVC

## 0. Klarifikasi penting (baca dulu)

**MVC tidak menyembunyikan kode dari Inspect/DevTools.** Selama halaman dibuka di browser, HTML/CSS/JS selalu bisa dibaca dan diubah sementara lewat DevTools. MVC adalah pola untuk **memisahkan tanggung jawab kode**, bukan mekanisme keamanan.

Yang benar-benar melindungi sistem:

| Ancaman | Perlindungan nyata |
|---|---|
| User mengubah skor/Nilai Akhir di Inspect | Skor dihitung di server (`ScoringService`), browser hanya menampilkan |
| User memanggil aksi admin dari console | Role dicek ulang di server (`Controller::requireAdmin()`), token session valid |
| User mengirim data nakal | Sanitasi + validasi di `Service` sebelum query (prepared statement) |
| User membaca password DB | Kredensial hanya ada di `config/app.php` / env, tidak pernah di JS |
| User mengintip logika bisnis | Tidak bisa: logika ada di PHP server; yang dikirim hanya hasilnya |

Minify/obfuscate (`npm run build:frontend`) **hanya menyulitkan pembacaan kasual**, bukan pengamanan.

---

## 1. Struktur project

```
kpidepartemenwim/
├── index.html              # FRONTEND / VIEW (source, belum di-minify)
├── dist/index.html         # VIEW hasil build (JS di-minify + di-mangle)
├── backend-cpanel/         # Backend lama (prosedural) — tetap dipakai sementara
│   ├── index.php
│   ├── helpers.php
│   └── config.php
├── mvc-api/                # BACKEND BARU (MVC) ✅
│   ├── index.php           # Front controller / entry point
│   ├── .htaccess
│   ├── config/
│   │   ├── app.php         # Konfigurasi DB, CORS, path backend lama
│   │   └── routes.php      # Daftar action → Controller@method
│   ├── app/
│   │   ├── Core/           # App, Router, Request, Response, Auth, Database, LegacyBridge
│   │   ├── Controllers/    # Auth, Data, Departemen
│   │   ├── Services/       # Auth, Scoring, Ketercapaian, Data, Departemen
│   │   ├── Models/         # User, Departemen, Proker, Realisasi, Evaluasi, Notifikasi, Log
│   │   └── Support/        # Security, Format, RateLimiter
│   ├── storage/            # SQLite demo & folder upload
│   └── tools/seed_sqlite.php
├── tools/build-frontend.mjs
└── vercel.json
```

Alur satu request:

```
index.html (View)
   → POST {action, token, payload}
   → mvc-api/index.php (Front Controller)
   → Request → Router → Auth → Controller → Service → Model → Database
   → Response::json()
```

`Service` adalah **satu-satunya tempat aturan bisnis**; `Controller` hanya mengorkestrasi; `Model` hanya query; `View` hanya menampilkan.

---

## 2. Status migrasi (bertahap & aman)

### Sudah pakai MVC baru
| Action | Controller | Service |
|---|---|---|
| `ping`, `login`, `logout`, `changeOwnPassword` | `AuthController` | `AuthService` |
| `getAllData` | `DataController` | `DataService` + `ScoringService` |
| `getKetercapaianTarget` | `DataController` | `KetercapaianService` |
| `addDepartemen`, `editDepartemen`, `deleteDepartemen` | `DepartemenController` | `DepartemenService` |
| `addProker`, `editProker`, `editProkerTanggalRencana`, `deleteProker`, `softDeleteProker`, `restoreProker`, `approveProker`, `rejectProker`, `updateProkerRealisasi`, `duplicateProker`, `getRealisasiLogByProker` | `ProkerController` | `ProkerService` |

| `addRealisasiLog`, `updateRealisasiLog`, `approveRealisasiLog`, `rejectRealisasiLog`, `deleteRealisasiLog` | `RealisasiController` | `RealisasiService` + `UploadService` |

### Masih diteruskan ke backend lama (fallback otomatis)
`saveEvaluasi`, `deleteEvaluasi`, `addUser`, `resetUserPin`, `editUser`, `deleteUser`,
`bulkImportUsers`, `bulkImportProker`, `getNotifSummary`, `markNotifikasiDibaca`,
`getLoginHistory`, `getMyLoginHistory`, `getAuditLog`, semua `export*`, dll.

Mekanisme `LegacyBridge`: action yang belum ada di `config/routes.php` otomatis
dilempar ke `backend-cpanel/index.php`. Jadi **frontend tidak perlu diubah** saat
migrasi berjalan — tidak ada downtime.

---

## 3. Menjalankan lokal (tanpa MySQL)

```powershell
php mvc-api/tools/seed_sqlite.php
$env:KPI_DB_DRIVER='sqlite'
$env:KPI_DEBUG='true'
$env:KPI_LEGACY_API='off'   # matikan bridge ke backend MySQL saat demo lokal
php -S 127.0.0.1:8787 mvc-api/index.php
```

Buka `http://127.0.0.1:8787/` — akan tampil halaman status API (200).
Tanpa `action`, server sengaja menampilkan status, bukan meneruskan ke
backend lama (dulu hal ini menyebabkan 500 karena koneksi MySQL gagal).

Frontend lokal (tanpa mengubah `index.html`):

```powershell
node tools/dev-server.mjs
# buka http://127.0.0.1:8899/ → API_URL otomatis diarahkan ke 8787
# login: admin / Admin@2026
```

Akun demo: `admin`, `dakwah`, `kaderisasi`, `superadmin` — password `Admin@2026`.

Contoh (PowerShell):

```powershell
$body = @{ action='login'; payload=@{ email='admin'; pin='Admin@2026' } } | ConvertTo-Json -Compress
$res  = Invoke-RestMethod http://127.0.0.1:8787/ -Method Post -ContentType application/json -Body $body
$res.token
```

---

## 4. Deploy ke CWP diskon.com (produksi)

### 4.1 Database & user MySQL

1. Masuk **CWP → MySQL Databases** (atau *MySQL Database Wizard*).
2. Buat database `rafly792_kpi` dan user `rafly792_user`, lalu **Add User to Database**
   dengan privilege **ALL PRIVILEGES**. Simpan password-nya.
3. Buka **phpMyAdmin**, pilih database tersebut, tab **Import**,
   upload `backend-cpanel/schema.sql`, klik **Go**.
   Pastikan tabel `departemen`, `users`, `user_sessions`, `proker`,
   `realisasi_log`, `evaluasi`, `notifikasi`, `login_history`, `audit_log` muncul.

### 4.2 Upload file

CWP memakai **document root per domain**, bukan `public_html/`.
Berdasarkan File Manager Anda, root-nya adalah:

```
/home/wahda588/kpidepartemen.wahdahislamiyahmakassar.my.id/
└── kpi-api/           ← satu-satunya folder yang perlu di-upload
    ├── index.php
    ├── .htaccess
    ├── .env           ← isi password DB (lihat 4.3)
    ├── config/
    │   ├── app.php
    │   └── routes.php
    ├── app/           ← Core, Controllers, Services, Models, Support, Views
    ├── legacy/        ← salinan backend lama (aksi yang belum dimigrasi)
    │   ├── index.php
    │   ├── helpers.php
    │   ├── config.php ← membaca .env yang SAMA, tidak perlu password ganda
    │   └── uploads/lpj/
    ├── storage/
    └── tools/
```

File lama di root domain (`index.php`, `config.php`, `helpers.php`,
`.htaccess`, `uploads/`, `index.html`) **boleh dihapus** setelah backup,
karena salinannya sudah ada di `kpi-api/legacy/`.

`LegacyBridge` auto-detect Urutan: `kpi-api/legacy/index.php` →
`backend-cpanel/index.php` → `<root domain>/index.php`.

Endpoint baru:

```
https://kpidepartemen.wahdahislamiyahmakassar.my.id/kpi-api/index.php
```

> Gunakan URL **langsung ke `index.php`**. `.htaccess` sengaja dibuat minimal
> (hanya rewrite) karena sebagian CWP menolak directive `Options` /
> `DirectoryIndex` dan memunculkan **500 Internal Server Error** untuk semua file.

### 4.3 Kredensial (.env)

1. File `mvc-api/.env` sudah disiapkan. Isi baris:

```ini
KPI_DB_PASS=ISI_PASSWORD_DATABASE_ANDA_DISINI
```

   dengan password MySQL dari langkah 4.1. Sesuaikan juga
   `KPI_DB_NAME` / `KPI_DB_USER` bila berbeda, dan `KPI_CORS_ORIGINS`
   bila frontend bukan `https://kpidepartemenwim.vercel.app`.
2. Upload `.env` ke `.../kpidepartemen...my.id/kpi-api/.env`.
   File ini **masuk `.gitignore`** dan sudah diblokir oleh `.htaccess`
   (tidak bisa diunduh lewat browser).
3. Prioritas konfigurasi: **environment OS > `.env` > `config/local.php`**.
   `local.php` masih didukung untuk kompatibilitas, tapi tidak perlu dibuat.
4. Backend fallback di `kpi-api/legacy/config.php` **sudah membaca `.env`
   yang sama**, jadi Anda **tidak perlu** mengisi password di dua tempat.
   File `config.php` lama di root boleh dihapus.

> Untuk demo lokal tanpa MySQL: `KPI_DB_DRIVER=sqlite` dan
> `KPI_LEGACY_API=off` di `.env`, lalu jalankan
> `php mvc-api/tools/seed_sqlite.php` dan `node tools/dev-server.mjs`.

### 4.4 PHP & Permission

- CWP → **PHP Configuration / PHP Selector** → PHP 8.1 ke atas disarankan.
  (Kode sudah kompatibel PHP 7.4+ juga.)
- **Permission WAJIB:** folder `755`, file `644`.
  Jangan biarkan file `666` atau folder `777` — CWP (suPHP/PHP-CGI)
  akan menolak eksekusi dengan error:
  `SoftException in Application.cpp: Directory "..." is writeable by group`
  lalu semua file PHP memunculkan **500 Internal Server Error**.
  Folder upload (`kpi-api/legacy/uploads/lpj/`, `kpi-api/storage/uploads/lpj/`)
  cukup `755` karena PHP berjalan sebagai owner (wahda588).
- `public_html/kpi-api/storage/uploads/lpj/` harus bisa ditulis (755/775).
- `storage/.htaccess` sudah mencegah `demo.sqlite` diakses langsung.

### 4.5 Uji sebelum ganti frontend

1. Buka `https://kpidepartemen.wahdahislamiyahmakassar.my.id/kpi-api/tools/check_requirements.php`
   → semua harus **PASS**. **Hapus file ini setelah selesai.**
2. Buka `https://domainanda.com/kpi-api/index.php` → halaman status "AKTIF".
3. POST JSON ke endpoint yang sama:

```json
{ "action": "ping" }
```

harus balas `{ "success": true, ... }`.
4. Uji login:

```json
{ "action": "login", "payload": { "email": "admin", "pin": "Admin@2026" } }
```

### 4.6 Arahkan frontend

Editable source `index.html` (baris ~2511):

```js
const API_URL = "https://kpidepartemen.wahdahislamiyahmakassar.my.id/kpi-api/index.php";
```

Lalu build & deploy versi minify:

```powershell
npm install
npm run build:frontend
# upload isi folder dist/ ke Vercel / hosting frontend
```

> Selama migrasi, endpoint lama dan baru bisa jalan bersamaan.
> Jika ada masalah, tinggal kembalikan `API_URL` ke endpoint lama.

### 4.7 File yang boleh dihapus

**Di folder lokal** (sudah dibersihkan): `node_modules/` (bisa dibangkitkan
lagi dengan `npm install`) dan `config/local.example.php` (digantikan `.env`).

**Di File Manager CWP**, setelah deploy selesai:

| File/folder | Aksi | Alasan |
|---|---|---|
| `kpi-api/tools/check_requirements.php` | **Hapus** | Checker sementara, berisi info environment |
| `kpi-api/.env.example` | **Hapus** | Cuma template; `.env` yang dipakai |
| `kpi-api/storage/demo.sqlite` | **Jangan upload / hapus** | Database demo lokal, bukan produksi |
| root `index.php`, `config.php`, `helpers.php`, `.htaccess`, `uploads/`, `index.html` | **Hapus setelah backup** | Salinan sudah ada di `kpi-api/legacy/` |
| `.cagefs`, `.conf`, `.cl.selector`, `.cwp_twig_cache`, `.trash`, `backupcwp`, `cwp_stats` | **Jangan disentuh** | Folder sistem CWP |
| `kpipengurus.../app/` (domain lain) | **Jangan disentuh** | Project terpisah |

---

## 5. Perubahan pada frontend (anti-manipulasi)

1. `skorProkerAuthoritative()` — semua tampilan skor kini **memakai `nilai_akhir`,
   `nilai_dasar`, `status_ketepatan` yang dikirim server**. Fungsi lama
   `hitungSkorProker()` hanya dipakai sebagai fallback saat mode offline/MOCK_DB.
2. `ServerKetercapaian` — capaian Umum/Primer diambil dari endpoint
   `getKetercapaianTarget` (server), cache lokal hanya salinan hasil.
3. `pin_hash` tidak pernah dikirim ke browser (whitelist `UserModel::publicFields()`).
4. Semua request melewati `apiService()` satu pintu → mudah diaudit.

---

## 6. Cara migrasi action berikutnya

Contoh memindahkan `addUser`:

1. Tambah method di `app/Models/UserModel.php` (query INSERT).
2. Tambah aturan di `app/Services/UserService.php` (validasi + role Super Admin).
3. Tambah method di `app/Controllers/UserController.php` (`$this->requireSuperAdmin()`).
4. Daftarkan di `config/routes.php`:

```php
'addUser' => [\App\Controllers\UserController::class, 'add'],
```

5. Hapus `case 'addUser'` di `backend-cpanel/index.php` jika sudah tidak dipakai.
6. Tambah pengujian: admin biasa harus ditolak, Super Admin berhasil.

Polanya selalu: **Controller tipis → Service berisi aturan → Model berisi query**.

---

## 7. Catatan keamanan tambahan

- `Auth::authenticate()` menolak token kedaluwarsa & akun terhapus.
- `App::guardOrigin()` menolak origin yang tidak terdaftar (CSRF lintas domain).
- `RateLimiter` membatasi percobaan login (20/IP & 5/user per 15 menit).
- Semua query memakai prepared statement; `Security::sanitize()` dipakai untuk teks.
- Header `X-Content-Type-Options`, `Referrer-Policy`, CSP dikirim oleh `Response`.

Yang **tidak** bisa dilakukan siapa pun (termasuk kami) dengan MVC:
mencegah user membuka DevTools. Itu sifat browser. Yang bisa dicegah adalah
**perubahan itu berdampak pada data/skor** — dan itu sudah ditangani di server.
