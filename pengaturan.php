<?php
/**
 * KTM-Gate — Pengaturan.
 * Kelola konfigurasi sistem, perangkat, dan keamanan.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/auth.php';
require_login();

$user    = current_user();
$isAdmin = $user['peran'] === 'admin';
$pageTitle = 'Pengaturan';
$active    = 'pengaturan';
$pageDesc  = 'Kelola konfigurasi sistem ' . APP_NAME . ', perangkat, dan keamanan.';
$flash     = null;
$tabAktif  = $_GET['tab'] ?? 'profil';
$tabAktif  = in_array($tabAktif, ['profil', 'kamera', 'rfid', 'notifikasi', 'keamanan'], true) ? $tabAktif : 'profil';

/* ================== PROSES SIMPAN ================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $bagian = $_POST['bagian'] ?? '';

    // ubah password: boleh untuk akun sendiri
    if ($bagian === 'password') {
        $lama = $_POST['password_lama'] ?? '';
        $baru = $_POST['password_baru'] ?? '';
        $konf = $_POST['password_konf'] ?? '';
        $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$user['id']]);
        $h = $st->fetchColumn();
        if (!password_verify($lama, $h)) {
            $flash = ['tipe' => 'error', 'pesan' => 'Password lama salah.'];
        } elseif (strlen($baru) < 8) {
            $flash = ['tipe' => 'error', 'pesan' => 'Password baru minimal 8 karakter.'];
        } elseif ($baru !== $konf) {
            $flash = ['tipe' => 'error', 'pesan' => 'Konfirmasi password tidak sama.'];
        } else {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($baru, PASSWORD_DEFAULT), $user['id']]);
            gate_log('Ubah password akun', 'info');
            $flash = ['tipe' => 'sukses', 'pesan' => 'Password berhasil diubah.'];
        }
    } elseif (!$isAdmin) {
        $flash = ['tipe' => 'error', 'pesan' => 'Hanya Admin yang dapat mengubah pengaturan.'];
    } elseif ($bagian === 'profil') {
        setting_simpan('nama_sistem', trim($_POST['nama_sistem'] ?? APP_NAME));
        setting_simpan('deskripsi_sistem', trim($_POST['deskripsi_sistem'] ?? ''));
        setting_simpan('lokasi_gerbang', trim($_POST['lokasi_gerbang'] ?? ''));
        setting_simpan('mode_validasi', ($_POST['mode_validasi'] ?? 'otomatis') === 'manual' ? 'manual' : 'otomatis');
        gate_log('Perbarui pengaturan profil sistem');
        $flash = ['tipe' => 'sukses', 'pesan' => 'Profil sistem tersimpan.'];
    } elseif ($bagian === 'kamera') {
        setting_simpan('kamera_sumber', ($_POST['kamera_sumber'] ?? 'webcam_laptop') === 'ip_camera' ? 'ip_camera' : 'webcam_laptop');
        setting_simpan('kamera_url', trim($_POST['kamera_url'] ?? ''));
        setting_simpan('kamera_url_mjpeg', trim($_POST['kamera_url_mjpeg'] ?? ''));
        setting_simpan('kamera_resolusi', trim($_POST['kamera_resolusi'] ?? '1280x720'));
        setting_simpan('kamera_fps', trim($_POST['kamera_fps'] ?? '25'));
        gate_log('Perbarui pengaturan kamera');
        $flash = ['tipe' => 'sukses', 'pesan' => 'Konfigurasi kamera tersimpan.'];
    } elseif ($bagian === 'rfid') {
        $key = trim($_POST['esp32_api_key'] ?? '');
        if ($key === '') {
            $flash = ['tipe' => 'error', 'pesan' => 'API key tidak boleh kosong.'];
        } else {
            setting_simpan('esp32_api_key', $key);
            setting_simpan('esp32_heartbeat', max(5, min(60, (int)($_POST['esp32_heartbeat'] ?? 10))));
            gate_log('Perbarui pengaturan RFID/ESP32 (API key diganti)', 'warning');
            $flash = ['tipe' => 'sukses', 'pesan' => 'Konfigurasi RFID/ESP32 tersimpan. Perbarui API_KEY di firmware bila kunci diganti.'];
        }
    } elseif ($bagian === 'notifikasi') {
        setting_simpan('notif_berhasil', isset($_POST['notif_berhasil']) ? '1' : '0');
        setting_simpan('notif_ditolak', isset($_POST['notif_ditolak']) ? '1' : '0');
        setting_simpan('notif_gangguan', isset($_POST['notif_gangguan']) ? '1' : '0');
        setting_simpan('notif_tipe', ($_POST['notif_tipe'] ?? 'popup') === 'log' ? 'log' : 'popup');
        gate_log('Perbarui pengaturan notifikasi');
        $flash = ['tipe' => 'sukses', 'pesan' => 'Pengaturan notifikasi tersimpan.'];
    } elseif ($bagian === 'keamanan') {
        $menit = max(5, min(240, (int)($_POST['auto_logout_menit'] ?? 15)));
        setting_simpan('auto_logout_menit', (string)$menit);
        setting_simpan('akses_gerbang_aktif', isset($_POST['akses_gerbang_aktif']) ? '1' : '0');
        gate_log('Perbarui pengaturan keamanan (logout otomatis ' . $menit . ' menit)');
        $flash = ['tipe' => 'sukses', 'pesan' => 'Pengaturan keamanan tersimpan.'];
    }
}

$devRfid = db()->query("SELECT * FROM devices WHERE id='rfid_reader'")->fetch();
$serverUrl = base_url('api/esp32.php');

include __DIR__ . '/includes/header.php';
?>

<div class="tabs" role="tablist">
    <button class="tab <?= $tabAktif === 'profil' ? 'active' : '' ?>" data-tab="profil" role="tab"><?= icon('manage_accounts') ?> Profil Sistem</button>
    <button class="tab <?= $tabAktif === 'kamera' ? 'active' : '' ?>" data-tab="kamera" role="tab"><?= icon('photo_camera') ?> Konfigurasi Kamera</button>
    <button class="tab <?= $tabAktif === 'rfid' ? 'active' : '' ?>" data-tab="rfid" role="tab"><?= icon('contactless') ?> Konfigurasi RFID / ESP32</button>
    <button class="tab <?= $tabAktif === 'notifikasi' ? 'active' : '' ?>" data-tab="notifikasi" role="tab"><?= icon('notifications') ?> Notifikasi</button>
    <button class="tab <?= $tabAktif === 'keamanan' ? 'active' : '' ?>" data-tab="keamanan" role="tab"><?= icon('shield') ?> Keamanan</button>
</div>

<?php if (!$isAdmin): ?>
<div class="alert alert-warning"><?= icon('info') ?><span>Anda masuk sebagai <strong>Petugas</strong> — pengaturan hanya dapat dibaca. Perubahan hanya oleh Admin.</span></div>
<?php endif; ?>

<!-- ================= TAB: PROFIL SISTEM ================= -->
<div class="tab-panel" data-panel="profil" <?= $tabAktif === 'profil' ? '' : 'hidden' ?>>
    <div class="card" style="max-width:760px">
        <div class="card-head"><?= icon('manage_accounts') ?><h3>Informasi Dasar &amp; Identitas Sistem</h3></div>
        <div class="card-body">
            <form method="post" action="pengaturan.php?tab=profil">
                <?= csrf_field() ?>
                <input type="hidden" name="bagian" value="profil">
                <div class="grid grid-2" style="gap:14px">
                    <div class="field">
                        <label for="nama_sistem">Nama Sistem</label>
                        <input class="input" id="nama_sistem" name="nama_sistem" value="<?= e(setting('nama_sistem', 'KTM-Gate')) ?>" <?= $isAdmin ? '' : 'disabled' ?>>
                    </div>
                    <div class="field">
                        <label for="lokasi_gerbang">Lokasi Gerbang</label>
                        <input class="input" id="lokasi_gerbang" name="lokasi_gerbang" value="<?= e(setting('lokasi_gerbang', '')) ?>" <?= $isAdmin ? '' : 'disabled' ?>>
                    </div>
                </div>
                <div class="field" style="margin-top:14px">
                    <label for="deskripsi_sistem">Deskripsi</label>
                    <textarea class="input" id="deskripsi_sistem" name="deskripsi_sistem" <?= $isAdmin ? '' : 'disabled' ?>><?= e(setting('deskripsi_sistem', '')) ?></textarea>
                </div>
                <div class="field" style="margin-top:14px">
                    <label for="mode_validasi">Mode Validasi</label>
                    <select class="input" id="mode_validasi" name="mode_validasi" <?= $isAdmin ? '' : 'disabled' ?>>
                        <option value="otomatis" <?= setting('mode_validasi', 'otomatis') === 'otomatis' ? 'selected' : '' ?>>Otomatis — palang langsung terbuka saat kartu valid</option>
                        <option value="manual" <?= setting('mode_validasi') === 'manual' ? 'selected' : '' ?>>Manual — petugas menekan tombol buka palang</option>
                    </select>
                    <span class="hint"><?= icon('info') ?> Mode Otomatis: palang gerbang terbuka otomatis saat kartu KCA valid (tap RFID atau scan QR).</span>
                </div>
                <?php if ($isAdmin): ?>
                <div style="margin-top:18px;display:flex;gap:10px;justify-content:flex-end">
                    <button class="btn btn-primary" type="submit"><?= icon('save') ?> Simpan Perubahan</button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<!-- ================= TAB: KAMERA ================= -->
<div class="tab-panel" data-panel="kamera" <?= $tabAktif === 'kamera' ? '' : 'hidden' ?>>
    <div class="card" style="max-width:760px">
        <div class="card-head"><?= icon('photo_camera') ?><h3>Pengaturan perangkat kamera monitoring</h3></div>
        <div class="card-body">
            <form method="post" action="pengaturan.php?tab=kamera">
                <?= csrf_field() ?>
                <input type="hidden" name="bagian" value="kamera">
                <div class="field">
                    <label for="kamera_sumber">Sumber Kamera</label>
                    <select class="input" id="kamera_sumber" name="kamera_sumber" <?= $isAdmin ? '' : 'disabled' ?>>
                        <option value="webcam_laptop" <?= setting('kamera_sumber', 'webcam_laptop') === 'webcam_laptop' ? 'selected' : '' ?>>Webcam Laptop (getUserMedia — scan QR aktif)</option>
                        <option value="ip_camera" <?= setting('kamera_sumber') === 'ip_camera' ? 'selected' : '' ?>>IP Camera (CCTV)</option>
                    </select>
                    <span class="hint"><?= icon('info') ?> Webcam laptop: kamera perangkat petugas, mendukung pemindaian QR kartu KCA. IP Camera: CCTV gerbang (tampilan stream; scan QR tidak aktif pada mode ini).</span>
                </div>
                <div class="grid grid-2" style="gap:14px;margin-top:14px">
                    <div class="field">
                        <label for="kamera_url">URL Stream (RTSP)</label>
                        <div class="input-ikon"><?= icon('videocam') ?>
                            <input class="input" id="kamera_url" name="kamera_url" value="<?= e(setting('kamera_url', '')) ?>" placeholder="rtsp://192.168.1.10:554/stream1" <?= $isAdmin ? '' : 'disabled' ?>>
                        </div>
                        <span class="hint">RTSP hanya sebagai data referensi — browser tidak memutar RTSP langsung.</span>
                    </div>
                    <div class="field">
                        <label for="kamera_url_mjpeg">URL Stream MJPEG (tampilan browser)</label>
                        <div class="input-ikon"><?= icon('image') ?>
                            <input class="input" id="kamera_url_mjpeg" name="kamera_url_mjpeg" value="<?= e(setting('kamera_url_mjpeg', '')) ?>" placeholder="http://192.168.1.10:8080/video" <?= $isAdmin ? '' : 'disabled' ?>>
                        </div>
                        <span class="hint">Banyak IP camera/ESP32-CAM menyediakan stream MJPEG via HTTP — tampil langsung di Live Monitoring.</span>
                    </div>
                    <div class="field">
                        <label for="kamera_resolusi">Resolusi Tampilan</label>
                        <select class="input" id="kamera_resolusi" name="kamera_resolusi" <?= $isAdmin ? '' : 'disabled' ?>>
                            <?php foreach (['640x480' => '640 × 480 (VGA)', '1280x720' => '1280 × 720 (HD)', '1920x1080' => '1920 × 1080 (Full HD)'] as $v => $l): ?>
                                <option value="<?= $v ?>" <?= setting('kamera_resolusi', '1280x720') === $v ? 'selected' : '' ?>><?= $l ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="kamera_fps">Frame Rate (fps)</label>
                        <input class="input" id="kamera_fps" name="kamera_fps" value="<?= e(setting('kamera_fps', '25')) ?>" <?= $isAdmin ? '' : 'disabled' ?>>
                    </div>
                </div>
                <?php if ($isAdmin): ?>
                <div style="margin-top:18px;display:flex;gap:10px;justify-content:flex-end">
                    <a class="btn btn-ghost" href="monitoring.php"><?= icon('videocam') ?> Lihat Live Monitoring</a>
                    <button class="btn btn-primary" type="submit"><?= icon('save') ?> Simpan Perubahan</button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<!-- ================= TAB: RFID / ESP32 ================= -->
<div class="tab-panel" data-panel="rfid" <?= $tabAktif === 'rfid' ? '' : 'hidden' ?>>
    <div class="card" style="max-width:760px">
        <div class="card-head"><?= icon('contactless') ?><h3>Pengaturan pembaca RFID (KCA) &amp; modul ESP32</h3></div>
        <div class="card-body">
            <form method="post" action="pengaturan.php?tab=rfid">
                <?= csrf_field() ?>
                <input type="hidden" name="bagian" value="rfid">
                <div class="grid grid-2" style="gap:14px">
                    <div class="field">
                        <label for="esp32_api_key">API Key (dipakai firmware ESP32)</label>
                        <div class="input-ikon"><?= icon('key') ?>
                            <input class="input" id="esp32_api_key" name="esp32_api_key" value="<?= e(setting('esp32_api_key', ESP32_API_KEY)) ?>" style="font-family:monospace" <?= $isAdmin ? '' : 'disabled' ?>>
                        </div>
                        <span class="hint"><?= icon('warning') ?> Ganti kunci ini secara berkala. Tempel nilai yang sama pada konstanta <code>API_KEY</code> di firmware.</span>
                    </div>
                    <div class="field">
                        <label for="esp32_heartbeat">Interval Heartbeat (detik)</label>
                        <input class="input" id="esp32_heartbeat" name="esp32_heartbeat" type="number" min="5" max="60" value="<?= e(setting('esp32_heartbeat', '10')) ?>" <?= $isAdmin ? '' : 'disabled' ?>>
                    </div>
                </div>

                <div class="detail-grid" style="margin-top:16px">
                    <div class="detail-item">
                        <small><?= icon('wifi') ?> Alamat Server (tempel di firmware)</small>
                        <div class="nilai mono" id="serverUrl"><?= e($serverUrl) ?></div>
                    </div>
                    <div class="detail-item">
                        <small><?= icon('memory') ?> IP ESP32 (otomatis dari heartbeat)</small>
                        <div class="nilai mono"><?= e(setting('esp32_ip', '—')) ?></div>
                    </div>
                    <div class="detail-item">
                        <small><?= icon('schedule') ?> Heartbeat terakhir</small>
                        <div class="nilai" id="hbTerakhir"><?= e(waktu_lalu($devRfid['last_seen'] ?? null)) ?></div>
                    </div>
                    <div class="detail-item">
                        <small><?= icon('contactless') ?> Status Reader</small>
                        <div class="nilai" id="stReader"><?= e(ucfirst($devRfid['status'] ?? 'offline')) ?></div>
                    </div>
                </div>

                <?php if ($isAdmin): ?>
                <div style="margin-top:18px;display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap">
                    <button class="btn btn-ghost" type="button" id="btnUjiEsp32"><?= icon('network_check') ?> Uji Koneksi</button>
                    <button class="btn btn-primary" type="submit"><?= icon('save') ?> Simpan Perubahan</button>
                </div>
                <?php else: ?>
                <div style="margin-top:18px;display:flex;gap:10px;justify-content:flex-end">
                    <button class="btn btn-ghost" type="button" id="btnUjiEsp32"><?= icon('network_check') ?> Uji Koneksi</button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<!-- ================= TAB: NOTIFIKASI ================= -->
<div class="tab-panel" data-panel="notifikasi" <?= $tabAktif === 'notifikasi' ? '' : 'hidden' ?>>
    <div class="card" style="max-width:760px">
        <div class="card-head"><?= icon('notifications') ?><h3>Pengaturan notifikasi sistem</h3></div>
        <div class="card-body">
            <form method="post" action="pengaturan.php?tab=notifikasi">
                <?= csrf_field() ?>
                <input type="hidden" name="bagian" value="notifikasi">
                <div style="display:flex;flex-direction:column;gap:16px">
                    <label class="switch">
                        <input type="checkbox" name="notif_berhasil" <?= setting('notif_berhasil', '1') === '1' ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>
                        <span class="track"></span>
                        <span>
                            <span class="switch-label">Notifikasi akses berhasil</span><br>
                            <small class="text-soft">Tampilkan notifikasi saat akses diizinkan.</small>
                        </span>
                    </label>
                    <label class="switch">
                        <input type="checkbox" name="notif_ditolak" <?= setting('notif_ditolak', '1') === '1' ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>
                        <span class="track"></span>
                        <span>
                            <span class="switch-label">Notifikasi akses ditolak</span><br>
                            <small class="text-soft">Tampilkan notifikasi saat akses ditolak.</small>
                        </span>
                    </label>
                    <label class="switch">
                        <input type="checkbox" name="notif_gangguan" <?= setting('notif_gangguan', '1') === '1' ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>
                        <span class="track"></span>
                        <span>
                            <span class="switch-label">Notifikasi gangguan sistem</span><br>
                            <small class="text-soft">Peringatan saat perangkat offline.</small>
                        </span>
                    </label>
                    <div class="field" style="max-width:320px">
                        <label for="notif_tipe">Tipe Notifikasi</label>
                        <select class="input" id="notif_tipe" name="notif_tipe" <?= $isAdmin ? '' : 'disabled' ?>>
                            <option value="popup" <?= setting('notif_tipe', 'popup') === 'popup' ? 'selected' : '' ?>>Popup di Dashboard</option>
                            <option value="log" <?= setting('notif_tipe') === 'log' ? 'selected' : '' ?>>Log saja (tanpa popup)</option>
                        </select>
                    </div>
                </div>
                <?php if ($isAdmin): ?>
                <div style="margin-top:18px;display:flex;justify-content:flex-end">
                    <button class="btn btn-primary" type="submit"><?= icon('save') ?> Simpan Perubahan</button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<!-- ================= TAB: KEAMANAN ================= -->
<div class="tab-panel" data-panel="keamanan" <?= $tabAktif === 'keamanan' ? '' : 'hidden' ?>>
    <div class="grid grid-2" style="align-items:start">
        <div class="card">
            <div class="card-head"><?= icon('lock_reset') ?><h3>Ubah Password</h3><span class="spacer"></span><span class="badge badge-info"><?= e($user['peran'] === 'admin' ? 'Admin' : 'Petugas') ?></span></div>
            <div class="card-body">
                <form method="post" action="pengaturan.php?tab=keamanan">
                    <?= csrf_field() ?>
                    <input type="hidden" name="bagian" value="password">
                    <div style="display:flex;flex-direction:column;gap:14px">
                        <div class="field">
                            <label for="password_lama">Password Lama</label>
                            <div class="input-ikon"><?= icon('lock') ?>
                                <input class="input padanan-kanan" type="password" id="password_lama" name="password_lama" required autocomplete="current-password">
                                <button type="button" class="btn-mata" data-target="password_lama" aria-label="Tampilkan"><?= icon('visibility') ?></button>
                            </div>
                        </div>
                        <div class="field">
                            <label for="password_baru">Password Baru</label>
                            <div class="input-ikon"><?= icon('key') ?>
                                <input class="input padanan-kanan" type="password" id="password_baru" name="password_baru" required minlength="8" autocomplete="new-password">
                                <button type="button" class="btn-mata" data-target="password_baru" aria-label="Tampilkan"><?= icon('visibility') ?></button>
                            </div>
                            <span class="hint">Minimal 8 karakter.</span>
                        </div>
                        <div class="field">
                            <label for="password_konf">Konfirmasi Password</label>
                            <div class="input-ikon"><?= icon('lock_reset') ?>
                                <input class="input padanan-kanan" type="password" id="password_konf" name="password_konf" required minlength="8" autocomplete="new-password">
                                <button type="button" class="btn-mata" data-target="password_konf" aria-label="Tampilkan"><?= icon('visibility') ?></button>
                            </div>
                        </div>
                    </div>
                    <div style="margin-top:18px;display:flex;justify-content:flex-end">
                        <button class="btn btn-primary" type="submit"><?= icon('save') ?> Simpan Password</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><?= icon('shield') ?><h3>Keamanan Sistem</h3><span class="spacer"></span><span class="badge badge-amber">Hanya Admin</span></div>
            <div class="card-body">
                <form method="post" action="pengaturan.php?tab=keamanan">
                    <?= csrf_field() ?>
                    <input type="hidden" name="bagian" value="keamanan">
                    <div style="display:flex;flex-direction:column;gap:16px">
                        <div class="field" style="max-width:260px">
                            <label for="auto_logout_menit">Waktu Logout Otomatis (menit)</label>
                            <input class="input" type="number" id="auto_logout_menit" name="auto_logout_menit" min="5" max="240" value="<?= e(setting('auto_logout_menit', '15')) ?>" <?= $isAdmin ? '' : 'disabled' ?>>
                            <span class="hint">Sesi berakhir otomatis bila tidak ada aktivitas.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" name="akses_gerbang_aktif" <?= setting('akses_gerbang_aktif', '1') === '1' ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>
                            <span class="track"></span>
                            <span>
                                <span class="switch-label">Aktifkan Akses Gerbang</span><br>
                                <small class="text-soft">Bila nonaktif, seluruh validasi kartu ditolak (mode darurat).</small>
                            </span>
                        </label>
                    </div>
                    <?php if ($isAdmin): ?>
                    <div style="margin-top:18px;display:flex;justify-content:flex-end">
                        <button class="btn btn-primary" type="submit"><?= icon('save') ?> Simpan Perubahan</button>
                    </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script src="assets/js/pengaturan.js?v=' . APP_VERSION . '"></script>';
include __DIR__ . '/includes/footer.php';
