<?php
/* ============================================================
 * LAPOR KEJADIAN SISWA - index.php
 * Pintu masuk mini-aplikasi Lapor Kejadian (fitur Portal):
 *   - Sudah login (akun staf sistem)  -> langsung halaman lapor.
 *   - Belum login                     -> halaman login aplikasi ini
 *     (mendukung username/password dan scan kartu pegawai).
 * ============================================================ */
session_start();
require_once __DIR__ . '/../koneksi.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: admin/lapor_kejadian.php');
    exit;
}

/* Belum login: hanya arahkan ke login aplikasi ini bila perannya
   memungkinkan (admin boleh semua). Kalau tidak, ke Portal. */
if (!isset($_SESSION['admin_role']) || $_SESSION['admin_role'] === 'admin' ||
    in_array($_SESSION['admin_role'], $APP['roles'], true)) {
    header('Location: admin/login.php');
    exit;
}

header('Location: ../index.php');
exit;
