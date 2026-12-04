<?php
/**
 * KTM-Gate — Footer layout bersama.
 * Halaman pemanggil bisa set: $extraScripts (string HTML <script src>).
 */
$extraScripts = $extraScripts ?? '';
?>
    </main><!-- /.content -->

    <footer class="app-foot">
        <span>© <?= date('Y') ?> <?= APP_NAME ?> — Sistem Kontrol Akses Gerbang &amp; Monitoring Tel-U Surabaya</span>
        <span>Waktu server: Asia/Jakarta (WIB)</span>
    </footer>
</div><!-- /.main-wrap -->

<!-- ============ TOAST NOTIFIKASI ============ -->
<div class="toast-wrap" id="toastWrap" aria-live="polite"></div>

<!-- ============ MODAL DETAIL AKSES (kolom Lampiran) ============ -->
<div class="modal-backdrop" id="modalDetail" hidden>
    <div class="modal lebar" role="dialog" aria-modal="true" aria-labelledby="mdJudul">
        <div class="modal-head">
            <?= icon('badge') ?>
            <h3 id="mdJudul">Detail Akses</h3>
            <span id="mdStatus"></span>
            <button class="icon-btn tutup" id="mdTutup" aria-label="Tutup"><?= icon('close') ?></button>
        </div>
        <div class="modal-body" id="mdBody"></div>
        <div class="modal-foot">
            <a class="btn btn-ghost btn-sm" id="mdLengkap" href="#"><?= icon('history') ?> Halaman Lengkap</a>
            <a class="btn btn-soft btn-sm" id="mdBukti" href="#" target="_blank"><?= icon('download') ?> Unduh Bukti Akses</a>
        </div>
    </div>
</div>

<!-- ============ NOTIFIKASI PANEL ============ -->
<div class="notif-panel" id="notifPanel" hidden>
    <div class="notif-head">
        <strong>Notifikasi</strong>
        <button class="icon-btn" id="btnNotifClose" aria-label="Tutup"><?= icon('close') ?></button>
    </div>
    <div class="notif-body" id="notifBody">
        <div class="notif-empty"><?= icon('notifications') ?><span>Belum ada notifikasi baru</span></div>
    </div>
</div>

<script>
/* konfigurasi global JS */
window.KTMGATE = {
    csrf: <?= json_encode(csrf_token()) ?>,
    api: 'api/web.php',
    pollMs: 3000,
    user: <?= json_encode(['nama' => $user['nama'] ?? '', 'peran' => $user['peran'] ?? ''], JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="assets/js/ikon.js?v=<?= APP_VERSION ?>"></script>
<script src="assets/js/app.js?v=<?= APP_VERSION ?>"></script>
<?= $extraScripts ?>
</body>
</html>
