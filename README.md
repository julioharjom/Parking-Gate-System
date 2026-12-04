# KTM-Gate — Sistem Kontrol Akses Gerbang & Monitoring

Sistem parkir gerbang kampus berbasis web (PHP murni tanpa framework) untuk **Telkom University Surabaya**, sesuai desain UI "UI PARKING GATE": kontrol akses gerbang otomatis berbasis **Kartu Civitas Akademik (KCA / RFID MFRC522)**, dashboard monitoring real-time, tema **light & dark**, integrasi **ESP32 + RFID-MFRC522 + servo + buzzer** (**tanpa modul LED, tanpa sensor IR**), serta **pemindaian kartu via kamera laptop** (QR).

> **Versi 1.2.3** — bisa dijalankan di **localhost** (XAMPP *atau* tanpa Apache sama sekali via `php -S`), siap **push ke GitHub**, dan siap **deploy ke Railway** (MySQL / SQLite). Modul LED & sensor IR dihapus dari firmware; buzzer kini **bernada** (dukungan tipe AKTIF & PASIF lewat `BUZZER_AKTIF`) — naik = berhasil, 3x pendek = ditolak; palang menutup otomatis via timer.
>
> **Perbaikan v1.2.3:** (1) contoh `SERVER_URL` firmware kini **benar-benar cocok** untuk instalasi XAMPP `C:\xampp\htdocs\ktm-gate-v1.2.0` (port 80, tanpa `:8080`) — penyebab utama gejala "HTTP -1 / server tidak merespons" dan **palang tidak merespons** saat tombol Buka/Tutup di dashboard diklik; (2) firmware mencetak `Server API:` saat boot dan **diagnostik `[NET]`** di Serial Monitor (HTTP -1 = koneksi gagal, HTTP 404 = URL/folder salah, HTTP 401 = API key beda) sehingga masalah jaringan langsung terlihat; (3) daftar di dashboard hanya di-render ulang **bila data berubah** — menghilangkan efek berkedip/"looping" tiap 3 detik.
>
> **Perbaikan v1.2.2:** (1) modal "Hapus Pengguna" yang *selalu tampil* & memblokir halaman Data Pengguna — penyebab atribut `hidden` ditimpa CSS — kini benar; (2) daftar pengguna tidak lagi **terduplikasi** (looping) saat satu orang punya lebih dari satu kendaraan — semua kendaraannya kini tampil dalam satu baris; (3) tombol Buka/Tutup Palang kini memberi peringatan jelas bila modul ESP32 sedang offline; (4) perintah palang basi (>90 detik) otomatis dibuang agar tidak diputar ulang saat modul tersambung kembali; (5) contoh `SERVER_URL` firmware disesuaikan untuk XAMPP (port 80 + nama folder htdocs).

---

## Daftar Isi

1. [Fitur](#1-fitur)
2. [Struktur Proyek](#2-struktur-proyek)
3. [Persyaratan Server](#3-persyaratan-server)
4. [Jalankan di Lokalhost — Cepat (php -S, tanpa Apache)](#4-jalankan-di-lokalhost--cepat-php-s-tanpa-apache)
5. [Instalasi XAMPP (Apache + MySQL)](#5-instalasi-xampp-apache--mysql)
6. [Push ke GitHub](#6-push-ke-github)
7. [Deploy ke Railway](#7-deploy-ke-railway)
8. [Akun Login Default](#8-akun-login-default)
9. [Integrasi Modul ESP32 (RFID, Servo, Buzzer — tanpa LED & IR)](#9-integrasi-modul-esp32-rfid-servo-buzzer--tanpa-led--ir)
10. [Kamera Laptop untuk Scan Kartu (QR)](#10-kamera-laptop-untuk-scan-kartu-qr)
11. [Uji Sistem Tanpa Hardware (curl)](#11-uji-sistem-tanpa-hardware-curl)
12. [Pemakaian Sehari-hari](#12-pemakaian-sehari-hari)
13. [Keamanan Produksi](#13-keamanan-produksi)
14. [Troubleshooting](#14-troubleshooting)

---

## 1. Fitur

| Modul | Keterangan |
|---|---|
| **Login & Akun** | Login petugas/admin, "ingat sesi", lupa & reset password, auto-logout idle (default 15 menit), CSRF + bcrypt. |
| **Dashboard** | Statistik hari ini (total akses, berhasil, ditolak, kendaraan), chart per jam, status 4 perangkat, aktivitas terbaru, status + kontrol palang manual (Buka/Tutup), log perangkat — semua real-time (polling 3 dtk). |
| **Data Pengguna & Kendaraan** | CRUD civitas + kartu KCA (UID RFID) + kendaraan, pencarian & filter (peran/status/jenis), paginasi, **QR per kartu** (cetak & tempel di kartu). |
| **Live Monitoring** | Kamera laptop (getUserMedia) atau IP camera, **scan QR kartu** (BarcodeDetector + fallback jsQR, offline), overlay hasil, **foto dokumentasi otomatis**, log akses real-time, kontrol palang. |
| **Riwayat Akses** | Filter periode/status/metode, detail per akses (kartu, kendaraan, durasi validasi, foto), **Unduh Bukti Akses** (cetak/PDF) & **Export CSV**. |
| **Pengaturan** | Profil sistem & mode validasi, konfigurasi kamera (webcam/IP), **konfigurasi RFID/ESP32 (API key + Uji Koneksi)**, notifikasi, keamanan (password, auto-logout, mode darurat). |
| **API ESP32** | `verify` (tap kartu), `poll` (perintah palang), `executed`, `heartbeat` (status perangkat), `log` — state-less, API key, format JSON/teks. |
| **Firmware ESP32** | Sketch Arduino lengkap: MFRC522, servo palang (auto-tutup timer 6 dtk), **buzzer bernada** (`tone()` — tipe PASIF; fallback HIGH/LOW untuk tipe AKTIF via `BUZZER_AKTIF`), WiFi, endpoint `/ping`, dukungan HTTPS (untuk server Railway). **Tanpa modul LED & tanpa sensor IR.** |
| **Tema** | Light & dark dengan toggle (tersimpan di localStorage, mengikuti preferensi OS). Desain sesuai mock-up: navy gelap, aksen biru `#2563EB`, hijau `#10B981`, merah `#EF4444`. |
| **Deployment** | Jalan di localhost (XAMPP / Laragon / `php -S`), siap repo GitHub (`.gitignore` rapi), siap Railway (Procfile + `start.sh` + auto-deteksi MySQL Railway). |

## 2. Struktur Proyek

```
ktm-gate/
├── index.php                 # redirect → dashboard/login
├── login.php                 # login + lupa password + reset password
├── logout.php
├── install.php               # installer web (jalankan SEKALI)
├── dashboard.php             # dashboard monitoring
├── monitoring.php            # live monitoring + scan kamera
├── pengguna.php              # data pengguna & kendaraan (CRUD)
├── riwayat.php               # riwayat akses + detail
├── bukti.php                 # bukti akses (cetak / simpan PDF)
├── pengaturan.php            # pengaturan (5 tab)
├── router.php                # router php -S: blokir file sensitif (localhost & Railway)
├── start.sh                  # start server (php -S) — dipakai lokal & Railway
├── Procfile                  # Railway/Heroku → jalankan start.sh
├── composer.json             # menandai ekstensi PHP untuk build Railway (Nixpacks)
├── .gitignore                # config lokal, DB SQLite, foto runtime — tidak ikut commit
├── .htaccess                 # keamanan dasar Apache (XAMPP/Laragon)
├── api/
│   ├── esp32.php             # ← endpoint untuk modul ESP32
│   ├── web.php               # endpoint AJAX halaman web
│   └── export.php            # export CSV
├── includes/
│   ├── config.php            # konfigurasi utama (DB, env var Railway, dll.)
│   ├── config.local.php      # ditulis install.php (TIDAK di-commit)
│   ├── functions.php         # helper + logika akses gerbang
│   ├── auth.php              # sesi, login, CSRF, reset password
│   ├── icons.php             # 77 ikon SVG Material Symbols (offline)
│   ├── header.php / footer.php
├── assets/
│   ├── css/style.css         # design system light & dark
│   ├── js/ (app, dashboard, monitoring, pengguna, pengaturan, ikon)
│   ├── js/lib/jsQR.js        # dekoder QR (offline)
│   ├── js/lib/qrcode.js      # generator QR (offline)
│   └── img/favicon.svg
├── database/
│   ├── ktm_gate.sql          # skema MySQL + data awal (import manual)
│   └── ktm_gate.sqlite       # file DB SQLite (dibuat installer, TIDAK di-commit)
├── uploads/                  # foto dokumentasi & foto kendaraan (TIDAK di-commit)
├── esp32/
│   └── ktm_gate_esp32/
│       └── ktm_gate_esp32.ino   # firmware Arduino ESP32 (tanpa LED)
└── docs/screenshot/          # tangkapan layar UI
```

## 3. Persyaratan Server

- **PHP 8.0+** (disarankan 8.x; 7.4 masih didukung) dengan ekstensi: `pdo_mysql` **atau** `pdo_sqlite`, `mbstring`, `openssl`, `session`, `json`.
- **MySQL/MariaDB** untuk produksi — **atau tanpa server DB sama sekali** (mode SQLite, cocok demo/prototype).
- Server web **tidak wajib**: bisa Apache (`.htaccess` disertakan), nginx, atau langsung **`php -S`** lewat `start.sh` / `router.php`.
- Browser modern (Chrome/Edge disarankan — deteksi QR native; Firefox/Safari tetap didukung lewat jsQR).
- **Kamera & ESP32 harus satu jaringan dengan server web** (untuk Railway: kamera cukup akses domain HTTPS publik; ESP32 mengakses domain Railway langsung — lihat bagian 9).

## 4. Jalankan di Lokalhost — Cepat (php -S, tanpa Apache)

Cara tercepat: cukup PHP terpasang di komputer (tidak perlu XAMPP/Apache/MySQL).

**Windows**
1. Unduh PHP (mis. dari windows.php.net) atau pakai PHP bawaan Laragon — pastikan `php` masuk PATH.
2. Buka terminal di folder proyek:
   ```powershell
   bash start.sh           # kalau punya Git Bash
   php -S localhost:8080 router.php     # cara langsung tanpa bash
   ```
3. Buka browser: **http://localhost:8080** → diarahkan ke `install.php`.
4. Pilih **SQLite** (tanpa konfigurasi apa pun) → isi akun admin → catat **API key** → selesai.

**Linux / macOS**
```bash
cd ktm-gate
bash start.sh            # server jalan di http://localhost:8080 (8 worker)
```

> `start.sh` otomatis memakai `router.php` yang **memblokir akses file sensitif** (database SQLite, `config.local.php`, folder `includes/`), karena server bawaan PHP tidak membaca `.htaccess`.
> Untuk port lain: `PORT=3000 bash start.sh`. Untuk jumlah worker berbeda: `PHP_CLI_SERVER_WORKERS=4 bash start.sh`.
> Kamera laptop (getUserMedia) hanya aktif di `localhost` atau HTTPS — kondisi sudah terpenuhi di sini.

## 5. Instalasi XAMPP (Apache + MySQL)

1. Pasang XAMPP (Apache + MySQL). Jalankan **Apache** dan **MySQL**.
2. Salin seluruh folder `ktm-gate/` ke folder web server:
   - Windows: `C:\xampp\htdocs\ktm-gate`
   - Linux: `/opt/lampp/htdocs/ktm-gate`
3. Buka browser: `http://localhost/ktm-gate/` → otomatis diarahkan ke **install.php**.
4. Pilih mode:
   - **SQLite** — tanpa konfigurasi apa pun (paling cepat untuk uji coba), atau
   - **MySQL/MariaDB** — isi host `localhost`, user `root`, password MySQL Anda (biasanya kosong di XAMPP), nama DB `ktm_gate` (dibuat otomatis).
5. Isi akun admin (username, email, password minimal 8 karakter). **Catat API key** yang tampil di layar akhir — dipakai firmware ESP32.
6. Klik **Masuk ke Dashboard**. Selesai!

Instalasi manual (MySQL tanpa installer web) tetap didukung — sama seperti berikut:

1. Buat database: `CREATE DATABASE ktm_gate CHARACTER SET utf8mb4;` lalu import `database/ktm_gate.sql`.
2. Buat `includes/config.local.php` (tidak di-commit):
   ```php
   <?php
   define('DB_DRIVER', 'mysql');
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'ktm_gate');
   define('DB_USER', 'ktmgate');
   define('DB_PASS', 'rahasia-kuat');
   define('ESP32_API_KEY', 'ganti-dengan-kunci-acak-panjang');
   ```
3. Pastikan folder `uploads/` dapat ditulis server (`chmod 775 uploads` di Linux).

## 6. Push ke GitHub

Repo ini sudah **siap commit**: `.gitignore` memastikan file berikut **tidak pernah ikut ter-push**:

| Tidak di-commit | Alasan |
|---|---|
| `includes/config.local.php` | Berisi kredensial database & API key pribadi |
| `database/ktm_gate.sqlite` | DB lokal hasil installer |
| `uploads/dokumentasi/*` | Foto hasil runtime |
| `*.log`, `.DS_Store`, `.idea/`, dll. | Sampah lokal/editor |

Langkah (ganti `username` & nama repo Anda):

```bash
cd ktm-gate
git init
git add .
git commit -m "KTM-Gate v1.2.3: SERVER_URL XAMPP benar, diagnostik [NET] firmware, dashboard tanpa kedip"
# Buat repo kosong di github.com dulu (tanpa README), lalu:
git branch -M main
git remote add origin https://github.com/username/ktm-gate.git
git push -u origin main
```

> Jangan lupa ganti `WIFI_SSID`/`WIFI_PASS` default di firmware bila itu data sensitif — `SERVER_URL` boleh ikut ter-commit (alamat publik), sedangkan `API_KEY` di firmware sebaiknya diisi setelah deploy lewat Pengaturan web, atau diganti tiap periode.

## 7. Deploy ke Railway

Railway membangun proyek lewat **`Dockerfile`** (PHP 8.3 + `pdo_mysql`, dipilih di `railway.json`), lalu menjalankan **`bash start.sh`** yang men-serving proyek dengan `php -S 0.0.0.0:$PORT router.php`. Health check di `/health.php`. Langkah lengkap: lihat **DEPLOY.md**.

### 7.1 Langkah deploy

1. Push kode ke GitHub (bagian 6).
2. Di Railway: **New Project → Deploy from GitHub repo** → pilih repo `ktm-gate`.
3. (Disarankan) Tambahkan service **MySQL**: **New → Database → Add MySQL**. Railway otomatis menyuntikkan variabel `MYSQLHOST`, `MYSQLPORT`, `MYSQLUSER`, `MYSQLPASSWORD`, `MYSQLDATABASE` ke service web.
   - Tanpa service MySQL pun bisa — aplikasi default memakai **SQLite** (data di filesystem container, hilang saat redeploy tanpa volume — lihat 7.3).
4. Buka domain publik Railway (tab **Settings → Networking → Generate Domain**, mis. `https://ktm-gate-production.up.railway.app`).
5. Domain menampilkan **installer** (mode SQLite) **atau form MySQL yang sudah terisi otomatis** (bila service MySQL ditambahkan). Isi akun admin → **Pasang Sekarang**.
6. Login → selesai. Simpan domain Railway untuk dipakai ESP32 (bagian 9).

### 7.2 Variabel lingkungan yang dikenali

Konfigurasi tanpa mengubah kode — prioritas: `config.local.php` > ENV > default.

| Variabel | Efek |
|---|---|
| `MYSQLHOST` + `MYSQLDATABASE` (+ `MYSQLPORT`, `MYSQLUSER`, `MYSQLPASSWORD`) | **Auto-deteksi**: aplikasi otomatis memakai MySQL Railway (dari service MySQL yang ditambahkan). |
| `KTMGATE_DB_DRIVER` | `mysql` / `sqlite` manual. |
| `KTMGATE_DB_HOST` / `KTMGATE_DB_PORT` / `KTMGATE_DB_NAME` / `KTMGATE_DB_USER` / `KTMGATE_DB_PASS` | Koneksi MySQL manual (mis. ke server kampus / cloud lain). |
| `KTMGATE_DB_SQLITE_PATH` | Lokasi file SQLite — arahkan ke volume agar data permanen (mis. `/data/ktm_gate.sqlite`). |
| `KTMGATE_UPLOAD_DIR` | Lokasi folder uploads — arahkan ke volume agar foto permanen (mis. `/data/uploads`). |
| `KTMGATE_API_KEY` | API key ESP32 tanpa lewat installer (disimpan `config.local.php` pun tetap menimpa). |
| `PORT` | Diisi Railway otomatis — dipakai `start.sh`. |

### 7.3 SQLite + volume (alternatif tanpa MySQL)

1. Di service web: **Settings → Volumes → New Volume**, mount ke path `/data`.
2. Tambahkan variabel service:
   `KTMGATE_DB_SQLITE_PATH=/data/ktm_gate.sqlite` dan `KTMGATE_UPLOAD_DIR=/data/uploads`.
3. Jalankan installer sekali → data & foto tersimpan permanen di volume.

### 7.4 Catatan Railway

- **HTTPS otomatis** di domain `*.up.railway.app` — kamera laptop (getUserMedia) langsung berfungsi dari mana saja.
- **ESP32** dapat memanggil domain Railway langsung (firmware sudah mendukung HTTPS — lihat bagian 9.2).
- **Redeploy tanpa volume** menghapus: `config.local.php` hasil installer, DB SQLite, foto uploads — variabel ENV (bagian 7.2) tetap aman.
- Start command diatur di `railway.json` (`bash start.sh`); `Procfile` dipertahankan hanya sebagai cadangan.
- Biaya: paket hobby/basis Railway mencakup app kecil seperti ini; service MySQL masuk kuota volume.

## 8. Akun Login Default

| Peran | Username | Email | Password |
|---|---|---|---|
| Admin | `admin` | admin.keamanan@telkomuniversity.ac.id | `Admin#2026` (atau yang Anda isi di installer) |
| Petugas | `petugas` | petugas.keamanan@telkomuniversity.ac.id | `Petugas#2026` |

> **Segera ganti password** (Pengaturan → Keamanan → Ubah Password) dan hapus akun contoh bila tidak dipakai. Hapus juga `install.php` setelah instalasi (di Railway biarkan saja — installer menolak dijalankan ulang bila sistem sudah terpasang).

## 9. Integrasi Modul ESP32 (RFID, Servo, Buzzer — tanpa LED & IR)

### 9.1 Perangkat & Pemasangan (ESP32 DevKit v1)

```
MFRC522 (RC522)        ESP32
─────────────          ─────────
SDA/SS          →      GPIO 5
SCK             →      GPIO 18
MOSI            →      GPIO 23
MISO            →      GPIO 19
RST             →      GPIO 21
3.3V            →      3V3
GND             →      GND

Servo (SG90/MG996R)   sinyal → GPIO 13   (VCC 5V eksternal ≥2A, GND disatukan)
Buzzer                →      GPIO 25  (AKTIF atau PASIF — atur `BUZZER_AKTIF`
                                di sketch; PASIF memberi nada berbeda via tone())

(TIDAK ADA LED & TIDAK ADA sensor IR — indikator cukup buzzer;
 palang menutup otomatis lewat timer 6 dtk.)
```

> Nomor pin mengikuti konstanta `PIN_*` di atas sketch — sesuaikan bila kabel Anda berbeda.
> Catu daya servo **disarankan terpisah** (5V eksternal) dengan ground disatukan ke ESP32 — mencegah ESP32 restart saat servo bergerak.

### 9.2 Firmware

1. Buka `esp32/ktm_gate_esp32/ktm_gate_esp32.ino` di **Arduino IDE** (papan: *ESP32 Dev Module*).
2. Pasang library lewat Library Manager:
   - **MFRC522** (by GithubCommunity)
   - **ESP32Servo**
   (WiFi/HTTPClient/WebServer sudah termasuk ESP32 core.)
3. Edit konstanta di bagian atas sketch:
   ```cpp
   const char* WIFI_SSID  = "nama-wifi-kampus";
   const char* WIFI_PASS  = "password-wifi";
   // Contoh alamat server — pilih sesuai tempat aplikasi berjalan:
   //   XAMPP        : "http://192.168.1.50/ktm-gate/api/esp32.php"
   //   php -S lokal : "http://localhost:8080/api/esp32.php"   (ESP32 & laptop satu jaringan → pakai IP laptop)
   //   Railway      : "https://ktm-gate-anda.up.railway.app/api/esp32.php"
   const char* SERVER_URL = "http://192.168.1.50/ktm-gate/api/esp32.php";
   const char* API_KEY   = "ktmgate-xxxx";  // SAMAKAN dgn Pengaturan > RFID/ESP32
   ```
   Firmware otomatis memakai **HTTPS** (WiFiClientSecure) bila `SERVER_URL` diawali `https://` — koneksi tetap terenkripsi TLS, verifikasi sertifikat dilewati agar tidak perlu memasang root CA di firmware.
4. Upload → buka Serial Monitor 115200 baud. Modul menampilkan IP-nya, mis. `192.168.1.77`.
5. Buka web **Pengaturan → Konfigurasi RFID/ESP32**: IP ESP32 muncul otomatis setelah heartbeat; klik **Uji Koneksi** untuk ping `http://<ip-esp32>/ping`.

### 9.3 Alur Kerja

```
Tap kartu → MFRC522 baca UID → POST api/esp32.php?aksi=verify
   ├─ GRANTED → nada naik E6→G6 (buzzer) + servo BUKA (auto-tutup 6 dtk, timer)
   └─ DENIED   → 3x nada pendek, palang tetap tertutup

Dashboard (tombol Buka/Tutup Palang) → gate_commands → ESP32 POLL tiap 1 dtk → eksekusi → aksi=executed
ESP32 → heartbeat tiap 10 dtk → Status Sistem di Dashboard (RFID/Servo/Camera/DB)
Scan QR via kamera laptop → api/web.php?aksi=scan → jalur yang sama → buka palang
```

### 9.4 Endpoint API (untuk integrasi lain)

| Aksi | Metode | Parameter | Balasan teks |
|---|---|---|---|
| `verify` | POST | `uid` | `GRANTED;Nama;NIM;Pelat;Jenis` / `DENIED;Nama;Alasan` |
| `poll` | POST/GET | — | `OPEN;id` / `CLOSE;id` / `NONE` |
| `executed` | POST | `id`, `servo_state` | `OK` |
| `heartbeat` | POST | `ip,rfid_ok,servo,fw` | `OK` |
| `log` | GET | `limit` | baris `HH:MM:SS\|Nama\|Pelat\|STATUS` |

Semua permintaan wajib mengirim header `X-Api-Key: <kunci>` (atau `?key=`). Tambahkan `&format=text` untuk balasan teks (JSON jika tanpa parameter ini). Untuk server Railway, cukup ganti `http://localhost:8080` dengan domain `https://...up.railway.app` Anda.

## 10. Kamera Laptop untuk Scan Kartu (QR)

> **v1.2.4 — Kamera = validasi foto, bukan metode akses.** Metode akses hanya **KCA (RFID)** (dan *Manual* untuk input petugas). Setiap kartu yang di-tap pada reader membuat kamera **langsung memotret pengguna**; foto otomatis menjadi **Lampiran** pada log akses. Di tabel *Aktivitas Akses* & *Riwayat Akses*, kolom **Lampiran** berisi tombol ⋮ → **Tampilkan detail** (foto + seluruh data akses). Agar foto terambil, halaman **Live Monitoring** harus terbuka dengan kamera aktif (mode Webcam Laptop). Pop-up notifikasi otomatis dihapus (cukup titik merah & panel lonceng), dan grafik *Aktivitas Akses* kini menampilkan distribusi **24 jam (00:00–23:00)**.

Kamera laptop dipakai sebagai **kamera monitoring + pengambil foto validasi**, dan (opsional) pembaca QR kartu:

1. Halaman **Live Monitoring** → klik **Aktifkan Kamera** → beri izin kamera di browser.
2. Setiap kartu KCA memiliki **QR berisi UID**-nya: halaman *Data Pengguna* → ikon QR di kolom aksi → **Cetak Kartu** → tempel QR di kartu fisik.
3. Arahkan QR ke kamera → sistem otomatis validasi (dicatat sebagai **KCA (RFID)**, sumber `qr-web`), overlay hijau/merah muncul, **palang terbuka otomatis** (mode Otomatis), dan frame kamera disimpan sebagai lampiran foto.
4. Kamera mati/bukan HTTPS? Gunakan **Input Kartu Manual** di bawah video (ketik/scan-gun UID).

**Syarat izin kamera (getUserMedia):** halaman harus dibuka via **`localhost`** atau **HTTPS** — di Railway otomatis terpenuhi (domain `*.up.railway.app` sudah HTTPS). Bila server lokal diakses lewat IP (mis. `http://192.168.1.50`), browser akan memblokir kamera — solusinya: akses dari laptop yang sama dengan server (`localhost`), pasang HTTPS, atau pakai **Input Kartu Manual** / hardware scanner USB (keyboard-wedge).

Deteksi QR memakai **BarcodeDetector** native bila tersedia (Chrome/Edge), fallback ke **jsQR** yang sudah di-embed — tidak butuh internet.

Mode **IP Camera** (Pengaturan → Kamera): isi URL stream **MJPEG** (mis. `http://192.168.1.10:8080/video` — didukung banyak IP cam & ESP32-CAM) untuk menampilkan CCTV di Live Monitoring. Catatan: browser **tidak bisa** memutar **RTSP** langsung — gunakan konverter bila ingin tampilan RTSP; nilai URL RTSP di pengaturan disimpan sebagai data referensi.

## 11. Uji Sistem Tanpa Hardware (curl)

Simulasi **tap kartu** dari ESP32 (Linux/Mac/Git-Bash) — server lokal `php -S` maupun domain Railway:

```bash
KEY="ganti-dengan-api-key"
BASE="http://localhost:8080/api/esp32.php"     # Railway: BASE="https://ktm-gate-anda.up.railway.app/api/esp32.php"

# kartu terdaftar (Rahmad Radhifan — L 1432 AB)
curl -X POST "$BASE?aksi=verify&format=text" \
     -H "X-Api-Key: $KEY" -d "uid=E2-80-11-90-4A"
# → GRANTED;Rahmad Radhifan;1104230011;L 1432 AB;mobil

# kartu tak terdaftar
curl -X POST "$BASE?aksi=verify&format=text" \
     -H "X-Api-Key: $KEY" -d "uid=AA-BB-CC-DD-EE"
# → DENIED;Pengguna Tidak Terdaftar;Kartu tidak terdaftar

# heartbeat (status perangkat di dashboard jadi online)
curl -X POST "$BASE?aksi=heartbeat" \
     -H "X-Api-Key: $KEY" \
     -d "ip=192.168.1.77&rfid_ok=1&servo=tertutup&fw=1.2.3"

# ambil perintah palang (cek hasil tombol Buka Palang di dashboard)
curl -X POST "$BASE?aksi=poll&format=text" \
     -H "X-Api-Key: $KEY"
```

API key salah → HTTP 401 `UNAUTHORIZED`. Setelah `verify` GRANTED, perintah `OPEN` otomatis masuk antrean — `poll` akan mengembalikannya (inilah yang dibaca ESP32).

## 12. Pemakaian Sehari-hari

- **Pergantian shift:** login petugas → sesi berakhir otomatis 15 menit tanpa aktivitas (diatur di Pengaturan → Keamanan).
- **Kartu baru:** Data Pengguna → Tambah Pengguna → tap kartu di reader lalu klik **Ambil dari Reader** → simpan → cetak QR.
- **Kartu hilang/di-salahgunakan:** ubah Status Kartu menjadi **Diblokir** — tap berikutnya ditolak, riwayat tetap terekam.
- **Bukti akses untuk laporan:** Riwayat Akses → Detail → **Unduh Bukti Akses** (cetak/simpan PDF) atau **Unduh CSV** untuk rekap.
- **Mode darurat (kartu ditolak semua):** Pengaturan → Keamanan → matikan *Aktifkan Akses Gerbang*.

## 13. Keamanan Produksi

1. **HTTPS** wajib bila diakses dari perangkat lain (juga membuka izin kamera) — otomatis di Railway.
2. Buat user MySQL khusus: `CREATE USER 'ktmgate'@'localhost' IDENTIFIED BY '...'; GRANT ALL ON ktm_gate.* TO 'ktmgate'@'localhost';`
3. Hapus `install.php` setelah instalasi (di Railway aman dibiarkan); `includes/` & `database/` sudah dilindungi `.htaccess` (Apache) **dan** `router.php` (php -S / Railway).
4. Ganti **API key ESP32** berkala (Pengaturan → RFID/ESP32) — sesuaikan firmware.
5. Backup rutin: `database/ktm_gate.sqlite` atau `mysqldump ktm_gate`, plus folder `uploads/`. (Di Railway: gunakan service MySQL / volume — backup otomatis Railway.)
6. Password akun: bcrypt otomatis; sesi: HttpOnly + SameSite; form: token CSRF.
7. Folder `uploads/`: eksekusi PHP dimatikan lewat `.htaccess` (Apache).
8. **Jangan pernah commit** `includes/config.local.php` / `database/ktm_gate.sqlite` — `.gitignore` sudah menjaga, jangan di-`git add -f`.

## 14. Troubleshooting

| Gejala | Penyebab & Solusi |
|---|---|
| "Kesalahan koneksi database" saat buka web | Belum menjalankan installer → buka `install.php`. Bila MySQL: cek layanan berjalan & kredensial benar. |
| `php -S` tidak jalan / "php not found" | PHP belum ada di PATH — cek `php -v`; Windows: unduh PHP atau pakai Laragon. |
| Kamera tidak muncul / izin ditolak | Halaman harus `localhost` atau HTTPS (Railway sudah HTTPS); izinkan kamera di ikon address bar; pastikan tidak dipakai aplikasi lain (Zoom/dll). |
| Scan QR tidak mendeteksi | Pastikan pencahayaan cukup & QR fokus; coba Chrome/Edge (native detector); QR harus berisi UID persis (contoh `E2-80-11-90-4A`). |
| ESP32 selalu `UNAUTHORIZED` (401) | `API_KEY` di firmware ≠ Pengaturan → RFID/ESP32 di web. Salin persis. |
| ESP32 tidak konek server | Cek WiFi sama; `SERVER_URL` benar (termasuk folder `/ktm-gate/` bila di XAMPP); uji dari laptop: `curl "$BASE?aksi=poll&format=text&key=..."`; cek firewall. |
| ESP32 tidak bisa konek Railway (https) | Pastikan `SERVER_URL` diawali `https://` dan pakai domain `*.up.railway.app` lengkap; firmware sudah otomatis TLS. Cek juga kuota/plan Railway aktif. |
| Dashboard "RFID Reader Offline" | Modul belum kirim heartbeat 10 dtk terakhir — cek Serial Monitor ESP32 / koneksi listrik. |
| Palang tidak bergerak | Cek catu daya servo 5V eksternal; derajat `SERVO_TUTUP/BUKA` mungkin perlu penyesuaian (0/90); GND servo & ESP32 harus tersambung. |
| Buzzer berbunyi tapi nadanya tidak berbeda | Buzzer Anda tipe **AKTIF** (osilator internal, satu nada) — set `BUZZER_AKTIF = true` di sketch, atau ganti ke buzzer **PASIF** untuk memakai nada. |
| Tombol Buka Palang tidak bereaksi | Perintah masuk antrean & dieksekusi saat ESP32 `poll` (maks 1 dtk). Bila ESP32 offline, perintah menunggu — cek status modul. |
| Kartu terbaca tapi selalu DENIED | Cek kartu terdaftar di Data Pengguna, status kartu *Aktif*, dan *Aktifkan Akses Gerbang* menyala. |
| Data di Railway hilang setelah redeploy | Filesystem container ephemeral — tambahkan service MySQL (recommended) atau volume + `KTMGATE_DB_SQLITE_PATH` (bagian 7.2–7.3). |
| Halaman putih / error 500 | Aktifkan debug: `includes/config.php` → `ini_set('display_errors','1')`, lalu lihat pesan error. |

---

© 2026 Telkom University Surabaya — KTM-Gate v1.2.3. Dibuat dengan PHP, CSS, JS murni (tanpa framework) + firmware Arduino ESP32 (tanpa LED & tanpa IR, buzzer bernada).
