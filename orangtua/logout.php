<?php
/* ============================================================
 * PORTAL ORANG TUA - orangtua/logout.php
 * Keluar dari portal orang tua (menghapus sesi wali).
 * ============================================================ */
session_start();
unset($_SESSION['wali_id'], $_SESSION['wali_nama']);
unset($_SESSION['wali_setup_id'], $_SESSION['wali_setup_nama'], $_SESSION['wali_setup_tujuan'], $_SESSION['wali_reset_token']);
header('Location: index.php');
exit;
