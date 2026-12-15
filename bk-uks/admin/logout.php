<?php
/* ============================================================
 * PORTAL SEKOLAH - admin/logout.php (identik di semua aplikasi)
 * Hapus seluruh sesi lalu kembali ke halaman login aplikasi ini.
 * ============================================================ */
session_start();
$_SESSION = array();
session_destroy();
header('Location: login.php');
exit;
