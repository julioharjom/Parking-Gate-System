<?php
/**
 * KTM-Gate — API AJAX untuk halaman web (dashboard, monitoring, pengaturan).
 * Semua aksi butuh sesi login + token CSRF (POST).
 *
 * GET  ?aksi=notifikasi[&setelah=N]   → notifikasi baru + status ESP32 (polling)
 * GET  ?aksi=overview                 → statistik + perangkat + log (dashboard)
 * GET  ?aksi=log[&limit=8]            → log akses terbaru (monitoring)
 * GET  ?aksi=detail&id=N             → detail 1 log akses (modal Lampiran)
 * GET  ?aksi=foto_tertunda          → log RFID yang belum punya foto (kamera memotret otomatis)
 * POST aksi=scan    {uid, foto}       → validasi kartu via QR / input manual
 * POST aksi=lampirkan_foto {log_id, foto} → lampirkan foto validasi ke log akses
 * POST aksi=gate    {cmd=open|close}  → kontrol manual palang gerbang
 * POST aksi=kamera_status {aktif}     → heartbeat kamera web
 * POST aksi=uji_esp32                 → cek konektivitas modul ESP32
 */
require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/auth.php';
require_login();

header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

$aksi = $_REQUEST['aksi'] ?? '';

/* ---------- GET ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    if ($aksi === 'notifikasi') {
        $setelah = (int)($_GET['setelah'] ?? 0);
        $notifBerhasil = setting('notif_berhasil', '1') === '1';
        $notifDitolak  = setting('notif_ditolak', '1') === '1';

        // ambil 8 akses terbaru
        $rows = db()->query(
            'SELECT id, waktu, nama_snapshot, nomor_polisi, status, alasan
             FROM akses_log ORDER BY id DESC LIMIT 8'
        )->fetchAll();

        $daftar = [];
        $terakhir = $setelah;
        $baru = 0;
        foreach ($rows as $r) {
            $tipe = $r['status'] === 'berhasil' ? 'berhasil' : 'ditolak';
            $pesan = $r['nama_snapshot'] . ($r['nomor_polisi'] ? ' · ' . $r['nomor_polisi'] : '')
                   . ($r['status'] === 'berhasil' ? ' — Akses diizinkan' : ' — ' . $r['alasan']);
            $daftar[] = [
                'id' => (int)$r['id'], 'tipe' => $tipe,
                'pesan' => $pesan, 'waktu' => waktu_lalu($r['waktu']),
            ];
            if ($r['id'] > $terakhir) $terakhir = (int)$r['id'];
        }
        // hitung item baru yang layak toast (sesuai pengaturan)
        foreach ($rows as $r) {
            if ($r['id'] > $setelah) {
                $ok = ($r['status'] === 'berhasil' && $notifBerhasil)
                   || ($r['status'] === 'ditolak' && $notifDitolak);
                if ($ok) $baru++;
            }
        }

        json_out([
            'ok' => true,
            'daftar' => array_slice($daftar, 0, 8),
            'daftar_baru' => $baru,
            'terakhir' => $terakhir,
            'esp32' => esp32_status(),
            'esp32_last_seen' => esp32_last_seen(),
        ]);
    }

    if ($aksi === 'overview') {
        $stat = statistik_dashboard();

        // data chart per jam (00:00–23:00) — SUBSTR portable utk MySQL & SQLite
        $jam = [];
        for ($h = 0; $h <= 23; $h++) { $jam[$h] = ['berhasil' => 0, 'ditolak' => 0]; }
        $rows = db()->query(
            "SELECT SUBSTR(waktu, 12, 2) AS h,
                    SUM(status='berhasil') AS b, SUM(status='ditolak') AS d
             FROM akses_log WHERE DATE(waktu) = '" . date('Y-m-d') . "' GROUP BY SUBSTR(waktu, 12, 2)"
        )->fetchAll();
        foreach ($rows as $r) {
            $h = (int)$r['h'];
            if (isset($jam[$h])) $jam[$h] = ['berhasil' => (int)$r['b'], 'ditolak' => (int)$r['d']];
        }
        $chart = [];
        foreach ($jam as $h => $v) { $chart[] = ['jam' => sprintf('%02d:00', $h), 'berhasil' => $v['berhasil'], 'ditolak' => $v['ditolak']]; }

        // perangkat
        $dev = devices_efektif();

        // status gerbang
        $gate = db()->query("SELECT status, detail, last_seen FROM devices WHERE id='servo_palang'")->fetch();

        // aktivitas terbaru (tabel dashboard)
        $log = db()->query(
            'SELECT a.id, a.waktu, a.nama_snapshot, a.nomor_polisi, a.jenis_kendaraan, a.metode, a.status, a.dokumentasi
             FROM akses_log a ORDER BY a.id DESC LIMIT 8'
        )->fetchAll();
        foreach ($log as &$l) {
            $l['waktu_jam']    = jam($l['waktu']);
            $l['waktu_tgl']    = tgl($l['waktu']);
            $l['nama']         = $l['nama_snapshot'];
            $l['metode_label'] = ['kca_rfid' => 'KCA (RFID)', 'kamera_qr' => 'KCA (RFID)', 'manual' => 'Manual'][$l['metode']] ?? $l['metode'];
            $l['status_label'] = $l['status'] === 'berhasil' ? 'Berhasil' : 'Ditolak';
            $l['dokumentasi_url'] = $l['dokumentasi'] ? ('uploads/dokumentasi/' . rawurlencode($l['dokumentasi'])) : null;
            $l['ada_foto']     = (bool)$l['dokumentasi'];
            unset($l['nama_snapshot'], $l['waktu']);
        }
        unset($l);

        // log perangkat
        $glog = db()->query('SELECT waktu, aktor, aksi, status FROM gate_logs ORDER BY id DESC LIMIT 6')->fetchAll();
        foreach ($glog as &$g) { $g['waktu'] = jam($g['waktu']); }

        json_out([
            'ok' => true,
            'stat' => $stat,
            'chart' => $chart,
            'perangkat' => $dev,
            'gerbang' => [
                'status' => $gate['status'] ?? 'tertutup',
                'detail' => $gate['detail'] ?? '',
                'mode'   => setting('mode_validasi', 'otomatis'),
                'aktif'  => setting('akses_gerbang_aktif', '1') === '1',
            ],
            'aktivitas' => $log,
            'gate_logs' => $glog,
            'server_waktu' => date('H:i:s'),
        ]);
    }

    if ($aksi === 'log') {
        $limit = min(20, max(1, (int)($_GET['limit'] ?? 8)));
        $log = db()->query(
            'SELECT id, waktu, nama_snapshot, nomor_polisi, jenis_kendaraan, metode, status, alasan, dokumentasi
             FROM akses_log ORDER BY id DESC LIMIT ' . $limit
        )->fetchAll();
        foreach ($log as &$l) {
            $l['waktu'] = jam($l['waktu']) . ' · ' . tgl($l['waktu']);
            $l['nama'] = $l['nama_snapshot'];
            $l['metode_label'] = ['kca_rfid' => 'KCA (RFID)', 'kamera_qr' => 'KCA (RFID)', 'manual' => 'Manual'][$l['metode']] ?? $l['metode'];
            $l['status_label'] = $l['status'] === 'berhasil' ? 'Berhasil' : 'Ditolak';
            unset($l['nama_snapshot']);
        }
        json_out(['ok' => true, 'log' => $log]);
    }

    if ($aksi === 'detail') {
        $id = (int)($_GET['id'] ?? 0);
        $st = db()->prepare(
            "SELECT a.*, p.nim_nip AS nim_now, p.peran AS peran_now, p.status_kartu
             FROM akses_log a LEFT JOIN pengguna p ON p.id = a.pengguna_id WHERE a.id = ?"
        );
        $st->execute([$id]);
        $d = $st->fetch();
        if (!$d) json_out(['ok' => false, 'pesan' => 'Log akses tidak ditemukan.'], 404);

        $fotoAda = $d['dokumentasi'] && is_file(UPLOAD_DIR . '/dokumentasi/' . $d['dokumentasi']);
        json_out([
            'ok' => true,
            'detail' => [
                'id'            => (int)$d['id'],
                'nomor'         => 'LOG-' . date('ymd', strtotime($d['waktu'])) . '-' . str_pad((string)$d['id'], 5, '0', STR_PAD_LEFT),
                'waktu'         => tgl_waktu($d['waktu']),
                'nama'          => $d['nama_snapshot'] ?: '—',
                'nim_nip'       => $d['pengguna_id'] ? ($d['nim_now'] ?: '—') : '—',
                'peran'         => $d['pengguna_id'] ? ucfirst((string)$d['peran_now']) : '—',
                'uid_kartu'     => $d['uid_kartu'] ?: '—',
                'status_kartu'  => $d['pengguna_id'] ? ucfirst((string)($d['status_kartu'] ?: 'aktif')) : 'Tidak terdaftar',
                'nomor_polisi'  => $d['nomor_polisi'] ?: null,
                'jenis'         => $d['jenis_kendaraan'] ?: '—',
                'metode'        => ['kca_rfid' => 'KCA (RFID)', 'kamera_qr' => 'KCA (RFID)', 'manual' => 'Manual'][$d['metode']] ?? $d['metode'],
                'arah'          => ucfirst((string)($d['arah'] ?? 'masuk')),
                'status'        => $d['status'],
                'status_label'  => $d['status'] === 'berhasil' ? 'Berhasil' : 'Ditolak',
                'alasan'        => $d['alasan'] ?: '—',
                'sumber'        => $d['sumber'] ?: '—',
                'durasi'        => $d['durasi_ms'] ? number_format((int)$d['durasi_ms'], 0, ',', '.') . ' ms' : '—',
                'foto_url'      => $fotoAda ? ('uploads/dokumentasi/' . rawurlencode($d['dokumentasi'])) : null,
            ],
        ]);
    }

    if ($aksi === 'foto_tertunda') {
        // log dari ESP32 (tap RFID) beberapa detik terakhir yang belum punya foto
        $st = db()->prepare(
            "SELECT id FROM akses_log
             WHERE (dokumentasi IS NULL OR dokumentasi = '') AND sumber = 'esp32' AND waktu >= ?
             ORDER BY id ASC LIMIT 3"
        );
        $st->execute([date('Y-m-d H:i:s', time() - 15)]);
        json_out(['ok' => true, 'ids' => array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN))]);
    }

    if ($aksi === 'last_uid') {
        // UID kartu terakhir yang di-tap (utk tombol "Ambil dari reader" saat pendaftaran)
        $row = db()->query(
            'SELECT uid_kartu, waktu FROM akses_log WHERE uid_kartu IS NOT NULL AND uid_kartu != "" ORDER BY id DESC LIMIT 1'
        )->fetch();
        json_out([
            'ok' => true,
            'uid' => $row['uid_kartu'] ?? null,
            'waktu' => isset($row['waktu']) ? waktu_lalu($row['waktu']) : null,
        ]);
    }

    json_out(['ok' => false, 'pesan' => 'Aksi GET tidak dikenal.'], 400);
}

/* ---------- POST ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'scan') {
        // validasi kartu via kamera laptop (QR) / input manual petugas
        $uid  = strtoupper(trim($_POST['uid'] ?? ''));
        $arah = ($_POST['arah'] ?? 'masuk') === 'keluar' ? 'keluar' : 'masuk';
        if ($uid === '') json_out(['ok' => false, 'pesan' => 'UID kartu kosong.'], 422);

        // QR/input manual hanyalah cara MEMBACA kartu — kamera bukan metode akses
        $manual = !empty($_POST['manual']);
        $hasil = proses_akses($uid, $manual ? 'manual' : 'kca_rfid', $manual ? 'manual-web' : 'qr-web');

        // arah keluar → tidak buka palang lagi (hanya catat)
        if ($arah === 'keluar') { $hasil['buka'] = false; }

        // lampirkan foto dokumentasi bila kamera mengirim
        $foto = $_POST['foto'] ?? '';
        if ($foto !== '' && $hasil['log_id']) {
            $nama = simpan_foto_dokumentasi($foto, $hasil['log_id']);
            if ($nama) {
                db()->prepare('UPDATE akses_log SET dokumentasi = ? WHERE id = ?')->execute([$nama, $hasil['log_id']]);
                $hasil['dokumentasi_url'] = 'uploads/dokumentasi/' . rawurlencode($nama);
            }
        }

        $hasil['ok'] = true;
        $hasil['status_label'] = $hasil['status'] === 'berhasil' ? 'Berhasil' : 'Ditolak';
        $hasil['arah'] = $arah;
        gate_log(($manual ? 'Input kartu manual (' : 'Scan QR kartu (') . $uid . ') — ' . ($hasil['status'] === 'berhasil' ? 'diizinkan' : 'ditolak'),
                 $hasil['status'] === 'berhasil' ? 'info' : 'warning');
        json_out($hasil);
    }

    if ($aksi === 'lampirkan_foto') {
        $logId = (int)($_POST['log_id'] ?? 0);
        $foto  = $_POST['foto'] ?? '';
        if ($logId <= 0 || $foto === '') json_out(['ok' => false, 'pesan' => 'Data foto tidak lengkap.'], 422);

        $cek = db()->prepare('SELECT dokumentasi FROM akses_log WHERE id = ?');
        $cek->execute([$logId]);
        $row = $cek->fetch();
        if (!$row) json_out(['ok' => false, 'pesan' => 'Log akses tidak ditemukan.'], 404);
        if ($row['dokumentasi']) json_out(['ok' => true, 'sudah' => true]);   // jangan timpa foto yang ada

        $nama = simpan_foto_dokumentasi($foto, $logId);
        if (!$nama) json_out(['ok' => false, 'pesan' => 'Foto tidak valid.'], 422);
        db()->prepare('UPDATE akses_log SET dokumentasi = ? WHERE id = ?')->execute([$nama, $logId]);
        json_out(['ok' => true, 'foto_url' => 'uploads/dokumentasi/' . rawurlencode($nama)]);
    }

    if ($aksi === 'gate') {
        $cmd = strtolower($_POST['cmd'] ?? '');
        if (!in_array($cmd, ['open', 'close'], true)) json_out(['ok' => false, 'pesan' => 'Perintah tidak valid.'], 422);

        $user = current_user();
        perintah_palang($cmd === 'open' ? 'OPEN' : 'CLOSE', $user['nama']);
        devices_set('servo_palang', $cmd === 'open' ? 'terbuka' : 'tertutup',
                    'Kontrol manual oleh ' . $user['nama'] . ' (menunggu ESP32)');
        gate_log(($cmd === 'open' ? 'Palang dibuka' : 'Palang ditutup') . ' (kontrol manual)', 'info');
        json_out([
            'ok' => true,
            'pesan' => $cmd === 'open' ? 'Perintah BUKA palang dikirim ke ESP32.' : 'Perintah TUTUP palang dikirim ke ESP32.',
            'esp32' => esp32_status(),
        ]);
    }

    if ($aksi === 'kamera_status') {
        $aktif = !empty($_POST['aktif']);
        devices_set('kamera', $aktif ? 'online' : 'nonaktif',
                    $aktif ? 'Kamera laptop aktif (monitoring web)' : 'Kamera tidak aktif');
        json_out(['ok' => true]);
    }

    if ($aksi === 'uji_esp32') {
        $ip  = trim(setting('esp32_ip', ''));
        $umur = esp32_last_seen();
        $hasil = ['ok' => true, 'heartbeat' => $umur, 'ip' => $ip];

        // coba ping HTTP ke ESP32 bila alamatnya diisi
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
            $ctx = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);
            $isi = @file_get_contents('http://' . $ip . '/ping', false, $ctx);
            $hasil['ping'] = ($isi === 'KTMGATE-ESP32-OK');
            $hasil['pesan'] = $hasil['ping']
                ? 'ESP32 merespons ping HTTP — koneksi baik.'
                : 'ESP32 tidak merespons ping HTTP di ' . $ip . '.';
        } else {
            $hasil['ping'] = null;
            $hasil['pesan'] = $umur !== null
                ? 'Heartbeat terakhir diterima ' . $umur . ' yang lalu.'
                : 'Belum ada heartbeat ESP32. Pastikan firmware sudah berjalan dan API key sesuai.';
        }
        gate_log('Uji koneksi ESP32: ' . ($hasil['ping'] === true ? 'berhasil' : 'tidak merespons'), $hasil['ping'] === true ? 'info' : 'warning');
        json_out($hasil);
    }

    json_out(['ok' => false, 'pesan' => 'Aksi POST tidak dikenal.'], 400);
}

json_out(['ok' => false, 'pesan' => 'Metode tidak didukung.'], 405);

/* =====================================================
 *  HELPER STATUS ESP32 / PERANGKAT
 * ===================================================== */

function esp32_last_seen(): ?string
{
    $row = db()->query("SELECT last_seen FROM devices WHERE id='rfid_reader'")->fetch();
    if (!$row || !$row['last_seen']) return null;
    return waktu_lalu($row['last_seen']);
}

/** 'online' bila heartbeat < 60 detik. */
function esp32_status(): string
{
    $row = db()->query("SELECT last_seen FROM devices WHERE id='rfid_reader'")->fetch();
    if (!$row || !$row['last_seen']) return 'offline';
    return (time() - strtotime($row['last_seen'])) < 60 ? 'online' : 'offline';
}

/** Status perangkat efektif: device ESP32 dianggap offline bila heartbeat basi. */
function devices_efektif(): array
{
    $rows = db()->query('SELECT id, nama, jenis, status, detail, last_seen FROM devices ORDER BY id')->fetchAll();
    $espOnline = esp32_status() === 'online';
    $out = [];
    foreach ($rows as $d) {
        $status = $d['status'];
        if ($d['jenis'] === 'esp32' && !$espOnline) $status = 'offline';
        $out[] = [
            'id' => $d['id'], 'nama' => $d['nama'],
            'status' => $status, 'detail' => $d['detail'],
            'last_seen' => waktu_lalu($d['last_seen']),
        ];
    }
    return $out;
}
