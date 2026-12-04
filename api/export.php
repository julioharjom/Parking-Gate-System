<?php
/**
 * KTM-Gate — Export CSV Riwayat Akses.
 * Filter sama dengan halaman riwayat.php (?q=&periode=&status=&metode=).
 */
require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/auth.php';
require_login();

$q       = trim($_GET['q'] ?? '');
$periode = $_GET['periode'] ?? 'semua';
$status  = $_GET['status'] ?? 'semua';
$metode  = $_GET['metode'] ?? 'semua';

$where = [];
$args  = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(nama_snapshot LIKE ? OR uid_kartu LIKE ? OR nomor_polisi LIKE ?)';
    array_push($args, $like, $like, $like);
}
switch ($periode) {
    case 'hari_ini': $where[] = "DATE(waktu) = '" . date('Y-m-d') . "'"; break;
    case 'kemarin':  $where[] = "DATE(waktu) = '" . date('Y-m-d', strtotime('-1 day')) . "'"; break;
    case '7hari':    $where[] = "waktu >= '" . date('Y-m-d 00:00:00', strtotime('-6 days')) . "'"; break;
    case 'bulan':    $where[] = "waktu >= '" . date('Y-m-01 00:00:00') . "'"; break;
}
if (in_array($status, ['berhasil', 'ditolak'], true)) { $where[] = 'status = ?'; $args[] = $status; }
if ($metode === 'kca_rfid') { $where[] = "metode IN ('kca_rfid','kamera_qr')"; }
elseif ($metode === 'manual') { $where[] = "metode = 'manual'"; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = db()->prepare("SELECT * FROM akses_log $whereSql ORDER BY waktu DESC, id DESC LIMIT 5000");
$st->execute($args);
$rows = $st->fetchAll();

$namaFile = 'riwayat_akses_ktmgate_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $namaFile . '"');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8 utk Excel
fputcsv($out, ['No', 'Waktu', 'Pengguna', 'UID Kartu', 'Nomor Polisi', 'Jenis Kendaraan', 'Metode Akses', 'Status', 'Alasan', 'Sumber', 'Durasi (ms)']);

$no = 1;
foreach ($rows as $r) {
    fputcsv($out, [
        $no++,
        tgl_waktu($r['waktu']),
        $r['nama_snapshot'],
        $r['uid_kartu'],
        $r['nomor_polisi'],
        $r['jenis_kendaraan'],
        ['kca_rfid' => 'KCA (RFID)', 'kamera_qr' => 'KCA (RFID)', 'manual' => 'Manual'][$r['metode']] ?? $r['metode'],
        $r['status'] === 'berhasil' ? 'Berhasil' : 'Ditolak',
        $r['alasan'],
        $r['sumber'],
        $r['durasi_ms'],
    ]);
}
fclose($out);
gate_log('Unduh CSV riwayat akses (' . count($rows) . ' baris)');
exit;
