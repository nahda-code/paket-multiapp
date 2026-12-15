<?php
/* ============================================================
 * E-Perpustakaan - api/tamu.php
 * Endpoint AJAX (POST) untuk BUKU TAMU DIGITAL
 * (admin/buku_tamu.php). Output selalu JSON (json_out).
 *
 * DILINDUNGI SESSION: hanya admin/petugas yang sudah login.
 *
 * Input POST: kode = kode kartu anggota (hasil scan PANDA).
 * Aturan: satu anggota hanya dicatat SATU kali per hari
 * (UNIQUE user_id + tanggal, INSERT IGNORE).
 * ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
session_start();

/* ---------- Lindungi endpoint: wajib login admin ---------- */
if (!isset($_SESSION['admin_id'])) {
    echo json_encode(array('ok' => false, 'pesan' => 'Sesi admin berakhir. Silakan login ulang.', 'sesi_habis' => true));
    exit;
}

require_once __DIR__ . '/../../koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(array('ok' => false, 'pesan' => 'Metode harus POST.'));
}

$kode = isset($_POST['kode']) ? trim($_POST['kode']) : '';
if ($kode === '') {
    json_out(array('ok' => false, 'pesan' => 'Kode kartu kosong. Scan kartu anggota.'));
}

/* ---------- Cari anggota berdasarkan kode kartu ---------- */
$stmt = mysqli_prepare($koneksi,
    "SELECT u.id, u.nama, u.identitas, u.jenis, u.jabatan, k.nama AS kelas_nama
     FROM users u LEFT JOIN kelas k ON k.id = u.kelas_id
     WHERE u.kode_kartu = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 's', $kode);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$user) {
    json_out(array('ok' => false, 'pesan' => 'Kartu tidak dikenali. Gunakan kartu anggota perpustakaan yang terdaftar.'));
}

$sub = '-';
if ($user['jenis'] === 'Siswa' && $user['kelas_nama'] !== null && $user['kelas_nama'] !== '') {
    $sub = $user['kelas_nama'];
} elseif ($user['jenis'] !== 'Siswa' && $user['jabatan'] !== null && $user['jabatan'] !== '') {
    $sub = $user['jabatan'];
} elseif ($user['identitas'] !== null && $user['identitas'] !== '') {
    $sub = $user['identitas'];
}

/* ---------- Catat kunjungan (satu kali per hari) ---------- */
$userId = (int) $user['id'];
$ins = mysqli_prepare($koneksi,
    "INSERT IGNORE INTO perpus_tamu (user_id, tanggal, jam) VALUES (?, CURDATE(), CURRENT_TIME)");
mysqli_stmt_bind_param($ins, 'i', $userId);
mysqli_stmt_execute($ins);

$jamTampil = date('H:i');
if (mysqli_stmt_affected_rows($ins) > 0) {
    /* Kunjungan baru: hitung kunjungan ke berapa hari ini */
    $qC = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM perpus_tamu WHERE tanggal = CURDATE()");
    $keN = $qC ? (int) mysqli_fetch_assoc($qC)['c'] : 1;
    json_out(array(
        'ok'    => true,
        'sudah' => false,
        'nama'  => $user['nama'],
        'jenis' => $user['jenis'],
        'sub'   => $sub,
        'jam'   => $jamTampil,
        'keN'   => $keN,
    ));
}

/* Sudah tercatat hari ini: tampilkan jam pencatatan awal */
$stmt2 = mysqli_prepare($koneksi,
    "SELECT jam FROM perpus_tamu WHERE user_id = ? AND tanggal = CURDATE() LIMIT 1");
mysqli_stmt_bind_param($stmt2, 'i', $userId);
mysqli_stmt_execute($stmt2);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
if ($row) { $jamTampil = substr((string) $row['jam'], 0, 5); }

json_out(array(
    'ok'    => true,
    'sudah' => true,
    'nama'  => $user['nama'],
    'jenis' => $user['jenis'],
    'sub'   => $sub,
    'jam'   => $jamTampil,
));
