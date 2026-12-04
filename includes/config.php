<?php
/**
 * ============================================================
 *  KTM-Gate — Konfigurasi Utama Sistem
 *  Sistem Kontrol Akses Gerbang & Monitoring Tel-U Surabaya
 * ============================================================
 *
 *  Cara pakai:
 *  1) Jalankan install.php lewat browser SEKALI untuk membuat
 *     database + akun admin. Installer akan menulis file
 *     includes/config.local.php yang MENIMPA nilai default di bawah.
 *  2) Atau edit langsung konstanta di file ini.
 *  3) Untuk produksi, isi DB_DRIVER = 'mysql'.
 */

// --------------------------------------------------------- //
//  JANGAN UBAH BAGIAN INI (override lokal / booting)
// --------------------------------------------------------- //

// blokir akses langsung file ini lewat browser
if (isset($_SERVER['SCRIPT_FILENAME']) && $_SERVER['SCRIPT_FILENAME'] === __FILE__) {
    http_response_code(403);
    exit('Akses ditolak.');
}

// install.php menulis nilai final ke config.local.php.
// File itu dimuat PERTAMA agar menimpa default di bawah.
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// --------------------------------------------------------- //
//  KONFIGURASI VIA LINGKUNGAN (ENV) — Railway / Docker / VPS
//  Prioritas: config.local.php  >  ENV  >  default di bawah.
//
//  Railway: tambahkan service "MySQL" ke project → variabel
//  MYSQLHOST, MYSQLPORT, MYSQLUSER, MYSQLPASSWORD, MYSQLDATABASE
//  otomatis terdeteksi → aplikasi langsung memakai MySQL tanpa
//  mengubah kode. Atau set manual variabel KTMGATE_DB_* .
//  Untuk SQLite di volume Railway: KTMGATE_DB_SQLITE_PATH=/data/ktm_gate.sqlite
// --------------------------------------------------------- //
$_envMysql = getenv('MYSQLHOST') !== false && getenv('MYSQLDATABASE') !== false;

if (!defined('DB_DRIVER')) {
    $d = strtolower((string)getenv('KTMGATE_DB_DRIVER'));
    if ($d === 'mysql' || $d === 'sqlite') define('DB_DRIVER', $d);
    elseif ($_envMysql) define('DB_DRIVER', 'mysql');
}
if (!defined('DB_HOST')) {
    if (getenv('KTMGATE_DB_HOST') !== false) define('DB_HOST', getenv('KTMGATE_DB_HOST'));
    elseif ($_envMysql) define('DB_HOST', getenv('MYSQLHOST'));
}
if (!defined('DB_PORT')) {
    if (getenv('KTMGATE_DB_PORT') !== false) define('DB_PORT', getenv('KTMGATE_DB_PORT'));
    elseif (getenv('MYSQLPORT') !== false) define('DB_PORT', getenv('MYSQLPORT'));
}
if (!defined('DB_NAME')) {
    if (getenv('KTMGATE_DB_NAME') !== false) define('DB_NAME', getenv('KTMGATE_DB_NAME'));
    elseif ($_envMysql) define('DB_NAME', getenv('MYSQLDATABASE'));
}
if (!defined('DB_USER')) {
    if (getenv('KTMGATE_DB_USER') !== false) define('DB_USER', getenv('KTMGATE_DB_USER'));
    elseif (getenv('MYSQLUSER') !== false) define('DB_USER', getenv('MYSQLUSER'));
}
if (!defined('DB_PASS')) {
    if (getenv('KTMGATE_DB_PASS') !== false) define('DB_PASS', getenv('KTMGATE_DB_PASS'));
    elseif (getenv('MYSQLPASSWORD') !== false) define('DB_PASS', getenv('MYSQLPASSWORD'));
}
if (!defined('DB_SQLITE_PATH') && getenv('KTMGATE_DB_SQLITE_PATH') !== false) {
    define('DB_SQLITE_PATH', getenv('KTMGATE_DB_SQLITE_PATH')); // mis. /data volume Railway
}
if (!defined('ESP32_API_KEY') && getenv('KTMGATE_API_KEY') !== false) {
    define('ESP32_API_KEY', getenv('KTMGATE_API_KEY'));
}
if (!defined('UPLOAD_DIR') && getenv('KTMGATE_UPLOAD_DIR') !== false) {
    define('UPLOAD_DIR', getenv('KTMGATE_UPLOAD_DIR'));         // mis. /data/uploads volume Railway
}

// --------------------------------------------------------- //
//  DATABASE (default — tertimpa config.local.php bila ada)
// --------------------------------------------------------- //
// 'sqlite' : tanpa server DB — langsung jalan (demo/prototype,
//            atau instalasi kecil). File DB di database/ktm_gate.sqlite
// 'mysql'  : produksi — MySQL / MariaDB (XAMPP, LAMP, cPanel, dll.)
if (!defined('DB_DRIVER')) define('DB_DRIVER', 'sqlite');

if (!defined('DB_HOST'))    define('DB_HOST', 'localhost');
if (!defined('DB_PORT'))    define('DB_PORT', '3306');
if (!defined('DB_NAME'))    define('DB_NAME', 'ktm_gate');
if (!defined('DB_USER'))    define('DB_USER', 'root');
if (!defined('DB_PASS'))    define('DB_PASS', '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

if (!defined('DB_SQLITE_PATH')) define('DB_SQLITE_PATH', __DIR__ . '/../database/ktm_gate.sqlite');

// --------------------------------------------------------- //
//  IDENTITAS SISTEM
// --------------------------------------------------------- //
if (!defined('APP_NAME'))     define('APP_NAME', 'KTM-Gate');
if (!defined('APP_VERSION'))  define('APP_VERSION', '1.2.4');
if (!defined('APP_TIMEZONE')) define('APP_TIMEZONE', 'Asia/Jakarta');

// --------------------------------------------------------- //
//  KEAMANAN
// --------------------------------------------------------- //
if (!defined('ESP32_API_KEY')) define('ESP32_API_KEY', 'ktmgate-default-api-key-2026');
if (!defined('DEFAULT_AUTO_LOGOUT_MENIT')) define('DEFAULT_AUTO_LOGOUT_MENIT', 15);
if (!defined('SESSION_NAME'))  define('SESSION_NAME', 'KTMGATESESSID');

// --------------------------------------------------------- //
//  PATH
// --------------------------------------------------------- //
if (!defined('APP_ROOT'))  define('APP_ROOT', dirname(__DIR__));
if (!defined('UPLOAD_DIR')) define('UPLOAD_DIR', APP_ROOT . '/uploads');
if (!defined('UPLOAD_URL')) define('UPLOAD_URL', 'uploads');

date_default_timezone_set(APP_TIMEZONE);

error_reporting(E_ALL);
ini_set('display_errors', '0');          // produksi: 0. Debug: '1'
ini_set('log_errors', '1');

/**
 * Koneksi PDO tunggal (lazy).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        if (DB_DRIVER === 'mysql') {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s',
                DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } else {
            $dir = dirname(DB_SQLITE_PATH);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        }
    } catch (PDOException $e) {
        http_response_code(500);
        $detail = htmlspecialchars($e->getMessage());
        exit("Kesalahan koneksi database. Jalankan <a href='install.php'>install.php</a> dulu.<br><small>{$detail}</small>");
    }

    return $pdo;
}

/** true bila sistem sudah terinstall (tabel users ada). */
function app_installed(): bool
{
    static $installed = null;
    if ($installed === null) {
        try {
            $driver = DB_DRIVER === 'mysql' ? 'mysql' : 'sqlite';
            if ($driver === 'mysql') {
                $q = db()->query("SHOW TABLES LIKE 'users'");
                $installed = $q && $q->fetch();
            } else {
                $q = db()->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'");
                $installed = $q && $q->fetch();
            }
        } catch (Throwable $t) {
            $installed = false;
        }
    }
    return (bool)$installed;
}
