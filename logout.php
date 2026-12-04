<?php
/** KTM-Gate — Logout. */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/auth.php';
require_login();
auth_logout();
header('Location: login.php');
exit;
