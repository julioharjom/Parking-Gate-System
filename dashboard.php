<?php
/**
 * KTM-Gate — Dashboard monitoring.
 * Statistik akses, chart per jam, status sistem, kontrol palang, aktivitas terbaru.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/auth.php';
require_login();

$stat = statistik_dashboard();
$pageTitle = 'Dashboard';
$active    = 'dashboard';
$pageDesc  = 'Rincian aktivitas akses gerbang ' . APP_NAME . ' secara real-time.';

include __DIR__ . '/includes/header.php';

function kartu_stat($label, $nilai, $ikon, $warna, $tren, $sub) {
    $naik  = $tren > 0;
    $turun = $tren < 0;
    $cls   = $naik ? 'naik' : ($turun ? 'turun' : 'datar');
    $icn   = $naik ? 'trending_up' : ($turun ? 'trending_down' : 'trending_flat');
    $panah = $naik ? '+' : '';
    $teks  = $sub !== '' ? $sub : (($naik || $turun) ? abs($tren) . '% dari kemarin' : 'stabil vs kemarin');
    echo '<div class="card stat-card">
        <div class="stat-top">
            <span class="stat-ic ' . $warna . '">' . icon($ikon) . '</span>
            <span class="stat-label">' . e($label) . '</span>
        </div>
        <div class="stat-val">' . number_format((float)$nilai, 0, ',', '.') . '</div>
        <div class="stat-sub">
            <span class="tren ' . $cls . '">' . icon($icn) . ($tren == 0 ? '' : $panah . number_format(abs($tren), 1, ',', '.') . '%') . '</span>
            <span class="persen-chip">' . e($teks) . '</span>
        </div>
    </div>';
}
?>

<!-- ============ STATISTIK HARI INI ============ -->
<section class="grid grid-4" id="statistik">
    <?php
    kartu_stat('Total Akses Hari Ini',    $stat['hari_ini']['total'],     'swap_vert',      'biru',   $stat['persentase']['total'],     '');
    kartu_stat('Akses Berhasil',          $stat['hari_ini']['berhasil'],  'check_circle',   'hijau',  $stat['persentase']['berhasil'],  number_format($stat['hari_ini']['berhasil'], 0, ',', '.') . ' akses diizinkan');
    kartu_stat('Akses Ditolak',           $stat['hari_ini']['ditolak'],   'cancel',         'merah',  $stat['persentase']['ditolak'],   number_format($stat['hari_ini']['ditolak'], 0, ',', '.') . ' akses ditolak');
    kartu_stat('Kendaraan Terdeteksi',    $stat['hari_ini']['kendaraan'], 'directions_car', 'oranye', $stat['persentase']['kendaraan'], 'unit unik hari ini');
    ?>
</section>

<!-- ============ CHART + STATUS SISTEM ============ -->
<section class="grid grid-2-1" style="margin-top:16px" id="barisChart">
    <div class="card">
        <div class="card-head">
            <?= icon('analytics') ?>
            <h3>Aktivitas Akses</h3>
            <span class="spacer"></span>
            <span class="badge badge-netral" id="chartRentang">Hari Ini</span>
        </div>
        <div class="card-body">
            <div class="chart-wrap"><canvas id="chartAkses" height="240"></canvas></div>
            <div class="chart-legend">
                <span><i style="background:var(--success)"></i> Akses Berhasil</span>
                <span><i style="background:var(--danger)"></i> Akses Ditolak</span>
                <span class="persen-chip">Distribusi per jam (00:00–23:00)</span>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <?= icon('memory') ?>
            <h3>Status Sistem</h3>
            <span class="spacer"></span>
            <span class="badge badge-success" id="sysBadge">Online</span>
        </div>
        <div class="card-body">
            <p class="text-soft" style="font-size:0.8rem;margin-bottom:12px">Kondisi operasional perangkat <?= APP_NAME ?>.</p>
            <div class="status-grid" id="statusPerangkat">
                <?php foreach (devices_efektif_untuk_render() as $d): ?>
                    <div class="status-item" data-dev="<?= e($d['id']) ?>">
                        <span class="st-ic <?= e($d['warna']) ?>"><?= icon($d['ikon']) ?></span>
                        <span class="st-meta">
                            <strong><?= e($d['nama']) ?></strong>
                            <small class="st-status"><?= e($d['status_label']) ?></small>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<!-- ============ AKTIVITAS + GERBANG & LOG ============ -->
<section class="grid grid-2-1" style="margin-top:16px">
    <div class="card">
        <div class="card-head">
            <?= icon('history') ?>
            <h3>Aktivitas Akses Hari Ini</h3>
            <span class="spacer"></span>
            <a class="btn btn-ghost btn-sm" href="riwayat.php"><?= icon('more_vert') ?> Riwayat Lengkap</a>
        </div>
        <div class="card-body">
            <div class="tabel-wrap">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th class="no">No</th>
                            <th>Waktu</th>
                            <th>Pengguna</th>
                            <th>Kendaraan</th>
                            <th>Metode Akses</th>
                            <th>Status</th>
                            <th style="text-align:center">Lampiran</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyAktivitas">
                        <?php
                        $log = db()->query('SELECT a.id, a.waktu, a.nama_snapshot, a.nomor_polisi, a.jenis_kendaraan, a.metode, a.status, a.dokumentasi
                                            FROM akses_log a ORDER BY a.id DESC LIMIT 8')->fetchAll();
                        $no = 1;
                        foreach ($log as $l): ?>
                        <tr>
                            <td class="no"><?= $no++ ?></td>
                            <td class="cell-waktu"><strong><?= jam($l['waktu']) ?></strong><br><small class="text-soft"><?= tgl($l['waktu']) ?></small></td>
                            <td><span class="cell-utama"><strong><?= e($l['nama_snapshot']) ?></strong></span></td>
                            <td>
                                <?php if ($l['nomor_polisi']): ?>
                                    <span class="cell-utama"><span class="pelat"><?= e($l['nomor_polisi']) ?></span><small><?= e($l['jenis_kendaraan'] ?: '—') ?></small></span>
                                <?php else: ?><span class="text-soft">—</span><?php endif; ?>
                            </td>
                            <td><?= badge_metode($l['metode']) ?></td>
                            <td><?= badge_status($l['status']) ?></td>
                            <td style="text-align:center"><button type="button" class="btn-lampiran" data-detail="<?= (int)$l['id'] ?>" title="Tampilkan detail" aria-label="Tampilkan detail"><?= icon('more_vert') ?></button></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$log): ?>
                        <tr><td colspan="7"><div class="empty"><?= icon('history') ?><strong>Belum ada aktivitas</strong><span>Aktivitas akses gerbang akan tampil di sini.</span></div></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="pagi">
                <span class="pagi-info">Total <strong><?= number_format($stat['total_semua'], 0, ',', '.') ?></strong> transaksi · Menampilkan 8 terbaru</span>
            </div>
        </div>
    </div>

    <div style="display:flex;flex-direction:column;gap:16px">
        <div class="card">
            <div class="card-head">
                <?= icon('local_parking') ?>
                <h3>Status Gerbang</h3>
                <span class="spacer"></span>
                <span class="badge badge-info" id="modeValidasiBadge"><?= e(ucfirst(setting('mode_validasi', 'otomatis'))) ?></span>
            </div>
            <div class="card-body gerbang-panel">
                <div class="gerbang-indikator" id="indikatorGerbang">
                    <?= icon('lock') ?>
                </div>
                <div class="kondisi" id="kondisiGerbang">Tertutup</div>
                <div class="ket" id="ketGerbang"><?= e(setting('lokasi_gerbang', 'Gerbang Utama')) ?></div>
                <div style="display:flex;gap:10px;margin-top:16px;justify-content:center;flex-wrap:wrap">
                    <button class="btn btn-success" id="btnBukaPalang"><?= icon('lock_open') ?> Buka Palang</button>
                    <button class="btn btn-ghost" id="btnTutupPalang"><?= icon('lock') ?> Tutup Palang</button>
                </div>
                <div class="ket" style="margin-top:10px">Kontrol Manual (Prototype) — perintah dikirim ke modul ESP32.</div>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <?= icon('settings') ?>
                <h3>Log Perangkat &amp; Gerbang</h3>
            </div>
            <div class="card-body" style="font-size:0.82rem">
                <div id="logPerangkat" style="display:flex;flex-direction:column;gap:10px">
                    <?php
                    $glog = db()->query('SELECT waktu, aktor, aksi, status FROM gate_logs ORDER BY id DESC LIMIT 6')->fetchAll();
                    foreach ($glog as $g): ?>
                        <div style="display:flex;gap:10px;align-items:flex-start">
                            <span class="badge <?= $g['status'] === 'warning' ? 'badge-amber' : ($g['status'] === 'error' ? 'badge-danger' : 'badge-success') ?>"><?= jam($g['waktu']) ?></span>
                            <div>
                                <div><?= e($g['aksi']) ?></div>
                                <small class="text-soft" style="font-size:0.72rem"><?= e($g['aktor']) ?></small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<?php
$extraScripts = '<script src="assets/js/dashboard.js?v=' . APP_VERSION . '"></script>';
include __DIR__ . '/includes/footer.php';

/** Data perangkat siap render (ikon + warna per status). */
function devices_efektif_untuk_render(): array
{
    $rows = db()->query('SELECT id, nama, jenis, status, detail, last_seen FROM devices ORDER BY id')->fetchAll();
    $espOnline = false;
    foreach ($rows as $r) {
        if ($r['id'] === 'rfid_reader' && $r['last_seen'] && (time() - strtotime($r['last_seen'])) < 60) {
            $espOnline = true;
        }
    }
    $ikon = ['rfid_reader' => 'contactless', 'servo_palang' => 'bolt',
             'kamera' => 'photo_camera', 'database' => 'storage'];
    $out = [];
    foreach ($rows as $r) {
        $status = $r['status'];
        if ($r['jenis'] === 'esp32' && !$espOnline) $status = 'offline';
        $baik = in_array($status, ['online', 'terbuka', 'siaga'], true);
        $warna = $baik ? 'hijau' : 'merah';
        $labelMap = [
            'online'    => 'Online · ' . waktu_lalu($r['last_seen']),
            'offline'   => 'Offline',
            'terbuka'   => 'Terbuka',
            'tertutup'  => 'Tertutup',
            'siaga'     => 'Siaga',
            'error'     => 'Error',
            'nonaktif'  => 'Nonaktif',
        ];
        $label = $labelMap[$status] ?? ucfirst($status);
        $out[] = ['id' => $r['id'], 'nama' => $r['nama'], 'status_label' => $label, 'ikon' => $ikon[$r['id']] ?? 'memory', 'warna' => $warna];
    }
    return $out;
}
