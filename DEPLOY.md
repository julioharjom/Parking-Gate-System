# Panduan Deploy KTM-Gate: GitHub → Railway

## A. Upload ke GitHub

1. Buat repo kosong di https://github.com/new (nama mis. `ktm-gate`, **jangan** centang README/.gitignore). Pilih **Private** bila perlu.
2. Di terminal, dari dalam folder proyek:
   ```bash
   git init
   git add .
   git status        # pastikan TIDAK ada config.local.php, *.sqlite, foto uploads
   git commit -m "KTM-Gate v1.2.3 siap deploy Railway"
   git branch -M main
   git remote add origin https://github.com/USERNAME/ktm-gate.git
   git push -u origin main
   ```
3. Login GitHub saat diminta (gunakan Personal Access Token sebagai password, atau `gh auth login`).

## B. Deploy ke Railway

1. https://railway.com → **New Project → Deploy from GitHub repo** → pilih `ktm-gate`.
   Railway otomatis memakai `Dockerfile` + `railway.json` (start: `bash start.sh`, health check: `/health.php`).
2. Pilih **salah satu** database:

   **Opsi A — MySQL (disarankan)**
   - Di project: **New → Database → Add MySQL**.
   - Di service **web → Variables**, tambahkan (Reference Variable dari service MySQL):
     `MYSQLHOST`, `MYSQLPORT`, `MYSQLUSER`, `MYSQLPASSWORD`, `MYSQLDATABASE`
     (contoh nilai: `${{MySQL.MYSQLHOST}}`).
   - Foto dokumentasi tetap butuh Volume (lihat Opsi B langkah 1 & `KTMGATE_UPLOAD_DIR`).

   **Opsi B — SQLite + Volume**
   - Service web → **Settings → Volumes → New Volume**, mount path `/data`.
   - Variables:
     ```
     KTMGATE_DB_DRIVER=sqlite
     KTMGATE_DB_SQLITE_PATH=/data/ktm_gate.sqlite
     KTMGATE_UPLOAD_DIR=/data/uploads
     ```
3. Tambahkan variabel API key ESP32 (string acak panjang):
   `KTMGATE_API_KEY=<isi-acak>`  (buat dengan `openssl rand -hex 16`).
4. **Settings → Networking → Generate Domain** → dapat `https://xxx.up.railway.app`.
5. Buka domain tersebut → halaman **installer** muncul → isi akun admin → **Pasang Sekarang**.
6. Login, lalu **ganti password** akun `admin` dan `petugas` (Pengaturan → Keamanan).

## C. Sambungkan ESP32

Di `esp32/ktm_gate_esp32/ktm_gate_esp32.ino` isi:
```cpp
const char* WIFI_SSID  = "WiFi Anda";
const char* WIFI_PASS  = "password WiFi";
const char* SERVER_URL = "https://xxx.up.railway.app/api/esp32.php";
const char* API_KEY    = "<sama dengan KTMGATE_API_KEY>";
```
Upload ke ESP32, buka Serial Monitor (diagnostik `[NET]`: HTTP 200 = OK, 401 = API key beda, 404 = URL salah).
**Jangan commit** WiFi/API key asli ke GitHub.

## D. Update berikutnya
```bash
git add . && git commit -m "pesan" && git push
```
Railway otomatis build & deploy ulang. Data aman selama memakai MySQL / Volume.

## Troubleshooting
| Gejala | Solusi |
|---|---|
| Deploy gagal health check | Cek tab Deploy Logs; pastikan `health.php` ada & build selesai |
| Data/foto hilang setelah redeploy | Volume belum dipasang / `KTMGATE_*` belum diisi |
| "Kesalahan koneksi database" | Periksa variabel `MYSQL*` atau path SQLite di `/data` |
| Installer muncul lagi | DB baru/kosong — pastikan memakai DB/Volume yang sama |
