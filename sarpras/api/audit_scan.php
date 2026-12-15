<?php
/* ============================================================
 * E-SARPRAS - api/audit_scan.php
 * Endpoint POST untuk AUDIT stock opname via scan (staff):
 *   { kode: 'INV-xxxx', kondisi: 'Baik|...', catatan: '...', perbarui: 1 }
 *
 * - Cari item by kode (scope ruangan utk kabeng/toolman)
 * - Sesi otomatis per semester: bulan 7-12 = Ganjil year/(year+1),
 *   bulan 1-6 = Genap (year-1)/year, format "Ganjil 2025/2026"
 * - INSERT sarpras_audit ... ON DUPLICATE KEY UPDATE (unik item+sesi)
 * - Opsional perbarui kondisi aset (items.kondisi)
 * Output JSON: {ok, item:{kode,nama,kondisi_lama,kondisi_baru}, sesi}
 * ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
session_start();

require_once __DIR__ . '/../../koneksi.php';

if (!isset($_SESSION['admin_id'])) {
    json_out(array('ok' => false, 'pesan' => 'Sesi petugas berakhir. Silakan login ulang.', 'sesi_habis' => true));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(array('ok' => false, 'pesan' => 'Metode harus POST.'));
}

/* ---------- Ambil input ---------- */
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$kode    = isset($input['kode']) ? trim((string) $input['kode']) : '';
$kondisi = isset($input['kondisi']) ? trim((string) $input['kondisi']) : 'Baik';
$catatan = isset($input['catatan']) ? trim((string) $input['catatan']) : '';
$perbarui = isset($input['perbarui']) ? (int) $input['perbarui'] : 0;
$admin_id = (int) $_SESSION['admin_id'];
$DAFTAR_KONDISI = array('Baik', 'Rusak Ringan', 'Rusak Berat');

if ($kode === '') {
    json_out(array('ok' => false, 'pesan' => 'Kode barang kosong.'));
}
if (!in_array($kondisi, $DAFTAR_KONDISI, true)) {
    $kondisi = 'Baik';
}

/* ---------- Cari item + cek scope ruangan ---------- */
$stmt = mysqli_prepare($koneksi,
    "SELECT i.id, i.kode_barang, i.nama_barang, i.kondisi, i.ruangan_id
     FROM items i WHERE i.kode_barang = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 's', $kode);
mysqli_stmt_execute($stmt);
$item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$item) {
    json_out(array('ok' => false, 'pesan' => 'Kode barang tidak terdaftar di inventaris.'));
}

$role = isset($_SESSION['admin_role']) ? $_SESSION['admin_role'] : 'admin';
if ($role !== 'admin' && $role !== 'sarpras') {
    $ids = array();
    $res = mysqli_query($koneksi, "SELECT id FROM ruangan WHERE pengelola_id = " . $admin_id);
    while ($row = mysqli_fetch_assoc($res)) { $ids[] = (int) $row['id']; }
    if (!in_array((int) $item['ruangan_id'], $ids, true)) {
        json_out(array('ok' => false, 'pesan' => 'Barang ini berada di luar ruangan yang Anda ampu.'));
    }
}

/* ---------- Sesi semester otomatis ---------- */
$bulan = (int) date('n');
$tahun = (int) date('Y');
if ($bulan <= 6) {
    $sesi = 'Genap ' . ($tahun - 1) . '/' . $tahun;
} else {
    $sesi = 'Ganjil ' . $tahun . '/' . ($tahun + 1);
}

/* ---------- Simpan audit (UNIQUE item_id + sesi) ---------- */
$kondisiLama = $item['kondisi'];
$stmt = mysqli_prepare($koneksi,
    "INSERT INTO sarpras_audit (item_id, tanggal, kondisi, sesi, catatan, admin_id)
     VALUES (?, CURDATE(), ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE kondisi = VALUES(kondisi), tanggal = VALUES(tanggal),
         catatan = VALUES(catatan), admin_id = VALUES(admin_id)");
mysqli_stmt_bind_param($stmt, 'isssi', $item['id'], $kondisi, $sesi, $catatan, $admin_id);

if (!mysqli_stmt_execute($stmt)) {
    json_out(array('ok' => false, 'pesan' => 'Gagal menyimpan hasil audit.'));
}

/* ---------- Opsional perbarui kondisi aset ---------- */
if ($perbarui === 1 && $kondisi !== $kondisiLama) {
    $stmt = mysqli_prepare($koneksi, "UPDATE items SET kondisi = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'si', $kondisi, $item['id']);
    mysqli_stmt_execute($stmt);
}

json_out(array(
    'ok'   => true,
    'sesi' => $sesi,
    'item' => array(
        'kode'          => $item['kode_barang'],
        'nama'          => $item['nama_barang'],
        'kondisi_lama'  => $kondisiLama,
        'kondisi_baru'  => $kondisi,
    ),
));
