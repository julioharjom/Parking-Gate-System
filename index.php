<?php
/** KTM-Gate — Halaman depan: arahkan ke dashboard (atau login/install). */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/functions.php';

if (!app_installed()) {
    header('Location: install.php');
    exit;
}
require __DIR__ . '/includes/auth.php';
auth_boot();

if (empty($_SESSION['uid'])) {
    header('Location: login.php');
} else {
    header('Location: dashboard.php');
}
exit;
