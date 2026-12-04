<?php
/**
 * KTM-Gate — Halaman Login, Lupa Password, Reset Password.
 * Akses terbatas untuk Petugas Keamanan & Admin Tel-U Surabaya.
 */
require __DIR__ . '/includes/config.php';

if (!app_installed()) {
    header('Location: install.php');
    exit;
}
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/auth.php';
auth_boot();

// sudah login? → langsung dashboard
if (!empty($_SESSION['uid'])) {
    header('Location: dashboard.php');
    exit;
}

$mode    = $_GET['mode'] ?? 'login';          // login | lupa | reset
$token   = $_GET['token'] ?? '';
$error   = '';
$sukses  = '';
$resetLink = '';

/* ---------- PROSES LOGIN ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode === 'login') {
    csrf_check();
    $err = auth_login($_POST['username'] ?? '', $_POST['password'] ?? '', !empty($_POST['ingat']));
    if ($err) {
        $error = $err[0];
    } else {
        header('Location: dashboard.php');
        exit;
    }
}

/* ---------- PROSES LUPA PASSWORD ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode === 'lupa') {
    csrf_check();
    $hasil = buat_token_reset($_POST['kontak'] ?? '');
    if (!$hasil) {
        $error = 'Akun tidak ditemukan. Periksa kembali email kampus atau NIP Anda.';
    } else {
        $sukses    = 'Tautan pemulihan berhasil dibuat. Berlaku 1 jam.';
        $resetLink = 'login.php?mode=reset&token=' . $hasil['token'];
        gate_log('Permintaan reset password', 'warning', $hasil['user']['nama_lengkap']);
    }
}

/* ---------- PROSES RESET PASSWORD ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode === 'reset') {
    csrf_check();
    $token   = $_POST['token'] ?? '';
    $pass    = $_POST['password'] ?? '';
    $pass2   = $_POST['password2'] ?? '';
    if ($pass !== $pass2) {
        $error = 'Konfirmasi password tidak sama.';
    } elseif (strlen($pass) < 8) {
        $error = 'Password minimal 8 karakter.';
    } elseif (!gunakan_token_reset($token, $pass)) {
        $error = 'Tautan reset tidak valid atau kedaluwarsa.';
    } else {
        $sukses = 'Password berhasil diubah. Silakan masuk dengan password baru.';
        $mode   = 'login';
    }
}

$timeout = !empty($_GET['timeout']);
?>
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk — <?= APP_NAME ?></title>
<meta name="robots" content="noindex,nofollow">
<script>
(function () {
  var t = localStorage.getItem('ktm-theme');
  if (!t) t = (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) ? 'light' : 'dark';
  document.documentElement.setAttribute('data-theme', t);
})();
</script>
<link rel="stylesheet" href="assets/css/style.css?v=<?= APP_VERSION ?>">
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
</head>
<body class="auth-page">

<!-- ===== PANEL KIRI: BRAND ===== -->
<section class="auth-brand">
    <div class="auth-logo">
        <span class="brand-logo">
            <img src="assets/img/logo-telkom.svg" alt="Logo Telkom" style="width: 80px; height: 60px; object-fit: contain; display: block;">
        </span>
        <div>
            <h1>KTM-Gate</h1>
            <small>Tel-U Surabaya</small>
        </div>
    </div>

    <p class="auth-desc">
        <strong>Sistem Kontrol Akses Gerbang &amp; Monitoring</strong> Tel-U Surabaya
        berbasis <strong>Kartu Civitas Akademik (KCA)</strong> dan dashboard monitoring
        secara real-time.
    </p>

    <ul class="auth-fitur">
        <li><?= icon('contactless') ?><span>Validasi kartu KCA (RFID) otomatis oleh modul ESP32 pada gerbang kampus.</span></li>
        <li><?= icon('videocam') ?><span>Live monitoring kamera &amp; pemindaian kartu melalui kamera laptop.</span></li>
        <li><?= icon('analytics') ?><span>Dashboard statistik akses, riwayat lengkap, dan kontrol palang gerbang.</span></li>
        <li><?= icon('shield') ?><span>Notifikasi keamanan &amp; pencatatan seluruh aktivitas akses gerbang.</span></li>
    </ul>

    <div class="foot">© <?= date('Y') ?> Telkom University Surabaya · v<?= APP_VERSION ?></div>
</section>

<!-- ===== PANEL KANAN: FORM ===== -->
<section class="auth-panel">
    <div class="auth-theme-toggle">
        <button class="icon-btn" id="btnTheme" aria-label="Ganti tema terang/gelap" title="Ganti tema">
            <span class="theme-ic-moon"><?= icon('dark_mode') ?></span>
            <span class="theme-ic-sun"><?= icon('light_mode') ?></span>
        </button>
    </div>

    <div class="auth-panel-inner">
        <?php if ($mode === 'lupa'): ?>
            <!-- ============ LUPA PASSWORD ============ -->
            <a class="auth-back" href="login.php"><?= icon('arrow_back') ?> Kembali ke halaman masuk</a>
            <h2>Reset Kata Sandi</h2>
            <p class="sub">Masukkan email kampus atau NIP Anda untuk menerima tautan pemulihan kata sandi.</p>

            <?php if ($error): ?><div class="alert alert-error"><?= icon('cancel') ?><span><?= e($error) ?></span></div><?php endif; ?>
            <?php if ($sukses): ?>
                <div class="alert alert-sukses"><?= icon('check_circle') ?><span><?= e($sukses) ?></span></div>
                <div class="alert alert-info">
                    <?= icon('info') ?>
                    <span>Intranet tanpa SMTP: tautan reset ditampilkan langsung di bawah ini
                    (di produksi dikirim via email).<br>
                    <a href="<?= e($resetLink) ?>"><?= e($resetLink) ?></a></span>
                </div>
            <?php endif; ?>

            <form class="auth-form" method="post" action="login.php?mode=lupa" autocomplete="off">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="kontak">Email Kampus atau NIP</label>
                    <div class="input-ikon">
                        <?= icon('mail') ?>
                        <input class="input" type="text" id="kontak" name="kontak" required
                               placeholder="admin.keamanan@telkomuniversity.ac.id" autofocus>
                    </div>
                    <span class="hint">Contoh: admin.keamanan@telkomuniversity.ac.id atau 1991030814</span>
                </div>
                <button class="btn btn-primary btn-blok" type="submit"><?= icon('mail') ?> Kirim Tautan Reset</button>
            </form>

        <?php elseif ($mode === 'reset' || ($mode === 'reset' && $token)): ?>
            <!-- ============ RESET PASSWORD (dari tautan) ============ -->
            <a class="auth-back" href="login.php"><?= icon('arrow_back') ?> Kembali ke halaman masuk</a>
            <h2>Buat Kata Sandi Baru</h2>
            <?php if (!cek_token_reset($token) && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
                <div class="alert alert-error"><?= icon('cancel') ?><span>Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.</span></div>
            <?php else: ?>
            <p class="sub">Masukkan password baru untuk akun Anda.</p>
            <?php if ($error): ?><div class="alert alert-error"><?= icon('cancel') ?><span><?= e($error) ?></span></div><?php endif; ?>
            <form class="auth-form" id="formReset" method="post" action="login.php?mode=reset" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div class="field">
                    <label for="password">Password</label>
                    <div class="input-ikon">
                        <?= icon('lock') ?>
                        <input class="input padanan-kanan" type="password" id="password" name="password" required minlength="8" placeholder="••••••••••">
                        <button type="button" class="btn-mata" data-target="password" aria-label="Tampilkan password"><?= icon('visibility') ?></button>
                    </div>
                    <span class="hint">Minimal 8 karakter, kombinasi huruf dan angka disarankan.</span>
                </div>
                <div class="field">
                    <label for="password2">Konfirmasi Password</label>
                    <div class="input-ikon">
                        <?= icon('lock_reset') ?>
                        <input class="input padanan-kanan" type="password" id="password2" name="password2" required minlength="8" placeholder="••••••••••">
                        <button type="button" class="btn-mata" data-target="password2" aria-label="Tampilkan password"><?= icon('visibility') ?></button>
                    </div>
                </div>
                <button class="btn btn-primary btn-blok" type="submit"><?= icon('check_circle') ?> Simpan Password Baru</button>
            </form>
            <?php endif; ?>

        <?php else: ?>
            <!-- ============ LOGIN ============ -->
            <h2>Selamat Datang</h2>
            <p class="sub">Masuk untuk mengelola dan memantau akses gerbang kampus.</p>

            <?php if ($error): ?><div class="alert alert-error"><?= icon('cancel') ?><span><?= e($error) ?></span></div><?php endif; ?>
            <?php if ($timeout): ?><div class="alert alert-warning"><?= icon('schedule') ?><span>Sesi berakhir karena tidak ada aktivitas. Silakan masuk kembali.</span></div><?php endif; ?>
            <?php if ($sukses): ?><div class="alert alert-sukses"><?= icon('check_circle') ?><span><?= e($sukses) ?></span></div><?php endif; ?>

            <form class="auth-form" method="post" action="login.php" autocomplete="off">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="username">Username atau NIP</label>
                    <div class="input-ikon">
                        <?= icon('person') ?>
                        <input class="input" type="text" id="username" name="username" required
                               placeholder="admin.keamanan@telkomuniversity.ac.id" autofocus
                               value="<?= e($_POST['username'] ?? '') ?>">
                    </div>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <div class="input-ikon">
                        <?= icon('lock') ?>
                        <input class="input padanan-kanan" type="password" id="password" name="password" required placeholder="••••••••••">
                        <button type="button" class="btn-mata" data-target="password" aria-label="Tampilkan password"><?= icon('visibility') ?></button>
                    </div>
                </div>
                <div class="auth-row">
                    <label class="cek"><input type="checkbox" name="ingat" value="1"> Ingat sesi saya</label>
                    <a href="login.php?mode=lupa" class="text-soft">Lupa password?</a>
                </div>
                <button class="btn btn-primary btn-blok" type="submit"><?= icon('login') ?> Masuk ke Dashboard</button>
            </form>

            <div class="auth-bantuan">
                <?= icon('call') ?>
                <span>Butuh bantuan segera saat pergantian shift? Hubungi <strong>Pusat Kontrol (Ext. 2104)</strong>.<br>
                <small>Akses terbatas untuk Petugas Keamanan &amp; Admin Tel-U Surabaya.</small></span>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
/* tema + toggle mata password */
(function () {
  var html = document.documentElement;
  var btn = document.getElementById('btnTheme');
  if (btn) btn.addEventListener('click', function () {
    var t = html.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    html.setAttribute('data-theme', t);
    localStorage.setItem('ktm-theme', t);
  });

  document.querySelectorAll('.btn-mata').forEach(function (b) {
    b.addEventListener('click', function () {
      var input = document.getElementById(b.dataset.target);
      if (!input) return;
      var tampil = input.type === 'password';
      input.type = tampil ? 'text' : 'password';
      b.innerHTML = tampil
        ? '<svg class="icon" viewBox="0 -960 960 960" fill="currentColor"><path d="M640-280q0-83-58.5-141.5T440-480q-83 0-141.5 58.5T240-280q0 9 1 18t3 18q-35-31-59.5-74T160-440q0-39 11-78t36-76q44-63 108.5-104.5T440-780q91 0 162 41.5T740-620q23 37 33.5 76T784-466q-24 44-58 78t-84 53q2-9 3-18.5t1-18.5Zm-200 80q-38 0-72.5-14.5T306-156q14-28 46-38.5t68-10.5q36 0 68 10.5t46 38.5q-27 27-61.5 41.5T440-200Zm0-340q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Zm0-60Zm246 158Zm-246 314Z"/></svg>'
        : '<svg class="icon" viewBox="0 -960 960 960" fill="currentColor"><path d="M480-320q75 0 127.5-52.5T660-500q0-75-52.5-127.5T480-680q-75 0-127.5 52.5T300-500q0 75 52.5 127.5T480-320Zm0-72q-45 0-76.5-31.5T372-500q0-45 31.5-76.5T480-608q45 0 76.5 31.5T588-500q0 45-31.5 76.5T480-392Zm0 192q-146 0-266-81.5T40-500q54-137 174-218.5T480-800q146 0 266 81.5T920-500q-54 137-174 218.5T480-200Zm0-92q105 0 190.5-58T812-500q-56-92-141.5-150T480-708q-105 0-190.5 58T148-500q56 92 141.5 150T480-292Zm0-208Z"/></svg>';
    });
  });
})();
</script>
</body>
</html>
