<?php
/* ============================================================
 * PENGATURAN DIPUSATKAN
 * ------------------------------------------------------------
 * Sejak versi ini, pengaturan WA gateway (Fonnte) dan identitas
 * sekolah cukup diatur SEKALI di aplikasi E-PRESENSI karena satu
 * database dipakai semua aplikasi dan sumber WA hanya satu nomor.
 * Halaman ini hanya meneruskan Administrator ke sana.
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin'))) {
    header('Location: dashboard.php');
    exit;
}
flash_ok('Pengaturan WA kini berpusat di aplikasi &lt;b&gt;E-Presensi&lt;/b&gt; (satu nomor WA untuk semua aplikasi). Anda dialihkan ke sana.');
header('Location: ../presensi/admin/pengaturan.php');
exit;
