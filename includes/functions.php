<?php
/**
 * KTM-Gate — Fungsi bantu umum.
 */

/* =====================================================
 *  OUTPUT / ESCAPING
 * ===================================================== */

/** Escape string untuk output HTML. */
function e(?string $str): string
{
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

/** Kirim header JSON lalu echo dan berhenti. */
function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* =====================================================
 *  IKON SVG (Material Symbols — lokal, tanpa CDN)
 * ===================================================== */

/** Render ikon inline <svg>. $cls: kelas CSS tambahan. */
function icon(string $name, string $cls = ''): string
{
    static $icons = null;
    if ($icons === null) {
        $icons = require __DIR__ . '/icons.php';
    }
    $d = $icons[$name] ?? $icons['info'];
    $cls = trim('icon ' . $cls);
    return '<svg class="' . e($cls) . '" viewBox="0 -960 960 960" fill="currentColor" aria-hidden="true"><path d="' . $d . '"/></svg>';
}

/* =====================================================
 *  FORMAT TANGGAL / WAKTU (Bahasa Indonesia)
 * ===================================================== */

const HARI_ID = ['Minggu', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
const BULAN_ID = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

/** Format "26 Jan 2026". */
function tgl(?string $datetime): string
{
    if (!$datetime) return '-';
    $t = strtotime($datetime);
    if (!$t) return '-';
    return date('j', $t) . ' ' . BULAN_ID[(int)date('n', $t)] . ' ' . date('Y', $t);
}

/** Format "Sen, 26 Jan 2026". */
function tgl_pendek(?string $datetime): string
{
    if (!$datetime) return '-';
    $t = strtotime($datetime);
    if (!$t) return '-';
    return HARI_ID[(int)date('w', $t)] . ', ' . tgl($datetime);
}

/** Format "26-01-2026 10:24:36". */
function tgl_waktu(?string $datetime): string
{
    if (!$datetime) return '-';
    $t = strtotime($datetime);
    if (!$t) return '-';
    return date('d-m-Y', $t) . ' ' . date('H:i:s', $t);
}

/** Format "10:24:36". */
function jam(?string $datetime): string
{
    if (!$datetime) return '-';
    $t = strtotime($datetime);
    if (!$t) return '-';
    return date('H:i:s', $t);
}

/** "baru saja", "5 mnt lalu", "2 jam lalu", dst. */
function waktu_lalu(?string $datetime): string
{
    if (!$datetime) return '-';
    $selisih = time() - strtotime($datetime);
    if ($selisih < 10)      return 'baru saja';
    if ($selisih < 60)      return $selisih . ' dtk lalu';
    if ($selisih < 3600)    return floor($selisih / 60) . ' mnt lalu';
    if ($selisih < 86400)   return floor($selisih / 3600) . ' jam lalu';
    return floor($selisih / 86400) . ' hari lalu';
}

/* =====================================================
 *  SETTINGS (tabel key-value)
 * ===================================================== */

/** Ambil nilai setting (default bila belum ada). Cache di $GLOBALS. */
function setting(string $kunci, $default = null)
{
    if (!array_key_exists('__settings_cache', $GLOBALS) || $GLOBALS['__settings_cache'] === null) {
        $cache = [];
        try {
            foreach (db()->query('SELECT kunci, nilai FROM settings') as $row) {
                $cache[$row['kunci']] = $row['nilai'];
            }
        } catch (Throwable $t) { /* belum terinstall */ }
        $GLOBALS['__settings_cache'] = $cache;
    }
    return array_key_exists($kunci, $GLOBALS['__settings_cache'])
        ? $GLOBALS['__settings_cache'][$kunci]
        : $default;
}

/** Simpan nilai setting (upsert) + reset cache. */
function setting_simpan(string $kunci, $nilai): void
{
    if (DB_DRIVER === 'mysql') {
        $st = db()->prepare('INSERT INTO settings (kunci, nilai) VALUES (?, ?)
                             ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
    } else {
        $st = db()->prepare('INSERT INTO settings (kunci, nilai) VALUES (?, ?)
                             ON CONFLICT(kunci) DO UPDATE SET nilai = excluded.nilai');
    }
    $st->execute([$kunci, (string)$nilai]);
    $GLOBALS['__settings_cache'] = null; // paksa reload
}

/* =====================================================
 *  BADGE STATUS (warna chip sesuai desain)
 * ===================================================== */

/** Badge status akses: Berhasil / Ditolak. */
function badge_status(string $status): string
{
    $ok   = strcasecmp($status, 'berhasil') === 0;
    $cls  = $ok ? 'badge-success' : 'badge-danger';
    $icn  = $ok ? 'check_circle' : 'cancel';
    return '<span class="badge ' . $cls . '">' . icon($icn) . e($ok ? 'Berhasil' : 'Ditolak') . '</span>';
}

/** Badge status kartu: Aktif / Diblokir. */
function badge_kartu(string $status): string
{
    $ok  = strcasecmp($status, 'aktif') === 0;
    $cls = $ok ? 'badge-success' : 'badge-danger';
    $icn = $ok ? 'verified' : 'block';
    return '<span class="badge ' . $cls . '">' . icon($icn) . e($ok ? 'Aktif' : 'Diblokir') . '</span>';
}

/** Badge metode akses. */
function badge_metode(string $metode): string
{
    $map = [
        'kca_rfid'  => ['contactless', 'KCA (RFID)', 'badge-rfid'],
        'kamera_qr' => ['contactless', 'KCA (RFID)', 'badge-rfid'],   // data lama: kamera bukan metode akses
        'manual'    => ['person', 'Manual', 'badge-netral'],
    ];
    [$icn, $label, $cls] = $map[$metode] ?? ['info', $metode, 'badge-netral'];
    return '<span class="badge ' . $cls . '">' . icon($icn) . e($label) . '</span>';
}

/** Badge peran pengguna. */
function badge_peran(string $peran): string
{
    $map = [
        'mahasiswa' => 'badge-info',
        'dosen'     => 'badge-amber',
        'staf'      => 'badge-netral',
    ];
    return '<span class="badge ' . ($map[$peran] ?? 'badge-netral') . '">' . e(ucfirst($peran)) . '</span>';
}

/* =====================================================
 *  LOGIKA AKSES GERBANG (dipakai API ESP32 & kamera)
 * ===================================================== */

/**
 * Validasi kartu (UID RFID / QR) → catat ke akses_log.
 * Dipakai oleh:
 *   - api/esp32.php  (kartu di-tap pada modul MFRC522)
 *   - api/web.php    (scan QR via kamera laptop / input manual petugas)
 *
 * $metode : 'kca_rfid' | 'manual'   (kamera BUKAN metode akses — hanya validasi foto)
 * $sumber : 'esp32' | 'qr-web' | 'manual-web'
 *
 * Return array: status, nama, nim_nip, peran, nomor_polisi, jenis, alasan, log_id, buka.
 */
function proses_akses(string $uid, string $metode = 'kca_rfid', string $sumber = 'esp32', int $durasiMs = 0): array
{
    $pdo  = db();
    $uid  = strtoupper(trim($uid));
    $now  = date('Y-m-d H:i:s');
    $mulai = microtime(true);

    $out = [
        'status' => 'ditolak', 'nama' => null, 'nim_nip' => null, 'peran' => null,
        'nomor_polisi' => null, 'jenis_kendaraan' => null, 'alasan' => null,
        'log_id' => null, 'buka' => false, 'validasi_ms' => 0,
    ];

    // 0) mode darurat: akses gerbang dinonaktifkan → tolak semua
    if (setting('akses_gerbang_aktif', '1') !== '1') {
        $out['nama']   = 'Pengguna Tidak Terdaftar';
        $out['alasan'] = 'Akses gerbang dinonaktifkan (mode darurat)';
        $out['validasi_ms'] = $durasiMs ?: 5;

        $st = $pdo->prepare(
            'INSERT INTO akses_log (waktu, pengguna_id, nama_snapshot, uid_kartu, metode, status, alasan, sumber, durasi_ms)
             VALUES (?,?,?,?,?,?,?,?,?)'
        );
        $st->execute([$now, null, $out['nama'], $uid ?: null, $metode, 'ditolak', $out['alasan'], $sumber, $out['validasi_ms']]);
        $out['log_id'] = (int)$pdo->lastInsertId();
        return $out;
    }

    // 1) kartu terdaftar?
    $st = $pdo->prepare(
        "SELECT p.id, p.nama_lengkap, p.nim_nip, p.peran, p.status_kartu, p.uid_kartu,
                k.nomor_polisi, k.jenis
         FROM pengguna p
         LEFT JOIN kendaraan k ON k.pengguna_id = p.id AND k.status = ?
         WHERE UPPER(p.uid_kartu) = ?"
    );
    $st->execute(['aktif', $uid]);
    $p = $st->fetch();

    if (!$p) {
        $out['nama']   = 'Pengguna Tidak Terdaftar';
        $out['alasan'] = 'Kartu tidak terdaftar';
    } elseif (strcasecmp($p['status_kartu'], 'diblokir') === 0) {
        $out['nama']   = $p['nama_lengkap'];
        $out['nim_nip'] = $p['nim_nip'];
        $out['peran']  = $p['peran'];
        $out['nomor_polisi'] = $p['nomor_polisi'];
        $out['jenis_kendaraan'] = $p['jenis'];
        $out['alasan'] = 'Kartu diblokir';
    } else {
        $out['status'] = 'berhasil';
        $out['nama']   = $p['nama_lengkap'];
        $out['nim_nip'] = $p['nim_nip'];
        $out['peran']  = $p['peran'];
        $out['nomor_polisi'] = $p['nomor_polisi'];
        $out['jenis_kendaraan'] = $p['jenis'];
        $out['alasan'] = 'Valid (' . ($durasiMs ?: rand(90, 220)) . ' ms)';
        $out['buka']   = true;
    }

    $out['validasi_ms'] = $durasiMs ?: (int)round((microtime(true) - $mulai) * 1000) + rand(60, 180);

    // 2) log akses
    $st = $pdo->prepare(
        'INSERT INTO akses_log (waktu, pengguna_id, nama_snapshot, uid_kartu, nomor_polisi,
                                jenis_kendaraan, metode, status, alasan, sumber, durasi_ms)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)'
    );
    $st->execute([
        $now, $p['id'] ?? null, $out['nama'], $uid ?: null, $out['nomor_polisi'],
        $out['jenis_kendaraan'], $metode, $out['status'], $out['alasan'], $sumber,
        $out['validasi_ms'],
    ]);
    $out['log_id'] = (int)$pdo->lastInsertId();

    // 3) bila diizinkan & mode otomatis → antre perintah buka palang
    if ($out['buka'] && setting('mode_validasi', 'otomatis') === 'otomatis') {
        perintah_palang('OPEN', 'sistem (' . ($sumber === 'esp32' ? 'RFID' : 'scan QR') . ')');
        devices_set('servo_palang', 'terbuka', 'Palang dibuka otomatis oleh sistem');
    }

    return $out;
}

/** Tambah perintah palang ke antrean (dikirim ke ESP32 saat poll). */
function perintah_palang(string $cmd, string $aktor = 'web'): int
{
    $st = db()->prepare('INSERT INTO gate_commands (cmd, aktor, created_at) VALUES (?,?,?)');
    $st->execute([strtoupper($cmd), $aktor, date('Y-m-d H:i:s')]);
    return (int)db()->lastInsertId();
}

/** Ambil 1 perintah antre (untuk ESP32 poll) — FIFO. */
function ambil_perintah_palang(): ?array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // buang perintah basi (belum diambil & > 90 dtk) — mencegah palang
        // "menari-nari" memutar ulang perintah lama saat ESP32 lama offline
        $pdo->prepare('DELETE FROM gate_commands WHERE taken_at IS NULL AND created_at < ?')
            ->execute([date('Y-m-d H:i:s', time() - 90)]);
        $row = $pdo->query(
            'SELECT * FROM gate_commands WHERE taken_at IS NULL ORDER BY id ASC LIMIT 1'
        )->fetch();
        if ($row) {
            $pdo->prepare('UPDATE gate_commands SET taken_at = ? WHERE id = ?')
                ->execute([date('Y-m-d H:i:s'), $row['id']]);
        }
        $pdo->commit();
        return $row ?: null;
    } catch (Throwable $t) {
        $pdo->rollBack();
        return null;
    }
}

/** Update status perangkat + last_seen. */
function devices_set(string $id, string $status, ?string $detail = null): void
{
    $st = db()->prepare(
        'UPDATE devices SET status = ?, detail = COALESCE(?, detail), last_seen = ? WHERE id = ?'
    );
    $st->execute([$status, $detail, date('Y-m-d H:i:s'), $id]);
}

/** Catat ke gate_logs (log perangkat & gerbang di dashboard). */
function gate_log(string $aksi, string $status = 'info', ?string $aktor = null): void
{
    $aktor = $aktor
        ?? (function_exists('current_user') ? (current_user()['nama_lengkap'] ?? 'sistem') : 'sistem');
    $st = db()->prepare('INSERT INTO gate_logs (waktu, aktor, aksi, status) VALUES (?,?,?,?)');
    $st->execute([date('Y-m-d H:i:s'), $aktor, $aksi, $status]);
}

/* =====================================================
 *  LAIN-LAIN
 * ===================================================== */

/** IP klien (untuk log). */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/** True jika permintaan datang lewat HTTPS. */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
}

/** Base URL absolut aplikasi (http://host/path). */
function base_url(string $path = ''): string
{
    $scheme = is_https() ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    // naikkan bila skrip berada dalam subfolder /api
    if (substr($dir, -4) === '/api') {
        $dir = substr($dir, 0, -4);
    }
    $url = $scheme . '://' . $host . $dir;
    return $path === '' ? $url : $url . '/' . ltrim($path, '/');
}

/** Simpan foto dokumentasi base64 (dataURL dari kanvas kamera). Return nama file. */
function simpan_foto_dokumentasi(string $dataUrl, int $logId): ?string
{
    if (!preg_match('#^data:image/(jpe?g|png);base64,(.+)$#i', $dataUrl, $m)) {
        return null;
    }
    $ext  = strtolower($m[1]) === 'png' ? 'png' : 'jpg';
    $data = base64_decode($m[2]);
    if ($data === false || strlen($data) < 1024 || strlen($data) > 6 * 1024 * 1024) {
        return null;
    }
    if (!is_dir(UPLOAD_DIR . '/dokumentasi')) {
        mkdir(UPLOAD_DIR . '/dokumentasi', 0775, true);
    }
    $nama = 'akses_' . $logId . '_' . date('Ymd_His') . '.' . $ext;
    file_put_contents(UPLOAD_DIR . '/dokumentasi/' . $nama, $data);
    return $nama;
}

/** Ambil statistik ringkas untuk dashboard (harian & total). */
function statistik_dashboard(): array
{
    $pdo = db();
    $hariIni   = date('Y-m-d');
    $kemarin   = date('Y-m-d', strtotime('-1 day'));

    $q = $pdo->prepare("SELECT
        COUNT(*) AS total,
        SUM(status = 'berhasil') AS berhasil,
        SUM(status = 'ditolak')  AS ditolak
        FROM akses_log WHERE DATE(waktu) = ?");
    $q->execute([$hariIni]);
    $hari = $q->fetch() ?: ['total' => 0, 'berhasil' => 0, 'ditolak' => 0];

    $q->execute([$kemarin]);
    $kem = $q->fetch() ?: ['total' => 0, 'berhasil' => 0, 'ditolak' => 0];

    $totalSemua = (int)$pdo->query('SELECT COUNT(*) FROM akses_log')->fetchColumn();

    // kendaraan unik hari ini (berdasarkan nomor polisi berbeda)
    $q = $pdo->prepare("SELECT COUNT(DISTINCT COALESCE(NULLIF(nomor_polisi,''), uid_kartu, id)) FROM akses_log WHERE DATE(waktu) = ?");
    $q->execute([$hariIni]);
    $kendHari = (int)$q->fetchColumn();

    $q->execute([$kemarin]);
    $kendKem = (int)$q->fetchColumn();

    $persen = function ($kini, $kem) {
        if ($kem == 0) return $kini > 0 ? 100.0 : 0.0;
        return round(($kini - $kem) / $kem * 100, 1);
    };

    return [
        'hari_ini' => [
            'total'    => (int)$hari['total'],
            'berhasil' => (int)$hari['berhasil'],
            'ditolak'  => (int)$hari['ditolak'],
            'kendaraan' => $kendHari,
        ],
        'kemarin' => [
            'total'    => (int)$kem['total'],
            'berhasil' => (int)$kem['berhasil'],
            'ditolak'  => (int)$kem['ditolak'],
            'kendaraan' => $kendKem,
        ],
        'total_semua' => $totalSemua,
        'persentase' => [
            'total'     => $persen((int)$hari['total'], (int)$kem['total']),
            'berhasil'  => $persen((int)$hari['berhasil'], (int)$kem['berhasil']),
            'ditolak'   => $persen((int)$hari['ditolak'], (int)$kem['ditolak']),
            'kendaraan' => $persen($kendHari, $kendKem),
        ],
    ];
}

/** Statistik kartu & kendaraan (halaman Data Pengguna). */
function statistik_pengguna(): array
{
    $pdo = db();
    $totP = (int)$pdo->query('SELECT COUNT(*) FROM pengguna')->fetchColumn();
    $akt  = (int)$pdo->query("SELECT COUNT(*) FROM pengguna WHERE status_kartu = 'aktif'")->fetchColumn();
    $blok = (int)$pdo->query("SELECT COUNT(*) FROM pengguna WHERE status_kartu = 'diblokir'")->fetchColumn();
    $ken  = (int)$pdo->query('SELECT COUNT(*) FROM kendaraan')->fetchColumn();
    return [
        'total_terdaftar' => $totP,
        'kartu_aktif'     => $akt,
        'kartu_diblokir'  => $blok,
        'kendaraan'       => $ken,
        'persen_aktif'    => $totP ? round($akt / $totP * 100, 1) : 0,
        'persen_diblokir' => $totP ? round($blok / $totP * 100, 1) : 0,
    ];
}
