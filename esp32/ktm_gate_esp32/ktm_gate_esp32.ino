/*
 * ============================================================
 *  KTM-Gate — Firmware Modul Gerbang (ESP32 + MFRC522 + Servo + Buzzer)
 *  Sistem Kontrol Akses Gerbang & Monitoring Tel-U Surabaya
 *
 *  Alur kerja:
 *   1. Kartu KCA (RFID MIFARE) di-tap pada MFRC522.
 *   2. ESP32 mengirim UID ke server:  POST api/esp32.php?aksi=verify
 *      (header X-Api-Key) → balasan "GRANTED;..." atau "DENIED;...".
 *   3. GRANTED → nada naik ceria (buzzer) + servo BUKA,
 *      lalu otomatis TUTUP setelah 6 detik (timer murni — tanpa sensor).
 *      DENIED   → 3x nada pendek, palang tetap tertutup.
 *   4. Setiap 1 detik ESP32 POLL perintah manual dari web
 *      (tombol "Buka/Tutup Palang" di dashboard) → aksi=executed.
 *   5. Setiap 10 detik kirim HEARTBEAT (status RFID, servo, IP)
 *      → tampil di Dashboard "Status Sistem".
 *   6. Endpoint kecil di ESP32:  http://<ip-esp32>/ping  → "KTMGATE-ESP32-OK"
 *      (dipakai tombol "Uji Koneksi" di Pengaturan > RFID/ESP32).
 *
 *  ------------------------------------------------------------
 *  PEMASANGAN (ESP32 DevKit v1, VSPI) — TANPA modul LED, TANPA sensor IR:
 *
 *    MFRC522        ESP32
 *    ----------     -----------
 *    SDA  (SS)  →   GPIO 5
 *    SCK       →   GPIO 18
 *    MOSI      →   GPIO 23
 *    MISO      →   GPIO 19
 *    RST       →   GPIO 21
 *    3.3V      →   3V3
 *    GND       →   GND
 *
 *    Servo SG90/MG996R  → sinyal GPIO 13, VCC 5V eksternal, GND bersama
 *    Buzzer             → GPIO 25   (AKTIF: cukup HIGH/LOW;
 *                                   PASIF: nada berbeda lewat tone())
 *
 *    (Tidak ada LED & tidak ada sensor IR pada pemasangan ini.)
 *
 *    PENTING: catu daya servo sebaiknya terpisah (5V ≥2A) dengan
 *    ground disatukan ke ESP32, agar ESP32 tidak restart saat servo bergerak.
 *    Sesuaikan nomor PIN di bagian "PIN" bila kabel Anda berbeda.
 *  ------------------------------------------------------------
 *  Library (Arduino IDE → Library Manager):
 *    - MFRC522 by GithubCommunity  (v1.4.x+)
 *    - ESP32Servo by Kevin Harrington / John K. Bennett
 *    (WiFi, HTTPClient, WebServer, fungsi tone() sudah bawaan ESP32 core)
 *
 *  Papan: "ESP32 Dev Module". Uji firmware dengan server yang sudah
 *  terinstall (lihat README.md), lalu ganti WIFI_* dan SERVER_URL + API_KEY.
 * ============================================================
 */

#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <WebServer.h>
#include <ESP32Servo.h>
#include <SPI.h>
#include <MFRC522.h>

/* ---------- KONFIGURASI (WAJIB DISESUAIKAN) ---------- */
const char* WIFI_SSID   = "NAMA_WIFI_ANDA";            // SSID WiFi
const char* WIFI_PASS   = "PASSWORD_WIFI_ANDA";        // password WiFi

// Alamat server KTM-Gate (ganti dengan IP/hostname server PHP).
// >>> PENTING: harus menunjuk ke file api/esp32.php di folder yang BENAR-BENAR
// >>> dipakai di htdocs — beserta nomor folder dan TANPA :8080 bila pakai XAMPP.
// Contoh:
//  XAMPP Apache, folder C:\xampp\htdocs\ktm-gate-v1.2.0, IP laptop 192.168.18.54:
//    "http://192.168.18.54/ktm-gate-v1.2.0/api/esp32.php"   <-- port 80 (bawaan XAMPP)
//  php -S 0.0.0.0:8080 dijalankan dari dalam folder proyek:
//    "http://192.168.18.54:8080/api/esp32.php"
//  Deploy Railway (otomatis HTTPS):
//    "https://ktm-gate-anda.up.railway.app/api/esp32.php"
// Cek IP laptop dengan `ipconfig` (adapter Wi-Fi). Kalau folder di htdocs
// diganti namanya, SERVER_URL ikut diganti — jika salah, ESP32 tampak
// "online di serial monitor" tapi palang tidak pernah bergerak.
const char* SERVER_URL  = "https://NAMA-APP.up.railway.app/api/esp32.php";

// Harus SAMA dengan "API Key" di Pengaturan > RFID/ESP32 halaman web.
const char* API_KEY     = "SAMA_DENGAN_KTMGATE_API_KEY";

/* ---------- PIN ---------- */
#define PIN_SS      5     // SDA MFRC522
#define PIN_RST     21    // RST MFRC522
#define PIN_SERVO   13    // sinyal servo palang
#define PIN_BUZZER  25    // buzzer (AKTIF atau PASIF)

/* ---------- TIPE BUZZER (WAJIB DICEK) ----------
 * true  = buzzer AKTIF (punya osilator internal; HIGH = bunyi, satu nada tetap)
 * false = buzzer PASIF (seperti speaker kecil; butuh sinyal tone() → NADA BERBEDA)
 * Semua fungsi bunyi otomatis menyesuaikan — cukup ubah nilai ini. */
const bool BUZZER_AKTIF = false;

/* ---------- PERILAKU GERBANG ---------- */
const int   SERVO_TUTUP    = 0;     // derajat palang tertutup
const int   SERVO_BUKA     = 90;    // derajat palang terbuka
const uint32_t BUKA_OTOMATIS_MS = 6000;  // tutup lagi otomatis setelah 6 detik (timer murni)
const uint32_t POLL_MS     = 1000;  // ambil perintah dari server tiap 1 dtk
const uint32_t HEARTBEAT_MS = 10000; // kirim status perangkat tiap 10 dtk
const uint32_t BLOK_UID_MS = 4000;  // abaikan kartu yang sama dalam 4 dtk (debounce)

/* ---------- OBJEK GLOBAL ---------- */
MFRC522 rfid(PIN_SS, PIN_RST);
Servo palang;
WebServer server(8080);

bool  servoTerbuka   = false;
uint32_t waktuBuka   = 0;       // ms saat palang dibuka
uint32_t pollTerakhir  = 0;
uint32_t hbTerakhir    = 0;
uint32_t tapTerakhirMs = 0;
String tapTerakhirUid  = "";

/* ---------- DIAGNOSTIK JARINGAN ---------- */
int      pollGagalBerturut = 0;   // jumlah permintaan gagal berurutan
uint32_t netCetakTerakhir  = 0;   // batasi baris [NET] → maks. 1x / 10 dtk

/* ============================================================
 *  SETUP
 * ============================================================ */
void setup() {
  Serial.begin(115200);
  delay(300);
  Serial.println("\n=== KTM-Gate :: Modul Gerbang ESP32 v1.2.3 (tanpa LED, tanpa IR) ===");

  pinMode(PIN_BUZZER, OUTPUT);
  digitalWrite(PIN_BUZZER, LOW);

  // servo
  palang.attach(PIN_SERVO, 500, 2400);
  palang.write(SERVO_TUTUP);
  delay(500);

  // RFID
  SPI.begin(18, 19, 23, PIN_SS);   // SCK, MISO, MOSI, SS
  rfid.PCD_Init();
  delay(50);
  byte v = rfid.PCD_ReadRegister(MFRC522::PCD_Register::VersionReg);
  Serial.printf("MFRC522 versi chip: 0x%02X (0x92=V2, 0x91=V1)\n", v);

  // WiFi
  hubungkanWiFi();

  // endpoint kecil di ESP32 (uji koneksi & kontrol darurat)
  server.on("/ping", HTTP_GET, []() {
    server.send(200, "text/plain", "KTMGATE-ESP32-OK");
  });
  server.on("/open", HTTP_GET, []() {
    bukaPalang("web-esp32");
    server.send(200, "text/plain", "OPENED");
  });
  server.on("/close", HTTP_GET, []() {
    tutupPalang("web-esp32");
    server.send(200, "text/plain", "CLOSED");
  });
  server.onNotFound([]() { server.send(404, "text/plain", "KTMGATE-ESP32"); });
  server.begin();

  bunyiSiap();  // tanda modul siap (melodi pendek)
  Serial.printf("Server API: %s\n", SERVER_URL);
  Serial.println("Modul siap. Tap kartu KCA pada reader...");
}

/* ============================================================
 *  LOOP UTAMA
 * ============================================================ */
void loop() {
  server.handleClient();
  pastikanWiFi();

  bacaKartu();
  layaniPollServer();
  layaniHeartbeat();
  layaniTutupOtomatis();

  delay(10);
}


/* ============================================================
 *  WIFI
 * ============================================================ */
void hubungkanWiFi() {
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASS);
  Serial.print("Menghubungkan WiFi");
  uint32_t mulai = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - mulai < 20000) {
    delay(400);
    Serial.print(".");
  }
  if (WiFi.status() == WL_CONNECTED) {
    Serial.printf("\nWiFi tersambung. IP modul: %s\n", WiFi.localIP().toString().c_str());
    bunyiWiFiOk();
  } else {
    Serial.println("\nWiFi gagal — akan dicoba ulang terus.");
  }
}

void pastikanWiFi() {
  if (WiFi.status() != WL_CONNECTED && millis() % 5000 < 20) {
    hubungkanWiFi();
  }
}

/* ============================================================
 *  KARTU RFID (MFRC522)
 * ============================================================ */
void bacaKartu() {
  if (!rfid.PICC_IsNewCardPresent()) return;
  if (!rfid.PICC_ReadCardSerial()) return;

  // susun UID: "E2-80-11-90-4A"
  String uid = "";
  for (byte i = 0; i < rfid.uid.size; i++) {
    if (rfid.uid.uidByte[i] < 0x10) uid += "0";
    uid += String(rfid.uid.uidByte[i], HEX);
    if (i < rfid.uid.size - 1) uid += "-";
  }
  uid.toUpperCase();

  // debounce kartu sama
  if (uid == tapTerakhirUid && millis() - tapTerakhirMs < BLOK_UID_MS) {
    rfid.PICC_HaltA();
    rfid.PCD_StopCrypto1();
    return;
  }
  tapTerakhirUid  = uid;
  tapTerakhirMs   = millis();

  Serial.printf("\n[KARTU] UID: %s → validasi ke server...\n", uid.c_str());
  String balasan = kirimVerify(uid);
  Serial.print("[SERVER] ");
  Serial.println(balasan);

  if (balasan.startsWith("GRANTED")) {
    // GRANTED;Nama;NIM;Pelat;Jenis
    String nama = potong(balasan, 1);
    String pelat = potong(balasan, 3);
    Serial.printf("  OK %s (%s) — akses diizinkan\n", nama.c_str(), pelat.c_str());
    // nada sukses otomatis dibunyikan di dalam bukaPalang()
    bukaPalang("kartu:" + uid);
  } else {
    String alasan = potong(balasan, 2);
    Serial.printf("  X DITOLAK — %s\n", alasan.length() ? alasan.c_str() : "tidak diketahui");
    bunyiGagal();
  }

  rfid.PICC_HaltA();
  rfid.PCD_StopCrypto1();
}

/* potong field ke-n dari balasan "A;B;C;..." */
String potong(const String& s, int idx) {
  int mulai = 0;
  for (int i = 0; i < idx; i++) {
    mulai = s.indexOf(';', mulai);
    if (mulai < 0) return "";
    mulai++;
  }
  int akhir = s.indexOf(';', mulai);
  return akhir < 0 ? s.substring(mulai) : s.substring(mulai, akhir);
}

/* ============================================================
 *  KOMUNIKASI SERVER
 * ============================================================ */

/* Mulai HTTP/HTTPS. Untuk HTTPS (mis. domain Railway) pakai
 * WiFiClientSecure setInsecure() — koneksi tetap terenkripsi TLS,
 * hanya verifikasi sertifikat CA yang dilewati agar tidak perlu
 * memasang sertifikat root di firmware. */
bool mulaiHttp(HTTPClient &http, const String &url) {
  if (url.startsWith("https://")) {
    static WiFiClientSecure klien;
    klien.setInsecure();
    return http.begin(klien, url);
  }
  return http.begin(url);
}

/* Catat kondisi koneksi server & laporkan lewat Serial:
 * - HTTP -1 : koneksi TCP gagal (Apache mati / port salah / firewall / IP berubah)
 * - HTTP 404: URL/folder salah → SERVER_URL tidak cocok dgn folder htdocs
 * - HTTP 401: API_KEY tidak sama dgn Pengaturan > RFID/ESP32 di web
 * Tanpa fungsi ini masalah seperti ini hanya terlihat sebagai "servo diam saja". */
void catatJaringan(bool berhasil, int kode) {
  if (berhasil) {
    if (pollGagalBerturut > 0) {
      pollGagalBerturut = 0;
      Serial.println("[NET] Server TERJANGKAU kembali — komunikasi normal.");
    }
    return;
  }
  pollGagalBerturut++;
  if (millis() - netCetakTerakhir > 10000) {
    netCetakTerakhir = millis();
    if (kode == -1) {
      Serial.println("[NET] Server TIDAK terjangkau (HTTP -1 = koneksi ditolak/gagal).");
      Serial.println("      Cek: 1) Apache XAMPP RUNNING?  2) IP laptop masih 192.168.18.54 (ipconfig)?");
      Serial.println("           3) Windows Firewall izinkan port 80?  4) SERVER_URL benar (port 80, nama folder sama).");
    } else {
      Serial.printf("[NET] Server menjawab HTTP %d (bukan 200) — cek SERVER_URL / API_KEY.\n", kode);
    }
  }
}

String kirimVerify(const String& uid) {
  HTTPClient http;
  http.setTimeout(4000);
  String url = String(SERVER_URL) + "?aksi=verify&format=text";
  if (!mulaiHttp(http, url)) return "DENIED;Koneksi gagal;server tidak terjangkau";
  http.addHeader("X-Api-Key", API_KEY);
  http.addHeader("Content-Type", "application/x-www-form-urlencoded");
  int kode = http.POST("uid=" + uid);
  String isi = kode > 0 ? http.getString() : ("DENIED;HTTP " + String(kode) + ";server tidak merespons");
  isi.trim();
  http.end();
  return isi;
}

void layaniPollServer() {
  if (millis() - pollTerakhir < POLL_MS) return;
  pollTerakhir = millis();

  HTTPClient http;
  http.setTimeout(3000);
  String url = String(SERVER_URL) + "?aksi=poll&format=text";
  if (!mulaiHttp(http, url)) return;
  http.addHeader("X-Api-Key", API_KEY);
  int kode = http.POST("");   // poll via POST agar konsisten
  if (kode > 0) {
    catatJaringan(true, kode);
    String isi = http.getString();
    isi.trim();
    // balasan: "OPEN;12" / "CLOSE;7" / "NONE"
    if (isi.startsWith("OPEN")) {
      int id = isi.substring(isi.indexOf(';') + 1).toInt();
      bukaPalang("server#" + String(id));
      konfirmasiEksekusi(id);
    } else if (isi.startsWith("CLOSE")) {
      int id = isi.substring(isi.indexOf(';') + 1).toInt();
      tutupPalang("server#" + String(id));
      konfirmasiEksekusi(id);
    }
  } else {
    catatJaringan(false, kode);
  }
  http.end();
}

void konfirmasiEksekusi(int id) {
  HTTPClient http;
  http.setTimeout(3000);
  String url = String(SERVER_URL) + "?aksi=executed&format=text";
  if (!mulaiHttp(http, url)) return;
  http.addHeader("X-Api-Key", API_KEY);
  http.addHeader("Content-Type", "application/x-www-form-urlencoded");
  http.POST("id=" + String(id) + "&servo_state=" + String(servoTerbuka ? "terbuka" : "tertutup"));
  http.end();
}

void layaniHeartbeat() {
  if (millis() - hbTerakhir < HEARTBEAT_MS) return;
  hbTerakhir = millis();

  HTTPClient http;
  http.setTimeout(3000);
  String url = String(SERVER_URL) + "?aksi=heartbeat&format=text";
  if (!mulaiHttp(http, url)) return;
  http.addHeader("X-Api-Key", API_KEY);
  http.addHeader("Content-Type", "application/x-www-form-urlencoded");

  bool rfidOk = true;
  byte v = rfid.PCD_ReadRegister(MFRC522::PCD_Register::VersionReg);
  if (v == 0x00 || v == 0xFF) rfidOk = false;   // reader tidak terbaca

  String isi = "ip=" + WiFi.localIP().toString()
             + "&rfid_ok=" + (rfidOk ? 1 : 0)
             + "&servo=" + String(servoTerbuka ? "terbuka" : "tertutup")
             + "&fw=1.2.3";
  int kode = http.POST(isi);
  catatJaringan(kode > 0, kode);
  http.end();
}

/* ============================================================
 *  PALANG / SERVO
 * ============================================================ */
void bukaPalang(String sumber) {
  if (servoTerbuka) return;
  Serial.printf("[PALANG] DIBUKA (%s)\n", sumber.c_str());
  bunyiBuka();
  palang.write(SERVO_BUKA);
  servoTerbuka = true;
  waktuBuka    = millis();
}

void tutupPalang(String sumber) {
  if (!servoTerbuka) return;
  Serial.printf("[PALANG] DITUTUP (%s)\n", sumber.c_str());
  bunyiTutup();
  palang.write(SERVO_TUTUP);
  servoTerbuka = false;
}

/* tutup otomatis — murni TIMER (tanpa sensor IR):
 * palang menutup sendiri BUKA_OTOMATIS_MS (default 6 detik) sejak dibuka.
 * Naikkan BUKA_OTOMATIS_MS bila gerbang perlu lebih lama terbuka. */
void layaniTutupOtomatis() {
  if (!servoTerbuka) return;
  if (millis() - waktuBuka > BUKA_OTOMATIS_MS) {
    tutupPalang("timeout otomatis");
  }
}

/* ============================================================
 *  BUZZER — mendukung tipe AKTIF & PASIF (lihat BUZZER_AKTIF di atas).
 *  PASIF memakai tone()/noTone() (bawaan core ESP32 ≥ 2.0.2) sehingga
 *  tiap kejadian punya NADA berbeda; AKTIF tetap HIGH/LOW biasa.
 * ============================================================ */

/* bunyikan satu nada selama durasiMs (frekuensi hanya utk buzzer PASIF) */
void bunyiNada(uint16_t frekuensi, uint16_t durasiMs) {
  if (BUZZER_AKTIF) {
    digitalWrite(PIN_BUZZER, HIGH);
    delay(durasiMs);
    digitalWrite(PIN_BUZZER, LOW);
  } else {
    tone(PIN_BUZZER, frekuensi);
    delay(durasiMs);
    noTone(PIN_BUZZER);
  }
}

/* modul siap (boot): C6 → E6 → G6 (nada naik) */
void bunyiSiap() {
  bunyiNada(1047, 90);  delay(70);
  bunyiNada(1319, 90);  delay(70);
  bunyiNada(1568, 150);
}

/* palang DIBUKA / akses DIIZINKAN: E6 → G6 (ceria) */
void bunyiBuka() {
  bunyiNada(1319, 100); delay(60);
  bunyiNada(1568, 180);
}

/* palang MENUTUP: G5 tunggal */
void bunyiTutup() {
  bunyiNada(784, 130);
}

/* akses DITOLAK: 3x E5 pendek */
void bunyiGagal() {
  for (uint8_t i = 0; i < 3; i++) {
    bunyiNada(659, 110);
    delay(110);
  }
}

/* WiFi berhasil tersambung: B5 sekilas */
void bunyiWiFiOk() {
  bunyiNada(988, 80);
}
