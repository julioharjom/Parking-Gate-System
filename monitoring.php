<?php
/**
 * KTM-Gate — Live Monitoring.
 * Pemantauan kamera (webcam laptop / IP camera) + pemindaian kartu KCA via QR
 * menggunakan kamera laptop. Hasil scan dikirim ke server → palang dibuka via ESP32.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/auth.php';
require_login();

$pageTitle = 'Live Monitoring';
$active    = 'monitoring';
$pageDesc  = 'Pemantauan kamera dan status akses gerbang kampus secara real-time.';

$sumberKamera = setting('kamera_sumber', 'webcam_laptop');
$lokasi       = setting('lokasi_gerbang', 'Gerbang Utama - Kampus Tel-U Surabaya');

include __DIR__ . '/includes/header.php';
?>

<!-- ============ BARIS UTAMA: KAMERA + PANEL AKSES ============ -->
<section class="grid grid-3-1" style="gap:16px">

    <div style="display:flex;flex-direction:column;gap:16px;min-width:0">
        <div class="card">
            <div class="card-head">
                <?= icon('videocam') ?>
                <h3>Kamera Gerbang (CAM 01)</h3>
                <span class="spacer"></span>
                <span class="badge badge-success" id="kameraStatus"><?= e($sumberKamera === 'ip_camera' ? 'IP Camera' : 'Webcam Laptop') ?></span>
            </div>
            <div class="card-body">
                <div class="video-panel" id="videoPanel">
                    <span class="live-badge"><span class="dot"></span>LIVE</span>
                    <span class="video-timestamp" id="videoTimestamp">--</span>

                    <?php if ($sumberKamera === 'ip_camera' && setting('kamera_url_mjpeg')): ?>
                        <img id="imgStream" src="<?= e(setting('kamera_url_mjpeg')) ?>" alt="Stream kamera"
                             style="width:100%;height:100%;object-fit:cover;position:absolute;inset:0">
                    <?php else: ?>
                        <video id="videoKamera" autoplay muted playsinline></video>
                    <?php endif; ?>

                    <canvas id="kanvasScan" hidden></canvas>

                    <div class="scan-frame" id="scanFrame" hidden><span class="sudut"></span><span class="garis-scan"></span></div>

                    <div class="video-off" id="videoOff">
                        <?= icon('photo_camera') ?>
                        <strong>Kamera belum aktif</strong>
                        <span>Klik "Aktifkan Kamera" untuk memulai pemantauan &amp; pemindaian kartu.<br>
                        <small>Butuh izin kamera — jalankan lewat <code>localhost</code> atau HTTPS.</small></span>
                    </div>

                    <div class="hasil-overlay" id="hasilOverlay" hidden>
                        <span class="ho-ic" id="hasilIkon"></span>
                        <span class="ho-meta">
                            <strong id="hasilNama">—</strong>
                            <small id="hasilDetail">—</small>
                        </span>
                    </div>
                </div>

                <div class="kamera-kontrol" style="margin-top:14px">
                    <?php if ($sumberKamera !== 'ip_camera'): ?>
                        <button class="btn btn-primary" id="btnKamera"><?= icon('photo_camera') ?> Aktifkan Kamera</button>
                        <button class="btn btn-ghost" id="btnStopKamera" hidden><?= icon('close') ?> Matikan</button>
                        <select class="input" id="pilihKamera" style="width:auto;min-width:210px" title="Pilih kamera">
                            <option value="">Kamera default</option>
                        </select>
                    <?php else: ?>
                        <a class="btn btn-ghost" href="pengaturan.php?tab=kamera"><?= icon('settings') ?> Ubah Sumber Kamera</a>
                    <?php endif; ?>

                    <span class="spacer"></span>
                    <label class="switch" title="Aktif/nonaktifkan pemindaian QR">
                        <input type="checkbox" id="swScan" checked>
                        <span class="track"></span>
                        <span class="switch-label">Mode Scan QR</span>
                    </label>
                    <select class="input" id="pilihArah" style="width:auto" title="Arah transaksi">
                        <option value="masuk">Masuk</option>
                        <option value="keluar">Keluar</option>
                    </select>
                </div>

                <p class="text-soft" style="font-size:0.78rem;margin-top:10px">
                    Kamera berfungsi sebagai <strong>validasi foto</strong>, bukan metode akses: setiap kartu KCA yang di-tap
                    pada reader langsung memotret pengguna, lalu fotonya tersimpan sebagai lampiran di Riwayat Akses.
                    Biarkan halaman ini terbuka dengan kamera aktif agar foto terambil otomatis.
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <?= icon('qr_code_scanner') ?>
                <h3>Input Kartu Manual</h3>
                <span class="spacer"></span>
                <span class="badge badge-netral">Cadangan bila reader / QR tidak tersedia</span>
            </div>
            <div class="card-body">
                <form class="kamera-kontrol" id="formManual">
                    <div class="input-ikon" style="flex:1;min-width:220px">
                        <?= icon('contactless') ?>
                        <input class="input" id="inputUid" placeholder="Tempel / ketik UID kartu, contoh: E2-80-11-90-4A" autocomplete="off" style="text-transform:uppercase">
                    </div>
                    <button class="btn btn-soft" type="submit"><?= icon('contactless') ?> Validasi Kartu</button>
                </form>
            </div>
        </div>
    </div>

    <!-- ============ PANEL KANAN ============ -->
    <div style="display:flex;flex-direction:column;gap:16px;min-width:0">
        <div class="card">
            <div class="card-head">
                <?= icon('history') ?>
                <h3>Akses Terbaru</h3>
                <span class="spacer"></span>
                <span class="badge badge-success" id="hitungLog">0</span>
            </div>
            <div class="card-body" style="padding-top:8px">
                <div id="daftarLog" style="display:flex;flex-direction:column;gap:2px">
                    <div class="empty" style="padding:20px 8px"><?= icon('history') ?><span>Memuat…</span></div>
                </div>
                <a class="btn btn-ghost btn-sm btn-blok" style="margin-top:10px" href="riwayat.php"><?= icon('more_vert') ?> Riwayat Akses Lengkap</a>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <?= icon('local_parking') ?>
                <h3>Status Gerbang</h3>
            </div>
            <div class="card-body" style="text-align:center">
                <div class="gerbang-indikator" id="indikatorGerbangM"><?= icon('lock') ?></div>
                <div class="kondisi" id="kondisiGerbangM" style="font-size:1rem;font-weight:700">Tertutup</div>
                <div class="ket"><?= e($lokasi) ?></div>
                <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin-top:12px">
                    <button class="btn btn-success btn-sm" id="btnBukaM"><?= icon('lock_open') ?> Buka Palang</button>
                    <button class="btn btn-ghost btn-sm" id="btnTutupM"><?= icon('lock') ?> Tutup</button>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <?= icon('tune') ?>
                <h3>Info Kamera</h3>
            </div>
            <div class="card-body" style="font-size:0.84rem">
                <div class="detail-grid" style="grid-template-columns:1fr">
                    <div class="detail-item">
                        <small><?= icon('photo_camera') ?> Sumber Kamera</small>
                        <div class="nilai"><?= e($sumberKamera === 'ip_camera' ? 'IP Camera (RTSP/MJPEG)' : 'Webcam Laptop') ?></div>
                    </div>
                    <div class="detail-item">
                        <small><?= icon('location_on') ?> Lokasi</small>
                        <div class="nilai"><?= e($lokasi) ?></div>
                    </div>
                    <div class="detail-item">
                        <small><?= icon('schedule') ?> Resolusi / FPS</small>
                        <div class="nilai"><?= e(setting('kamera_resolusi', '1280x720')) ?> · <?= e(setting('kamera_fps', '25')) ?> fps</div>
                    </div>
                </div>
                <a class="btn btn-ghost btn-sm btn-blok" style="margin-top:12px" href="pengaturan.php?tab=kamera"><?= icon('settings') ?> Konfigurasi Kamera</a>
            </div>
        </div>
    </div>
</section>

<?php
$extraScripts =
    '<script src="assets/js/lib/jsQR.js"></script>' .
    '<script src="assets/js/monitoring.js?v=' . APP_VERSION . '"></script>';
include __DIR__ . '/includes/footer.php';
