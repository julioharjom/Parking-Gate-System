<?php
/**
 * KTM-Gate — Router untuk server PHP bawaan (`php -S`).
 *
 * Dipakai:
 *  - localhost : `php -S localhost:8080 router.php`  (atau `bash start.sh`)
 *  - Railway   : Procfile → `bash start.sh` → `php -S 0.0.0.0:$PORT router.php`
 *
 * Server bawaan PHP dan nginx tidak membaca .htaccess, jadi router ini
 * yang memblokir akses langsung file sensitif (konfigurasi, database SQLite,
 * folder internal). Semua file lain dilayani seperti biasa.
 */
$path  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path  = rawurldecode($path);
$kecil = strtolower($path);

/* 1) coba akses folder internal → 404 (dianggap tidak ada) */
foreach (['/includes', '/database', '/esp32', '/.git', '/docs'] as $folder) {
    if ($kecil === $folder || strpos($kecil, $folder . '/') === 0) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit("404 Not Found");
    }
}

/* 2) file sensitif di lokasi mana pun → 404 */
$nama = basename($kecil);
if (preg_match('/\.(sqlite3?|db|log)$/', $nama) || $nama === 'config.local.php') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit("404 Not Found");
}

/* 3) percobaan path traversal → tolak */
if (strpos($path, '..') !== false) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Bad Request");
}

/* 4) lainnya: layani file biasa (php, css, js, gambar, uploads, favicon) */
return false;
