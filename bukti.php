<?php
/**
 * KTM-Gate — Bukti Akses (halaman cetak / simpan PDF).
 * Buka via riwayat detail → "Unduh Bukti Akses", lalu Ctrl+P → Save as PDF.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/auth.php';
require_login();

$logId = (int)($_GET['log'] ?? 0);
$st = db()->prepare(
    "SELECT a.*, p.nama_lengkap, p.nim_nip AS nim_now, p.peran AS peran_now, p.status_kartu
     FROM akses_log a
     LEFT JOIN pengguna p ON p.id = a.pengguna_id
     WHERE a.id = ?"
);
$st->execute([$logId]);
$d = $st->fetch();

if (!$d) {
    http_response_code(404);
    exit('Log akses tidak ditemukan.');
}

$logo = base_url('assets/img/favicon.svg');
$fotoAda = $d['dokumentasi'] && is_file(UPLOAD_DIR . '/dokumentasi/' . $d['dokumentasi']);
$metodeLabel = ['kca_rfid' => 'KCA (RFID)', 'kamera_qr' => 'KCA (RFID)', 'manual' => 'Manual'][$d['metode']] ?? $d['metode'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bukti Akses #<?= (int)$d['id'] ?> — <?= APP_NAME ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= APP_VERSION ?>">
<style>
  body { background: #fff; color: #111; }
  .bukti { max-width: 720px; margin: 24px auto; padding: 0 18px; font-size: 14px; }
  .bukti-head { display: flex; align-items: center; gap: 14px; border-bottom: 3px solid #2563EB; padding-bottom: 14px; }
  .bukti-head img { width: 52px; height: 52px; }
  .bukti-head h1 { font-size: 20px; color: #0b1220; }
  .bukti-head small { color: #5b6a8c; }
  .bukti-no { margin: 14px 0; font-size: 13px; color: #5b6a8c; }
  .bukti-no strong { color: #0b1220; font-family: monospace; }
  table.bukti-tabel { width: 100%; border-collapse: collapse; margin-top: 8px; }
  table.bukti-tabel td { border: 1px solid #d5dbe8; padding: 9px 12px; }
  table.bukti-tabel td.k { width: 200px; background: #f3f6fc; color: #5b6a8c; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; }
  .stempel { margin-top: 26px; display: flex; justify-content: space-between; align-items: flex-end; }
  .ttd { text-align: center; font-size: 12px; color: #333; }
  .ttd .garis { margin-top: 46px; border-top: 1px solid #333; padding-top: 4px; }
  .aksi { text-align: center; margin: 22px 0; }
  .aksi button { padding: 12px 28px; border: none; border-radius: 12px; background: #2563EB; color: #fff; font-size: 15px; font-weight: 600; cursor: pointer; }
  .foto { width: 100%; max-width: 460px; border-radius: 10px; border: 1px solid #d5dbe8; margin-top: 10px; }
  @media print { .aksi { display: none; } }
</style>
</head>
<body>
<div class="bukti">
    <div class="bukti-head">
        <img src="<?= e($logo) ?>" alt="Logo">
        <div>
            <h1>KTM-Gate — Bukti Akses Gerbang</h1>
            <small><?= e(setting('lokasi_gerbang', 'Gerbang Utama - Kampus Tel-U Surabaya')) ?></small>
        </div>
    </div>

    <p class="bukti-no">Nomor: <strong>LOG-<?= date('ymd', strtotime($d['waktu'])) ?>-<?= str_pad((string)$d['id'], 5, '0', STR_PAD_LEFT) ?></strong> · Dicetak: <?= tgl_waktu(date('Y-m-d H:i:s')) ?> WIB</p>

    <table class="bukti-tabel">
        <tr><td class="k">Waktu Akses</td><td><strong><?= tgl_waktu($d['waktu']) ?> WIB</strong></td></tr>
        <tr><td class="k">Pengguna</td><td><?= e($d['nama_snapshot'] ?: '—') ?></td></tr>
        <tr><td class="k">NIM / NIP</td><td><?= e($d['nim_now'] ?: '—') ?></td></tr>
        <tr><td class="k">UID Kartu RFID</td><td style="font-family:monospace"><?= e($d['uid_kartu'] ?: '—') ?></td></tr>
        <tr><td class="k">Kendaraan</td><td><?= $d['nomor_polisi'] ? e($d['nomor_polisi']) . ' (' . e($d['jenis_kendaraan'] ?: '—') . ')' : '—' ?></td></tr>
        <tr><td class="k">Metode Akses</td><td><?= e($metodeLabel) ?></td></tr>
        <tr><td class="k">Status</td><td><strong><?= $d['status'] === 'berhasil' ? 'BERHASIL — Diizinkan' : 'DITOLAK' ?></strong><?= $d['alasan'] ? ' (' . e($d['alasan']) . ')' : '' ?></td></tr>
        <tr><td class="k">Durasi Validasi</td><td><?= $d['durasi_ms'] ? e(number_format((float)$d['durasi_ms'], 0, ',', '.')) . ' ms' : '—' ?></td></tr>
    </table>

    <?php if ($fotoAda): ?>
    <h3 style="margin-top:18px;font-size:15px;color:#0b1220">Foto Dokumentasi</h3>
    <img class="foto" src="<?= e(UPLOAD_URL . '/dokumentasi/' . rawurlencode($d['dokumentasi'])) ?>" alt="Dokumentasi">
    <?php endif; ?>

    <div class="stempel">
        <div style="font-size:12px;color:#5b6a8c">Sistem Kontrol Akses Gerbang &amp; Monitoring<br>Telkom University Surabaya</div>
        <div class="ttd">Petugas Keamanan<div class="garis"><?= e(current_user()['nama'] ?? '') ?></div></div>
    </div>

    <div class="aksi">
        <button onclick="window.print()">Cetak / Simpan sebagai PDF</button>
        <button style="background:#e5eaf5;color:#111" onclick="window.close()">Tutup</button>
    </div>
</div>
</body>
</html>
