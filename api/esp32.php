<?php
/**
 * KTM-Gate — API untuk Modul ESP32 (RFID MFRC522 + Servo + Buzzer — tanpa LED, tanpa IR).
 * State-less (tanpa sesi) — autentikasi via API KEY.
 *
 * Header : X-Api-Key: <kunci>   (atau parameter ?key=<kunci>)
 * Format : JSON (default) atau teks polos ?format=text (mudah diparsing Arduino)
 *
 * Endpoint:
 *   POST ?aksi=verify     {uid}                    → validasi kartu KCA (tap RFID)
 *        balasan: {"status":"GRANTED|DENIED","nama":..,"nim_nip":..,"peran":..,
 *                  "nomor_polisi":..,"jenis_kendaraan":..,"buka_palang":true|false,
 *                  "alasan":..,"log_id":N,"durasi_ms":N}
 *        teks   : GRANTED;Rahmad Radhifan;1104230011;L 1432 AB;mobil
 *                 DENIED;Pengguna Tidak Terdaftar;Kartu tidak terdaftar
 *
 *   GET  ?aksi=poll                                → ambil 1 perintah antrean palang
 *        balasan: {"cmd":"OPEN"|"CLOSE"|"NONE","id":N}
 *        teks   : OPEN;12
 *
 *   POST ?aksi=executed   {id, servo_state}        → ESP32 konfirmasi perintah selesai
 *
 *   POST ?aksi=heartbeat  {rfid_ok, servo, ip, fw} → status perangkat (tiap 10 dtk)
 *
 *   GET  ?aksi=log&limit=5                         → log akses terbaru (untuk OLED kecil)
 *        teks   : baris "HH:MM:SS|NAMA|PELAT|STATUS"
 *
 * Contoh uji:
 *   curl -X POST "http://localhost/ktm-gate/api/esp32.php?aksi=verify" \
 *        -H "X-Api-Key: kunci-anda" -d "uid=E2-80-11-90-4A"
 */
require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/functions.php';

header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');   // ESP32 bukan browser; CORS longgar tapi tetap ber-key

/* ---------- AUTENTIKASI API KEY ---------- */
$kunciDiminta = $_SERVER['HTTP_X_API_KEY'] ?? ($_GET['key'] ?? '');
$kunciValid   = setting('esp32_api_key', ESP32_API_KEY);
if (!hash_equals((string)$kunciValid, (string)$kunciDiminta)) {
    http_response_code(401);
    keluar(['ok' => false, 'error' => 'API key tidak valid'], 'UNAUTHORIZED', 401);
}

$aksi   = $_REQUEST['aksi'] ?? '';
$format = ($_GET['format'] ?? 'json') === 'text' ? 'text' : 'json';

/** keluar sesuai format. */
function keluar(array $data, string $teks = '', int $kode = 200): void
{
    global $format;
    http_response_code($kode);
    if ($format === 'text') {
        header('Content-Type: text/plain; charset=utf-8');
        echo $teks . "\n";
    } else {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

/* =====================================================
 *  VERIFY — kartu di-tap pada MFRC522
 * ===================================================== */
if ($aksi === 'verify') {
    $uid = strtoupper(trim($_POST['uid'] ?? ($_GET['uid'] ?? '')));
    if ($uid === '') keluar(['ok' => false, 'error' => 'Parameter uid wajib.'], 'ERROR;UID-KOSONG', 422);

    $hasil = proses_akses($uid, 'kca_rfid', 'esp32');

    // perintah OPEN sudah diantrekan proses_akses bila diizinkan
    $granted  = $hasil['status'] === 'berhasil';
    $balasan  = [
        'ok'             => true,
        'status'         => $granted ? 'GRANTED' : 'DENIED',
        'nama'           => $hasil['nama'],
        'nim_nip'        => $hasil['nim_nip'],
        'peran'          => $hasil['peran'],
        'nomor_polisi'   => $hasil['nomor_polisi'],
        'jenis_kendaraan'=> $hasil['jenis_kendaraan'],
        'buka_palang'    => (bool)$hasil['buka'],
        'alasan'         => $hasil['alasan'],
        'log_id'         => $hasil['log_id'],
        'durasi_ms'      => $hasil['validasi_ms'],
    ];

    $teks = $granted
        ? 'GRANTED;' . $hasil['nama'] . ';' . $hasil['nim_nip'] . ';' . $hasil['nomor_polisi'] . ';' . $hasil['jenis_kendaraan']
        : 'DENIED;' . $hasil['nama'] . ';' . $hasil['alasan'];

    devices_set('rfid_reader', 'online', 'Terhubung (ESP32) — tap terakhir ' . date('H:i:s'));
    keluar($balasan, $teks);
}

/* =====================================================
 *  POLL — ESP32 mengambil perintah palang (tiap 1 dtk)
 * ===================================================== */
if ($aksi === 'poll') {
    $cmd = ambil_perintah_palang();
    if ($cmd) {
        keluar(['ok' => true, 'cmd' => strtoupper($cmd['cmd']), 'id' => (int)$cmd['id']],
               strtoupper($cmd['cmd']) . ';' . $cmd['id']);
    }
    keluar(['ok' => true, 'cmd' => 'NONE', 'id' => null], 'NONE');
}

/* =====================================================
 *  EXECUTED — ESP32 konfirmasi perintah selesai dieksekusi
 * ===================================================== */
if ($aksi === 'executed') {
    $id  = (int)($_POST['id'] ?? 0);
    $pos = strtolower(trim($_POST['servo_state'] ?? '')); // terbuka / tertutup
    if ($id > 0) {
        db()->prepare('UPDATE gate_commands SET executed_at = ? WHERE id = ?')
            ->execute([date('Y-m-d H:i:s'), $id]);
    }
    if ($pos === 'terbuka' || $pos === 'tertutup') {
        devices_set('servo_palang', $pos, 'Palang ' . $pos . ' (ESP32)');
    }
    gate_log('ESP32 mengeksekusi perintah palang (#' . $id . ' → ' . ($pos ?: '?') . ')', 'info', 'ESP32');
    keluar(['ok' => true], 'OK');
}

/* =====================================================
 *  HEARTBEAT — status perangkat tiap 10 dtk
 * ===================================================== */
if ($aksi === 'heartbeat') {
    $ip      = trim($_POST['ip'] ?? '');
    $rfidOk  = !empty($_POST['rfid_ok']);
    $servo   = strtolower(trim($_POST['servo'] ?? '')); // terbuka / tertutup
    $fw      = trim($_POST['fw'] ?? '');

    if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
        setting_simpan('esp32_ip', $ip);
    }

    $sebelumnya = db()->query("SELECT status FROM devices WHERE id='rfid_reader'")->fetchColumn();
    devices_set('rfid_reader', $rfidOk ? 'online' : 'error', 'Terhubung (ESP32 ' . $ip . ($fw ? ' · fw ' . $fw : '') . ')');
    if ($servo === 'terbuka' || $servo === 'tertutup') {
        devices_set('servo_palang', $servo, 'Palang ' . $servo . ' (ESP32)');
    }

    if ($sebelumnya === 'offline' || $sebelumnya === 'error') {
        gate_log('Modul ESP32 terhubung kembali ke server', 'info', 'ESP32');
    }

    keluar(['ok' => true, 'server_waktu' => date('H:i:s')], 'OK');
}

/* =====================================================
 *  LOG — ringkasan akses (opsional utk OLED ESP32)
 * ===================================================== */
if ($aksi === 'log') {
    $limit = min(10, max(1, (int)($_GET['limit'] ?? 5)));
    $rows = db()->query(
        'SELECT waktu, nama_snapshot, nomor_polisi, status FROM akses_log ORDER BY id DESC LIMIT ' . $limit
    )->fetchAll();
    $teks = '';
    foreach ($rows as $r) {
        $teks .= jam($r['waktu']) . '|' . $r['nama_snapshot'] . '|' . ($r['nomor_polisi'] ?: '-') . '|' . strtoupper($r['status']) . "\n";
    }
    keluar(['ok' => true, 'log' => $rows], trim($teks) ?: 'KOSONG');
}

keluar(['ok' => false, 'error' => 'Aksi tidak dikenal: ' . $aksi], 'ERROR;AKSI-TIDAK-DIKENAL', 400);
