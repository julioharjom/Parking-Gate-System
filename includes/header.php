<?php
/**
 * KTM-Gate — Header layout bersama (sidebar + topbar).
 * Halaman pemanggil wajib set: $pageTitle, $active ('dashboard'|'monitoring'|'pengguna'|'riwayat'|'pengaturan').
 * Opsional: $pageDesc, $extraHead (string HTML tambahan di <head>).
 */
$user = current_user();
$active = $active ?? '';
$extraHead = $extraHead ?? '';
?>
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'KTM-Gate') ?> — <?= APP_NAME ?></title>
<meta name="robots" content="noindex,nofollow">
<script>
/* pasang tema SEBELUM CSS render (hindari flash) */
(function () {
  var t = localStorage.getItem('ktm-theme');
  if (!t) t = (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) ? 'light' : 'dark';
  document.documentElement.setAttribute('data-theme', t);
})();
</script>
<link rel="stylesheet" href="assets/css/style.css?v=<?= APP_VERSION ?>">
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<?= $extraHead ?>
</head>
<body class="app">

<!-- ============ SIDEBAR ============ -->
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <span class="brand-logo" aria-hidden="true">
            <img src="assets/img/logo-telkom.svg" alt="Logo Telkom" style="width: 32px; height: 32px; object-fit: contain; display: block;">
        </span>
        <div class="brand-text">
            <strong>KTM-Gate</strong>
            <small>Tel-U Surabaya</small>
        </div>
    </div>

    
    <nav class="sidebar-nav" aria-label="Navigasi utama">
        <a href="dashboard.php" class="nav-item <?= $active === 'dashboard' ? 'active' : '' ?>">
            <?= icon('dashboard') ?><span>Dashboard</span>
        </a>
        <a href="monitoring.php" class="nav-item <?= $active === 'monitoring' ? 'active' : '' ?>">
            <?= icon('videocam') ?><span>Live Monitoring</span>
        </a>
        <a href="pengguna.php" class="nav-item <?= $active === 'pengguna' ? 'active' : '' ?>">
            <?= icon('person') ?><span>Data Pengguna &amp; Kendaraan</span>
        </a>
        <a href="riwayat.php" class="nav-item <?= $active === 'riwayat' ? 'active' : '' ?>">
            <?= icon('history') ?><span>Riwayat Akses</span>
        </a>
        <a href="pengaturan.php" class="nav-item <?= $active === 'pengaturan' ? 'active' : '' ?>">
            <?= icon('settings') ?><span>Pengaturan</span>
        </a>
    </nav>

    <div class="sidebar-foot">
        <div class="esp32-mini" id="esp32Mini" title="Status modul ESP32">
            <span class="dot" id="esp32MiniDot"></span>
            <span id="esp32MiniText">ESP32 …</span>
        </div>
        <div class="sidebar-version">v<?= APP_VERSION ?> · Sistem Online</div>
    </div>
</aside>

<!-- ============ KONTEN UTAMA ============ -->
<div class="main-wrap">
    <header class="topbar">
        <button class="icon-btn only-mobile" id="btnSidebar" aria-label="Buka menu">
            <?= icon('menu') ?>
        </button>
        <div class="topbar-title">
            <h1><?= e($pageTitle ?? '') ?></h1>
            <?php if (!empty($pageDesc)): ?><p><?= $pageDesc ?></p><?php endif; ?>
        </div>
        <div class="topbar-actions">
            <div class="topbar-clock" aria-live="off">
                <span class="clock-date" id="clockDate">—</span>
                <span class="clock-time" id="clockTime">--:--:--</span>
            </div>
            <button class="icon-btn" id="btnTheme" aria-label="Ganti tema terang/gelap" title="Ganti tema">
                <span class="theme-ic-moon"><?= icon('dark_mode') ?></span>
                <span class="theme-ic-sun"><?= icon('light_mode') ?></span>
            </button>
            <button class="icon-btn has-dot" id="btnNotif" aria-label="Notifikasi" title="Notifikasi">
                <?= icon('notifications') ?>
                <span class="notif-dot" id="notifDot" hidden></span>
            </button>
            <div class="user-chip" id="userChip">
                <span class="avatar"><?= strtoupper(mb_substr($user['nama'] ?? 'U', 0, 1)) ?></span>
                <span class="user-meta">
                    <strong><?= e($user['nama'] ?? '') ?></strong>
                    <small><?= e($user['peran'] ?? '') === 'admin' ? 'Admin' : 'Petugas Keamanan' ?></small>
                </span>
                <a href="logout.php" class="icon-btn" title="Keluar" aria-label="Keluar"><?= icon('logout') ?></a>
            </div>
        </div>
    </header>

    <main class="content" id="content">
        <?php if (!empty($flash)): ?>
        <div class="alert alert-<?= e($flash['tipe'] ?? 'info') ?>">
            <?= icon($flash['tipe'] === 'sukses' ? 'check_circle' : 'info') ?>
            <span><?= e($flash['pesan'] ?? '') ?></span>
        </div>
        <?php endif; ?>
