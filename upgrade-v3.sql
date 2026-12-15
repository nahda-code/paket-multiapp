-- ============================================================
-- PORTAL SEKOLAH - UPGRADE DATABASE V3
-- ------------------------------------------------------------
-- Jalankan pada database lama untuk mendukung akun orang tua
-- otomatis dan kewajiban ganti password sementara saat login.
-- Aman dijalankan berulang.
-- ============================================================
USE db_sarpras;

SET @wali_reset_column_exists := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'wali'
    AND COLUMN_NAME = 'password_reset_required'
);
SET @wali_reset_sql := IF(
  @wali_reset_column_exists = 0,
  'ALTER TABLE wali ADD COLUMN password_reset_required TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = wajib ganti password sebelum masuk portal'' AFTER no_wa',
  'SELECT 1'
);
PREPARE wali_reset_stmt FROM @wali_reset_sql;
EXECUTE wali_reset_stmt;
DEALLOCATE PREPARE wali_reset_stmt;
