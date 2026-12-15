<?php
/* ============================================================
 * E-SARPRAS - api/tiket_baru.php
 * Endpoint POST PUBLIK dari halaman lapor.php (lapor kerusakan
 * via HP): input kode_barang (atau id), nama_pelapor, deskripsi,
 * foto_base64 (opsional, hasil kompresi di browser).
 *
 * - INSERT sarpras_tiket (kode TKT-xxxx otomatis, status Baru)
 * - user_id diisi bila pelapor login sebagai siswa/guru (session)
 * - foto base64 di-decode (maks 300 KB, getimagesizefromstring)
 *   lalu disimpan ke ../uploads/tiket/
 * - Rate guard ringan: deskripsi minimal 5 karakter.
 * Output JSON: {ok:true, kode:'TKT-xxxx'} / {ok:false, pesan:'...'}
 * ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
session_start();

require_once __DIR__ . '/../../koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(array('ok' => false, 'pesan' => 'Metode harus POST.'));
}

/* ---------- Ambil input (JSON atau FormData) ---------- */
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$kode_barang  = isset($input['kode_barang']) ? trim((string) $input['kode_barang']) : '';
$nama_pelapor = isset($input['nama_pelapor']) ? trim((string) $input['nama_pelapor']) : '';
$deskripsi    = isset($input['deskripsi']) ? trim((string) $input['deskripsi']) : '';
$foto_base64  = isset($input['foto_base64']) ? trim((string) $input['foto_base64']) : '';

if (function_exists('mb_strlen')) {
    $panjangDeskripsi = mb_strlen($deskripsi);
    $panjangNama = mb_strlen($nama_pelapor);
} else {
    $panjangDeskripsi = strlen($deskripsi);
    $panjangNama = strlen($nama_pelapor);
}

/* ---------- Validasi dasar (rate guard ringan) ---------- */
if ($kode_barang === '') {
    json_out(array('ok' => false, 'pesan' => 'Kode barang wajib diisi. Scan stiker mini INV-xxxx pada barang.'));
}
if ($panjangNama < 2) {
    json_out(array('ok' => false, 'pesan' => 'Nama pelapor wajib diisi.'));
}
if ($panjangDeskripsi < 5) {
    json_out(array('ok' => false, 'pesan' => 'Deskripsi kerusakan minimal 5 karakter agar petugas mudah menindak.'));
}

/* ---------- Cari barang (kode_barang, atau id bila angka) ---------- */
$item = null;
$stmt = mysqli_prepare($koneksi,
    "SELECT i.id, i.kode_barang, i.nama_barang, r.nama AS nama_ruangan
     FROM items i LEFT JOIN ruangan r ON r.id = i.ruangan_id
     WHERE i.kode_barang = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 's', $kode_barang);
mysqli_stmt_execute($stmt);
$item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$item && preg_match('/^\d+$/', $kode_barang)) {
    $id_barang = (int) $kode_barang;
    $stmt = mysqli_prepare($koneksi,
        "SELECT i.id, i.kode_barang, i.nama_barang, r.nama AS nama_ruangan
         FROM items i LEFT JOIN ruangan r ON r.id = i.ruangan_id
         WHERE i.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $id_barang);
    mysqli_stmt_execute($stmt);
    $item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

if (!$item) {
    json_out(array('ok' => false, 'pesan' => 'Kode barang tidak ditemukan. Periksa kembali stiker INV-xxxx.'));
}

/* ---------- Simpan foto base64 (opsional) ---------- */
$fotoPath = null;
if ($foto_base64 !== '') {
    if (strpos($foto_base64, 'base64,') !== false) {
        $bagian = explode('base64,', $foto_base64, 2);
        $foto_base64 = $bagian[1];
    }
    $bin = base64_decode($foto_base64, true);
    if ($bin !== false && strlen($bin) <= 300 * 1024) {
        $info = @getimagesizefromstring($bin);
        if ($info !== false) {
            $dir = dirname(__DIR__) . '/uploads/tiket';
            if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
            $namaFile = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.jpg';
            if (@file_put_contents($dir . '/' . $namaFile, $bin) !== false) {
                $fotoPath = 'uploads/tiket/' . $namaFile;
            }
        }
    }
}

/* ---------- Pelapor login (siswa/guru/staf) bila ada session ---------- */
$user_id = null;
if (isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0) {
    $user_id = (int) $_SESSION['user_id'];
    if ($nama_pelapor === '') {
        $resU = mysqli_query($koneksi, "SELECT nama FROM users WHERE id = " . $user_id . " LIMIT 1");
        if ($resU && ($rowU = mysqli_fetch_assoc($resU))) { $nama_pelapor = $rowU['nama']; }
    }
}

/* ---------- INSERT tiket ---------- */
$kodeTiket = kode_tiket_otomatis();
$stmt = mysqli_prepare($koneksi,
    "INSERT INTO sarpras_tiket (kode, item_id, user_id, nama_pelapor, foto, deskripsi, status)
     VALUES (?, ?, ?, ?, ?, ?, 'Baru')");
mysqli_stmt_bind_param($stmt, 'siisss', $kodeTiket, $item['id'], $user_id, $nama_pelapor, $fotoPath, $deskripsi);

if (!mysqli_stmt_execute($stmt)) {
    json_out(array('ok' => false, 'pesan' => 'Gagal menyimpan tiket. Coba lagi sebentar.'));
}

json_out(array(
    'ok'   => true,
    'kode' => $kodeTiket,
    'pesan' => 'Tiket ' . $kodeTiket . ' tersimpan untuk ' . $item['nama_barang'] . '.',
));
