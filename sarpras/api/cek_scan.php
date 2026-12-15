<?php
/* ============================================================
 * E-SARPRAS - api/cek_scan.php
 * Endpoint AJAX (GET) untuk memvalidasi hasil scan di halaman
 * STASIUN SCAN (admin/transaksi.php). Output selalu JSON.
 * DILINDUNGI SESSION: hanya petugas yang sudah login.
 *
 * Parameter:
 *   ?tipe=member&kode=XXX  -> validasi kartu peminjam (users)
 *   ?tipe=barang&kode=XXX  -> validasi barang (items, scope ruangan)
 * ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
session_start();

require_once __DIR__ . '/../../koneksi.php';

if (!isset($_SESSION['admin_id'])) {
    json_out(array('ok' => false, 'pesan' => 'Sesi petugas berakhir. Silakan login ulang.', 'sesi_habis' => true));
}

/* ---------- Scope ruangan: kabeng/toolman hanya ruangan diampu ---------- */
function scope_ruangan_ids() {
    global $koneksi;
    $role = isset($_SESSION['admin_role']) ? $_SESSION['admin_role'] : 'admin';
    if ($role === 'admin' || $role === 'sarpras') { return array(); }
    $admin_id = (int) $_SESSION['admin_id'];
    $ids = array();
    $stmt = mysqli_prepare($koneksi, "SELECT id FROM ruangan WHERE pengelola_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $admin_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) { $ids[] = (int) $row['id']; }
    return $ids;
}

$tipe = isset($_GET['tipe']) ? trim($_GET['tipe']) : '';
$kode = isset($_GET['kode']) ? trim($_GET['kode']) : '';

/* ============================================================
 * 1. VALIDASI KARTU PEMINJAM (SISWA / GURU / STAF)
 * ============================================================ */
if ($tipe === 'member') {
    if ($kode === '') {
        json_out(array('ok' => false, 'pesan' => 'Kode kartu kosong. Silakan scan kartu.'));
    }

    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.kode_kartu, u.nama, u.identitas, u.jenis, u.jabatan, k.nama AS nama_kelas
         FROM users u
         LEFT JOIN kelas k ON k.id = u.kelas_id
         WHERE u.kode_kartu = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $kode);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$user) {
        json_out(array('ok' => false, 'pesan' => 'Kartu tidak dikenali! Periksa kartu atau hubungi petugas sarpras.'));
    }

    $aktif = 0;
    $a = mysqli_prepare($koneksi, "SELECT COUNT(*) FROM transactions WHERE user_id = ? AND status = 'Dipinjam'");
    mysqli_stmt_bind_param($a, 'i', $user['id']);
    mysqli_stmt_execute($a);
    $aktif = (int) mysqli_fetch_row(mysqli_stmt_get_result($a))[0];

    $terlambat = 0;
    $b = mysqli_prepare($koneksi,
        "SELECT COUNT(*) FROM transactions
         WHERE user_id = ? AND status = 'Dipinjam'
           AND jatuh_tempo IS NOT NULL AND jatuh_tempo < NOW()");
    mysqli_stmt_bind_param($b, 'i', $user['id']);
    mysqli_stmt_execute($b);
    $terlambat = (int) mysqli_fetch_row(mysqli_stmt_get_result($b))[0];

    $sub = ($user['jenis'] === 'Siswa') ? $user['nama_kelas'] : $user['jabatan'];

    json_out(array('ok' => true, 'member' => array(
        'id'         => (int) $user['id'],
        'kode_kartu' => $user['kode_kartu'],
        'nama'       => $user['nama'],
        'identitas'  => $user['identitas'],
        'jenis'      => $user['jenis'],
        'sub'        => $sub,
        'aktif'      => $aktif,
        'terlambat'  => $terlambat,
    )));
}

/* ============================================================
 * 2. VALIDASI BARANG (items + ruangan, dengan scope)
 * ============================================================ */
if ($tipe === 'barang') {
    if ($kode === '') {
        json_out(array('ok' => false, 'pesan' => 'Kode barang kosong. Silakan scan barang.'));
    }

    $stmt = mysqli_prepare($koneksi,
        "SELECT i.id, i.kode_barang, i.nama_barang, i.kategori, i.status, i.kondisi, i.bisa_dipinjam, i.ruangan_id,
                r.kode AS kode_ruangan, r.nama AS nama_ruangan
         FROM items i
         LEFT JOIN ruangan r ON r.id = i.ruangan_id
         WHERE i.kode_barang = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $kode);
    mysqli_stmt_execute($stmt);
    $barang = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$barang) {
        json_out(array('ok' => false, 'pesan' => 'Kode barang tidak terdaftar di inventaris!'));
    }

    /* Scope ruangan untuk kabeng/toolman */
    $ids = scope_ruangan_ids();
    if (count($ids) > 0 && !in_array((int) $barang['ruangan_id'], $ids, true)) {
        json_out(array('ok' => false, 'pesan' => 'Barang ini berada di luar ruangan yang Anda ampu.'));
    }

    /* Transaksi aktif bila barang sedang dipinjam */
    $trx = null;
    if ($barang['status'] === 'Dipinjam') {
        $stmt2 = mysqli_prepare($koneksi,
            "SELECT t.id, t.kode_transaksi, t.waktu_pinjam, t.jatuh_tempo, u.nama
             FROM transactions t
             JOIN transaction_details td ON td.transaction_id = t.id
             JOIN users u ON u.id = t.user_id
             WHERE t.status = 'Dipinjam' AND td.item_id = ?
             ORDER BY t.waktu_pinjam DESC LIMIT 1");
        mysqli_stmt_bind_param($stmt2, 'i', $barang['id']);
        mysqli_stmt_execute($stmt2);
        $row2 = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
        if ($row2) {
            $trx = array(
                'id'             => (int) $row2['id'],
                'kode_transaksi' => $row2['kode_transaksi'],
                'nama'           => $row2['nama'],
                'waktu_pinjam'   => $row2['waktu_pinjam'],
                'jatuh_tempo'    => $row2['jatuh_tempo'],
            );
        }
    }

    $ruanganTampil = trim((string) $barang['kode_ruangan'] . ($barang['nama_ruangan'] !== null && $barang['nama_ruangan'] !== '' ? ' - ' . $barang['nama_ruangan'] : ''));
    if ($ruanganTampil === '') { $ruanganTampil = '-'; }

    json_out(array('ok' => true, 'barang' => array(
        'id'             => (int) $barang['id'],
        'kode_barang'    => $barang['kode_barang'],
        'nama_barang'    => $barang['nama_barang'],
        'kategori'       => $barang['kategori'],
        'ruangan'        => $ruanganTampil,
        'kondisi'        => $barang['kondisi'],
        'status'         => $barang['status'],
        'bisa_dipinjam'  => (int) $barang['bisa_dipinjam'],
        'transaksi_aktif'=> $trx,
    )));
}

json_out(array('ok' => false, 'pesan' => 'Permintaan tidak valid.'));
