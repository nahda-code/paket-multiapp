<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - api/uks_scan.php
 * API SCAN KARTU PERINGATAN MEDIS (dipakai admin/uks_scan.php).
 *
 * GET / POST  kode=...  (kode kartu barcode warga sekolah)
 * Jawaban JSON:
 *   { ok:true,  user:{ nama, kode_kartu, jenis, sub, foto,
 *                      gol_darah, penyakit, alergi, darurat_nama,
 *                      darurat_no, no_wa, kontak_tel, kontak_wa },
 *               riwayat:[ {tanggal, keluhan, tindakan, status_akhir} x5 ] }
 *   { ok:false, pesan:'Kartu tidak dikenali' }
 *
 * Wajib login STAFF (sesi admin) karena berisi data medis pribadi.
 * ============================================================ */
session_start();

if (!isset($_SESSION['admin_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => false, 'pesan' => 'Sesi berakhir. Muat ulang halaman lalu login kembali.'));
    exit;
}

require_once __DIR__ . '/../../koneksi.php';

/* ---------- Ambil kode kartu (GET atau POST) ---------- */
$kode = isset($_REQUEST['kode']) ? trim((string) $_REQUEST['kode']) : '';
if ($kode === '') {
    json_out(array('ok' => false, 'pesan' => 'Kode kartu kosong. Tembak kartu ke alat scan atau ketik kode lalu Enter.'));
}

/* ---------- Cari warga sekolah berdasar kode kartu ---------- */
$stmt = mysqli_prepare($koneksi,
    "SELECT u.id, u.kode_kartu, u.nama, u.jenis, u.jabatan, u.foto, u.gol_darah,
            u.penyakit, u.alergi, u.darurat_nama, u.darurat_no, u.no_wa,
            k.nama AS kelas_nama
     FROM users u
     LEFT JOIN kelas k ON k.id = u.kelas_id
     WHERE u.kode_kartu = ?
     LIMIT 1");
if (!$stmt) {
    json_out(array('ok' => false, 'pesan' => 'Kesalahan server (query gagal).'));
}
mysqli_stmt_bind_param($stmt, 's', $kode);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$user) {
    json_out(array('ok' => false, 'pesan' => 'Kartu tidak dikenali'));
}

/* ---------- Sub identitas: kelas (siswa) / jabatan (guru-staf) ---------- */
if ($user['jenis'] === 'Siswa') {
    $sub = ($user['kelas_nama'] !== null && $user['kelas_nama'] !== '') ? $user['kelas_nama'] : '-';
} else {
    $sub = ($user['jabatan'] !== null && $user['jabatan'] !== '') ? $user['jabatan'] : '-';
}

/* ---------- Kontak darurat (fallback no_wa) ---------- */
$kontak = ($user['darurat_no'] !== null && $user['darurat_no'] !== '') ? $user['darurat_no'] : $user['no_wa'];
if ($kontak === null) { $kontak = ''; }

/* ---------- Riwayat 5 kunjungan UKS terakhir ---------- */
$riwayat = array();
$stmtR = mysqli_prepare($koneksi,
    "SELECT tanggal, keluhan, tindakan, status_akhir
     FROM bkuks_uks
     WHERE user_id = ?
     ORDER BY tanggal DESC, jam DESC
     LIMIT 5");
if ($stmtR) {
    mysqli_stmt_bind_param($stmtR, 'i', $user['id']);
    mysqli_stmt_execute($stmtR);
    $resR = mysqli_stmt_get_result($stmtR);
    while ($row = mysqli_fetch_assoc($resR)) {
        $riwayat[] = $row;
    }
}

json_out(array(
    'ok' => true,
    'user' => array(
        'id'           => (int) $user['id'],
        'nama'         => $user['nama'],
        'kode_kartu'   => $user['kode_kartu'],
        'jenis'        => $user['jenis'],
        'sub'          => $sub,
        'foto'         => $user['foto'],
        'gol_darah'    => $user['gol_darah'],
        'penyakit'     => $user['penyakit'],
        'alergi'       => $user['alergi'],
        'darurat_nama' => $user['darurat_nama'],
        'darurat_no'   => $user['darurat_no'],
        'no_wa'        => $user['no_wa'],
        'kontak_tel'   => $kontak,
        'kontak_wa'    => nomor_wa($kontak),
    ),
    'riwayat' => $riwayat,
));
