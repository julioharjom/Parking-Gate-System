<?php
/**
 * KTM-Gate — Autentikasi & Sesi.
 *
 * - Session dgn cookie HttpOnly + SameSite=Lax (+ Secure bila HTTPS).
 * - Auto-logout setelah idle N menit (default 15, dari Pengaturan > Keamanan).
 * - "Ingat sesi saya": cookie session berumur 7 hari (tanpa memperpanjang idle).
 * - CSRF token untuk semua form POST.
 * - Pembatasan percobaan login (5x / 10 menit, per sesi).
 */

function auth_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = is_https();
    session_name(SESSION_NAME);
    // Path cookie = folder ROOT aplikasi. Skrip di /api/ (web.php, esp32.php) harus
    // memakai path yang SAMA dengan halaman biasa; bila tidak, browser menyimpan dua
    // cookie sesi (path "/" dan "/api") dan API membaca cookie /api yang kosong
    // => dashboard tidak bisa membaca data & tombol palang gagal.
    $skrip = $_SERVER['SCRIPT_NAME'] ?? '';
    $dasar = preg_replace('#/api/[^/]*$#', '', $skrip, -1, $dalamApi);
    if (!$dalamApi) {
        $dasar = preg_replace('#/[^/]*$#', '', $skrip);
    }
    $cookiePath = $dasar !== '' ? $dasar : '/';
    session_set_cookie_params([
        'lifetime' => 0,                 // cookie sesi (browser ditutup = habis)
        'path'     => $cookiePath,
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    // bersihkan cookie sesi "nyasar" dari versi lama (path /api) di browser pengguna.
    // (harus SETELAH session_start, yang menghapus header cookie bernama sama)
    if (!headers_sent()) {
        setcookie(SESSION_NAME, '', ['expires' => 1, 'path' => rtrim($dasar, '/') . '/api', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    }
}

/** Login. Return array error (kosong bila sukses). */
function auth_login(string $username, string $password, bool $ingat): array
{
    auth_boot();
    $errors = [];

    // throttle sederhana
    $coba = $_SESSION['login_coba'] ?? ['n' => 0, 't' => time()];
    if (time() - $coba['t'] > 600) {
        $coba = ['n' => 0, 't' => time()];
    }
    if (($coba['n'] ?? 0) >= 5) {
        return ['Terlalu banyak percobaan. Coba lagi dalam ' . (600 - (time() - $coba['t'])) . ' detik.'];
    }
    $coba['n']++;
    $coba['t'] = time();
    $_SESSION['login_coba'] = $coba;

    $username = trim($username);
    if ($username === '' || $password === '') {
        return ['Username dan password wajib diisi.'];
    }

    $st = db()->prepare(
        'SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1'
    );
    $st->execute([$username, $username]);
    $user = $st->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['Username atau password salah.'];
    }

    // sukses → reset counter, isi sesi
    unset($_SESSION['login_coba']);
    session_regenerate_id(true);
    $_SESSION['uid']        = (int)$user['id'];
    $_SESSION['peran']      = $user['peran'];
    $_SESSION['nama']       = $user['nama_lengkap'];
    $_SESSION['login_at']   = time();
    $_SESSION['last_act']   = time();
    $_SESSION['csrf']       = bin2hex(random_bytes(32));

    db()->prepare('UPDATE users SET last_login = ? WHERE id = ?')
        ->execute([date('Y-m-d H:i:s'), $user['id']]);
    gate_log('Login berhasil', 'info', $user['nama_lengkap']);

    if ($ingat) {
        // cookie 7 hari (id sesi PHP di cookie custom)
        setcookie('ktmgate_ingat', '1', [
            'expires'  => time() + 7 * 86400,
            'path'     => preg_replace('#/[^/]*$#', '', $_SERVER['SCRIPT_NAME'] ?? '') ?: '/',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    return [];
}

/** Data user yang login (atau null). */
function current_user(): ?array
{
    auth_boot();
    if (empty($_SESSION['uid'])) {
        return null;
    }
    return [
        'id'        => (int)$_SESSION['uid'],
        'peran'     => $_SESSION['peran'] ?? 'petugas',
        'nama'      => $_SESSION['nama'] ?? 'Pengguna',
        'login_at'  => $_SESSION['login_at'] ?? time(),
    ];
}

/** Wajib login — redirect ke login.php bila belum. */
function require_login(): void
{
    auth_boot();
    $menit = max(1, (int)(setting('auto_logout_menit', DEFAULT_AUTO_LOGOUT_MENIT)));
    if (!empty($_SESSION['uid'])) {
        $idle = time() - (int)($_SESSION['last_act'] ?? time());
        if ($idle > $menit * 60) {
            auth_logout(true);
            header('Location: login.php?timeout=1');
            exit;
        }
        $_SESSION['last_act'] = time();
        return;
    }
    $halaman = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($halaman !== 'login.php') {
        header('Location: login.php');
        exit;
    }
}

/** Wajib peran admin. */
function require_admin(): void
{
    require_login();
    if ((current_user()['peran'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Akses ditolak — fitur ini hanya untuk Admin.');
    }
}

/** Logout (opsional karena idle). */
function auth_logout(bool $karenaIdle = false): void
{
    auth_boot();
    $nama = $_SESSION['nama'] ?? null;
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path'    => $p['path'], 'domain' => $p['domain'],
            'secure'  => $p['secure'], 'httponly' => $p['httponly'],
        ]);
    }
    setcookie('ktmgate_ingat', '', ['expires' => time() - 42000, 'path' => '/']);
    session_destroy();
    if ($nama) {
        try {
            gate_log($karenaIdle ? 'Logout otomatis (idle)' : 'Logout', 'info', $nama);
        } catch (Throwable $t) { /* ignore */ }
    }
}

/** Token CSRF sesi. */
function csrf_token(): string
{
    auth_boot();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Hidden input untuk form. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Verifikasi token CSRF POST; tolak bila salah. */
function csrf_check(): void
{
    auth_boot();
    $token = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $token)) {
        http_response_code(419);
        exit('Sesi kedaluwarsa atau token tidak valid. Muat ulang halaman.');
    }
}

/* =====================================================
 *  LUPA / RESET PASSWORD (tanpa SMTP di intranet:
 *  tautan reset ditampilkan di layar & dicatat di log)
 * ===================================================== */

/** Buat token reset untuk user (email / NIP / username). Return token atau null. */
function buat_token_reset(string $kontak): ?array
{
    $kontak = trim($kontak);
    $st = db()->prepare('SELECT * FROM users WHERE email = ? OR username = ? LIMIT 1');
    $st->execute([$kontak, $kontak]);
    $user = $st->fetch();
    if (!$user) {
        return null;
    }
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?,?,?)')
        ->execute([$user['id'], $token, date('Y-m-d H:i:s', time() + 3600)]);
    return ['user' => $user, 'token' => $token];
}

/** Validasi token reset (belum expired & belum dipakai). */
function cek_token_reset(string $token): ?array
{
    $st = db()->prepare(
        'SELECT pr.*, u.username, u.nama_lengkap FROM password_resets pr
         JOIN users u ON u.id = pr.user_id
         WHERE pr.token = ? AND pr.used = 0 AND pr.expires_at > ? LIMIT 1'
    );
    $st->execute([$token, date('Y-m-d H:i:s')]);
    return $st->fetch() ?: null;
}

/** Pakai token + set password baru. */
function gunakan_token_reset(string $token, string $passwordBaru): bool
{
    $pr = cek_token_reset($token);
    if (!$pr) {
        return false;
    }
    if (strlen($passwordBaru) < 8) {
        return false;
    }
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($passwordBaru, PASSWORD_DEFAULT), $pr['user_id']]);
    db()->prepare('UPDATE password_resets SET used = 1 WHERE id = ?')->execute([$pr['id']]);
    gate_log('Reset password berhasil', 'info', $pr['nama_lengkap']);
    return true;
}
