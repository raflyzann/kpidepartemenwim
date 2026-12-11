# PANDUAN LENGKAP MIGRASI DARI GOOGLE APPS SCRIPT KE CPANEL MYSQL

Selamat! Seluruh berkas backend MySQL untuk menggantikan Google Apps Script (`code.gs`) telah selesai dibuat di folder:
`backend-cpanel/`

---

## DAFTAR BERKAS DI FOLDER `backend-cpanel/`

1. **`schema.sql`** : Struktur tabel database relasional MySQL lengkap dengan index, charset `utf8mb4`, dan seed akun default.
2. **`config.php`** : Konfigurasi koneksi database PDO MySQL, CORS header, dan direktori penyimpanan file LPJ.
3. **`helpers.php`** : Fungsi pembantu (validasi password lama & baru, sanitasi input, audit log, upload file LPJ ke storage server).
4. **`index.php`** : API Router lengkap yang menangani seluruh aksi (`login`, `getAllData`, `addProker`, `editProker`, `approveProker`, `addRealisasiLog`, `approveRealisasiLog`, `saveEvaluasi`, `addUser`, dll).
5. **`.htaccess`** : Konfigurasi keamanan direktori upload dan rewrite URL.

---

## LANGKAH-LANGKAH DEPLOYMENT DI CPANEL

### Langkah 1: Buat Database & User MySQL di cPanel
1. Masuk ke **cPanel** hosting Anda.
2. Klik menu **MySQL® Databases** (atau **MySQL Database Wizard**).
3. Buat database baru, misalnya: `kpi_wim` (nama penuh akan menjadi `usernamecpanel_kpi_wim`).
4. Buat user MySQL baru, misalnya: `kpi_user` dengan password yang aman.
5. Pada bagian **Add User To Database**, pilih database dan user tersebut, lalu klik **Add**.
6. Centang **ALL PRIVILEGES** lalu klik **Make Changes**.

---

### Langkah 2: Impor Skema Database di phpMyAdmin
1. Kembali ke beranda cPanel, buka **phpMyAdmin**.
2. Pilih database yang baru Anda buat di panel sebelah kiri.
3. Klik tab **Import** di menu atas.
4. Klik **Choose File / Browse**, pilih berkas: `backend-cpanel/schema.sql`.
5. Klik tombol **Import / Go** di bagian bawah.
6. Seluruh tabel (`departemen`, `users`, `user_sessions`, `proker`, `realisasi_log`, `evaluasi`, `notifikasi`, `login_history`, `audit_log`) akan otomatis terbentuk dengan data demo/akun awal.

---

### Langkah 3: Upload Folder Backend ke cPanel File Manager
1. Buka **File Manager** di cPanel.
2. Masuk ke direktori `public_html/` (atau direktori subdomain Anda, misal: `public_html/api/`).
3. Buat folder baru bernama `kpi-api` (sehingga path menjadi `public_html/kpi-api/`).
4. Upload semua berkas dari folder `backend-cpanel/` ke dalam folder tersebut:
   - `config.php`
   - `helpers.php`
   - `index.php`
   - `.htaccess`
5. Buat folder `uploads/lpj/` di dalam folder tersebut dan pastikan permission-nya `755`.

---

### Langkah 4: Sesuaikan Kredensial Database di `config.php`
1. Di File Manager cPanel, klik kanan pada file `config.php`, pilih **Edit**.
2. Sesuaikan nilai variabel berikut dengan data cPanel Anda:
   ```php
   $DB_HOST = 'localhost';
   $DB_NAME = 'usernamecpanel_kpi_wim';  // Ganti dengan nama database Anda
   $DB_USER = 'usernamecpanel_kpi_user'; // Ganti dengan user database Anda
   $DB_PASS = 'PasswordAndaDiCpanel';    // Ganti dengan password yang Anda buat
   ```
3. Klik **Save Changes**.

---

### Langkah 5: Hubungkan Frontend (`index.html`) ke Backend cPanel Anda
Buka file `index.html` di komputer Anda, lalu cari baris **2322**:
```javascript
// Ganti URL Google Apps Script:
const API_URL = "https://script.google.com/macros/s/AKfycbzOU.../exec";

// Menjadi URL endpoint API cPanel Anda:
const API_URL = "https://domainanda.com/kpi-api/index.php";
```

Simpan file `index.html` dan deploy/upload ke GitHub Pages atau hosting cPanel Anda.

---

## AKUN DEFAULT SISTEM
Setelah impor skema dijalankan, akun default yang aktif adalah:
- **Admin**: Email `admin` | Password `Admin@2026`
- **Ketua Dakwah**: Email `dakwah` | Password `Admin@2026`
- **Ketua Kaderisasi**: Email `kaderisasi` | Password `Admin@2026`
*(Password dapat diubah langsung melalui antarmuka pengguna).*
