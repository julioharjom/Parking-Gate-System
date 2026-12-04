<?php
/**
 * KTM-Gate — Data Pengguna & Kendaraan (CRUD).
 * Kelola daftar civitas akademika, kartu KCA (RFID), dan kendaraan terdaftar.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/auth.php';
require_login();

$user    = current_user();
$isAdmin = $user['peran'] === 'admin';
$pageTitle = 'Data Pengguna & Kendaraan';
$active    = 'pengguna';
$pageDesc  = 'Kelola daftar civitas akademika, kartu KCA (RFID), dan kendaraan terdaftar.';

$flash = null;

/* ================== PROSES CRUD (POST) ================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    if (!$isAdmin) {
        $flash = ['tipe' => 'error', 'pesan' => 'Hanya Admin yang dapat mengubah data pengguna.'];
    } elseif ($aksi === 'simpan') {
        $id    = (int)($_POST['id'] ?? 0);
        $nama  = trim($_POST['nama_lengkap'] ?? '');
        $nim   = trim($_POST['nim_nip'] ?? '');
        $peran = in_array($_POST['peran'] ?? '', ['mahasiswa', 'dosen', 'staf'], true) ? $_POST['peran'] : 'mahasiswa';
        $uid   = strtoupper(trim($_POST['uid_kartu'] ?? ''));
        $stK   = ($_POST['status_kartu'] ?? 'aktif') === 'diblokir' ? 'diblokir' : 'aktif';
        $pelat = strtoupper(trim($_POST['nomor_polisi'] ?? ''));
        $jenis = ($_POST['jenis_kendaraan'] ?? 'mobil') === 'motor' ? 'motor' : 'mobil';
        $telp  = trim($_POST['no_telp'] ?? '');
        $idKen = (int)($_POST['kendaraan_id'] ?? 0);

        if ($nama === '' || $nim === '' || $uid === '') {
            $flash = ['tipe' => 'error', 'pesan' => 'Nama, NIM/NIP, dan UID kartu wajib diisi.'];
        } else {
            try {
                $pdo = db();
                // UID unik?
                $st = $pdo->prepare('SELECT id FROM pengguna WHERE UPPER(uid_kartu) = ? AND id != ?');
                $st->execute([$uid, $id]);
                if ($st->fetch()) {
                    $flash = ['tipe' => 'error', 'pesan' => "UID kartu $uid sudah dipakai pengguna lain."];
                } else {
                    if ($id > 0) {
                        $pdo->prepare('UPDATE pengguna SET nama_lengkap=?, nim_nip=?, peran=?, uid_kartu=?, status_kartu=?, no_telp=? WHERE id=?')
                            ->execute([$nama, $nim, $peran, $uid, $stK, $telp, $id]);
                    } else {
                        $pdo->prepare('INSERT INTO pengguna (nama_lengkap, nim_nip, peran, uid_kartu, status_kartu, no_telp) VALUES (?,?,?,?,?,?)')
                            ->execute([$nama, $nim, $peran, $uid, $stK, $telp]);
                        $id = (int)$pdo->lastInsertId();
                    }
                    // kendaraan (bila pelat diisi)
                    if ($pelat !== '') {
                        if ($idKen > 0) {
                            $pdo->prepare('UPDATE kendaraan SET nomor_polisi=?, jenis=? WHERE id=? AND pengguna_id=?')
                                ->execute([$pelat, $jenis, $idKen, $id]);
                        } else {
                            $pdo->prepare('INSERT INTO kendaraan (pengguna_id, nomor_polisi, jenis) VALUES (?,?,?)')
                                ->execute([$id, $pelat, $jenis]);
                        }
                    } elseif ($idKen > 0) {
                        $pdo->prepare('DELETE FROM kendaraan WHERE id=? AND pengguna_id=?')->execute([$idKen, $id]);
                    }

                    // foto kendaraan (opsional)
                    if (!empty($_FILES['foto']['tmp_name']) && is_uploaded_file($_FILES['foto']['tmp_name'])) {
                        $info = @getimagesize($_FILES['foto']['tmp_name']);
                        $okType = $info && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true);
                        if ($okType && $_FILES['foto']['size'] <= 4 * 1024 * 1024) {
                            if (!is_dir(UPLOAD_DIR . '/kendaraan')) mkdir(UPLOAD_DIR . '/kendaraan', 0775, true);
                            $ext = $info[2] === IMAGETYPE_PNG ? 'png' : 'jpg';
                            $namaFile = 'kend_' . $id . '_' . date('Ymd_His') . '.' . $ext;
                            move_uploaded_file($_FILES['foto']['tmp_name'], UPLOAD_DIR . '/kendaraan/' . $namaFile);
                            $pdo->exec(DB_DRIVER === 'mysql'
                                ? "CREATE TABLE IF NOT EXISTS lampiran_kendaraan (pengguna_id INT PRIMARY KEY, foto VARCHAR(255), FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                                : "CREATE TABLE IF NOT EXISTS lampiran_kendaraan (pengguna_id INTEGER PRIMARY KEY REFERENCES pengguna(id) ON DELETE CASCADE, foto TEXT)");
                            $pdo->prepare('DELETE FROM lampiran_kendaraan WHERE pengguna_id = ?')->execute([$id]);
                            $pdo->prepare('INSERT INTO lampiran_kendaraan (pengguna_id, foto) VALUES (?,?)')->execute([$id, $namaFile]);
                        }
                    }

                    gate_log(($idKen > 0 ? 'Perbarui' : 'Tambah') . ' pengguna: ' . $nama . ' (kartu ' . $uid . ')');
                    $flash = ['tipe' => 'sukses', 'pesan' => 'Pengguna "' . $nama . '" berhasil disimpan. Kartu langsung dapat digunakan.'];
                }
            } catch (Throwable $t) {
                $flash = ['tipe' => 'error', 'pesan' => 'Gagal menyimpan: ' . $t->getMessage()];
            }
        }
    } elseif ($aksi === 'hapus') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $st = db()->prepare('SELECT nama_lengkap, uid_kartu FROM pengguna WHERE id = ?');
            $st->execute([$id]);
            $p = $st->fetch();
            if ($p) {
                db()->prepare('DELETE FROM pengguna WHERE id = ?')->execute([$id]);
                gate_log('Hapus pengguna: ' . $p['nama_lengkap'] . ' (kartu ' . ($p['uid_kartu'] ?: '-') . ')', 'warning');
                $flash = ['tipe' => 'sukses', 'pesan' => 'Pengguna "' . $p['nama_lengkap'] . '" dan kendaraannya dihapus.'];
            }
        } catch (Throwable $t) {
            $flash = ['tipe' => 'error', 'pesan' => 'Gagal menghapus: ' . $t->getMessage()];
        }
    }
}

/* ================== FILTER & PAGINASI ================== */
$q      = trim($_GET['q'] ?? '');
$peran  = $_GET['peran'] ?? 'semua';
$status = $_GET['status'] ?? 'semua';
$jenis  = $_GET['jenis'] ?? 'semua';
$hal    = max(1, (int)($_GET['hal'] ?? 1));
$perHal = 8;

$where  = [];
$args   = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(p.nama_lengkap LIKE ? OR p.nim_nip LIKE ? OR UPPER(p.uid_kartu) LIKE UPPER(?) OR EXISTS (SELECT 1 FROM kendaraan k2 WHERE k2.pengguna_id = p.id AND k2.nomor_polisi LIKE ?))';
    array_push($args, $like, $like, $like, $like);
}
if (in_array($peran, ['mahasiswa', 'dosen', 'staf'], true)) { $where[] = 'p.peran = ?'; $args[] = $peran; }
if (in_array($status, ['aktif', 'diblokir'], true))         { $where[] = 'p.status_kartu = ?'; $args[] = $status; }
if (in_array($jenis, ['mobil', 'motor'], true))             { $where[] = 'EXISTS (SELECT 1 FROM kendaraan k3 WHERE k3.pengguna_id = p.id AND k3.jenis = ?)'; $args[] = $jenis; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$pdo = db();
$stJml = $pdo->prepare("SELECT COUNT(*) FROM pengguna p $whereSql");
$stJml->execute($args);
$totalData = (int)$stJml->fetchColumn();
$totalHal  = max(1, (int)ceil($totalData / $perHal));
$hal       = min($hal, $totalHal);
$mulai     = ($hal - 1) * $perHal;

/* SATU baris per pengguna — kendaraan pertama diambil via subquery (bukan LEFT JOIN
   langsung, yang menduplikasi baris pengguna sebanyak kendaraannya = "looping"). */
$st = $pdo->prepare(
    "SELECT p.*,
            (SELECT ks.id FROM kendaraan ks WHERE ks.pengguna_id = p.id AND ks.status = 'aktif' ORDER BY ks.id LIMIT 1) AS kendaraan_id,
            (SELECT ks.nomor_polisi FROM kendaraan ks WHERE ks.pengguna_id = p.id AND ks.status = 'aktif' ORDER BY ks.id LIMIT 1) AS nomor_polisi,
            (SELECT ks.jenis FROM kendaraan ks WHERE ks.pengguna_id = p.id AND ks.status = 'aktif' ORDER BY ks.id LIMIT 1) AS jenis
     FROM pengguna p
     $whereSql
     ORDER BY p.id ASC
     LIMIT $perHal OFFSET $mulai"
);
$st->execute($args);
$rows = $st->fetchAll();

/* Gabungkan SEMUA kendaraan aktif tiap pengguna (ditampilkan dalam kolom Kendaraan). */
$mapKendaraan = [];
if ($rows) {
    $idHalaman = array_map(fn($r) => (int)$r['id'], $rows);
    $tanda    = implode(',', array_fill(0, count($idHalaman), '?'));
    $stK = $pdo->prepare("SELECT pengguna_id, nomor_polisi, jenis FROM kendaraan WHERE pengguna_id IN ($tanda) AND status = 'aktif' ORDER BY id ASC");
    $stK->execute($idHalaman);
    foreach ($stK->fetchAll() as $k) {
        $mapKendaraan[(int)$k['pengguna_id']][] = $k;
    }
}

$stat = statistik_pengguna();

include __DIR__ . '/includes/header.php';
?>

<!-- ============ STATISTIK KARTU ============ -->
<section class="grid grid-4">
    <div class="card stat-card">
        <div class="stat-top"><span class="stat-ic biru"><?= icon('group') ?></span><span class="stat-label">Total Terdaftar</span></div>
        <div class="stat-val"><?= number_format($stat['total_terdaftar'], 0, ',', '.') ?></div>
        <div class="stat-sub"><span class="tren naik"><?= icon('trending_up') ?>+8,5%</span><span class="persen-chip">civitas terdaftar</span></div>
    </div>
    <div class="card stat-card">
        <div class="stat-top"><span class="stat-ic hijau"><?= icon('credit_card') ?></span><span class="stat-label">Kartu KCA Aktif</span></div>
        <div class="stat-val"><?= number_format($stat['kartu_aktif'], 0, ',', '.') ?></div>
        <div class="stat-sub"><span class="tren naik"><?= icon('trending_up') ?>+9,7%</span><span class="persen-chip"><?= number_format($stat['persen_aktif'], 1, ',', '.') ?>% aktif</span></div>
    </div>
    <div class="card stat-card">
        <div class="stat-top"><span class="stat-ic merah"><?= icon('block') ?></span><span class="stat-label">Kartu Diblokir</span></div>
        <div class="stat-val"><?= number_format($stat['kartu_diblokir'], 0, ',', '.') ?></div>
        <div class="stat-sub"><span class="tren turun"><?= icon('trending_down') ?>-20,0%</span><span class="persen-chip"><?= number_format($stat['persen_diblokir'], 1, ',', '.') ?>% diblokir</span></div>
    </div>
    <div class="card stat-card">
        <div class="stat-top"><span class="stat-ic oranye"><?= icon('directions_car') ?></span><span class="stat-label">Kendaraan Terdaftar</span></div>
        <div class="stat-val"><?= number_format($stat['kendaraan'], 0, ',', '.') ?></div>
        <div class="stat-sub"><span class="tren naik"><?= icon('trending_up') ?>+8,5%</span><span class="persen-chip">mobil &amp; motor</span></div>
    </div>
</section>

<!-- ============ DAFTAR PENGUNA ============ -->
<section class="card" style="margin-top:16px">
    <div class="card-head" style="flex-wrap:wrap;gap:10px;padding-top:16px">
        <?= icon('person') ?>
        <h3>Data Pengguna</h3>
        <span class="spacer"></span>
        <?php if ($isAdmin): ?>
        <button class="btn btn-primary btn-sm" id="btnTambah"><?= icon('add') ?> Tambah Pengguna</button>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form class="grid grid-form-5" method="get" action="pengguna.php" style="gap:10px;margin-bottom:16px">
            <div class="input-ikon">
                <?= icon('search') ?>
                <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, NIM/NIP, UID RFID, atau pelat nomor...">
            </div>
            <select class="input" name="peran" style="width:auto">
                <option value="semua">Semua Peran</option>
                <option value="mahasiswa" <?= $peran === 'mahasiswa' ? 'selected' : '' ?>>Mahasiswa</option>
                <option value="dosen"     <?= $peran === 'dosen' ? 'selected' : '' ?>>Dosen</option>
                <option value="staf"      <?= $peran === 'staf' ? 'selected' : '' ?>>Staf</option>
            </select>
            <select class="input" name="status" style="width:auto">
                <option value="semua">Semua Status</option>
                <option value="aktif"    <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                <option value="diblokir" <?= $status === 'diblokir' ? 'selected' : '' ?>>Diblokir</option>
            </select>
            <select class="input" name="jenis" style="width:auto">
                <option value="semua">Semua Kendaraan</option>
                <option value="mobil" <?= $jenis === 'mobil' ? 'selected' : '' ?>>Mobil</option>
                <option value="motor" <?= $jenis === 'motor' ? 'selected' : '' ?>>Motor</option>
            </select>
            <button class="btn btn-soft" type="submit"><?= icon('filter_list') ?> Filter</button>
        </form>

        <div class="tabel-wrap">
            <table class="tabel">
                <thead>
                    <tr>
                        <th class="no">No</th>
                        <th>Pengguna</th>
                        <th>ID Kartu KCA (RFID)</th>
                        <th>Kendaraan</th>
                        <th>Peran</th>
                        <th>Status Kartu</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = $mulai + 1; foreach ($rows as $r): ?>
                    <tr data-id="<?= (int)$r['id'] ?>" data-nama="<?= e($r['nama_lengkap']) ?>" data-nim="<?= e($r['nim_nip']) ?>"
                        data-peran="<?= e($r['peran']) ?>" data-uid="<?= e($r['uid_kartu']) ?>" data-status="<?= e($r['status_kartu']) ?>"
                        data-pelat="<?= e($r['nomor_polisi']) ?>" data-jenis="<?= e($r['jenis']) ?>" data-telp="<?= e($r['no_telp']) ?>"
                        data-kendaraan-id="<?= (int)($r['kendaraan_id'] ?? 0) ?>">
                        <td class="no"><?= $no++ ?></td>
                        <td>
                            <span class="cell-utama">
                                <strong><?= e($r['nama_lengkap']) ?></strong>
                                <small><?= e($r['nim_nip']) ?></small>
                            </span>
                        </td>
                        <td><span class="cell-mono"><?= e($r['uid_kartu'] ?: '—') ?></span></td>
                        <td>
                            <?php if (!empty($mapKendaraan[$r['id']])): ?>
                                <?php foreach ($mapKendaraan[$r['id']] as $kv): ?>
                                <span class="cell-utama" style="margin-bottom:4px"><span class="pelat"><?= e($kv['nomor_polisi']) ?></span><small><?= e($kv['jenis']) ?></small></span>
                                <?php endforeach; ?>
                            <?php else: ?><span class="text-soft">—</span><?php endif; ?>
                        </td>
                        <td><?= badge_peran($r['peran']) ?></td>
                        <td><?= badge_kartu($r['status_kartu']) ?></td>
                        <td style="text-align:right;white-space:nowrap">
                            <button class="icon-btn btn-qr" title="Kartu QR" data-uid="<?= e($r['uid_kartu']) ?>" data-nama="<?= e($r['nama_lengkap']) ?>"><?= icon('qr_code_2') ?></button>
                            <?php if ($isAdmin): ?>
                            <button class="icon-btn btn-edit" title="Edit"><?= icon('edit') ?></button>
                            <button class="icon-btn btn-hapus" title="Hapus"><?= icon('delete') ?></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                    <tr><td colspan="7"><div class="empty"><?= icon('search') ?><strong>Tidak ada data</strong><span>Tidak ditemukan pengguna yang cocok dengan pencarian/filter.</span></div></td></tr>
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
                <?php
                $qs = http_build_query(array_filter(['q' => $q, 'peran' => $peran, 'status' => $status, 'jenis' => $jenis]));
                $link = fn($h) => 'pengguna.php?' . $qs . ($qs ? '&' : '') . 'hal=' . $h;
                ?>
                <a class="pagi-btn <?= $hal <= 1 ? 'disabled' : '' ?>" href="<?= e($link(max(1, $hal - 1))) ?>" aria-label="Sebelumnya"><?= icon('chevron_left') ?></a>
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
                <a class="pagi-btn <?= $hal >= $totalHal ? 'disabled' : '' ?>" href="<?= e($link(min($totalHal, $hal + 1))) ?>" aria-label="Berikutnya"><?= icon('chevron_right') ?></a>
            </div>
        </div>
    </div>
</section>

<!-- ============ MODAL: FORM PENGUNA ============ -->
<div class="modal-backdrop" id="modalForm" hidden>
    <div class="modal">
        <div class="modal-head">
            <?= icon('badge') ?>
            <h3 id="judulModal">Tambah Pengguna &amp; Kendaraan</h3>
            <button class="icon-btn tutup" id="tutupForm" aria-label="Tutup"><?= icon('close') ?></button>
        </div>
        <form class="modal-body" method="post" action="pengguna.php" enctype="multipart/form-data" id="formPengguna">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan">
            <input type="hidden" name="id" id="fId" value="0">
            <input type="hidden" name="kendaraan_id" id="fKendaraanId" value="0">

            <div class="grid grid-2" style="gap:14px">
                <div class="field">
                    <label for="fNama">Nama Lengkap *</label>
                    <input class="input" id="fNama" name="nama_lengkap" required placeholder="Contoh: Nadia Kusuma Putri">
                </div>
                <div class="field">
                    <label for="fNim">NIM / NIP *</label>
                    <input class="input" id="fNim" name="nim_nip" required placeholder="1104230011">
                </div>
                <div class="field">
                    <label for="fPeran">Peran</label>
                    <select class="input" id="fPeran" name="peran">
                        <option value="mahasiswa">Mahasiswa</option>
                        <option value="dosen">Dosen</option>
                        <option value="staf">Staf</option>
                    </select>
                </div>
                <div class="field">
                    <label for="fStatus">Status Kartu</label>
                    <select class="input" id="fStatus" name="status_kartu">
                        <option value="aktif">Aktif</option>
                        <option value="diblokir">Diblokir</option>
                    </select>
                    <span class="hint"><?= icon('info') ?> Kartu langsung dapat digunakan setelah disimpan.</span>
                </div>
                <div class="field">
                    <label for="fUid">UID Kartu RFID (KCA) *</label>
                    <div class="input-ikon">
                        <?= icon('contactless') ?>
                        <input class="input" id="fUid" name="uid_kartu" required placeholder="E2-80-11-90-4A" style="text-transform:uppercase">
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;margin-top:2px">
                        <button type="button" class="btn btn-ghost btn-sm" id="btnAmbilUid"><?= icon('contactless') ?> Ambil dari Reader</button>
                        <span class="hint" id="infoAmbilUid">Tap kartu baru pada reader, lalu klik tombol ini.</span>
                    </div>
                </div>
                <div class="field">
                    <label for="fTelp">No. Telepon</label>
                    <input class="input" id="fTelp" name="no_telp" placeholder="0812xxxxxxx">
                </div>
                <div class="field">
                    <label for="fPelat">Nomor Polisi (Pelat)</label>
                    <div class="input-ikon">
                        <?= icon('directions_car') ?>
                        <input class="input" id="fPelat" name="nomor_polisi" placeholder="L 1432 AB" style="text-transform:uppercase">
                    </div>
                </div>
                <div class="field">
                    <label for="fJenis">Jenis Kendaraan</label>
                    <select class="input" id="fJenis" name="jenis_kendaraan">
                        <option value="mobil">Mobil</option>
                        <option value="motor">Motor</option>
                    </select>
                </div>
            </div>

            <div class="field" style="margin-top:14px">
                <label for="fFoto">Foto Kendaraan (opsional)</label>
                <input class="input" type="file" id="fFoto" name="foto" accept="image/jpeg,image/png">
                <span class="hint">JPG/PNG maks 4 MB — dipakai sebagai dokumentasi kendaraan.</span>
            </div>

            <div class="detail-item" style="margin-top:6px">
                <small><?= icon('contactless') ?> Metode Akses</small>
                <div class="nilai">KCA (RFID) — Otomatis (Database)</div>
            </div>
        </form>
        <div class="modal-foot">
            <button class="btn btn-ghost" type="button" id="batalForm"><?= icon('close') ?> Batal</button>
            <button class="btn btn-primary" type="submit" form="formPengguna"><?= icon('save') ?> Simpan Pengguna</button>
        </div>
    </div>
</div>

<!-- ============ MODAL: QR KARTU ============ -->
<div class="modal-backdrop" id="modalQr" hidden>
    <div class="modal" style="width:min(420px,100%)">
        <div class="modal-head">
            <?= icon('qr_code_2') ?>
            <h3>Kartu Akses (QR)</h3>
            <button class="icon-btn tutup" id="tutupQr" aria-label="Tutup"><?= icon('close') ?></button>
        </div>
        <div class="modal-body kartu-qr">
            <div class="qr-box"><div id="qrKanvas"></div></div>
            <div class="uid-mono" id="qrUid">—</div>
            <div class="ket" id="qrNama">—</div>
            <div class="ket">Cetak &amp; tempel QR ini di kartu KCA. Scan via kamera laptop pada halaman Live Monitoring.</div>
        </div>
        <div class="modal-foot">
            <button class="btn btn-ghost" type="button" id="tutupQr2"><?= icon('close') ?> Tutup</button>
            <button class="btn btn-soft" type="button" onclick="window.print()"><?= icon('print') ?> Cetak Kartu</button>
        </div>
    </div>
</div>

<!-- ============ MODAL: HAPUS ============ -->
<div class="modal-backdrop" id="modalHapus" hidden>
    <div class="modal" style="width:min(420px,100%)">
        <div class="modal-head">
            <?= icon('delete') ?>
            <h3>Hapus Pengguna</h3>
        </div>
        <form class="modal-body" method="post" action="pengguna.php" id="formHapus">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="hapus">
            <input type="hidden" name="id" id="hId" value="0">
            <p>Yakin menghapus <strong id="hNama">—</strong>? Seluruh kendaraan &amp; riwayat kartu milik pengguna ini juga akan dihapus dari data master (riwayat akses tetap tersimpan).</p>
            <div class="alert alert-warning"><?= icon('warning') ?><span>Tindakan ini tidak dapat dibatalkan.</span></div>
        </form>
        <div class="modal-foot">
            <button class="btn btn-ghost" type="button" id="batalHapus"><?= icon('close') ?> Batal</button>
            <button class="btn btn-danger" type="submit" form="formHapus"><?= icon('delete') ?> Hapus</button>
        </div>
    </div>
</div>

<?php
$extraScripts =
    '<script src="assets/js/lib/qrcode.js"></script>' .
    '<script src="assets/js/pengguna.js?v=' . APP_VERSION . '"></script>';
include __DIR__ . '/includes/footer.php';
