-- ============================================================
-- PORTAL SEKOLAH - UPGRADE DATABASE V2
-- ------------------------------------------------------------
-- Jalankan file ini HANYA jika database db_sarpras sudah
-- diimpor dari versi LAMA (sebelum fitur WA otomatis poin).
-- Untuk instalasi baru, cukup impor database.sql (sudah berisi
-- semua tabel & pengaturan di bawah).
--
-- Isi:
--   1. Tabel baru : wa_log, presensi_poin_wa, presensi_edit_log,
--                    bkuks_keputusan, siakad_catatan_wali,
--                    guru_wali_siswa (guru wali pendamping)
--   2. Settings baru: ew_wali, wa_poin_aktif, wa_bk_nomor
-- Aman dijalankan berulang (IF NOT EXISTS + INSERT IGNORE).
-- ============================================================
USE db_sarpras;

CREATE TABLE IF NOT EXISTS wa_log (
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

CREATE TABLE IF NOT EXISTS presensi_poin_wa (
  id         INT(11)      NOT NULL AUTO_INCREMENT,
  user_id    INT(11)      NOT NULL,
  tahap      ENUM('wali','bk_sp1','bk_sp2') NOT NULL,
  poin_total INT(11)      NOT NULL DEFAULT 0,
  kirim_pada DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_poin_wa (user_id, tahap)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS presensi_edit_log (
  id        INT(11)      NOT NULL AUTO_INCREMENT,
  log_id    INT(11)      NOT NULL COMMENT 'presensi_log.id yang diedit',
  ringkasan VARCHAR(255) NOT NULL,
  admin_id  INT(11)      DEFAULT NULL,
  waktu     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pedit_log (log_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bkuks_keputusan (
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

CREATE TABLE IF NOT EXISTS siakad_catatan_wali (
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

CREATE TABLE IF NOT EXISTS guru_wali_siswa (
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

-- Kolom sumber catatan (untuk database lama yang sudah punya
-- tabel siakad_catatan_wali tanpa kolom ini). MySQL lama tidak
-- mendukung IF NOT EXISTS untuk ADD COLUMN - jika sudah ada,
-- abaikan pesan "Duplicate column name".
ALTER TABLE siakad_catatan_wali ADD COLUMN sumber VARCHAR(20) NOT NULL DEFAULT 'Wali Kelas' COMMENT 'Wali Kelas | Guru Wali';

-- Pastikan kolom settings.setting_value MEDIUMTEXT (logo base64)
ALTER TABLE settings MODIFY setting_value MEDIUMTEXT NOT NULL;

-- Pengaturan baru (abaikan bila sudah ada)
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('ew_wali', '-15'),
('wa_poin_aktif', '1'),
('wa_bk_nomor', ''),
('akun_demo_ortu', '1');

-- CATATAN PENTING (sejak v2.5):
-- Kolom siakad_mapel.jp_mingguan (JP per minggu per mapel) dan
-- siakad_penugasan.jp_per_minggu TIDAK PERLU dibuat manual lewat
-- file ini: setiap halaman aplikasi otomatis memastikan kolom
-- tersebut ada (fungsi pastikan_skema_v2() di config/koneksi.php),
-- sama seperti tabel-tabel di atas yang bisa dibuat otomatis.
-- Tetap disertakan di bawah untuk yang menjalankan file ini
-- di database lama sebagai langkah opsional:
ALTER TABLE siakad_mapel ADD COLUMN IF NOT EXISTS jp_mingguan INT(11) NOT NULL DEFAULT 2 COMMENT 'JP per minggu (beban bawaan mapel)';
ALTER TABLE siakad_penugasan ADD COLUMN IF NOT EXISTS jp_per_minggu INT(11) NOT NULL DEFAULT 2 COMMENT 'JP per minggu (0 = ikuti bawaan mapel)';

-- CATATAN GURU WALI PENDAMPING (sejak v2.6):
-- Tabel guru_wali_siswa dan kolom siakad_catatan_wali.sumber
-- juga otomatis dibuat oleh pastikan_skema_v2() saat aplikasi
-- dibuka. Penugasan dikelola Waka Kurikulum pada aplikasi
-- SIAKAD menu "Guru Wali Pendamping"; siswa binaan tampil di
-- menu "Siswa Binaan Saya" pada akun gurunya.

-- ============================================================
-- V2.7 : LAPOR KEJADIAN GURU + SINKRONISASI DAPODIK
-- ------------------------------------------------------------
-- 1. Menu baru "Lapor Kejadian Siswa" di E-Presensi (dipakai
--    guru dari portal): scan kartu pelajar, pilih jenis
--    pelanggaran/prestasi, tanggal kejadian tercatat otomatis.
--    TIDAK PERLU tabel baru - memakai presensi_poin & presensi_aturan.
-- 2. Menu baru "Sinkron Dapodik": pilih mode sumber data
--    (manual / sinkron Dapodik), impor file ekspor Dapodik
--    (Peserta Didik, PTK, Rombel, Mapel, Pembelajaran) dan
--    koneksi API server Dapodik (opsional, LAN sekolah).
-- ============================================================

-- Riwayat sinkronisasi Dapodik (abaikan bila sudah ada)
CREATE TABLE IF NOT EXISTS dapodik_log (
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

-- Kolom pencocokan UUID Dapodik (jika sudah ada, abaikan pesan
-- "Duplicate column name"). Otomatis juga dibuat oleh
-- pastikan_skema_v2() saat aplikasi dibuka.
ALTER TABLE users ADD COLUMN IF NOT EXISTS dapodik_id VARCHAR(64) DEFAULT NULL COMMENT 'UUID baris data di Dapodik (pencocokan sinkron)';
ALTER TABLE kelas ADD COLUMN IF NOT EXISTS dapodik_id VARCHAR(64) DEFAULT NULL COMMENT 'UUID rombongan belajar di Dapodik';
ALTER TABLE siakad_mapel ADD COLUMN IF NOT EXISTS dapodik_id VARCHAR(64) DEFAULT NULL COMMENT 'UUID mata pelajaran di Dapodik';

-- Pengaturan sinkron Dapodik (abaikan bila sudah ada)
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('sumber_data', 'manual'),
('dapodik_url', ''),
('dapodik_token', ''),
('dapodik_npsn', '');

-- ============================================================
-- 6. LOGIN SCAN KARTU (v3.1): kode kartu pegawai pada akun staf
-- ------------------------------------------------------------
-- Menghubungkan kartu fisik pegawai (barcode Code128) ke akun
-- login staf sistem. Diatur lewat menu E-Presensi > Akun Staf
-- Sistem (kolom "Kode Kartu Login"). Indeks unik dibuat otomatis
-- oleh pastikan_skema_v2() saat aplikasi dijalankan.
-- ============================================================
ALTER TABLE admins ADD COLUMN IF NOT EXISTS kode_kartu VARCHAR(50) DEFAULT NULL COMMENT 'kode kartu pegawai untuk login scan barcode (Code128)';

-- ============================================================
-- V3.2 : SCAN LOGIN PAKAI HP + CEK KESESUAIAN DAPODIK + JADWAL
-- ------------------------------------------------------------
-- 1. Login scan kartu kini bisa memakai KAMERA HP: tombol
--    "Scan pakai HP" (HTTPS/localhost) & "Foto & Pindai"
--    (jalan di HTTP polos). File pendukung dibuat otomatis di
--    assets/ tiap aplikasi (kamera_kartu.js + html5-qrcode.min.js)
--    - TIDAK ada perubahan database untuk fitur ini.
-- 2. Menu "Sinkron Dapodik" kini punya panel "Cek Kesesuaian":
--    membandingkan data aplikasi vs Dapodik TANPA mengubah data
--    (status per baris: Sesuai / Beda / Baru / Hanya di Aplikasi).
-- 3. Jenis data baru "Jadwal Pelajaran" (impor file / tarik API):
--    mengisi siakad_jadwal BILA Dapodik menyediakan data hari/jam.
--    Bila Dapodik tidak menyediakan (umumnya), halaman menampilkan
--    penjelasan dan alternatif (Pembelajaran -> Generate Jadwal).
-- Pengaturan baru (abaikan bila sudah ada):
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('dapodik_ep_jadwal', '/api/JadwalMengajar');
-- (tabel & kolom lain TIDAK berubah di versi ini)

-- ============================================================
-- V3.3 : GEOFENCING TITIK ABSEN GPS (presensi)
-- ------------------------------------------------------------
-- Mencegah absen dari mana saja saat aplikasi di-hosting di
-- internet: presensi hanya diterima di radius titik absen yang
-- ditentukan admin (menu E-Presensi > Titik Absen (GPS)).
--   1. Tabel baru  : presensi_titik (titik + radius per titik)
--   2. Kolom baru  : geo_d_* (scan datang) & geo_p_* (scan pulang)
--                    pada presensi_log (audit lokasi)
--   3. Settings    : geo_aktif, geo_tanpa_gps, geo_akurasi_maks,
--                    geo_token_kios
-- Aman dijalankan berulang (IF NOT EXISTS / INSERT IGNORE).
-- Bila muncul "Duplicate column name", kolom sudah ada: abaikan.
-- ============================================================
CREATE TABLE IF NOT EXISTS presensi_titik (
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

ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_d_lat      DECIMAL(10,7) DEFAULT NULL COMMENT 'latitude GPS saat scan datang';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_d_lng      DECIMAL(10,7) DEFAULT NULL COMMENT 'longitude GPS saat scan datang';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_d_akurasi  SMALLINT      DEFAULT NULL COMMENT 'akurasi GPS scan datang (meter)';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_d_jarak    SMALLINT      DEFAULT NULL COMMENT 'jarak ke titik absen saat scan datang (meter)';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_d_titik_id INT(11)       DEFAULT NULL COMMENT 'titik absen yang cocok saat scan datang';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_d_status   VARCHAR(20)   DEFAULT NULL COMMENT 'Dalam Radius / Tanpa GPS / Kios Resmi / Tanpa Titik';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_p_lat      DECIMAL(10,7) DEFAULT NULL COMMENT 'latitude GPS saat scan pulang';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_p_lng      DECIMAL(10,7) DEFAULT NULL COMMENT 'longitude GPS saat scan pulang';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_p_akurasi  SMALLINT      DEFAULT NULL COMMENT 'akurasi GPS scan pulang (meter)';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_p_jarak    SMALLINT      DEFAULT NULL COMMENT 'jarak ke titik absen saat scan pulang (meter)';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_p_titik_id INT(11)       DEFAULT NULL COMMENT 'titik absen yang cocok saat scan pulang';
ALTER TABLE presensi_log ADD COLUMN IF NOT EXISTS geo_p_status   VARCHAR(20)   DEFAULT NULL COMMENT 'Dalam Radius / Tanpa GPS / Kios Resmi / Tanpa Titik';

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('geo_aktif', '0'),
('geo_tanpa_gps', 'tolak'),
('geo_akurasi_maks', '150'),
('geo_token_kios', '');
