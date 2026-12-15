<?php
/* ============================================================
 * PORTAL ORANG TUA - orangtua/logout.php
 * Keluar dari portal orang tua (menghapus sesi wali).
 * ============================================================ */
session_start();
unset($_SESSION['wali_id'], $_SESSION['wali_nama']);
header('Location: index.php');
exit;
