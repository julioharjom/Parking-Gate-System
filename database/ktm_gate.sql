-- ============================================================
--  KTM-Gate — Skema Database MySQL + Data Awal
--  Sistem Kontrol Akses Gerbang & Monitoring Tel-U Surabaya
--
--  Import lewat phpMyAdmin / mysql CLI:
--    mysql -u root -p ktm_gate < ktm_gate.sql
--  (buat database dulu: CREATE DATABASE ktm_gate)
--
--  Login default:
--    Admin   : admin  / admin.keamanan@telkomuniversity.ac.id  · password: Admin#2026
--    Petugas : petugas / petugas.keamanan@telkomuniversity.ac.id · password: Petugas#2026
--  (SEGERA ganti password setelah login pertama)
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ---------- PENGGUNA SISTEM (petugas & admin) ----------
CREATE TABLE IF NOT EXISTS users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(64)  NOT NULL UNIQUE,
  email         VARCHAR(128) UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nama_lengkap  VARCHAR(128) NOT NULL,
  peran         ENUM('admin','petugas') NOT NULL DEFAULT 'petugas',
  created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
  last_login    DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- CIVITAS + KARTU KCA ----------
CREATE TABLE IF NOT EXISTS pengguna (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap VARCHAR(128) NOT NULL,
  nim_nip      VARCHAR(32)  NOT NULL,
  peran        ENUM('mahasiswa','dosen','staf') NOT NULL,
  uid_kartu    VARCHAR(32)  UNIQUE,
  status_kartu ENUM('aktif','diblokir') NOT NULL DEFAULT 'aktif',
  no_telp      VARCHAR(24)  NULL,
  created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_uid (uid_kartu),
  INDEX idx_nim (nim_nip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- KENDARAAN ----------
CREATE TABLE IF NOT EXISTS kendaraan (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  pengguna_id  INT NOT NULL,
  nomor_polisi VARCHAR(16) NOT NULL,
  jenis        ENUM('mobil','motor') NOT NULL DEFAULT 'mobil',
  status       ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  INDEX idx_pelat (nomor_polisi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- LAMPIRAN FOTO KENDARAAN ----------
CREATE TABLE IF NOT EXISTS lampiran_kendaraan (
  pengguna_id INT PRIMARY KEY,
  foto VARCHAR(255) NULL,
  FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- LOG AKSES GERBANG ----------
CREATE TABLE IF NOT EXISTS akses_log (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  waktu          DATETIME NOT NULL,
  pengguna_id    INT NULL,
  nama_snapshot  VARCHAR(128) NULL,
  uid_kartu      VARCHAR(32)  NULL,
  nomor_polisi   VARCHAR(16)  NULL,
  jenis_kendaraan VARCHAR(10) NULL,
  metode         ENUM('kca_rfid','kamera_qr','manual') NOT NULL DEFAULT 'kca_rfid',
  arah           ENUM('masuk','keluar') NOT NULL DEFAULT 'masuk',
  status         ENUM('berhasil','ditolak') NOT NULL,
  alasan         VARCHAR(190) NULL,
  sumber         VARCHAR(24)  NULL,
  durasi_ms      INT NULL,
  dokumentasi    VARCHAR(255) NULL,
  INDEX idx_waktu (waktu),
  INDEX idx_uid (uid_kartu),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- STATUS PERANGKAT ----------
CREATE TABLE IF NOT EXISTS devices (
  id        VARCHAR(32) PRIMARY KEY,
  nama      VARCHAR(64) NOT NULL,
  jenis     VARCHAR(32) NULL,
  status    VARCHAR(24) NOT NULL DEFAULT 'offline',
  detail    VARCHAR(190) NULL,
  last_seen DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- LOG PERANGKAT & GERBANG ----------
CREATE TABLE IF NOT EXISTS gate_logs (
  id     INT AUTO_INCREMENT PRIMARY KEY,
  waktu  DATETIME NOT NULL,
  aktor  VARCHAR(128) NULL,
  aksi   VARCHAR(190) NOT NULL,
  status VARCHAR(24) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- ANTREAN PERINTAH PALANG (untuk ESP32) ----------
CREATE TABLE IF NOT EXISTS gate_commands (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  cmd         VARCHAR(16) NOT NULL,
  aktor       VARCHAR(128) NULL,
  created_at  DATETIME NOT NULL,
  taken_at    DATETIME NULL,
  executed_at DATETIME NULL,
  source      VARCHAR(64) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- PENGATURAN (key-value) ----------
CREATE TABLE IF NOT EXISTS settings (
  kunci VARCHAR(64) PRIMARY KEY,
  nilai TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- TOKEN RESET PASSWORD ----------
CREATE TABLE IF NOT EXISTS password_resets (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  token      VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used       TINYINT DEFAULT 0,
  INDEX idx_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  DATA AWAL
-- ============================================================

INSERT INTO users (username, email, password_hash, nama_lengkap, peran) VALUES
('admin',   'admin.keamanan@telkomuniversity.ac.id',   '$2y$10$EqfR0vHftFpjFscle2BXWe/cP5aI76l6wH9/abODa1BAEInDu3dT.', 'Admin Keamanan Tel-U', 'admin'),
('petugas', 'petugas.keamanan@telkomuniversity.ac.id', '$2y$10$VVFPKjb90TchcVV/te0QpeFqnOufok/ulwYzmh00hAZGd7MeMaP4S', 'Petugas Jaga',        'petugas');

INSERT INTO pengguna (nama_lengkap, nim_nip, peran, uid_kartu, status_kartu) VALUES
('Rahmad Radhifan',    '1104230011',  'mahasiswa', 'E2-80-11-90-4A', 'aktif'),
('M. Irsyad Fitrah S.','1104230026',  'mahasiswa', 'E2-80-11-90-7C', 'aktif'),
('Rahmat Angga S.',    '1104230029',  'mahasiswa', 'E2-80-11-91-2B', 'aktif'),
('Julio Harjo Maroni', '1104230033',  'mahasiswa', 'E2-80-11-92-8E', 'aktif'),
('Dr. Siti Aminah, M.T.', '1984051202', 'dosen',   'E2-80-11-94-0F', 'aktif'),
('Budi Santoso',       '1991030814',  'staf',      'E2-80-11-88-1D', 'diblokir');

INSERT INTO kendaraan (pengguna_id, nomor_polisi, jenis, status) VALUES
(1, 'L 1432 AB', 'mobil', 'aktif'),
(1, 'L 4421 MN', 'motor', 'aktif'),
(2, 'L 1789 CD', 'mobil', 'aktif'),
(3, 'L 1203 GH', 'mobil', 'aktif'),
(4, 'L 1567 IJ', 'mobil', 'aktif'),
(5, 'L 1844 XY', 'mobil', 'aktif'),
(6, 'L 9901 EF', 'mobil', 'aktif');

INSERT INTO devices (id, nama, jenis, status, detail, last_seen) VALUES
('rfid_reader', 'RFID Reader (KCA)',  'esp32', 'online',    'Terhubung (COM3)',              NOW()),
('servo_palang','Palang Gerbang (Servo)','esp32','tertutup', 'Palang tertutup',               NOW()),
('kamera',      'Kamera (CCTV / Webcam)','kamera','online',  'CAM 01 · 1280×720',             NOW()),
('database',    'Database & Dashboard','sistem','online',    'Sistem Online',                 NOW());

INSERT INTO settings (kunci, nilai) VALUES
('nama_sistem',        'KTM-Gate'),
('deskripsi_sistem',   'Sistem kontrol akses gerbang otomatis berbasis Kartu Civitas Akademik (KCA) dan dashboard monitoring.'),
('lokasi_gerbang',     'Gerbang Utama - Kampus Tel-U Surabaya'),
('mode_validasi',      'otomatis'),
('kamera_sumber',      'webcam_laptop'),
('kamera_url',         'rtsp://192.168.1.10:554/stream1'),
('kamera_resolusi',    '1280x720'),
('kamera_fps',         '25'),
('esp32_api_key',      'ktmgate-ubah-api-key-ini'),
('esp32_heartbeat',    '10'),
('notif_berhasil',     '1'),
('notif_ditolak',      '1'),
('notif_gangguan',     '1'),
('notif_tipe',         'popup'),
('auto_logout_menit',  '15'),
('akses_gerbang_aktif','1');

INSERT INTO gate_logs (waktu, aktor, aksi, status) VALUES
(NOW() - INTERVAL 6 HOUR, 'sistem', 'Sistem KTM-Gate dimulai — semua perangkat terhubung', 'info'),
(NOW() - INTERVAL 5 HOUR, 'sistem', 'RFID Reader (KCA) terhubung via ESP32 (COM3)', 'info'),
(NOW() - INTERVAL 2 MINUTE, 'sistem', 'Validasi kartu KCA (RFID) berhasil dalam 120 ms', 'info');

-- ---------- LOG AKSES HARI INI (urutan waktu naik) ----------
INSERT INTO akses_log (waktu, pengguna_id, nama_snapshot, uid_kartu, nomor_polisi, jenis_kendaraan, metode, status, alasan, sumber, durasi_ms) VALUES
(CURDATE() + INTERVAL 8 HOUR + INTERVAL 2 MINUTE,  2, 'M. Irsyad Fitrah S.', 'E2-80-11-90-7C', 'L 1789 CD', 'mobil', 'kca_rfid', 'berhasil', 'Valid (118 ms)', 'esp32', 118),
(CURDATE() + INTERVAL 8 HOUR + INTERVAL 19 MINUTE, 1, 'Rahmad Radhifan', 'E2-80-11-90-4A', 'L 4421 MN', 'motor', 'kca_rfid', 'berhasil', 'Valid (96 ms)', 'esp32', 96),
(CURDATE() + INTERVAL 8 HOUR + INTERVAL 47 MINUTE, NULL, 'Pengguna Tidak Terdaftar', 'E2-80-11-95-3C', 'L 8675 KL', 'mobil', 'kca_rfid', 'ditolak', 'Kartu tidak terdaftar', 'esp32', 64),
(CURDATE() + INTERVAL 9 HOUR + INTERVAL 12 MINUTE, 4, 'Julio Harjo Maroni', 'E2-80-11-92-8E', 'L 1567 IJ', 'mobil', 'kca_rfid', 'berhasil', 'Valid (102 ms)', 'esp32', 102),
(CURDATE() + INTERVAL 9 HOUR + INTERVAL 33 MINUTE, 3, 'Rahmat Angga S.', 'E2-80-11-91-2B', 'L 1203 GH', 'mobil', 'kca_rfid', 'berhasil', 'Valid (140 ms)', 'esp32', 140),
(CURDATE() + INTERVAL 9 HOUR + INTERVAL 51 MINUTE, NULL, 'Pengguna Tidak Terdaftar', 'E2-80-11-97-A1', NULL, NULL, 'kca_rfid', 'ditolak', 'Kartu tidak terdaftar', 'esp32', 58),
(CURDATE() + INTERVAL 10 HOUR + INTERVAL 21 MINUTE + INTERVAL 17 SECOND, 2, 'M. Irsyad Fitrah S.', 'E2-80-11-90-7C', 'L 1789 CD', 'mobil', 'kca_rfid', 'berhasil', 'Valid (111 ms)', 'esp32', 111),
(CURDATE() + INTERVAL 10 HOUR + INTERVAL 24 MINUTE + INTERVAL 30 SECOND, 1, 'Rahmad Radhifan', 'E2-80-11-90-4A', 'L 1432 AB', 'mobil', 'kca_rfid', 'berhasil', 'Valid (120 ms)', 'esp32', 120);

-- ---------- CONTOH LOG KEMARIN (untuk perbandingan) ----------
INSERT INTO akses_log (waktu, pengguna_id, nama_snapshot, uid_kartu, nomor_polisi, jenis_kendaraan, metode, status, alasan, sumber, durasi_ms) VALUES
(CURDATE() - INTERVAL 1 DAY + INTERVAL 7 HOUR + INTERVAL 41 MINUTE, 1, 'Rahmad Radhifan', 'E2-80-11-90-4A', 'L 1432 AB', 'mobil', 'kca_rfid', 'berhasil', 'Valid (98 ms)', 'esp32', 98),
(CURDATE() - INTERVAL 1 DAY + INTERVAL 8 HOUR + INTERVAL 8 MINUTE, 2, 'M. Irsyad Fitrah S.', 'E2-80-11-90-7C', 'L 1789 CD', 'mobil', 'kca_rfid', 'berhasil', 'Valid (120 ms)', 'esp32', 120),
(CURDATE() - INTERVAL 1 DAY + INTERVAL 8 HOUR + INTERVAL 26 MINUTE, 4, 'Julio Harjo Maroni', 'E2-80-11-92-8E', 'L 1567 IJ', 'mobil', 'kca_rfid', 'berhasil', 'Valid (105 ms)', 'esp32', 105),
(CURDATE() - INTERVAL 1 DAY + INTERVAL 9 HOUR + INTERVAL 3 MINUTE, 5, 'Dr. Siti Aminah, M.T.', 'E2-80-11-94-0F', 'L 1844 XY', 'mobil', 'kca_rfid', 'berhasil', 'Valid (132 ms)', 'esp32', 132),
(CURDATE() - INTERVAL 1 DAY + INTERVAL 9 HOUR + INTERVAL 44 MINUTE, NULL, 'Pengguna Tidak Terdaftar', 'D3-11-07-22-9F', NULL, NULL, 'kca_rfid', 'ditolak', 'Kartu tidak terdaftar', 'esp32', 61),
(CURDATE() - INTERVAL 1 DAY + INTERVAL 10 HOUR + INTERVAL 17 MINUTE, 3, 'Rahmat Angga S.', 'E2-80-11-91-2B', 'L 1203 GH', 'mobil', 'kca_rfid', 'berhasil', 'Valid (99 ms)', 'esp32', 99),
(CURDATE() - INTERVAL 1 DAY + INTERVAL 11 HOUR + INTERVAL 5 MINUTE, 1, 'Rahmad Radhifan', 'E2-80-11-90-4A', 'L 4421 MN', 'motor', 'kca_rfid', 'berhasil', 'Valid (87 ms)', 'esp32', 87),
(CURDATE() - INTERVAL 1 DAY + INTERVAL 14 HOUR + INTERVAL 36 MINUTE, 2, 'M. Irsyad Fitrah S.', 'E2-80-11-90-7C', 'L 1789 CD', 'mobil', 'kca_rfid', 'berhasil', 'Valid (129 ms)', 'esp32', 129),
(CURDATE() - INTERVAL 1 DAY + INTERVAL 15 HOUR + INTERVAL 2 MINUTE, NULL, 'Pengguna Tidak Terdaftar', '0F-9A-33-5C-81', NULL, NULL, 'kca_rfid', 'ditolak', 'Kartu tidak terdaftar', 'esp32', 55);
