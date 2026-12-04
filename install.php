<?php
/**
 * KTM-Gate — Installer Web (jalankan SEKALI lewat browser).
 *
 * Langkah:
 *  1. Cek kebutuhan server (PHP >= 7.4, PDO, dll.)
 *  2. Pilih database: SQLite (tanpa server, langsung jalan) atau MySQL.
 *  3. Buat akun Admin.
 *  4. Buat semua tabel + data contoh + tulis includes/config.local.php.
 *  5. Selesai → login.
 *
 * Setelah terpasang, HAPUS file ini atau biarkan (installer akan menolak
 * dijalankan ulang demi keamanan).
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/functions.php';

$langkah  = 'cek';
$error    = '';
$sukses   = '';
$apiKey   = '';

/* ---------- kebutuhan sistem ---------- */
$kebutuhan = [
    ['PHP >= 7.4',              version_compare(PHP_VERSION, '7.4.0', '>='), PHP_VERSION],
    ['Ekstensi PDO',            extension_loaded('PDO'), null],
    ['Ekstensi mbstring',       extension_loaded('mbstring'), null],
    ['Ekstensi openssl',        extension_loaded('openssl'), null],
    ['Ekstensi session',        extension_loaded('session'), null],
    ['Ekstensi pdo_sqlite',     extension_loaded('pdo_sqlite'), 'untuk mode SQLite (opsional bila pakai MySQL)'],
    ['Ekstensi pdo_mysql',      extension_loaded('pdo_mysql'), 'untuk mode MySQL (opsional bila pakai SQLite)'],
    ['Folder dapat ditulis',    is_writable(__DIR__), APP_ROOT],
];
$lolos = true;
foreach ($kebutuhan as $k) {
    if (!$k[1] && !in_array($k[0], ['Ekstensi pdo_sqlite', 'Ekstensi pdo_mysql'], true)) $lolos = false;
}

$sudahTerpasang = false;
try { $sudahTerpasang = app_installed(); } catch (Throwable $t) {}

/* ---------- deteksi MySQL dari variabel lingkungan (Railway) ----------
 * Bila service "MySQL" ditambahkan di Railway, variabel MYSQLHOST, MYSQLUSER,
 * MYSQLPASSWORD, MYSQLPORT, MYSQLDATABASE tersedia otomatis → form installer
 * diisi otomatis & tombol CREATE DATABASE dilewati (database sudah ada). */
$envDb = [
    'host' => getenv('MYSQLHOST') ?: '',
    'port' => getenv('MYSQLPORT') ?: '3306',
    'name' => getenv('MYSQLDATABASE') ?: '',
    'user' => getenv('MYSQLUSER') ?: '',
    'pass' => getenv('MYSQLPASSWORD') ?: '',
];
$envMysql = ($envDb['host'] !== '' && $envDb['name'] !== '');

/* ---------- proses instalasi ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pasang'])) {
    $driver = ($_POST['driver'] ?? 'sqlite') === 'mysql' ? 'mysql' : 'sqlite';

    // akun admin
    $adminNama     = trim($_POST['admin_nama'] ?? 'Admin Keamanan Tel-U');
    $adminUsername = trim($_POST['admin_username'] ?? 'admin');
    $adminEmail    = trim($_POST['admin_email'] ?? '');
    $adminPass     = $_POST['admin_password'] ?? '';
    $apiKey        = trim($_POST['api_key'] ?? '') ?: ('ktmgate-' . bin2hex(random_bytes(12)));

    if (strlen($adminPass) < 8) {
        $error = 'Password admin minimal 8 karakter.';
    } elseif ($adminUsername === '') {
        $error = 'Username admin wajib diisi.';
    } else {
        try {
            // ---- koneksi sesuai pilihan ----
            if ($driver === 'mysql') {
                $host = trim($_POST['db_host'] ?? 'localhost');
                $port = trim($_POST['db_port'] ?? '3306');
                $nama = trim($_POST['db_name'] ?? 'ktm_gate');
                $user = trim($_POST['db_user'] ?? 'root');
                $pass = $_POST['db_pass'] ?? '';
                $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                ]);
                // Railway: database sudah tersedia lewat variabel lingkungan —
                // jangan CREATE DATABASE (user Railway umumnya tanpa hak CREATE).
                $dariEnv = $envMysql && ($host === $envDb['host']) && ($nama === $envDb['name']);
                if (!$dariEnv) {
                    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$nama` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                }
                $pdo->exec("USE `$nama`");
                // mulai dari tabel bersih (sisa percobaan instalasi yang gagal bisa
                // menyebabkan "Duplicate entry"). Sama seperti jalur SQLite.
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
                foreach (['users','pengguna','kendaraan','lampiran_kendaraan','akses_log','devices','gate_logs','gate_commands','settings','password_resets'] as $t) {
                    $pdo->exec("DROP TABLE IF EXISTS `$t`");
                }
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            } else {
                $dir = dirname(DB_SQLITE_PATH);
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                ]);
                $pdo->exec('PRAGMA journal_mode = WAL');
                $pdo->exec('PRAGMA foreign_keys = ON');
                // mulai dari file bersih bila pernah ada
                foreach (['users','pengguna','kendaraan','lampiran_kendaraan','akses_log','devices','gate_logs','gate_commands','settings','password_resets'] as $t) {
                    @$pdo->exec("DROP TABLE IF EXISTS $t");
                }
            }

            // ---- buat skema ----
            foreach (skema_ddl($driver) as $ddl) {
                $pdo->exec($ddl);
            }

            // ---- data awal ----
            seed_data($pdo, [
                'admin_nama' => $adminNama, 'admin_username' => $adminUsername,
                'admin_email' => $adminEmail, 'admin_password' => $adminPass,
                'api_key' => $apiKey,
            ]);

            // ---- tulis config.local.php ----
            $konfig = '<?php' . "\n"
                . "/** Konfigurasi yang dihasilkan install.php — " . date('Y-m-d H:i:s') . " */\n"
                . "define('DB_DRIVER', " . var_export($driver, true) . ");\n"
                . ($driver === 'mysql'
                    ? "define('DB_HOST', " . var_export(trim($_POST['db_host'] ?? 'localhost'), true) . ");\n"
                      . "define('DB_PORT', " . var_export(trim($_POST['db_port'] ?? '3306'), true) . ");\n"
                      . "define('DB_NAME', " . var_export(trim($_POST['db_name'] ?? 'ktm_gate'), true) . ");\n"
                      . "define('DB_USER', " . var_export(trim($_POST['db_user'] ?? 'root'), true) . ");\n"
                      . "define('DB_PASS', " . var_export($_POST['db_pass'] ?? '', true) . ");\n"
                    : '')
                . "define('ESP32_API_KEY', " . var_export($apiKey, true) . ");\n";
            file_put_contents(__DIR__ . '/includes/config.local.php', $konfig);

            // ---- folder upload ----
            foreach ([UPLOAD_DIR, UPLOAD_DIR . '/dokumentasi'] as $d) {
                if (!is_dir($d)) mkdir($d, 0775, true);
            }
            // proteksi folder includes & uploads
            file_put_contents(__DIR__ . '/includes/.htaccess', "Require all denied\n");
            if (!is_dir(UPLOAD_DIR . '/dokumentasi')) mkdir(UPLOAD_DIR . '/dokumentasi', 0775, true);
            file_put_contents(UPLOAD_DIR . '/dokumentasi/index.html', '');
            file_put_contents(UPLOAD_DIR . '/index.html', '');

            $sukses  = 'Instalasi selesai! Sistem siap digunakan.';
            $langkah = 'selesai';
        } catch (Throwable $t) {
            $error = 'Instalasi gagal: ' . $t->getMessage();
            $langkah = 'form';
        }
    }
} elseif ($sudahTerpasang) {
    $langkah = 'terpasang';
} elseif ($lolos && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['mulai'])) {
    $langkah = 'form';
}

/* =====================================================
 *  SKEMA (per driver)
 * ===================================================== */
function skema_ddl(string $driver): array
{
    if ($driver === 'mysql') {
        return [
"CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(64) NOT NULL UNIQUE,
  email VARCHAR(128) UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nama_lengkap VARCHAR(128) NOT NULL,
  peran ENUM('admin','petugas') NOT NULL DEFAULT 'petugas',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  last_login DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS pengguna (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap VARCHAR(128) NOT NULL,
  nim_nip VARCHAR(32) NOT NULL,
  peran ENUM('mahasiswa','dosen','staf') NOT NULL,
  uid_kartu VARCHAR(32) UNIQUE,
  status_kartu ENUM('aktif','diblokir') NOT NULL DEFAULT 'aktif',
  no_telp VARCHAR(24) NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_uid (uid_kartu), INDEX idx_nim (nim_nip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS kendaraan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pengguna_id INT NOT NULL,
  nomor_polisi VARCHAR(16) NOT NULL,
  jenis ENUM('mobil','motor') NOT NULL DEFAULT 'mobil',
  status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  INDEX idx_pelat (nomor_polisi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS lampiran_kendaraan (
  pengguna_id INT PRIMARY KEY,
  foto VARCHAR(255) NULL,
  FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS akses_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  waktu DATETIME NOT NULL,
  pengguna_id INT NULL,
  nama_snapshot VARCHAR(128) NULL,
  uid_kartu VARCHAR(32) NULL,
  nomor_polisi VARCHAR(16) NULL,
  jenis_kendaraan VARCHAR(10) NULL,
  metode VARCHAR(12) NOT NULL DEFAULT 'kca_rfid',
  arah VARCHAR(7) NOT NULL DEFAULT 'masuk',
  status VARCHAR(8) NOT NULL,
  alasan VARCHAR(190) NULL,
  sumber VARCHAR(24) NULL,
  durasi_ms INT NULL,
  dokumentasi VARCHAR(255) NULL,
  INDEX idx_waktu (waktu), INDEX idx_uid (uid_kartu), INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS devices (
  id VARCHAR(32) PRIMARY KEY,
  nama VARCHAR(64) NOT NULL,
  jenis VARCHAR(32) NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'offline',
  detail VARCHAR(190) NULL,
  last_seen DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS gate_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  waktu DATETIME NOT NULL,
  aktor VARCHAR(128) NULL,
  aksi VARCHAR(190) NOT NULL,
  status VARCHAR(24) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS gate_commands (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cmd VARCHAR(16) NOT NULL,
  aktor VARCHAR(128) NULL,
  created_at DATETIME NOT NULL,
  taken_at DATETIME NULL,
  executed_at DATETIME NULL,
  source VARCHAR(64) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS settings (
  kunci VARCHAR(64) PRIMARY KEY,
  nilai TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS password_resets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used TINYINT DEFAULT 0,
  INDEX idx_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];
    }

    // SQLite
    return [
"CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT NOT NULL UNIQUE,
  email TEXT UNIQUE,
  password_hash TEXT NOT NULL,
  nama_lengkap TEXT NOT NULL,
  peran TEXT NOT NULL DEFAULT 'petugas' CHECK (peran IN ('admin','petugas')),
  created_at TEXT DEFAULT CURRENT_TIMESTAMP,
  last_login TEXT NULL
)",
"CREATE TABLE IF NOT EXISTS pengguna (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nama_lengkap TEXT NOT NULL,
  nim_nip TEXT NOT NULL,
  peran TEXT NOT NULL CHECK (peran IN ('mahasiswa','dosen','staf')),
  uid_kartu TEXT UNIQUE,
  status_kartu TEXT NOT NULL DEFAULT 'aktif' CHECK (status_kartu IN ('aktif','diblokir')),
  no_telp TEXT NULL,
  created_at TEXT DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NULL
)",
"CREATE TABLE IF NOT EXISTS kendaraan (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  pengguna_id INTEGER NOT NULL REFERENCES pengguna(id) ON DELETE CASCADE,
  nomor_polisi TEXT NOT NULL,
  jenis TEXT NOT NULL DEFAULT 'mobil' CHECK (jenis IN ('mobil','motor')),
  status TEXT NOT NULL DEFAULT 'aktif' CHECK (status IN ('aktif','nonaktif')),
  created_at TEXT DEFAULT CURRENT_TIMESTAMP
)",
"CREATE TABLE IF NOT EXISTS lampiran_kendaraan (
  pengguna_id INTEGER PRIMARY KEY REFERENCES pengguna(id) ON DELETE CASCADE,
  foto TEXT NULL
)",
"CREATE TABLE IF NOT EXISTS akses_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  waktu TEXT NOT NULL,
  pengguna_id INTEGER NULL,
  nama_snapshot TEXT NULL,
  uid_kartu TEXT NULL,
  nomor_polisi TEXT NULL,
  jenis_kendaraan TEXT NULL,
  metode TEXT NOT NULL DEFAULT 'kca_rfid',
  arah TEXT NOT NULL DEFAULT 'masuk',
  status TEXT NOT NULL,
  alasan TEXT NULL,
  sumber TEXT NULL,
  durasi_ms INTEGER NULL,
  dokumentasi TEXT NULL
)",
"CREATE TABLE IF NOT EXISTS devices (
  id TEXT PRIMARY KEY,
  nama TEXT NOT NULL,
  jenis TEXT NULL,
  status TEXT NOT NULL DEFAULT 'offline',
  detail TEXT NULL,
  last_seen TEXT NULL
)",
"CREATE TABLE IF NOT EXISTS gate_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  waktu TEXT NOT NULL,
  aktor TEXT NULL,
  aksi TEXT NOT NULL,
  status TEXT NULL
)",
"CREATE TABLE IF NOT EXISTS gate_commands (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  cmd TEXT NOT NULL,
  aktor TEXT NULL,
  created_at TEXT NOT NULL,
  taken_at TEXT NULL,
  executed_at TEXT NULL,
  source TEXT NULL
)",
"CREATE TABLE IF NOT EXISTS settings (
  kunci TEXT PRIMARY KEY,
  nilai TEXT NULL
)",
"CREATE TABLE IF NOT EXISTS password_resets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  token TEXT NOT NULL,
  expires_at TEXT NOT NULL,
  used INTEGER DEFAULT 0
)",
    ];
}

/* =====================================================
 *  DATA AWAL (sama utk MySQL & SQLite)
 * ===================================================== */
function seed_data(PDO $pdo, array $admin): void
{
    $mysql = DB_DRIVER === 'mysql' && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $now = date('Y-m-d H:i:s');
    $t = fn(int $menit) => date('Y-m-d H:i:s', time() - $menit * 60);

    // admin & petugas
    $st = $pdo->prepare('INSERT INTO users (username, email, password_hash, nama_lengkap, peran) VALUES (?,?,?,?,?)');
    $st->execute([$admin['admin_username'], $admin['admin_email'],
                  password_hash($admin['admin_password'], PASSWORD_DEFAULT),
                  $admin['admin_nama'], 'admin']);
    $st->execute(['petugas', 'petugas.keamanan@telkomuniversity.ac.id',
                  password_hash('Petugas#2026', PASSWORD_DEFAULT),
                  'Petugas Jaga', 'petugas']);

    // civitas + kartu KCA
    $civitas = [
        ['Rahmad Radhifan',      '1104230011', 'mahasiswa', 'E2-80-11-90-4A', 'aktif'],
        ['M. Irsyad Fitrah S.',  '1104230026', 'mahasiswa', 'E2-80-11-90-7C', 'aktif'],
        ['Rahmat Angga S.',      '1104230029', 'mahasiswa', 'E2-80-11-91-2B', 'aktif'],
        ['Julio Harjo Maroni',   '1104230033', 'mahasiswa', 'E2-80-11-92-8E', 'aktif'],
        ['Dr. Siti Aminah, M.T.', '1984051202', 'dosen',    'E2-80-11-94-0F', 'aktif'],
        ['Budi Santoso',         '1991030814', 'staf',      'E2-80-11-88-1D', 'diblokir'],
    ];
    $st = $pdo->prepare('INSERT INTO pengguna (nama_lengkap, nim_nip, peran, uid_kartu, status_kartu) VALUES (?,?,?,?,?)');
    foreach ($civitas as $c) { $st->execute($c); }

    // kendaraan
    $kend = [
        [1, 'L 1432 AB', 'mobil'], [1, 'L 4421 MN', 'motor'], [2, 'L 1789 CD', 'mobil'],
        [3, 'L 1203 GH', 'mobil'], [4, 'L 1567 IJ', 'mobil'], [5, 'L 1844 XY', 'mobil'],
        [6, 'L 9901 EF', 'mobil'],
    ];
    $st = $pdo->prepare('INSERT INTO kendaraan (pengguna_id, nomor_polisi, jenis) VALUES (?,?,?)');
    foreach ($kend as $k) { $st->execute($k); }

    // perangkat
    // (rfid_reader & kamera dibuat OFFLINE — status hanya "online" setelah
    //  modul ESP32 / kamera web benar-benar terhubung, jangan mengada-ada)
    $dev = [
        ['rfid_reader', 'RFID Reader (KCA)',    'esp32',  'offline',   'Menunggu koneksi ESP32 (heartbeat)'],
        ['servo_palang','Palang Gerbang (Servo)','esp32', 'tertutup',  'Palang tertutup'],
        ['kamera',      'Kamera (CCTV / Webcam)','kamera','nonaktif',  'Aktifkan dari halaman Live Monitoring'],
        ['database',    'Database & Dashboard', 'sistem', 'online',    'Sistem Online'],
    ];
    $st = $pdo->prepare('INSERT INTO devices (id, nama, jenis, status, detail, last_seen) VALUES (?,?,?,?,?,?)');
    foreach ($dev as $d) {
        $st->execute([$d[0], $d[1], $d[2], $d[3], $d[4],
            in_array($d[0], ['rfid_reader', 'kamera'], true) ? null : $now]); // last_seen NULL → jelas belum pernah terhubung
    }

    // pengaturan
    $set = [
        ['nama_sistem', 'KTM-Gate'],
        ['deskripsi_sistem', 'Sistem kontrol akses gerbang otomatis berbasis Kartu Civitas Akademik (KCA) dan dashboard monitoring.'],
        ['lokasi_gerbang', 'Gerbang Utama - Kampus Tel-U Surabaya'],
        ['mode_validasi', 'otomatis'],
        ['kamera_sumber', 'webcam_laptop'],
        ['kamera_url', 'rtsp://192.168.1.10:554/stream1'],
        ['kamera_resolusi', '1280x720'],
        ['kamera_fps', '25'],
        ['esp32_api_key', $admin['api_key']],
        ['esp32_heartbeat', '10'],
        ['notif_berhasil', '1'],
        ['notif_ditolak', '1'],
        ['notif_gangguan', '1'],
        ['notif_tipe', 'popup'],
        ['auto_logout_menit', '15'],
        ['akses_gerbang_aktif', '1'],
    ];
    foreach ($set as $s) {
        if ($mysql) {
            $pdo->prepare('INSERT INTO settings (kunci, nilai) VALUES (?,?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)')->execute($s);
        } else {
            $pdo->prepare('INSERT INTO settings (kunci, nilai) VALUES (?,?) ON CONFLICT(kunci) DO UPDATE SET nilai = excluded.nilai')->execute($s);
        }
    }

    // log gerbang
    $gl = [
        [$t(360), 'sistem', 'Sistem KTM-Gate dimulai — semua perangkat terhubung', 'info'],
        [$t(300), 'sistem', 'RFID Reader (KCA) terhubung via ESP32', 'info'],
        [$t(2),   'sistem', 'Validasi kartu KCA (RFID) berhasil dalam 120 ms', 'info'],
    ];
    $st = $pdo->prepare('INSERT INTO gate_logs (waktu, aktor, aksi, status) VALUES (?,?,?,?)');
    foreach ($gl as $g) { $st->execute($g); }

    // akses log — 8 aktivitas terakhir hari ini (relatif "sekarang")
    $log = [
        // [menit lalu, pengguna_id, nama, uid, pelat, jenis, status, alasan, durasi]
        [142, 2, 'M. Irsyad Fitrah S.', 'E2-80-11-90-7C', 'L 1789 CD', 'mobil', 'berhasil', 'Valid (111 ms)', 111],
        [124, 1, 'Rahmad Radhifan',     'E2-80-11-90-4A', 'L 4421 MN', 'motor', 'berhasil', 'Valid (96 ms)',   96],
        [106, null, 'Pengguna Tidak Terdaftar', 'E2-80-11-95-3C', 'L 8675 KL', 'mobil', 'ditolak', 'Kartu tidak terdaftar', 64],
        [ 88, 4, 'Julio Harjo Maroni',  'E2-80-11-92-8E', 'L 1567 IJ', 'mobil', 'berhasil', 'Valid (102 ms)', 102],
        [ 70, 3, 'Rahmat Angga S.',     'E2-80-11-91-2B', 'L 1203 GH', 'mobil', 'berhasil', 'Valid (140 ms)', 140],
        [ 52, null, 'Pengguna Tidak Terdaftar', 'E2-80-11-97-A1', null, null, 'ditolak', 'Kartu tidak terdaftar', 58],
        [ 22, 2, 'M. Irsyad Fitrah S.', 'E2-80-11-90-7C', 'L 1789 CD', 'mobil', 'berhasil', 'Valid (111 ms)', 111],
        [  2, 1, 'Rahmad Radhifan',     'E2-80-11-90-4A', 'L 1432 AB', 'mobil', 'berhasil', 'Valid (120 ms)', 120],
    ];
    $st = $pdo->prepare('INSERT INTO akses_log (waktu, pengguna_id, nama_snapshot, uid_kartu, nomor_polisi, jenis_kendaraan, metode, status, alasan, sumber, durasi_ms) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($log as $l) { $st->execute([$t($l[0]), $l[1], $l[2], $l[3], $l[4], $l[5], 'kca_rfid', $l[6], $l[7], 'esp32', $l[8]]); }

    // contoh log kemarin (perbandingan "vs kemarin")
    $kem = date('Y-m-d ', strtotime('-1 day'));
    $logKemarin = [
        [$kem . '07:41:00', 1, 'Rahmad Radhifan', 'E2-80-11-90-4A', 'L 1432 AB', 'mobil', 'berhasil', 'Valid (98 ms)', 98],
        [$kem . '08:08:00', 2, 'M. Irsyad Fitrah S.', 'E2-80-11-90-7C', 'L 1789 CD', 'mobil', 'berhasil', 'Valid (120 ms)', 120],
        [$kem . '08:26:00', 4, 'Julio Harjo Maroni', 'E2-80-11-92-8E', 'L 1567 IJ', 'mobil', 'berhasil', 'Valid (105 ms)', 105],
        [$kem . '09:03:00', 5, 'Dr. Siti Aminah, M.T.', 'E2-80-11-94-0F', 'L 1844 XY', 'mobil', 'berhasil', 'Valid (132 ms)', 132],
        [$kem . '09:44:00', null, 'Pengguna Tidak Terdaftar', 'D3-11-07-22-9F', null, null, 'ditolak', 'Kartu tidak terdaftar', 61],
        [$kem . '10:17:00', 3, 'Rahmat Angga S.', 'E2-80-11-91-2B', 'L 1203 GH', 'mobil', 'berhasil', 'Valid (99 ms)', 99],
        [$kem . '11:05:00', 1, 'Rahmad Radhifan', 'E2-80-11-90-4A', 'L 4421 MN', 'motor', 'berhasil', 'Valid (87 ms)', 87],
        [$kem . '14:36:00', 2, 'M. Irsyad Fitrah S.', 'E2-80-11-90-7C', 'L 1789 CD', 'mobil', 'berhasil', 'Valid (129 ms)', 129],
        [$kem . '15:02:00', null, 'Pengguna Tidak Terdaftar', '0F-9A-33-5C-81', null, null, 'ditolak', 'Kartu tidak terdaftar', 55],
    ];
    $st = $pdo->prepare('INSERT INTO akses_log (waktu, pengguna_id, nama_snapshot, uid_kartu, nomor_polisi, jenis_kendaraan, metode, status, alasan, sumber, durasi_ms) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($logKemarin as $l) { $st->execute([$l[0], $l[1], $l[2], $l[3], $l[4], $l[5], 'kca_rfid', $l[6], $l[7], 'esp32', $l[8]]); }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalasi — <?= APP_NAME ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= APP_VERSION ?>">
</head>
<body class="auth-page">

<section class="auth-brand">
    <div class="auth-logo">
        <span class="brand-logo">
            <svg viewBox="0 0 48 48" fill="none">
                <rect x="4" y="6" width="40" height="36" rx="9" fill="currentColor" opacity="0.14"/>
                <rect x="22" y="10" width="4" height="26" rx="2" fill="currentColor"/>
                <g transform="rotate(-35 24 22)"><rect x="20.5" y="10" width="7" height="24" rx="2.5" fill="currentColor"/></g>
                <circle cx="24" cy="40" r="3.2" fill="#10B981"/>
            </svg>
        </span>
        <div><h1>KTM-Gate</h1><small>Installer v<?= APP_VERSION ?></small></div>
    </div>
    <p class="auth-desc">Instalasi <strong>Sistem Kontrol Akses Gerbang &amp; Monitoring Tel-U Surabaya</strong> berbasis Kartu Civitas Akademik (KCA). Proses ini membuat database, akun admin, dan data contoh.</p>
    <ul class="auth-fitur">
        <li><?= icon('storage') ?><span>Membuat seluruh tabel + data contoh (pengguna, kartu KCA, kendaraan, log akses).</span></li>
        <li><?= icon('key') ?><span>Membuat API key untuk modul ESP32 di gerbang.</span></li>
        <li><?= icon('settings') ?><span>Menulis konfigurasi ke <code>includes/config.local.php</code>.</span></li>
    </ul>
    <div class="foot">© <?= date('Y') ?> Telkom University Surabaya</div>
</section>

<section class="auth-panel">
    <div class="auth-panel-inner">

    <?php if ($langkah === 'terpasang'): ?>
        <h2>Sudah Terpasang</h2>
        <p class="sub">Sistem KTM-Gate sudah terinstal pada server ini. Demi keamanan, installer tidak dapat dijalankan ulang.</p>
        <div class="alert alert-info"><?= icon('info') ?><span>Hapus file <code>install.php</code> setelah instalasi berhasil. Untuk mengulang, hapus <code>includes/config.local.php</code> + database.</span></div>
        <a class="btn btn-primary btn-blok" href="login.php"><?= icon('login') ?> Lanjut ke Login</a>

    <?php elseif (!$lolos): ?>
        <h2>Kebutuhan Sistem Belum Terpenuhi</h2>
        <p class="sub">Perbaiki hal berikut lalu muat ulang halaman ini:</p>
        <div class="card" style="margin-bottom:16px">
            <div class="card-body" style="padding-top:20px">
                <?php foreach ($kebutuhan as $k): if (!$k[1]): ?>
                    <div class="alert alert-error" style="margin-bottom:8px"><?= icon('cancel') ?><span><?= e($k[0]) ?> — tidak tersedia<?= $k[2] ? ' (' . e($k[2]) . ')' : '' ?></span></div>
                <?php endif; endforeach; ?>
            </div>
        </div>

    <?php elseif ($langkah === 'selesai'): ?>
        <h2>Instalasi Berhasil 🎉</h2>
        <p class="sub">Sistem KTM-Gate siap digunakan.</p>
        <?php if ($error): ?><div class="alert alert-error"><?= icon('cancel') ?><span><?= e($error) ?></span></div><?php endif; ?>
        <?php if ($sukses): ?><div class="alert alert-sukses"><?= icon('check_circle') ?><span><?= e($sukses) ?></span></div><?php endif; ?>
        <div class="card" style="margin-bottom:16px">
            <div class="card-head"><h3><?= icon('key') ?> API Key ESP32</h3></div>
            <div class="card-body">
                <p style="font-family:monospace;word-break:break-all"><strong><?= e($apiKey) ?></strong></p>
                <p class="hint" style="font-size:0.78rem;color:var(--text-faint)">Simpan nilai ini — tempel di firmware ESP32 (konstanta <code>API_KEY</code>) dan di Pengaturan &gt; RFID/ESP32.</p>
            </div>
        </div>
        <a class="btn btn-primary btn-blok" href="login.php"><?= icon('login') ?> Masuk ke Dashboard</a>
        <div class="auth-bantuan"><?= icon('warning') ?><span>Untuk keamanan, <strong>hapus file install.php</strong> dari server sekarang.</span></div>

    <?php else: ?>
        <h2>Siapkan Instalasi</h2>
        <?php if ($error): ?><div class="alert alert-error" style="margin-bottom:16px"><?= icon('cancel') ?><span><?= e($error) ?></span></div><?php endif; ?>
        <?php if ($langkah === 'cek'): ?>
            <p class="sub">Semua kebutuhan sistem terpenuhi. Lanjutkan ke formulir instalasi.</p>
            <div class="card" style="margin-bottom:16px">
                <div class="card-body" style="padding-top:20px">
                    <?php foreach ($kebutuhan as $k): ?>
                        <div style="display:flex;align-items:center;gap:10px;padding:6px 0;font-size:0.86rem">
                            <span class="badge <?= $k[1] ? 'badge-success' : 'badge-netral' ?>"><?= icon($k[1] ? 'check_circle' : 'info') ?><?= $k[1] ? 'OK' : '—' ?></span>
                            <span><?= e($k[0]) ?></span>
                            <?php if ($k[2] && !$k[1]): ?><small style="color:var(--text-faint)"><?= e($k[2]) ?></small><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <a class="btn btn-primary btn-blok" href="install.php?mulai=1"><?= icon('bolt') ?> Mulai Instalasi</a>
        <?php else: ?>
        <form method="post" action="install.php" class="auth-form" autocomplete="off">
            <input type="hidden" name="pasang" value="1">

            <div class="field">
                <label>Database</label>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                    <label class="card" style="padding:12px;cursor:pointer">
                        <span class="cek"><input type="radio" name="driver" value="sqlite" <?= $envMysql ? '' : 'checked' ?> onchange="toggleDb()"> SQLite <small style="color:var(--text-faint)">(tanpa server)</small></span>
                    </label>
                    <label class="card" style="padding:12px;cursor:pointer">
                        <span class="cek"><input type="radio" name="driver" value="mysql" <?= $envMysql ? 'checked' : '' ?> onchange="toggleDb()"> MySQL / MariaDB</span>
                    </label>
                </div>
                <?php if ($envMysql): ?>
                <span class="hint" style="margin-top:6px;display:block"><?= icon('cloud_done') ?> Terdeteksi variabel MySQL Railway — kolom database di bawah terisi otomatis.</span>
                <?php endif; ?>
            </div>

            <div id="blokMysql" <?= $envMysql ? '' : 'hidden' ?>>
                <div class="field">
                    <label for="db_host">Host Database</label>
                    <input class="input" id="db_host" name="db_host" value="<?= e($envDb['host'] ?: 'localhost') ?>">
                </div>
                <div class="grid grid-2" style="margin-top:12px">
                    <div class="field"><label for="db_name">Nama Database</label><input class="input" id="db_name" name="db_name" value="<?= e($envDb['name'] ?: 'ktm_gate') ?>"></div>
                    <div class="field"><label for="db_port">Port</label><input class="input" id="db_port" name="db_port" value="<?= e($envDb['port'] ?: '3306') ?>"></div>
                </div>
                <div class="grid grid-2" style="margin-top:12px">
                    <div class="field"><label for="db_user">User Database</label><input class="input" id="db_user" name="db_user" value="<?= e($envDb['user'] ?: 'root') ?>"></div>
                    <div class="field"><label for="db_pass">Password Database</label><input class="input" type="password" id="db_pass" name="db_pass" value="<?= e($envDb['pass']) ?>"></div>
                </div>
            </div>

            <hr style="border:none;border-top:1px solid var(--border);margin:4px 0">

            <div class="field">
                <label for="admin_nama">Nama Lengkap Admin</label>
                <input class="input" id="admin_nama" name="admin_nama" value="Admin Keamanan Tel-U" required>
            </div>
            <div class="field">
                <label for="admin_username">Username Admin</label>
                <input class="input" id="admin_username" name="admin_username" value="admin" required>
            </div>
            <div class="field">
                <label for="admin_email">Email Kampus Admin</label>
                <input class="input" type="email" id="admin_email" name="admin_email" value="admin.keamanan@telkomuniversity.ac.id">
            </div>
            <div class="field">
                <label for="admin_password">Password Admin</label>
                <input class="input" type="password" id="admin_password" name="admin_password" required minlength="8" placeholder="minimal 8 karakter">
            </div>

            <div class="field">
                <label for="api_key">API Key ESP32</label>
                <div style="display:flex;gap:8px">
                    <input class="input" id="api_key" name="api_key" value="<?= e('ktmgate-' . bin2hex(random_bytes(12))) ?>" style="font-family:monospace">
                    <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('api_key').value='ktmgate-'+Math.random().toString(16).slice(2,10)+Math.random().toString(16).slice(2,10)"><?= icon('refresh') ?> Acak</button>
                </div>
                <span class="hint">Dipakai modul ESP32 untuk berkomunikasi dengan server ini.</span>
            </div>

            <button class="btn btn-primary btn-blok" type="submit"><?= icon('bolt') ?> Pasang Sekarang</button>
        </form>
        <div class="auth-bantuan">
            <?= icon('info') ?>
            <span>Akun contoh <strong>petugas / Petugas#2026</strong> ikut dibuat (data contoh sesuai desain: kartu KCA, kendaraan, dan riwayat akses). Semua bisa diubah setelah masuk.</span>
        </div>
        <?php endif; ?>
    <?php endif; ?>

    </div>
</section>

<script>
function toggleDb() {
  var mysql = document.querySelector('input[name=driver][value=mysql]').checked;
  document.getElementById('blokMysql').hidden = !mysql;
}
</script>
</body>
</html>
