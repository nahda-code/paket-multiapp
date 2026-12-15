<?php
/* ============================================================
 * E-PRESENSI - admin/warga.php  (MENJADI PENGALIH)
 * ------------------------------------------------------------
 * Sejak pemisahan tempat pengelolaan pengguna, menu "Warga
 * Sekolah" tidak lagi dipakai. Data kini dikelola di menu
 * TERPISAH:
 *   - Data Siswa       -> siswa.php
 *   - Data Guru        -> guru.php
 *   - Staf & Waka      -> staf.php
 *   - Akun Staf Sistem -> akun_admin.php
 *   - Akun Orang Tua   -> wali.php
 * Halaman ini hanya meneruskan ke Data Siswa (menu paling
 * sering dipakai).
 * ============================================================ */
require_once '_init.php';

header('Location: siswa.php');
exit;
