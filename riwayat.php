<?php
/**
 * KTM-Gate — Riwayat Akses (daftar + detail + unduh bukti).
 * Daftar seluruh aktivitas akses gerbang kampus KTM-Gate.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/auth.php';
require_login();

$pageTitle = 'Riwayat Akses';
$active    = 'riwayat';
$pageDesc  = 'Daftar seluruh aktivitas akses gerbang kampus ' . APP_NAME . '.';
$flash     = null;

/* ================== MODE: DETAIL ================== */
$detailId = (int)($_GET['detail'] ?? 0);
if ($detailId > 0) {
    $st = db()->prepare(
        "SELECT a.*, p.nama_lengkap, p.nim_nip AS nim_nip_now, p.peran AS peran_now, p.status_kartu, p.no_telp,
                k.nomor_polisi AS pelat_now, k.jenis AS jenis_now, k.status AS status_kendaraan
         FROM akses_log a
         LEFT JOIN pengguna p ON p.id = a.pengguna_id
         LEFT JOIN kendaraan k ON k.pengguna_id = a.pengguna_id AND k.status = 'aktif'
         WHERE a.id = ?"
    );
    $st->execute([$detailId]);
    $d = $st->fetch();

    if (!$d) {
        $flash = ['tipe' => 'error', 'pesan' => 'Log akses tidak ditemukan.'];
    } else {
        $stJml = db()->prepare('SELECT COUNT(*) FROM akses_log WHERE pengguna_id = ?');
        $stJml->execute([$d['pengguna_id']]);
        $jumlahAkses = $d['pengguna_id'] ? (int)$stJml->fetchColumn() : 0;

        $stHari = db()->prepare('SELECT COUNT(*) FROM akses_log WHERE pengguna_id = ? AND DATE(waktu) = ?');
        $stHari->execute([$d['pengguna_id'], date('Y-m-d')]);
        $aksesHariIni = $d['pengguna_id'] ? (int)$stHari->fetchColumn() : 0;

        include __DIR__ . '/includes/header.php';
        ?>
        <a class="btn btn-ghost btn-sm" href="riwayat.php" style="margin-bottom:16px"><?= icon('arrow_back') ?> Kembali ke Riwayat Akses</a>

        <section class="grid grid-2-1" style="gap:16px">
            <div style="display:flex;flex-direction:column;gap:16px;min-width:0">
                <div class="card">
                    <div class="card-head">
                        <?= icon('badge') ?>
                        <h3>Informasi Pengguna &amp; Kartu</h3>
                        <span class="spacer"></span>
                        <?= badge_status($d['status']) ?>
                    </div>
                    <div class="card-body">
                        <div class="detail-grid">
                            <div class="detail-item">
                                <small><?= icon('person') ?> Nama</small>
                                <div class="nilai"><?= e($d['nama_snapshot'] ?: '—') ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('badge') ?> NIM / NIP</small>
                                <div class="nilai"><?= e($d['pengguna_id'] ? ($d['nim_nip_now'] ?: '—') : '—') ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('group') ?> Peran</small>
                                <div class="nilai"><?= e($d['pengguna_id'] ? ($d['peran_now'] ?: '—') : '—') ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('contactless') ?> UID Kartu RFID</small>
                                <div class="nilai mono"><?= e($d['uid_kartu'] ?: '—') ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('credit_card') ?> Status Kartu</small>
                                <div class="nilai"><?= $d['pengguna_id'] ? badge_kartu($d['status_kartu'] ?: 'aktif') : '<span class="text-soft">Tidak terdaftar</span>' ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('directions_car') ?> Status Kendaraan</small>
                                <div class="nilai"><?= $d['status_kendaraan'] ? badge_kartu($d['status_kendaraan']) : '<span class="text-soft">—</span>' ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('swap_vert') ?> Jumlah Akses</small>
                                <div class="nilai"><?= number_format($jumlahAkses, 0, ',', '.') ?> akses</div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('schedule') ?> Waktu Akses</small>
                                <div class="nilai"><?= tgl_waktu($d['waktu']) ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head">
                        <?= icon('directions_car') ?>
                        <h3>Kendaraan</h3>
                    </div>
                    <div class="card-body">
                        <div class="detail-grid">
                            <div class="detail-item">
                                <small><?= icon('directions_car') ?> Nomor Polisi (Pelat)</small>
                                <div class="nilai"><?= $d['nomor_polisi'] || $d['pelat_now'] ? '<span class="pelat">' . e($d['nomor_polisi'] ?: $d['pelat_now']) . '</span>' : '—' ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('tune') ?> Jenis Kendaraan</small>
                                <div class="nilai"><?= e($d['jenis_kendaraan'] ?: ($d['jenis_now'] ?: '—')) ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('contactless') ?> Metode Akses</small>
                                <div class="nilai"><?= badge_metode($d['metode']) ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('timer') ?> Durasi Validasi</small>
                                <div class="nilai"><?= $d['durasi_ms'] ? number_format($d['durasi_ms'], 0, ',', '.') . ' ms' : '—' ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('info') ?> Alasan</small>
                                <div class="nilai"><?= e($d['alasan'] ?: '—') ?></div>
                            </div>
                            <div class="detail-item">
                                <small><?= icon('bolt') ?> Sumber</small>
                                <div class="nilai"><?= e($d['sumber'] ?: '—') ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="display:flex;flex-direction:column;gap:16px">
                <div class="card">
                    <div class="card-head">
                        <?= icon('image') ?>
                        <h3>Foto Dokumentasi</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($d['dokumentasi'] && is_file(UPLOAD_DIR . '/dokumentasi/' . $d['dokumentasi'])): ?>
                            <img class="foto-besar" src="<?= e(UPLOAD_URL . '/dokumentasi/' . rawurlencode($d['dokumentasi'])) ?>" alt="Dokumentasi akses">
                        <?php else: ?>
                            <div class="empty" style="padding:34px 12px"><?= icon('image') ?><strong>Tanpa dokumentasi</strong><span>Rekaman kamera tidak tersedia untuk akses ini.</span></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head">
                        <?= icon('history') ?>
                        <h3>Aktivitas Hari Ini</h3>
                    </div>
                    <div class="card-body" style="text-align:center">
                        <div class="stat-val text-hijau"><?= number_format($aksesHariIni, 0, ',', '.') ?></div>
                        <div class="ket" style="font-size:0.8rem;color:var(--text-soft)">akses pengguna ini hari ini</div>
                        <div style="display:flex;flex-direction:column;gap:10px;margin-top:16px">
                            <a class="btn btn-soft btn-sm" href="bukti.php?log=<?= (int)$d['id'] ?>" target="_blank"><?= icon('download') ?> Unduh Bukti Akses</a>
                            <a class="btn btn-ghost btn-sm" href="riwayat.php?q=<?= e(rawurlencode($d['nama_snapshot'])) ?>"><?= icon('search') ?> Lihat semua akses pengguna</a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        <?php
        include __DIR__ . '/includes/footer.php';
        exit;
    }
}

/* ================== MODE: DAFTAR ================== */
$q      = trim($_GET['q'] ?? '');
$periode = $_GET['periode'] ?? 'semua';
$status = $_GET['status'] ?? 'semua';
$metode = $_GET['metode'] ?? 'semua';
$hal    = max(1, (int)($_GET['hal'] ?? 1));
$perHal = 10;

$where = [];
$args  = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(nama_snapshot LIKE ? OR uid_kartu LIKE ? OR nomor_polisi LIKE ?)';
    array_push($args, $like, $like, $like);
}
switch ($periode) {
    case 'hari_ini':  $where[] = "DATE(waktu) = '" . date('Y-m-d') . "'"; break;
    case 'kemarin':   $where[] = "DATE(waktu) = '" . date('Y-m-d', strtotime('-1 day')) . "'"; break;
    case '7hari':     $where[] = "waktu >= '" . date('Y-m-d 00:00:00', strtotime('-6 days')) . "'"; break;
    case 'bulan':     $where[] = "waktu >= '" . date('Y-m-01 00:00:00') . "'"; break;
}
if (in_array($status, ['berhasil', 'ditolak'], true)) { $where[] = 'status = ?'; $args[] = $status; }
if ($metode === 'kca_rfid') { $where[] = "metode IN ('kca_rfid','kamera_qr')"; }
elseif ($metode === 'manual') { $where[] = "metode = 'manual'"; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$pdo = db();
$stJml = $pdo->prepare("SELECT COUNT(*) FROM akses_log $whereSql");
$stJml->execute($args);
$totalData = (int)$stJml->fetchColumn();
$totalHal  = max(1, (int)ceil($totalData / $perHal));
$hal = min($hal, $totalHal);
$mulai = ($hal - 1) * $perHal;

$st = $pdo->prepare("SELECT * FROM akses_log $whereSql ORDER BY waktu DESC, id DESC LIMIT $perHal OFFSET $mulai");
$st->execute($args);
$rows = $st->fetchAll();

$qs = http_build_query(array_filter([
    'q' => $q, 'periode' => $periode !== 'semua' ? $periode : null,
    'status' => $status !== 'semua' ? $status : null, 'metode' => $metode !== 'semua' ? $metode : null,
]));

include __DIR__ . '/includes/header.php';
?>

<section class="card">
    <div class="card-head" style="flex-wrap:wrap;gap:10px;padding-top:16px">
        <?= icon('history') ?>
        <h3>Riwayat Akses Gerbang</h3>
        <span class="spacer"></span>
        <a class="btn btn-ghost btn-sm" href="api/export.php?<?= e($qs) ?>"><?= icon('download') ?> Unduh CSV</a>
    </div>
    <div class="card-body">
        <form class="grid grid-form-5" method="get" action="riwayat.php" style="gap:10px;margin-bottom:16px">
            <div class="input-ikon">
                <?= icon('search') ?>
                <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari pengguna, NIM, atau nomor kendaraan...">
            </div>
            <select class="input" name="periode" style="width:auto">
                <option value="semua" <?= $periode === 'semua' ? 'selected' : '' ?>>Semua Periode</option>
                <option value="hari_ini" <?= $periode === 'hari_ini' ? 'selected' : '' ?>>Hari Ini</option>
                <option value="kemarin" <?= $periode === 'kemarin' ? 'selected' : '' ?>>Kemarin</option>
                <option value="7hari" <?= $periode === '7hari' ? 'selected' : '' ?>>7 Hari Terakhir</option>
                <option value="bulan" <?= $periode === 'bulan' ? 'selected' : '' ?>>Bulan Ini</option>
            </select>
            <select class="input" name="status" style="width:auto">
                <option value="semua" <?= $status === 'semua' ? 'selected' : '' ?>>Semua Status</option>
                <option value="berhasil" <?= $status === 'berhasil' ? 'selected' : '' ?>>Berhasil</option>
                <option value="ditolak" <?= $status === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
            </select>
            <select class="input" name="metode" style="width:auto">
                <option value="semua" <?= $metode === 'semua' ? 'selected' : '' ?>>Semua Metode</option>
                <option value="kca_rfid" <?= $metode === 'kca_rfid' ? 'selected' : '' ?>>KCA (RFID)</option>
                <option value="manual" <?= $metode === 'manual' ? 'selected' : '' ?>>Manual</option>
            </select>
            <button class="btn btn-soft" type="submit"><?= icon('filter_list') ?> Filter</button>
        </form>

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
                <tbody>
                    <?php $no = $mulai + 1; foreach ($rows as $r): ?>
                    <tr>
                        <td class="no"><?= $no++ ?></td>
                        <td class="cell-waktu"><strong><?= jam($r['waktu']) ?></strong><br><small class="text-soft"><?= tgl($r['waktu']) ?></small></td>
                        <td><span class="cell-utama"><strong><?= e($r['nama_snapshot']) ?></strong><small class="mono"><?= e($r['uid_kartu'] ?: '—') ?></small></span></td>
                        <td>
                            <?php if ($r['nomor_polisi']): ?>
                                <span class="cell-utama"><span class="pelat"><?= e($r['nomor_polisi']) ?></span><small><?= e($r['jenis_kendaraan'] ?: '—') ?></small></span>
                            <?php else: ?><span class="text-soft">—</span><?php endif; ?>
                        </td>
                        <td><?= badge_metode($r['metode']) ?></td>
                        <td><?= badge_status($r['status']) ?></td>
                        <td style="text-align:center"><button type="button" class="btn-lampiran" data-detail="<?= (int)$r['id'] ?>" title="Tampilkan detail" aria-label="Tampilkan detail"><?= icon('more_vert') ?></button></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                    <tr><td colspan="7"><div class="empty"><?= icon('history') ?><strong>Belum ada riwayat</strong><span>Tidak ada aktivitas akses yang cocok dengan filter.</span></div></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="pagi">
            <span class="pagi-info">
                Menampilkan <?= $totalData ? number_format($mulai + 1, 0, ',', '.') : 0 ?> - <?= number_format(min($mulai + $perHal, $totalData), 0, ',', '.') ?>
                dari <?= number_format($totalData, 0, ',', '.') ?> data
            </span>
            <div class="pagi-nav">
                <?php $link = fn($h) => 'riwayat.php?' . $qs . ($qs ? '&' : '') . 'hal=' . $h; ?>
                <a class="pagi-btn <?= $hal <= 1 ? 'disabled' : '' ?>" href="<?= e($link(max(1, $hal - 1))) ?>"><?= icon('chevron_left') ?></a>
                <?php
                $awal = max(1, $hal - 2);
                $akhir = min($totalHal, $awal + 4);
                if ($awal > 1): ?>
                    <a class="pagi-btn" href="<?= e($link(1)) ?>">1</a>
                    <?php if ($awal > 2): ?><span class="pagi-btn" style="border:none;background:none">…</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($h = $awal; $h <= $akhir; $h++): ?>
                    <a class="pagi-btn <?= $h === $hal ? 'aktif' : '' ?>" href="<?= e($link($h)) ?>"><?= $h ?></a>
                <?php endfor; ?>
                <?php if ($akhir < $totalHal): ?>
                    <?php if ($akhir < $totalHal - 1): ?><span class="pagi-btn" style="border:none;background:none">…</span><?php endif; ?>
                    <a class="pagi-btn" href="<?= e($link($totalHal)) ?>"><?= $totalHal ?></a>
                <?php endif; ?>
                <a class="pagi-btn <?= $hal >= $totalHal ? 'disabled' : '' ?>" href="<?= e($link(min($totalHal, $hal + 1))) ?>"><?= icon('chevron_right') ?></a>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
