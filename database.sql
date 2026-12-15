-- ============================================================
-- PORTAL SEKOLAH 5 APLIKASI - SATU DATABASE (db_sarpras)
-- File      : database.sql  (letaknya di ROOT folder portal)
-- Cara pasang (SEKALI untuk semua aplikasi):
--   phpMyAdmin -> tab Import -> pilih file ini
--   atau terminal: mysql -u root -p < database.sql
--
-- STRUKTUR FOLDER (satu folder induk + index portal + app):
--
--   htdocs/
--     paket-multiapp/           <- FOLDER INDUK (nama bebas)
--       index.php               <- FILE PORTAL (pintu masuk semua app)
--       database.sql            <- FILE INI (import sekali)
--       BACA-INI-DULU.md        <- panduan pemasangan
--       presensi/               <- APLIKASI 1: E-Presensi & Kedisiplinan
--         index.php             (layar kiosk gerbang - publik)
--         admin/  api/  assets/ config/
--       siakad/                 <- APLIKASI 2: SIAKAD & Monitoring
--       perpustakaan/           <- APLIKASI 3: E-Perpustakaan
--         opac.php  mandiri.php (halaman publik & layanan siswa)
--       sarpras/                <- APLIKASI 4: Sarpras, Inventaris & Lab
--         index.php  lapor.php  (katalog publik & lapor kerusakan)
--       bk-uks/                 <- APLIKASI 5: E-Konseling BK & UKS
--         booking.php           (booking konseling mandiri siswa)
--
--   Alamat (contoh, sesuaikan nama folder induk Anda):
--     http://localhost/paket-multiapp/               : PORTAL
--     http://localhost/paket-multiapp/presensi/      : kiosk gerbang
--     http://localhost/paket-multiapp/presensi/admin : admin presensi
--     dst. untuk folder lain (admin di subfolder /admin)
--
-- PEMBAGIAN TABEL (semua di db_sarpras):
--   TABEL BERSAMA (dipakai lintas aplikasi):
--     admins        : akun login STAFF semua aplikasi (role menentukan)
--     users         : SISWA/GURU/STAF pemegang kartu barcode + akun siswa
--     wali, wali_anak : akun ORANG TUA (portal wali multi-anak)
--     tahun_ajaran, kelas, kelas_anggota : tahun ajaran, rombel, riwayat kelas
--     ruangan       : ruangan & laboratorium (sarpras + siakad)
--     settings      : pengaturan bersama (key-value)
--   TABEL APLIKASI (berawalan nama aplikasi):
--     presensi_*    : Aplikasi 1 (jam, libur, log kehadiran, poin, izin)
--     siakad_*      : Aplikasi 2 (mapel, slot, penugasan, jadwal, jurnal,
--                     CP/TP, nilai, deskripsi, portofolio)
--     perpus_*      : Aplikasi 3 (buku, eksemplar, pinjam, tamu, surat)
--     items, transactions, transaction_details, sarpras_* : Aplikasi 4
--     bkuks_*       : Aplikasi 5 (UKS, obat, sesi BK, catatan, karier)
--
-- AKUN LOGIN BAWAAN (semua password: admin123 - SEGERA GANTI):
--     admin      Administrator           (masuk SEMUA aplikasi)
--     kesiswaan  Admin Kesiswaan         (E-Presensi)
--     kurikulum  Waka Kurikulum          (SIAKAD)
--     pustakawan Pustakawan              (E-Perpustakaan)
--     sarpras    Waka Sarpras            (E-Sarpras)
--     kabeng     Kabeng Lab              (E-Sarpras, terkunci per lab)
--     toolman    Toolman Lab             (E-Sarpras, terkunci per lab)
--     bk         Guru BK                 (BK-UKS)
--     uks        Petugas UKS             (BK-UKS)
--     guru       Guru (Ahmad Fauzi)      (Presensi + SIAKAD)
--     dewi       Guru (Dewi Lestari)     (Presensi + SIAKAD)
--     wali       Orang Tua (password: wali123) -> portal wali Presensi
--     Siswa demo : login NISN, password = kode kartu (SIS-0001 dst.)
--                  -> booking BK (bk-uks/booking.php) & layanan perpus
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS db_sarpras
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_sarpras;

-- ============================================================
-- BAGIAN 1 : TABEL BERSAMA
-- ============================================================

-- ------------------------------------------------------------
-- 1. admins : akun login STAFF seluruh aplikasi
--    role: admin|kesiswaan|piket|kurikulum|guru|pustakawan|
--          sarpras|kabeng|toolman|bk|uks
-- ------------------------------------------------------------
DROP TABLE IF EXISTS admins;
CREATE TABLE admins (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  username   VARCHAR(50)  NOT NULL,
  password   VARCHAR(255) NOT NULL COMMENT 'password_hash() bcrypt (seed lama boleh plaintext, auto-upgrade saat login)',
  nama       VARCHAR(100) NOT NULL,
  role       VARCHAR(20)  NOT NULL DEFAULT 'admin',
  no_wa      VARCHAR(20)  DEFAULT NULL,
  kode_kartu VARCHAR(50)  DEFAULT NULL COMMENT 'kode kartu pegawai untuk login scan barcode (Code128), diatur di menu Akun Staf Sistem',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_admins_username (username),
  UNIQUE KEY uk_admins_kode_kartu (kode_kartu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO admins (id, username, password, nama, role) VALUES
(1,  'admin',      '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Administrator',      'admin'),
(2,  'kesiswaan',   '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Admin Kesiswaan',    'kesiswaan'),
(3,  'kurikulum',   '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Waka Kurikulum',     'kurikulum'),
(4,  'pustakawan',  '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Pustakawan',         'pustakawan'),
(5,  'sarpras',     '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Waka Sarpras',       'sarpras'),
(6,  'bk',          '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Guru BK',            'bk'),
(7,  'uks',         '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Petugas UKS',        'uks'),
(8,  'guru',        '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Ahmad Fauzi, S.Kom', 'guru'),
(9,  'dewi',        '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Dewi Lestari, S.Pd', 'guru'),
(10, 'kabeng',      '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Kabeng Lab Komputer','kabeng'),
(11, 'toolman',     '$2y$12$L.rrwCLoDh7/MWV3aMrVmub6KWUj3OuVRd/2gXgbUZkNk0bo16RiS', 'Toolman Lab RPL',    'toolman');

-- ------------------------------------------------------------
-- 2. users : SISWA / GURU / STAF pemegang kartu barcode
--    kode_kartu otomatis SIS-0001 / GUR-0001 / STF-0001, atau
--    langsung memakai NISN/NIP bila diisi (barcode Code128).
--    username+password = akun siswa (layanan mandiri BK & perpus)
--    kolom medis (gol_darah, penyakit, alergi, kontak darurat)
--    dipakai kartu peringatan UKS. counseling_flag = early warning BK.
-- ------------------------------------------------------------
DROP TABLE IF EXISTS users;
CREATE TABLE users (
  id               INT(11)      NOT NULL AUTO_INCREMENT,
  kode_kartu       VARCHAR(50)  NOT NULL,
  nama             VARCHAR(120) NOT NULL,
  identitas        VARCHAR(50)  DEFAULT NULL COMMENT 'NISN (siswa) / NIP (guru-staf)',
  jenis            ENUM('Siswa','Guru','Staf') NOT NULL DEFAULT 'Siswa',
  jenis_kelamin    ENUM('L','P') DEFAULT NULL,
  kelas_id         INT(11)      DEFAULT NULL COMMENT 'kelas aktif (denormalisasi dari kelas_anggota)',
  jabatan          VARCHAR(100) DEFAULT NULL COMMENT 'untuk guru/staf: mapel atau jabatan',
  no_wa            VARCHAR(20)  DEFAULT NULL,
  foto             VARCHAR(255) DEFAULT NULL,
  username         VARCHAR(60)  DEFAULT NULL COMMENT 'akun siswa: NISN',
  password         VARCHAR(255) DEFAULT NULL COMMENT 'bawaan = kode kartu (plaintext, auto-upgrade ke bcrypt)',
  gol_darah        VARCHAR(5)   DEFAULT NULL,
  penyakit         VARCHAR(255) DEFAULT NULL COMMENT 'riwayat penyakit bawaan (asma, maag, epilepsi, dll)',
  alergi           VARCHAR(255) DEFAULT NULL COMMENT 'alergi obat / makanan',
  darurat_nama     VARCHAR(100) DEFAULT NULL COMMENT 'nama kontak darurat orang tua',
  darurat_no       VARCHAR(20)  DEFAULT NULL COMMENT 'nomor kontak darurat orang tua',
  status_aktif     ENUM('aktif','lulus','mutasi','keluar') NOT NULL DEFAULT 'aktif',
  dapodik_id       VARCHAR(64)  DEFAULT NULL COMMENT 'UUID baris data di Dapodik (pencocokan sinkron)',
  counseling_flag  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = masuk antrean pendampingan BK',
  poin_pelanggaran INT(11)      NOT NULL DEFAULT 0 COMMENT 'akumulasi poin minus (nilai negatif)',
  poin_prestasi    INT(11)      NOT NULL DEFAULT 0 COMMENT 'akumulasi poin plus',
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_users_kode_kartu (kode_kartu),
  UNIQUE KEY uk_users_username (username),
  KEY idx_users_jenis (jenis),
  KEY idx_users_kelas (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (id, kode_kartu, nama, identitas, jenis, jenis_kelamin, kelas_id, jabatan, no_wa, username, password, gol_darah, penyakit, alergi, darurat_nama, darurat_no) VALUES
(1, 'SIS-0001', 'Budi Santoso',    '0091234501', 'Siswa', 'L', 1, NULL, '6281234567001', '0091234501', 'SIS-0001', 'O',  NULL,  'Debu',         'Ibu Rina',   '6281200000001'),
(2, 'SIS-0002', 'Siti Nurhaliza',  '0091234502', 'Siswa', 'P', 1, NULL, '6281234567002', '0091234502', 'SIS-0002', 'B',  NULL,  NULL,           'Bpk. Hasan', '6281200000002'),
(3, 'SIS-0003', 'Andi Pratama',    '0091234503', 'Siswa', 'L', 2, NULL, '6281234567003', '0091234503', 'SIS-0003', 'A',  'Asma','Antibiotik',   'Ibu Wati',   '6281200000003'),
(4, 'SIS-0004', 'Rina Amelia',     '0091234504', 'Siswa', 'P', 3, NULL, NULL,            '0091234504', 'SIS-0004', 'AB', NULL,  NULL,           'Bpk. Doni',  '6281200000004'),
(5, 'GUR-0001', 'Ahmad Fauzi, S.Kom', '198001012005011001', 'Guru', 'L', NULL, 'Guru Produktif RPL', '6281234568001', '198001012005011001', 'GUR-0001', NULL, NULL, NULL, NULL, NULL),
(6, 'GUR-0002', 'Dewi Lestari, S.Pd', '198503152008012002', 'Guru', 'P', NULL, 'Guru Matematika',    '6281234568002', '198503152008012002', 'GUR-0002', NULL, NULL, NULL, NULL, NULL),
(7, 'GUR-0003', 'Rahmat Hidayat',     '198710202010011003', 'Guru', 'L', NULL, 'Guru BK',            '6281234568003', '198710202010011003', 'GUR-0003', NULL, NULL, NULL, NULL, NULL),
(8, 'STF-0001', 'Joko Susilo',        '199004052015031003', 'Staf', 'L', NULL, 'Toolman Lab RPL',    '6281234569001', '199004052015031003', 'STF-0001', NULL, NULL, NULL, NULL, NULL);

-- ------------------------------------------------------------
-- 3. wali + wali_anak : akun ORANG TUA (1 akun -> beberapa anak)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS wali;
CREATE TABLE wali (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  nama       VARCHAR(120) NOT NULL,
  username   VARCHAR(60)  NOT NULL,
  password   VARCHAR(255) NOT NULL COMMENT 'password_hash; seed plaintext lama auto-upgrade saat login',
  no_wa      VARCHAR(20)  DEFAULT NULL,
  password_reset_required TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = wajib ganti password sebelum masuk portal',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_wali_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS wali_anak;
CREATE TABLE wali_anak (
  id       INT(11) NOT NULL AUTO_INCREMENT,
  wali_id  INT(11) NOT NULL,
  user_id  INT(11) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_wali_anak (wali_id, user_id),
  KEY idx_wali_anak_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO wali (id, nama, username, password, no_wa) VALUES
(1, 'Bapak Hasan Santoso (Orang Tua Demo)', 'wali', 'wali123', '6281200000001');
INSERT INTO wali_anak (wali_id, user_id) VALUES
(1, 1), (1, 3);

-- ------------------------------------------------------------
-- 4. tahun_ajaran
-- ------------------------------------------------------------
DROP TABLE IF EXISTS tahun_ajaran;
CREATE TABLE tahun_ajaran (
  id       INT(11)     NOT NULL AUTO_INCREMENT,
  nama     VARCHAR(20) NOT NULL COMMENT 'contoh: 2025/2026',
  semester ENUM('Ganjil','Genap') NOT NULL DEFAULT 'Ganjil',
  aktif    TINYINT(1)  NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tahun_ajaran (id, nama, semester, aktif) VALUES
(1, '2024/2025', 'Genap',  0),
(2, '2025/2026', 'Ganjil', 1);

-- ------------------------------------------------------------
-- 5. kelas : rombongan belajar per tahun ajaran + wali kelas
-- ------------------------------------------------------------
DROP TABLE IF EXISTS kelas;
CREATE TABLE kelas (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  tahun_ajaran_id INT(11)      NOT NULL,
  nama            VARCHAR(60)  NOT NULL,
  tingkat         VARCHAR(10)  NOT NULL DEFAULT '10' COMMENT '10 / 11 / 12',
  wali_id         INT(11)      DEFAULT NULL COMMENT 'admins.id wali kelas',
  dapodik_id      VARCHAR(64)  DEFAULT NULL COMMENT 'UUID rombongan belajar di Dapodik',
  PRIMARY KEY (id),
  KEY idx_kelas_tahun (tahun_ajaran_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO kelas (id, tahun_ajaran_id, nama, tingkat, wali_id) VALUES
(1, 2, 'X RPL 1',  '10', 8),
(2, 2, 'X TKJ 1',  '10', NULL),
(3, 2, 'XI RPL 1', '11', NULL);

-- ------------------------------------------------------------
-- 6. kelas_anggota : RIWAYAT penempatan kelas siswa per tahun
--    ajaran (tidak dihapus saat kenaikan kelas -> riwayat aman)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS kelas_anggota;
CREATE TABLE kelas_anggota (
  id              INT(11)   NOT NULL AUTO_INCREMENT,
  kelas_id        INT(11)   NOT NULL,
  user_id         INT(11)   NOT NULL,
  tahun_ajaran_id INT(11)   NOT NULL,
  is_current      TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uk_kelas_anggota (kelas_id, user_id),
  KEY idx_ka_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO kelas_anggota (kelas_id, user_id, tahun_ajaran_id, is_current) VALUES
(1, 1, 2, 1), (1, 2, 2, 1), (2, 3, 2, 1), (3, 4, 2, 1);

-- ------------------------------------------------------------
-- 7. ruangan : semua ruangan + laboratorium/bengkel
--    pengelola_id = admins.id (kabeng/toolman) -> akses terkunci
--    hanya pada ruangan yang diampu (dipakai aplikasi sarpras)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS ruangan;
CREATE TABLE ruangan (
  id           INT(11)      NOT NULL AUTO_INCREMENT,
  kode         VARCHAR(30)  NOT NULL,
  nama         VARCHAR(120) NOT NULL,
  tipe         ENUM('Kelas','Lab','Bengkel','Aula','Gudang','Kantor','Lainnya') NOT NULL DEFAULT 'Lainnya',
  lokasi       VARCHAR(120) DEFAULT NULL,
  pengelola_id INT(11)      DEFAULT NULL COMMENT 'kabeng/toolman (admins.id)',
  keterangan   VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_ruangan_kode (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO ruangan (id, kode, nama, tipe, lokasi, pengelola_id) VALUES
(1, 'R-101',    'Ruang Kelas X RPL 1', 'Kelas',   'Gedung A',    NULL),
(2, 'LAB-RPL',  'Lab RPL',             'Lab',     'Gedung B',    11),
(3, 'LAB-TKJ',  'Lab TKJ',             'Lab',     'Gedung B',    NULL),
(4, 'LAB-KOM',  'Lab Komputer',        'Lab',     'Gedung C',    10),
(5, 'AULA',     'Aula Sekolah',        'Aula',    'Gedung Utama', NULL),
(6, 'GUDANG',   'Gudang Sarpras',      'Gudang',  'Gedung Utama', NULL),
(7, 'RG',       'Ruang Guru',          'Kantor',  'Gedung A',    NULL);

-- ------------------------------------------------------------
-- 8. settings : pengaturan bersama semua aplikasi (key-value)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS settings;
CREATE TABLE settings (
  setting_key   VARCHAR(60)  NOT NULL,
  setting_value MEDIUMTEXT   NOT NULL,  -- MEDIUMTEXT agar logo base64 (identitas sekolah) muat
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (setting_key, setting_value) VALUES
('nama_sekolah', 'Sekolah Nusantara'),
('lama_pinjam_hari', '1'),
('notifikasi_otomatis', '1'),
('wa_gateway_url', ''),
('wa_gateway_token', ''),
('cron_token', 'portal-cron'),
('tarif_denda', '0'),
('wa_notif_pinjam', '1'),
('wa_notif_kembali', '1'),
('perpus_lama_pinjam', '7'),
('perpus_maks_pinjam', '3'),
('perpus_denda_hari', '500'),
('perpus_blokir_terlambat', '1'),
('ew_sp1', '-25'),
('ew_sp2', '-50'),
('ew_wali', '-15'),
('wa_poin_aktif', '1'),
('wa_bk_nomor', ''),
('akun_demo_ortu', '1'),
('sumber_data', 'manual'),
('dapodik_url', ''),
('dapodik_token', ''),
('dapodik_npsn', ''),
('dapodik_ep_jadwal', '/api/JadwalMengajar'),
('geo_aktif', '0'),
('geo_tanpa_gps', 'tolak'),
('geo_akurasi_maks', '150'),
('geo_token_kios', '');

-- ============================================================
-- BAGIAN 2 : APLIKASI 1 - E-PRESENSI & KEDISIPLINAN (presensi_)
-- ============================================================

-- Jam operasional per hari (Senin-Sabtu). Minggu (7) nonaktif.
DROP TABLE IF EXISTS presensi_jam;
CREATE TABLE presensi_jam (
  id                INT(11)  NOT NULL AUTO_INCREMENT,
  hari              TINYINT(3) NOT NULL COMMENT '1=Senin ... 7=Minggu',
  jam_masuk         TIME     DEFAULT '06:45:00',
  toleransi_menit   INT(11)  NOT NULL DEFAULT 15,
  batas_scan_masuk  TIME     DEFAULT '09:00:00' COMMENT 'setelah jam ini scan masuk ditolak (masuk lewat UKS/izin)',
  jam_pulang        TIME     DEFAULT '15:30:00',
  aktif             TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uk_presensi_jam_hari (hari)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO presensi_jam (id, hari, jam_masuk, toleransi_menit, batas_scan_masuk, jam_pulang, aktif) VALUES
(1, 1, '06:45:00', 15, '09:00:00', '15:30:00', 1),
(2, 2, '06:45:00', 15, '09:00:00', '15:30:00', 1),
(3, 3, '06:45:00', 15, '09:00:00', '15:30:00', 1),
(4, 4, '06:45:00', 15, '09:00:00', '15:30:00', 1),
(5, 5, '06:45:00', 15, '09:00:00', '12:30:00', 1),
(6, 6, '07:00:00', 15, '09:00:00', '12:30:00', 1),
(7, 7, '00:00:00', 15, '00:00:00', '00:00:00', 0);

DROP TABLE IF EXISTS presensi_libur;
CREATE TABLE presensi_libur (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  tanggal    DATE         NOT NULL,
  keterangan VARCHAR(150) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uk_libur_tanggal (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Log kehadiran harian: satu baris per warga per tanggal.
-- Diisi kiosk (scan PANDA), mobile (kamera HP), manual (wali kelas),
-- maupun otomatis dari UKS (F5.2: pulang sakit -> status S).
DROP TABLE IF EXISTS presensi_log;
CREATE TABLE presensi_log (
  id            INT(11)      NOT NULL AUTO_INCREMENT,
  user_id       INT(11)      NOT NULL,
  tanggal       DATE         NOT NULL,
  jam_datang    DATETIME     DEFAULT NULL,
  jam_pulang    DATETIME     DEFAULT NULL,
  status_datang VARCHAR(20)  DEFAULT NULL COMMENT 'Tepat Waktu / Terlambat / NULL',
  telat_menit   INT(11)      NOT NULL DEFAULT 0,
  status_harian CHAR(1)      DEFAULT 'H' COMMENT 'H=Sudah scan, S/I/A dari wali kelas',
  sumber        VARCHAR(12)  NOT NULL DEFAULT 'Kiosk' COMMENT 'Kiosk/Mobile/Manual/UKS',
  -- Geofencing scan datang (titik absen GPS, presensi/admin/titik_absen.php)
  geo_d_lat     DECIMAL(10,7) DEFAULT NULL COMMENT 'latitude GPS saat scan datang',
  geo_d_lng     DECIMAL(10,7) DEFAULT NULL COMMENT 'longitude GPS saat scan datang',
  geo_d_akurasi SMALLINT      DEFAULT NULL COMMENT 'akurasi GPS scan datang (meter)',
  geo_d_jarak   SMALLINT      DEFAULT NULL COMMENT 'jarak ke titik absen saat scan datang (meter)',
  geo_d_titik_id INT(11)      DEFAULT NULL COMMENT 'titik absen yang cocok saat scan datang',
  geo_d_status  VARCHAR(20)   DEFAULT NULL COMMENT 'Dalam Radius / Tanpa GPS / Kios Resmi / Tanpa Titik',
  -- Geofencing scan pulang
  geo_p_lat     DECIMAL(10,7) DEFAULT NULL COMMENT 'latitude GPS saat scan pulang',
  geo_p_lng     DECIMAL(10,7) DEFAULT NULL COMMENT 'longitude GPS saat scan pulang',
  geo_p_akurasi SMALLINT      DEFAULT NULL COMMENT 'akurasi GPS scan pulang (meter)',
  geo_p_jarak   SMALLINT      DEFAULT NULL COMMENT 'jarak ke titik absen saat scan pulang (meter)',
  geo_p_titik_id INT(11)      DEFAULT NULL COMMENT 'titik absen yang cocok saat scan pulang',
  geo_p_status  VARCHAR(20)   DEFAULT NULL COMMENT 'Dalam Radius / Tanpa GPS / Kios Resmi / Tanpa Titik',
  PRIMARY KEY (id),
  UNIQUE KEY uk_presensi_harian (user_id, tanggal),
  KEY idx_presensi_tanggal (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO presensi_log (user_id, tanggal, jam_datang, jam_pulang, status_datang, telat_menit, status_harian, sumber) VALUES
(1, CURDATE(), CONCAT(CURDATE(), ' 06:50:00'), NULL, 'Tepat Waktu', 0, 'H', 'Kiosk'),
(2, CURDATE(), CONCAT(CURDATE(), ' 06:53:00'), NULL, 'Tepat Waktu', 0, 'H', 'Kiosk'),
(3, CURDATE(), CONCAT(CURDATE(), ' 07:08:00'), NULL, 'Terlambat', 23, 'H', 'Kiosk');

-- Katalog aturan poin: pelanggaran (poin minus) & prestasi (poin plus)
DROP TABLE IF EXISTS presensi_aturan;
CREATE TABLE presensi_aturan (
  id     INT(11)      NOT NULL AUTO_INCREMENT,
  jenis  ENUM('Pelanggaran','Prestasi') NOT NULL DEFAULT 'Pelanggaran',
  nama   VARCHAR(150) NOT NULL,
  poin   INT(11)      NOT NULL COMMENT 'pelanggaran negatif (-5), prestasi positif (+10)',
  aktif  TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO presensi_aturan (id, jenis, nama, poin) VALUES
(1, 'Pelanggaran', 'Datang terlambat ke sekolah',          -5),
(2, 'Pelanggaran', 'Atribut seragam tidak lengkap',        -5),
(3, 'Pelanggaran', 'Membolos kelas / keluar tanpa izin',  -10),
(4, 'Pelanggaran', 'Merusak fasilitas sekolah',           -20),
(5, 'Pelanggaran', 'Merokok / membawa barang terlarang',  -30),
(6, 'Prestasi',    'Juara lomba tingkat sekolah',          10),
(7, 'Prestasi',    'Juara lomba tingkat kota/kabupaten',   20),
(8, 'Prestasi',    'Membantu kebersihan & kerapian kelas',  3);

-- Pencatatan poin (hasil scan kartu di poin_log.php)
DROP TABLE IF EXISTS presensi_poin;
CREATE TABLE presensi_poin (
  id        INT(11)      NOT NULL AUTO_INCREMENT,
  user_id   INT(11)      NOT NULL,
  aturan_id INT(11)      NOT NULL,
  poin      INT(11)      NOT NULL,
  tanggal   DATE         NOT NULL,
  jam       TIME         NOT NULL DEFAULT CURRENT_TIME,
  catatan   VARCHAR(255) DEFAULT NULL,
  admin_id  INT(11)      DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_poin_user (user_id),
  KEY idx_poin_tanggal (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO presensi_poin (user_id, aturan_id, poin, tanggal, catatan, admin_id) VALUES
(3, 4, -20, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'Menendang rak komputer Lab RPL', 2),
(3, 3, -10, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Keluar kelas saat jam pelajaran', 2);

-- Izin / surat keterangan S-I-A + foto surat orang tua (kompresi <=250KB)
DROP TABLE IF EXISTS presensi_izin;
CREATE TABLE presensi_izin (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  user_id    INT(11)      NOT NULL,
  tanggal    DATE         NOT NULL,
  jenis      ENUM('S','I','A') NOT NULL DEFAULT 'S',
  foto       VARCHAR(255) DEFAULT NULL COMMENT 'foto surat keterangan (uploads/izin/)',
  keterangan VARCHAR(255) DEFAULT NULL,
  sumber     VARCHAR(20)  NOT NULL DEFAULT 'Orang Tua' COMMENT 'Orang Tua/Wali Kelas/Piket/UKS',
  status     ENUM('Menunggu','Disetujui','Ditambahkan','Ditolak') NOT NULL DEFAULT 'Menunggu',
  admin_id   INT(11)      DEFAULT NULL COMMENT 'wali kelas yang memverifikasi',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_izin_user (user_id),
  KEY idx_izin_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Titik absen GPS (geofencing): presensi hanya diterima di radius
-- titik ini bila setting geo_aktif = 1 (presensi/admin/titik_absen.php)
DROP TABLE IF EXISTS presensi_titik;
CREATE TABLE presensi_titik (
  id           INT(11)       NOT NULL AUTO_INCREMENT,
  nama         VARCHAR(100)  NOT NULL,
  deskripsi    VARCHAR(255)  DEFAULT NULL,
  latitude     DECIMAL(10,7) NOT NULL DEFAULT 0,
  longitude    DECIMAL(10,7) NOT NULL DEFAULT 0,
  radius_meter INT(11)       NOT NULL DEFAULT 50,
  aktif        TINYINT(1)    NOT NULL DEFAULT 1,
  admin_id     INT(11)       DEFAULT NULL,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- CONTOH titik (koordinat Monas, Jakarta) - silakan edit/hapus lalu
-- ganti dengan lokasi gerbang sekolah Anda lewat menu Titik Absen (GPS).
INSERT INTO presensi_titik (nama, deskripsi, latitude, longitude, radius_meter, aktif) VALUES
('Gerbang Utama (CONTOH - silakan edit)', 'Ganti koordinatnya dengan lokasi gerbang sekolah Anda', -6.1753920, 106.8271530, 50, 0);

-- ============================================================
-- BAGIAN 3 : APLIKASI 2 - SIAKAD & MONITORING (siakad_)
-- ============================================================

DROP TABLE IF EXISTS siakad_mapel;
CREATE TABLE siakad_mapel (
  id          INT(11)      NOT NULL AUTO_INCREMENT,
  kode        VARCHAR(20)  NOT NULL,
  nama        VARCHAR(120) NOT NULL,
  kelompok    ENUM('Umum','Kejuruan','Mulok','P5') NOT NULL DEFAULT 'Umum',
  warna       VARCHAR(20)  NOT NULL DEFAULT '#6366F1' COMMENT 'warna badge jadwal',
  jp_mingguan INT(11)      NOT NULL DEFAULT 2 COMMENT 'JP per minggu (beban bawaan mapel untuk generator jadwal)',
  butuh_ruang TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = wajib ruang khusus (anti-bentrok lab)',
  ruangan_id  INT(11)      DEFAULT NULL,
  dapodik_id  VARCHAR(64)  DEFAULT NULL COMMENT 'UUID mata pelajaran di Dapodik',
  PRIMARY KEY (id),
  UNIQUE KEY uk_mapel_kode (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO siakad_mapel (id, kode, nama, kelompok, warna, jp_mingguan, butuh_ruang, ruangan_id) VALUES
(1, 'MAT', 'Matematika',                   'Umum',    '#6366F1', 4, 0, NULL),
(2, 'IND', 'Bahasa Indonesia',             'Umum',    '#EC4899', 3, 0, NULL),
(3, 'ENG', 'Bahasa Inggris',               'Umum',    '#0EA5E9', 3, 0, NULL),
(4, 'PBO', 'Pemrograman Berorientasi Objek','Kejuruan','#8B5CF6', 4, 1, 2),
(5, 'JKM', 'Jaringan Komputer',            'Kejuruan','#F59E0B', 4, 1, 3),
(6, 'P5',  'Projek P5 (Pancasila)',        'P5',      '#10B981', 2, 0, NULL);

-- Slot waktu JP per hari (Pelajaran / Non-Pelajaran terkunci).
-- slot terkunci: Upacara, Istirahat, Literasi, Sholat Dzuhur.
DROP TABLE IF EXISTS siakad_slot;
CREATE TABLE siakad_slot (
  id          INT(11)     NOT NULL AUTO_INCREMENT,
  hari        TINYINT(3)  NOT NULL,
  urutan      INT(11)     NOT NULL,
  label       VARCHAR(60) NOT NULL,
  jam_mulai   TIME        NOT NULL,
  jam_selesai TIME        NOT NULL,
  tipe        ENUM('Pelajaran','Non-Pelajaran') NOT NULL DEFAULT 'Pelajaran',
  aktif       TINYINT(1)  NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uk_slot_hari_urutan (hari, urutan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO siakad_slot (hari, urutan, label, jam_mulai, jam_selesai, tipe) VALUES
-- Senin (upacara di urutan 1)
(1, 1, 'Upacara Bendera',   '07:00:00', '07:30:00', 'Non-Pelajaran'),
(1, 2, 'JP 1',              '07:30:00', '08:15:00', 'Pelajaran'),
(1, 3, 'JP 2',              '08:15:00', '09:00:00', 'Pelajaran'),
(1, 4, 'Istirahat 1',       '09:00:00', '09:20:00', 'Non-Pelajaran'),
(1, 5, 'JP 3',              '09:20:00', '10:05:00', 'Pelajaran'),
(1, 6, 'JP 4',              '10:05:00', '10:50:00', 'Pelajaran'),
(1, 7, 'Istirahat 2',       '10:50:00', '11:10:00', 'Non-Pelajaran'),
(1, 8, 'JP 5',              '11:10:00', '11:55:00', 'Pelajaran'),
(1, 9, 'Sholat Dzuhur',     '11:55:00', '12:45:00', 'Non-Pelajaran'),
(1, 10, 'JP 6',             '12:45:00', '13:30:00', 'Pelajaran'),
(1, 11, 'JP 7',             '13:30:00', '14:15:00', 'Pelajaran'),
(1, 12, 'Literasi',         '14:15:00', '14:30:00', 'Non-Pelajaran'),
-- Selasa - Kamis
(2, 1, 'JP 1',              '07:00:00', '07:45:00', 'Pelajaran'),
(2, 2, 'JP 2',              '07:45:00', '08:30:00', 'Pelajaran'),
(2, 3, 'JP 3',              '08:30:00', '09:15:00', 'Pelajaran'),
(2, 4, 'Istirahat 1',       '09:15:00', '09:35:00', 'Non-Pelajaran'),
(2, 5, 'JP 4',              '09:35:00', '10:20:00', 'Pelajaran'),
(2, 6, 'JP 5',              '10:20:00', '11:05:00', 'Pelajaran'),
(2, 7, 'Istirahat 2',       '11:05:00', '11:25:00', 'Non-Pelajaran'),
(2, 8, 'JP 6',              '11:25:00', '12:10:00', 'Pelajaran'),
(2, 9, 'Sholat Dzuhur',     '12:10:00', '13:00:00', 'Non-Pelajaran'),
(2, 10, 'JP 7',             '13:00:00', '13:45:00', 'Pelajaran'),
(2, 11, 'Literasi',         '13:45:00', '14:00:00', 'Non-Pelajaran'),
(3, 1, 'JP 1',              '07:00:00', '07:45:00', 'Pelajaran'),
(3, 2, 'JP 2',              '07:45:00', '08:30:00', 'Pelajaran'),
(3, 3, 'JP 3',              '08:30:00', '09:15:00', 'Pelajaran'),
(3, 4, 'Istirahat 1',       '09:15:00', '09:35:00', 'Non-Pelajaran'),
(3, 5, 'JP 4',              '09:35:00', '10:20:00', 'Pelajaran'),
(3, 6, 'JP 5',              '10:20:00', '11:05:00', 'Pelajaran'),
(3, 7, 'Istirahat 2',       '11:05:00', '11:25:00', 'Non-Pelajaran'),
(3, 8, 'JP 6',              '11:25:00', '12:10:00', 'Pelajaran'),
(3, 9, 'Sholat Dzuhur',     '12:10:00', '13:00:00', 'Non-Pelajaran'),
(3, 10, 'JP 7',             '13:00:00', '13:45:00', 'Pelajaran'),
(3, 11, 'Literasi',         '13:45:00', '14:00:00', 'Non-Pelajaran'),
(4, 1, 'JP 1',              '07:00:00', '07:45:00', 'Pelajaran'),
(4, 2, 'JP 2',              '07:45:00', '08:30:00', 'Pelajaran'),
(4, 3, 'JP 3',              '08:30:00', '09:15:00', 'Pelajaran'),
(4, 4, 'Istirahat 1',       '09:15:00', '09:35:00', 'Non-Pelajaran'),
(4, 5, 'JP 4',              '09:35:00', '10:20:00', 'Pelajaran'),
(4, 6, 'JP 5',              '10:20:00', '11:05:00', 'Pelajaran'),
(4, 7, 'Istirahat 2',       '11:05:00', '11:25:00', 'Non-Pelajaran'),
(4, 8, 'JP 6',              '11:25:00', '12:10:00', 'Pelajaran'),
(4, 9, 'Sholat Dzuhur',     '12:10:00', '13:00:00', 'Non-Pelajaran'),
(4, 10, 'JP 7',             '13:00:00', '13:45:00', 'Pelajaran'),
(4, 11, 'Literasi',         '13:45:00', '14:00:00', 'Non-Pelajaran'),
-- Jumat (lebih pendek)
(5, 1, 'JP 1',              '07:00:00', '07:45:00', 'Pelajaran'),
(5, 2, 'JP 2',              '07:45:00', '08:30:00', 'Pelajaran'),
(5, 3, 'JP 3',              '08:30:00', '09:15:00', 'Pelajaran'),
(5, 4, 'Istirahat 1',       '09:15:00', '09:35:00', 'Non-Pelajaran'),
(5, 5, 'JP 4',              '09:35:00', '10:20:00', 'Pelajaran'),
(5, 6, 'JP 5',              '10:20:00', '11:05:00', 'Pelajaran'),
(5, 7, 'Sholat Jumat',      '11:05:00', '12:30:00', 'Non-Pelajaran'),
-- Sabtu (ringan)
(6, 1, 'JP 1',              '07:00:00', '07:45:00', 'Pelajaran'),
(6, 2, 'JP 2',              '07:45:00', '08:30:00', 'Pelajaran'),
(6, 3, 'Istirahat',         '08:30:00', '08:45:00', 'Non-Pelajaran'),
(6, 4, 'JP 3',              '08:45:00', '09:30:00', 'Pelajaran'),
(6, 5, 'JP 4',              '09:30:00', '10:15:00', 'Pelajaran');

-- Beban mengajar: guru -> mapel -> kelas -> total JP/minggu
DROP TABLE IF EXISTS siakad_penugasan;
CREATE TABLE siakad_penugasan (
  id              INT(11)     NOT NULL AUTO_INCREMENT,
  tahun_ajaran_id INT(11)     NOT NULL,
  guru_id         INT(11)     NOT NULL COMMENT 'admins.id guru',
  mapel_id        INT(11)     NOT NULL,
  kelas_id        INT(11)     NOT NULL,
  jp_per_minggu   INT(11)     NOT NULL DEFAULT 2 COMMENT '0 = ikuti JP bawaan mapel (siakad_mapel.jp_mingguan)',
  PRIMARY KEY (id),
  KEY idx_tugas_tahun (tahun_ajaran_id),
  KEY idx_tugas_guru (guru_id),
  KEY idx_tugas_kelas (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO siakad_penugasan (tahun_ajaran_id, guru_id, mapel_id, kelas_id, jp_per_minggu) VALUES
(2, 8, 4, 1, 4),
(2, 8, 6, 1, 2),
(2, 9, 1, 1, 4),
(2, 9, 1, 3, 4),
(2, 8, 4, 2, 4),
(2, 9, 3, 1, 3);

-- Blokir waktu guru (guru tidak bisa mengajar hari/urutan tertentu)
DROP TABLE IF EXISTS siakad_blokir;
CREATE TABLE siakad_blokir (
  id      INT(11)    NOT NULL AUTO_INCREMENT,
  guru_id INT(11)    NOT NULL,
  hari    TINYINT(3) NOT NULL,
  urutan  INT(11)    NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_blokir (guru_id, hari, urutan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jadwal hasil generate (100% bebas bentrok) / edit manual drag-drop
DROP TABLE IF EXISTS siakad_jadwal;
CREATE TABLE siakad_jadwal (
  id              INT(11)  NOT NULL AUTO_INCREMENT,
  tahun_ajaran_id INT(11)  NOT NULL,
  kelas_id        INT(11)  NOT NULL,
  hari            TINYINT(3) NOT NULL,
  urutan          INT(11)  NOT NULL,
  mapel_id        INT(11)  NOT NULL,
  guru_id         INT(11)  NOT NULL,
  ruangan_id      INT(11)  DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_jadwal_slot (kelas_id, hari, urutan),
  KEY idx_jadwal_guru (guru_id, hari, urutan),
  KEY idx_jadwal_ruangan (ruangan_id, hari, urutan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jurnal mengajar harian (kehadiran siswa dibaca live dari presensi_log)
DROP TABLE IF EXISTS siakad_jurnal;
CREATE TABLE siakad_jurnal (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  tanggal    DATE         NOT NULL,
  kelas_id   INT(11)      NOT NULL,
  mapel_id   INT(11)      NOT NULL,
  guru_id    INT(11)      NOT NULL,
  urutan     INT(11)      DEFAULT NULL COMMENT 'urutan slot JP',
  topik      VARCHAR(200) NOT NULL DEFAULT '',
  materi     TEXT         DEFAULT NULL,
  catatan    VARCHAR(255) DEFAULT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_jurnal_tanggal (tanggal),
  KEY idx_jurnal_kelas (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bank Capaian Pembelajaran (CP) per mapel per kelas
DROP TABLE IF EXISTS siakad_cp;
CREATE TABLE siakad_cp (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  mapel_id        INT(11)      NOT NULL,
  kelas_id        INT(11)      NOT NULL,
  tahun_ajaran_id INT(11)      NOT NULL,
  deskripsi       TEXT         NOT NULL,
  PRIMARY KEY (id),
  KEY idx_cp_mapel (mapel_id, kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tujuan Pembelajaran (TP) di bawah CP, per semester
DROP TABLE IF EXISTS siakad_tp;
CREATE TABLE siakad_tp (
  id        INT(11)      NOT NULL AUTO_INCREMENT,
  cp_id     INT(11)      NOT NULL,
  semester  ENUM('Ganjil','Genap') NOT NULL DEFAULT 'Ganjil',
  deskripsi TEXT         NOT NULL,
  PRIMARY KEY (id),
  KEY idx_tp_cp (cp_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Penilaian kompetensi 4 skala Kurikulum Merdeka + skor formatif opsional
DROP TABLE IF EXISTS siakad_nilai;
CREATE TABLE siakad_nilai (
  id      INT(11)      NOT NULL AUTO_INCREMENT,
  tp_id   INT(11)      NOT NULL,
  user_id INT(11)      NOT NULL,
  skala   ENUM('BB','MB','BSH','SB') NOT NULL DEFAULT 'BB',
  skor    DECIMAL(5,2) DEFAULT NULL COMMENT 'skor formatif opsional',
  catatan VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_nilai_tp_user (tp_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Deskripsi rapor otomatis (untuk salin ke e-Rapor pemerintah)
DROP TABLE IF EXISTS siakad_deskripsi;
CREATE TABLE siakad_deskripsi (
  id              INT(11) NOT NULL AUTO_INCREMENT,
  user_id         INT(11) NOT NULL,
  mapel_id        INT(11) NOT NULL,
  tahun_ajaran_id INT(11) NOT NULL,
  semester        ENUM('Ganjil','Genap') NOT NULL DEFAULT 'Ganjil',
  teks            TEXT    NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_deskripsi (user_id, mapel_id, tahun_ajaran_id, semester)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Portofolio karya digital siswa (foto/dokumen terkompresi <=250KB)
DROP TABLE IF EXISTS siakad_portofolio;
CREATE TABLE siakad_portofolio (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  user_id    INT(11)      NOT NULL,
  mapel_id   INT(11)      DEFAULT NULL,
  judul      VARCHAR(150) NOT NULL,
  deskripsi  VARCHAR(255) DEFAULT NULL,
  file       VARCHAR(255) NOT NULL COMMENT 'uploads/portofolio/',
  admin_id   INT(11)      DEFAULT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_porto_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- BAGIAN 4 : APLIKASI 3 - E-PERPUSTAKAAN (perpus_)
-- ============================================================

DROP TABLE IF EXISTS perpus_buku;
CREATE TABLE perpus_buku (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  judul      VARCHAR(200) NOT NULL,
  penulis    VARCHAR(120) NOT NULL DEFAULT '',
  penerbit   VARCHAR(120) DEFAULT NULL,
  tahun      VARCHAR(5)   DEFAULT NULL,
  isbn       VARCHAR(30)  DEFAULT NULL,
  kategori   VARCHAR(60)  DEFAULT NULL COMMENT 'kategori / DDC',
  rak        VARCHAR(30)  DEFAULT NULL,
  sampul     VARCHAR(255) DEFAULT NULL COMMENT 'uploads/sampul/',
  tipe       ENUM('Fisik','E-Book') NOT NULL DEFAULT 'Fisik',
  file_ebook VARCHAR(255) DEFAULT NULL COMMENT 'uploads/ebook/ (.pdf)',
  sinopsis   TEXT         DEFAULT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_buku_judul (judul)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO perpus_buku (id, judul, penulis, penerbit, tahun, isbn, kategori, rak, tipe) VALUES
(1, 'Pemrograman Web Dasar (HTML, CSS, PHP)', 'Ahmad Syafii',      'Informatika Mediatama', '2023', '978-602-1234-01-1', 'Komputer',   'A-01', 'Fisik'),
(2, 'Matematika SMK/MAK Kelas X',             'Tim Erlangga',      'Erlangga',              '2022', '978-602-1234-02-8', 'Matematika', 'B-03', 'Fisik'),
(3, 'Modul Belajar Jaringan Komputer',        'Kemendikbudristek', 'Kemendikbudristek',     '2024', '',                  'Komputer',   '-',    'E-Book'),
(4, 'Bahasa Indonesia Digital Kelas X',       'Kemendikbudristek', 'Kemendikbudristek',     '2024', '',                  'Bahasa',     '-',    'E-Book');

DROP TABLE IF EXISTS perpus_eksemplar;
CREATE TABLE perpus_eksemplar (
  id       INT(11)      NOT NULL AUTO_INCREMENT,
  buku_id  INT(11)      NOT NULL,
  kode     VARCHAR(30)  NOT NULL COMMENT 'kode eksemplar BK-0001 (stiker barcode)',
  status   ENUM('Tersedia','Dipinjam','Rusak','Hilang') NOT NULL DEFAULT 'Tersedia',
  kondisi  VARCHAR(20)  NOT NULL DEFAULT 'Baik',
  PRIMARY KEY (id),
  UNIQUE KEY uk_eksemplar_kode (kode),
  KEY idx_eksemplar_buku (buku_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO perpus_eksemplar (id, buku_id, kode, status, kondisi) VALUES
(1, 1, 'BK-0001', 'Tersedia', 'Baik'),
(2, 1, 'BK-0002', 'Tersedia', 'Baik'),
(3, 1, 'BK-0003', 'Tersedia', 'Rusak Ringan'),
(4, 2, 'BK-0004', 'Dipinjam', 'Baik'),
(5, 2, 'BK-0005', 'Dipinjam', 'Baik');

-- Sirkulasi peminjaman (scan kartu -> scan buku)
DROP TABLE IF EXISTS perpus_pinjam;
CREATE TABLE perpus_pinjam (
  id                INT(11)       NOT NULL AUTO_INCREMENT,
  eksemplar_id      INT(11)       NOT NULL,
  user_id           INT(11)       NOT NULL,
  tgl_pinjam        DATETIME      NOT NULL,
  jatuh_tempo       DATE          NOT NULL,
  tgl_kembali       DATETIME      DEFAULT NULL,
  status            ENUM('Dipinjam','Kembali') NOT NULL DEFAULT 'Dipinjam',
  terlambat_hari    INT(11)       NOT NULL DEFAULT 0,
  denda             DECIMAL(12,2) NOT NULL DEFAULT 0,
  perpanjangan_ke   TINYINT(4)    NOT NULL DEFAULT 0 COMMENT 'maks 1x perpanjangan mandiri',
  notifikasi_wa     TINYINT(1)    NOT NULL DEFAULT 0,
  waktu_notifikasi  DATETIME      DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_ppinjam_user (user_id),
  KEY idx_ppinjam_status (status),
  KEY idx_ppinjam_tempo (jatuh_tempo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO perpus_pinjam (id, eksemplar_id, user_id, tgl_pinjam, jatuh_tempo, status) VALUES
(1, 4, 1, DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'Dipinjam'),
(2, 5, 3, DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'Dipinjam');

DROP TABLE IF EXISTS perpus_perpanjangan;
CREATE TABLE perpus_perpanjangan (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  pinjam_id  INT(11)      NOT NULL,
  status     ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
  catatan    VARCHAR(255) DEFAULT NULL,
  admin_id   INT(11)      DEFAULT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_perpanjangan_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO perpus_perpanjangan (pinjam_id, status, created_at) VALUES
(2, 'Menunggu', DATE_SUB(NOW(), INTERVAL 1 DAY));

-- Buku tamu digital (scan kartu di meja pintu masuk)
DROP TABLE IF EXISTS perpus_tamu;
CREATE TABLE perpus_tamu (
  id      INT(11)  NOT NULL AUTO_INCREMENT,
  user_id INT(11)  NOT NULL,
  tanggal DATE     NOT NULL,
  jam     TIME     NOT NULL DEFAULT CURRENT_TIME,
  PRIMARY KEY (id),
  UNIQUE KEY uk_tamu_harian (user_id, tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Surat Keterangan Bebas Pustaka (kelas akhir / mutasi, nomor resmi)
DROP TABLE IF EXISTS perpus_surat;
CREATE TABLE perpus_surat (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  nomor      VARCHAR(80)  NOT NULL COMMENT 'contoh: 421/PPM-SN/XII/2025',
  user_id    INT(11)      NOT NULL,
  tanggal    DATE         NOT NULL,
  alasan     VARCHAR(30)  NOT NULL DEFAULT 'Kelas Akhir' COMMENT 'Kelas Akhir/Mutasi/Lainnya',
  admin_id   INT(11)      DEFAULT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_surat_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- BAGIAN 5 : APLIKASI 4 - SARPRAS & INVENTARIS LAB
--          (items, transactions, transaction_details = tabel warisan)
-- ============================================================

DROP TABLE IF EXISTS items;
CREATE TABLE items (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  kode_barang     VARCHAR(50)  NOT NULL COMMENT 'kode INV-0001 (stiker mini 3x1,5 cm)',
  nama_barang     VARCHAR(150) NOT NULL,
  kategori        VARCHAR(50)  NOT NULL DEFAULT 'Umum' COMMENT 'Komputer, Elektronik, Alat Praktik, Perabot, Umum',
  ruangan_id      INT(11)      DEFAULT NULL,
  status          ENUM('Tersedia','Dipinjam') NOT NULL DEFAULT 'Tersedia',
  kondisi         VARCHAR(20)  NOT NULL DEFAULT 'Baik' COMMENT 'Baik / Rusak Ringan / Rusak Berat',
  tahun_perolehan VARCHAR(9)   DEFAULT NULL COMMENT 'contoh: 2023 / hibah 2022',
  bisa_dipinjam   TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = alat umum yang boleh dipinjam (proyektor dll)',
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_items_kode_barang (kode_barang),
  KEY idx_items_ruangan (ruangan_id),
  KEY idx_items_kategori (kategori)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO items (id, kode_barang, nama_barang, kategori, ruangan_id, status, kondisi, tahun_perolehan, bisa_dipinjam) VALUES
(1,  'INV-0001', 'Proyektor Epson EB-X500',        'Elektronik',    5, 'Tersedia', 'Baik',        '2023', 1),
(2,  'INV-0002', 'Laptop Asus VivoBook 14',        'Komputer',      4, 'Tersedia', 'Baik',        '2022', 1),
(3,  'INV-0003', 'Kamera Canon EOS 1500D',         'Elektronik',    5, 'Tersedia', 'Rusak Ringan','2021', 1),
(4,  'INV-0004', 'Microphone Wireless Dual',       'Elektronik',    5, 'Tersedia', 'Baik',        '2023', 1),
(5,  'INV-0005', 'Speaker Aktif Portable 15 inch', 'Elektronik',    5, 'Tersedia', 'Baik',        '2022', 1),
(6,  'INV-0006', 'Bola Voli Mikasa MVA200',        'Olahraga',      6, 'Tersedia', 'Baik',        '2024', 1),
(7,  'INV-0007', 'Net Bola Voli Standar',          'Olahraga',      6, 'Tersedia', 'Baik',        '2024', 1),
(8,  'INV-0008', 'PC Lab Komputer Unit 01',        'Komputer',      4, 'Tersedia', 'Baik',        '2023', 0),
(9,  'INV-0009', 'PC Lab Komputer Unit 02',        'Komputer',      4, 'Dipinjam', 'Baik',        '2023', 0),
(10, 'INV-0010', 'PC Lab Komputer Unit 03',        'Komputer',      4, 'Tersedia', 'Baik',        '2023', 0);

DROP TABLE IF EXISTS transactions;
CREATE TABLE transactions (
  id               INT(11)       NOT NULL AUTO_INCREMENT,
  user_id          INT(11)       NOT NULL COMMENT 'peminjam (users.id - hasil scan kartu)',
  kode_transaksi   VARCHAR(30)   DEFAULT NULL COMMENT 'TRX-0001 otomatis',
  waktu_pinjam     DATETIME      NOT NULL,
  jatuh_tempo      DATETIME      DEFAULT NULL COMMENT 'batas pengembalian (otomatis +1 hari, diatur di Pengaturan)',
  waktu_kembali    DATETIME      DEFAULT NULL,
  denda            DECIMAL(12,2) NOT NULL DEFAULT 0,
  denda_status     TINYINT(1)    NOT NULL DEFAULT 0,
  status           ENUM('Dipinjam','Kembali') NOT NULL DEFAULT 'Dipinjam',
  notifikasi_wa    TINYINT(1)    NOT NULL DEFAULT 0,
  waktu_notifikasi DATETIME      DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_transactions_kode (kode_transaksi),
  KEY idx_transactions_user (user_id),
  KEY idx_transactions_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO transactions (id, user_id, kode_transaksi, waktu_pinjam, jatuh_tempo, waktu_kembali, status) VALUES
(1, 1, 'TRX-0001', DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), 'Kembali'),
(2, 2, 'TRX-0002', DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY), NULL, 'Dipinjam');

DROP TABLE IF EXISTS transaction_details;
CREATE TABLE transaction_details (
  id             INT(11) NOT NULL AUTO_INCREMENT,
  transaction_id INT(11) NOT NULL,
  item_id        INT(11) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_detail_trx_item (transaction_id, item_id),
  KEY idx_detail_item (item_id),
  CONSTRAINT fk_detail_trx FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE CASCADE,
  CONSTRAINT fk_detail_item FOREIGN KEY (item_id) REFERENCES items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO transaction_details (transaction_id, item_id) VALUES
(1, 6), (1, 7), (2, 9);

-- PC Spec Tracking (khusus unit komputer lab)
DROP TABLE IF EXISTS sarpras_pc;
CREATE TABLE sarpras_pc (
  id       INT(11)      NOT NULL AUTO_INCREMENT,
  item_id  INT(11)      NOT NULL,
  nomor_pc VARCHAR(30)  NOT NULL DEFAULT '' COMMENT 'nomor meja/PC, contoh: PC-01',
  prosesor VARCHAR(60)  DEFAULT NULL,
  ram      VARCHAR(30)  DEFAULT NULL,
  storage  VARCHAR(60)  DEFAULT NULL COMMENT 'SSD/HDD + kapasitas',
  os       VARCHAR(60)  DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_pc_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sarpras_pc (item_id, nomor_pc, prosesor, ram, storage, os) VALUES
(8,  'PC-01', 'Intel Core i5-12400', '16 GB DDR4', 'SSD 512 GB NVMe', 'Windows 11 Pro'),
(9,  'PC-02', 'Intel Core i5-12400', '16 GB DDR4', 'SSD 512 GB NVMe', 'Windows 11 Pro'),
(10, 'PC-03', 'Intel Core i3-10100', '8 GB DDR4',  'HDD 1 TB',        'Windows 10 Pro');

-- Log riwayat servis / maintenance per aset
DROP TABLE IF EXISTS sarpras_servis;
CREATE TABLE sarpras_servis (
  id        INT(11)       NOT NULL AUTO_INCREMENT,
  item_id   INT(11)       NOT NULL,
  tanggal   DATE          NOT NULL,
  deskripsi VARCHAR(255)  NOT NULL DEFAULT '',
  teknisi   VARCHAR(100)  DEFAULT NULL,
  biaya     DECIMAL(12,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_servis_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sarpras_servis (item_id, tanggal, deskripsi, teknisi, biaya) VALUES
(3, DATE_SUB(CURDATE(), INTERVAL 20 DAY), 'Lensaflex error, ganti motor fokus', 'Toko Kamera Jaya', 350000);

-- Bahan habis pakai (consumables lab) + log pemakaian
DROP TABLE IF EXISTS sarpras_bahan;
CREATE TABLE sarpras_bahan (
  id         INT(11)        NOT NULL AUTO_INCREMENT,
  nama       VARCHAR(150)   NOT NULL,
  satuan     VARCHAR(30)    NOT NULL DEFAULT 'pcs' COMMENT 'pcs / roll / gram / rim / liter',
  stok       DECIMAL(10,2)  NOT NULL DEFAULT 0,
  min_stok   DECIMAL(10,2)  NOT NULL DEFAULT 0 COMMENT 'batas peringatan stok kritis',
  ruangan_id INT(11)        DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sarpras_bahan (id, nama, satuan, stok, min_stok, ruangan_id) VALUES
(1, 'Kabel UTP Cat6 (roll 305 m)', 'roll', 4,   2,   3),
(2, 'Konektor RJ45',               'pcs',  120, 50,  3),
(3, 'Timah Solder',                'gram', 350, 100, 2),
(4, 'Kertas HVS A4',               'rim',  12,  5,   6);

DROP TABLE IF EXISTS sarpras_bahan_log;
CREATE TABLE sarpras_bahan_log (
  id         INT(11)       NOT NULL AUTO_INCREMENT,
  bahan_id   INT(11)       NOT NULL,
  jenis      ENUM('Masuk','Keluar') NOT NULL DEFAULT 'Keluar',
  jumlah     DECIMAL(10,2) NOT NULL DEFAULT 0,
  tanggal    DATE          NOT NULL,
  keterangan VARCHAR(200)  DEFAULT NULL COMMENT 'sesi praktikum / keperluan',
  admin_id   INT(11)       DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_bahanlog_bahan (bahan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sarpras_bahan_log (bahan_id, jenis, jumlah, tanggal, keterangan, admin_id) VALUES
(2, 'Keluar', 12, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Praktikum crimping kelas X TKJ 1', 11);

-- Booking/reservasi ruangan online anti-bentrok (+persetujuan kabeng)
DROP TABLE IF EXISTS sarpras_booking;
CREATE TABLE sarpras_booking (
  id            INT(11)      NOT NULL AUTO_INCREMENT,
  ruangan_id    INT(11)      NOT NULL,
  user_id       INT(11)      NOT NULL COMMENT 'pemesan (siswa/guru)',
  tanggal       DATE         NOT NULL,
  jam_mulai     TIME         NOT NULL,
  jam_selesai   TIME         NOT NULL,
  keperluan     VARCHAR(255) NOT NULL DEFAULT '',
  status        ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
  catatan_admin VARCHAR(255) DEFAULT NULL,
  admin_id      INT(11)      DEFAULT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_booking_ruangan (ruangan_id, tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tiket kerusakan (lapor via HP scan stiker mini + foto kerusakan)
DROP TABLE IF EXISTS sarpras_tiket;
CREATE TABLE sarpras_tiket (
  id            INT(11)      NOT NULL AUTO_INCREMENT,
  kode          VARCHAR(30)  NOT NULL COMMENT 'TKT-0001 otomatis',
  item_id       INT(11)      DEFAULT NULL,
  user_id       INT(11)      DEFAULT NULL COMMENT 'pelapor bila login',
  nama_pelapor  VARCHAR(120) NOT NULL DEFAULT '' COMMENT 'pelapor manual (tanpa login)',
  foto          VARCHAR(255) DEFAULT NULL COMMENT 'uploads/tiket/',
  deskripsi     TEXT         NOT NULL,
  status        ENUM('Baru','Diproses','Selesai') NOT NULL DEFAULT 'Baru',
  penanganan    TEXT         DEFAULT NULL,
  admin_id      INT(11)      DEFAULT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_tiket_kode (kode),
  KEY idx_tiket_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sarpras_tiket (id, kode, item_id, nama_pelapor, deskripsi, status) VALUES
(1, 'TKT-0001', 3, 'Rahmat Hidayat', 'Kamera tidak bisa fokus otomatis saat praktik foto kelas XI.', 'Baru');

-- Audit stock opname semesteran (scan barcode via HP, tanpa kertas)
DROP TABLE IF EXISTS sarpras_audit;
CREATE TABLE sarpras_audit (
  id       INT(11)      NOT NULL AUTO_INCREMENT,
  item_id  INT(11)      NOT NULL,
  tanggal  DATE         NOT NULL,
  kondisi  VARCHAR(20)  NOT NULL DEFAULT 'Baik',
  sesi     VARCHAR(30)  NOT NULL COMMENT 'contoh: Ganjil 2025/2026',
  catatan  VARCHAR(200) DEFAULT NULL,
  admin_id INT(11)      DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_audit_item_sesi (item_id, sesi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- BAGIAN 6 : APLIKASI 5 - E-KONSELING (BK) & KESEHATAN UKS (bkuks_)
-- ============================================================

-- Log kunjungan UKS (keluhan, pemeriksaan awal, tindakan, status akhir)
DROP TABLE IF EXISTS bkuks_uks;
CREATE TABLE bkuks_uks (
  id           INT(11)       NOT NULL AUTO_INCREMENT,
  user_id      INT(11)       NOT NULL,
  tanggal      DATE          NOT NULL,
  jam          TIME          NOT NULL DEFAULT CURRENT_TIME,
  keluhan      VARCHAR(255)  NOT NULL DEFAULT '',
  suhu         DECIMAL(4,1)  DEFAULT NULL COMMENT 'suhu tubuh (C)',
  tensi        VARCHAR(20)   DEFAULT NULL COMMENT 'tekanan darah, contoh: 120/80',
  tindakan     VARCHAR(255)  DEFAULT NULL,
  obat_id      INT(11)       DEFAULT NULL,
  jumlah_obat  DECIMAL(10,1) NOT NULL DEFAULT 0 COMMENT 'stok obat otomatis berkurang',
  status_akhir VARCHAR(30)   NOT NULL DEFAULT 'Kembali ke Kelas' COMMENT 'Kembali ke Kelas/Istirahat di UKS/Dipulangkan/Dirujuk',
  admin_id     INT(11)       DEFAULT NULL,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_uks_user (user_id),
  KEY idx_uks_tanggal (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO bkuks_uks (user_id, tanggal, keluhan, suhu, tensi, tindakan, obat_id, jumlah_obat, status_akhir, admin_id) VALUES
(2, CURDATE(), 'Pusing setelah upacara', 36.8, '110/70', 'Duduk, minum air hangat', 1, 1, 'Kembali ke Kelas', 7);

DROP TABLE IF EXISTS bkuks_obat;
CREATE TABLE bkuks_obat (
  id          INT(11)       NOT NULL AUTO_INCREMENT,
  nama        VARCHAR(150)  NOT NULL,
  satuan      VARCHAR(30)   NOT NULL DEFAULT 'tablet',
  stok        DECIMAL(10,1) NOT NULL DEFAULT 0,
  min_stok    DECIMAL(10,1) NOT NULL DEFAULT 0,
  kedaluwarsa DATE          DEFAULT NULL COMMENT 'peringatan expired alert',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO bkuks_obat (id, nama, satuan, stok, min_stok, kedaluwarsa) VALUES
(1, 'Paracetamol 500 mg', 'tablet', 60, 20, DATE_ADD(CURDATE(), INTERVAL 9 MONTH)),
(2, 'Antasida DOEN',      'tablet', 30, 10, DATE_ADD(CURDATE(), INTERVAL 6 MONTH)),
(3, 'Betadine 15 ml',     'botol',  3,  1,  DATE_ADD(CURDATE(), INTERVAL 13 MONTH)),
(4, 'Hansaplast',         'roll',   8,  2,  NULL),
(5, 'Masker Medis',       'pcs',    40, 10, DATE_ADD(CURDATE(), INTERVAL 12 MONTH));

-- Sesi konseling: booking mandiri siswa, antrean early warning, manual
DROP TABLE IF EXISTS bkuks_sesi;
CREATE TABLE bkuks_sesi (
  id        INT(11)      NOT NULL AUTO_INCREMENT,
  user_id   INT(11)      NOT NULL,
  guru_id   INT(11)      DEFAULT NULL COMMENT 'guru BK pilihan (admins.id)',
  tanggal   DATE         NOT NULL,
  jam       TIME         DEFAULT NULL,
  status    ENUM('Menunggu','Berlangsung','Selesai','Batal') NOT NULL DEFAULT 'Menunggu',
  sumber    ENUM('Mandiri','Early Warning','Manual') NOT NULL DEFAULT 'Mandiri',
  keluhan   VARCHAR(255) DEFAULT NULL COMMENT 'keluhan awal (opsional, rahasia)',
  admin_id  INT(11)      DEFAULT NULL,
  created_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sesi_user (user_id),
  KEY idx_sesi_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO bkuks_sesi (user_id, guru_id, tanggal, jam, sumber, keluhan, admin_id) VALUES
(3, 6, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '09:00:00', 'Early Warning', 'Akumulasi poin pelanggaran melewati batas SP1', 6);

-- Catatan kasus BK TERENKRIPSI (AES-256-CBC, kunci di config bk-uks).
-- HANYA Guru BK yang menangani yang dapat membuka isinya.
DROP TABLE IF EXISTS bkuks_catatan;
CREATE TABLE bkuks_catatan (
  id         INT(11)  NOT NULL AUTO_INCREMENT,
  sesi_id    INT(11)  NOT NULL,
  guru_id    INT(11)  NOT NULL COMMENT 'guru BK pemilik catatan (satu-satunya pembaca)',
  isi        TEXT     NOT NULL COMMENT 'terenkripsi',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_catatan_sesi (sesi_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pemetaan rencana karier siswa kelas akhir
DROP TABLE IF EXISTS bkuks_karier;
CREATE TABLE bkuks_karier (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  user_id    INT(11)      NOT NULL,
  rencana    ENUM('Kuliah','Bekerja','Wirausaha') NOT NULL DEFAULT 'Kuliah',
  keterangan VARCHAR(255) DEFAULT NULL,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_karier_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Surat panggilan orang tua (PDF, nomor surat otomatis)
DROP TABLE IF EXISTS bkuks_surat_panggilan;
CREATE TABLE bkuks_surat_panggilan (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  nomor      VARCHAR(80)  NOT NULL COMMENT 'contoh: B-001/BK-SN/XII/2025',
  user_id    INT(11)      NOT NULL,
  tanggal    DATE         NOT NULL,
  alasan     TEXT         NOT NULL,
  poin_total INT(11)      NOT NULL DEFAULT 0,
  admin_id   INT(11)      DEFAULT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_panggilan_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tandai early warning demo (poin Andi = -30, melewati ambang SP1 -25)
UPDATE users SET poin_pelanggaran = -30, counseling_flag = 1 WHERE id = 3;

-- ============================================================
-- TAMBAHAN V2 : WA OTOMATIS, KEPUTUSAN BK, EDIT PRESENSI,
--               DAN CATATAN WALI KELAS
-- ------------------------------------------------------------
--  wa_log             : riwayat semua WA keluar (semua aplikasi,
--                       dipakai menu Pengaturan & WA)
--  presensi_poin_wa   : penanda tahap WA poin agar tiap siswa
--                       hanya di-WA SEKALI per tahap (wali /
--                       bk_sp1 / bk_sp2)
--  presensi_edit_log  : jejak perubahan data presensi oleh admin
--  bkuks_keputusan    : keputusan BK setelah konseling
--                       (panggil orang tua / pembinaan saja)
--  siakad_catatan_wali: catatan pembinaan wali kelas & guru wali
--                       per siswa (kolom sumber)
--  guru_wali_siswa    : penugasan GURU WALI PENDAMPING - satu
--                       guru membimbing beberapa siswa terpilih
--                       (satu siswa satu guru wali), dikelola
--                       Waka Kurikulum pada menu Guru Wali
-- Settings baru : ew_wali (ambang WA wali kelas, 10 poin di atas
--                 SP1), wa_poin_aktif (on/off WA poin),
--                 wa_bk_nomor (nomor WA BK cadangan)
-- ============================================================
DROP TABLE IF EXISTS wa_log;
CREATE TABLE wa_log (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  aplikasi   VARCHAR(20)  NOT NULL DEFAULT '',
  jenis      VARCHAR(40)  NOT NULL DEFAULT '',
  tujuan_nama VARCHAR(120) DEFAULT NULL,
  tujuan_no  VARCHAR(20)  DEFAULT NULL,
  pesan      TEXT,
  status     ENUM('terkirim','gagal') NOT NULL DEFAULT 'terkirim',
  waktu      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_wa_waktu (waktu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS presensi_poin_wa;
CREATE TABLE presensi_poin_wa (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  user_id    INT(11)      NOT NULL,
  tahap      ENUM('wali','bk_sp1','bk_sp2') NOT NULL,
  poin_total INT(11)      NOT NULL DEFAULT 0,
  kirim_pada DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_poin_wa (user_id, tahap)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS presensi_edit_log;
CREATE TABLE presensi_edit_log (
  id        INT(11)      NOT NULL AUTO_INCREMENT,
  log_id    INT(11)      NOT NULL COMMENT 'presensi_log.id yang diedit',
  ringkasan VARCHAR(255) NOT NULL,
  admin_id  INT(11)      DEFAULT NULL,
  waktu     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pedit_log (log_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Riwayat sinkronisasi Dapodik (presensi/admin/dapodik.php)
DROP TABLE IF EXISTS dapodik_log;
CREATE TABLE dapodik_log (
  id            INT(11)      NOT NULL AUTO_INCREMENT,
  jenis         VARCHAR(60)  NOT NULL DEFAULT '' COMMENT 'Peserta Didik / PTK / Rombongan Belajar / Mata Pelajaran / Pembelajaran',
  sumber        ENUM('file','api') NOT NULL DEFAULT 'file' COMMENT 'file = unggah ekspor, api = tarik dari server Dapodik',
  jumlah_tambah INT(11)      NOT NULL DEFAULT 0,
  jumlah_update INT(11)      NOT NULL DEFAULT 0,
  jumlah_lewati INT(11)      NOT NULL DEFAULT 0,
  file_nama     VARCHAR(255) DEFAULT NULL,
  admin_id      INT(11)      DEFAULT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dapodik_log_waktu (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS bkuks_keputusan;
CREATE TABLE bkuks_keputusan (
  id          INT(11)      NOT NULL AUTO_INCREMENT,
  user_id     INT(11)      NOT NULL,
  poin_total  INT(11)      NOT NULL DEFAULT 0,
  keputusan   ENUM('panggil','dibina') NOT NULL COMMENT 'panggil = panggil orang tua, dibina = pembinaan tanpa panggilan',
  catatan     TEXT,
  konselor_id INT(11)      DEFAULT NULL COMMENT 'admins.id Guru BK',
  surat_id    INT(11)      DEFAULT NULL COMMENT 'bkuks_surat_panggilan.id bila memanggil',
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_kep_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS siakad_catatan_wali;
CREATE TABLE siakad_catatan_wali (
  id            INT(11)      NOT NULL AUTO_INCREMENT,
  kelas_id      INT(11)      NOT NULL,
  user_id       INT(11)      NOT NULL COMMENT 'siswa yang dicatat',
  jenis         ENUM('Bimbingan','Peringatan','Perkembangan','Lainnya') NOT NULL DEFAULT 'Bimbingan',
  isi           TEXT         NOT NULL,
  tindak_lanjut VARCHAR(255) DEFAULT NULL,
  wali_id       INT(11)      DEFAULT NULL COMMENT 'admins.id penulis (wali kelas / guru wali)',
  sumber        VARCHAR(20)  NOT NULL DEFAULT 'Wali Kelas' COMMENT 'Wali Kelas | Guru Wali',
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cat_wali_user (user_id),
  KEY idx_cat_wali_kelas (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS guru_wali_siswa;
CREATE TABLE guru_wali_siswa (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  guru_id         INT(11)      NOT NULL COMMENT 'admins.id guru wali pendamping',
  user_id         INT(11)      NOT NULL COMMENT 'users.id siswa binaan (satu guru wali per siswa)',
  tahun_ajaran_id INT(11)      DEFAULT NULL,
  catatan_tugas   VARCHAR(255) DEFAULT NULL COMMENT 'fokus pendampingan, opsional',
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_gw_user (user_id),
  KEY idx_gw_guru (guru_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contoh catatan wali kelas (kelas X RPL 1, wali Ahmad Fauzi id=8)
INSERT INTO siakad_catatan_wali (kelas_id, user_id, jenis, isi, tindak_lanjut, wali_id, sumber) VALUES
(1, 1, 'Perkembangan', 'Menunjukkan perbaikan kedisiplinan bulan ini.', 'Pantau terus jangkauan wali.', 8, 'Wali Kelas');

-- Contoh penugasan guru wali pendamping (guru id=8 membina siswa id=1)
INSERT INTO guru_wali_siswa (guru_id, user_id, tahun_ajaran_id, catatan_tugas) VALUES
(8, 1, 1, 'Perbaikan kehadiran & persiapan ujian');

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- SELESAI. Ringkasan alamat akses (folder induk: paket-multiapp):
--   Portal                     : http://localhost/paket-multiapp/
--   Aplikasi 1 Presensi        : kiosk http://localhost/paket-multiapp/presensi/
--                                admin http://localhost/paket-multiapp/presensi/admin
--   Aplikasi 2 SIAKAD          : http://localhost/paket-multiapp/siakad/admin
--   Aplikasi 3 Perpustakaan    : OPAC http://localhost/paket-multiapp/perpustakaan/
--                                admin http://localhost/paket-multiapp/perpustakaan/admin
--   Aplikasi 4 Sarpras         : katalog http://localhost/paket-multiapp/sarpras/
--                                admin http://localhost/paket-multiapp/sarpras/admin
--   Aplikasi 5 BK-UKS          : booking http://localhost/paket-multiapp/bk-uks/booking.php
--                                admin http://localhost/paket-multiapp/bk-uks/admin
--   Import database.sql CUKUP SEKALI untuk keempat-lima aplikasi.
-- ============================================================
