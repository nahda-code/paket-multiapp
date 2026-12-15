<?php
/* ============================================================
 * LAPOR KEJADIAN SISWA - api/lookup.php
 * Pencarian warga sekolah untuk halaman lapor_kejadian.php.
 * DUA MODE:
 *   1. GET kode=...   -> cari KODE KARTU persis, lalu NISN/NIS
 *      (kolom identitas), lalu (fallback) NAMA mirip.
 *      - Ketemu 1   -> { ok:true, id, nama, kode_kartu, ... }
 *      - Ketemu >1  -> { ok:true, banyak:true, kandidat:[...] }
 *        (fallback nama menghasilkan beberapa kandidat supaya
 *         pelapor memilih siswa yang dimaksud)
 *   2. GET nama=...   -> SUGGESTION saat mengetik NAMA siswa
 *      (khusus jenis 'Siswa', maksimal 8 baris, urut nama)
 *      -> { ok:true, banyak:true, kandidat:[...] }
 *
 * Alasan: siswa BISA TIDAK MEMBAWA KARTU PELAJAR, jadi pelapor
 * harus bisa mengetik NISN/NIS atau NAMA siswa langsung.
 * Respons kandidat membawa semua kolom yang sama dengan hasil
 * tunggal sehingga JS bisa langsung mengisi form tanpa request
 * kedua.
 * ============================================================ */
require_once __DIR__ . '/../../koneksi.php';

/* ---------- Bentuk satu baris kandidat ---------- */
function lookup_baris($w) {
    $sub = ($w['kelas_nama'] !== null && $w['kelas_nama'] !== '') ? $w['kelas_nama']
         : (($w['jabatan'] !== null && $w['jabatan'] !== '') ? $w['jabatan'] : $w['jenis']);
    return array(
        'id'               => (int) $w['id'],
        'nama'             => $w['nama'],
        'kode_kartu'       => $w['kode_kartu'],
        'identitas'        => ($w['identitas'] !== null) ? $w['identitas'] : '',
        'jenis'            => $w['jenis'],
        'sub'              => $sub,
        'foto'             => $w['foto'],
        'poin_pelanggaran' => (int) $w['poin_pelanggaran'],
        'poin_prestasi'    => (int) $w['poin_prestasi'],
        'counseling_flag'  => (int) $w['counseling_flag'],
    );
}

/* ---------- Query dasar (dipakai bersama) ---------- */
function lookup_query($koneksi, $where, $param_tipe, $param_nilai, $limit) {
    $sql = "SELECT u.id, u.nama, u.kode_kartu, u.identitas, u.jenis, u.jabatan, u.foto,
                   u.poin_pelanggaran, u.poin_prestasi, u.counseling_flag, k.nama AS kelas_nama
            FROM users u
            LEFT JOIN kelas k ON k.id = u.kelas_id
            WHERE $where
            ORDER BY u.nama ASC
            LIMIT $limit";
    $stmt = mysqli_prepare($koneksi, $sql);
    if (!$stmt) { return array(); }
    if ($param_tipe !== '') {
        mysqli_stmt_bind_param($stmt, $param_tipe, ...$param_nilai);
    }
    mysqli_stmt_execute($stmt);
    $hasil = array();
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) { $hasil[] = $r; }
    mysqli_stmt_close($stmt);
    return $hasil;
}

/* ============================================================
 * MODE 2: SUGGESTION NAMA (saat pelapor mengetik nama siswa)
 * ============================================================ */
$namaCari = isset($_GET['nama']) ? trim((string) $_GET['nama']) : '';
if ($namaCari !== '') {
    if (mb_strlen($namaCari) < 3) {
        json_out(array('ok' => true, 'banyak' => true, 'kandidat' => array()));
    }
    $like = '%' . $namaCari . '%';
    $baris = lookup_query($koneksi,
        "u.jenis = 'Siswa' AND u.status_aktif = 'aktif' AND u.nama LIKE ?",
        's', array($like), 8);
    $kandidat = array();
    foreach ($baris as $w) { $kandidat[] = lookup_baris($w); }
    json_out(array('ok' => true, 'banyak' => true, 'kandidat' => $kandidat));
}

/* ============================================================
 * MODE 1: KODE KARTU / NISN (scan alat, ketik kode, ketik NISN)
 * ============================================================ */
$kode = isset($_GET['kode']) ? trim((string) $_GET['kode']) : '';
if ($kode === '') {
    json_out(array('ok' => false, 'pesan' => 'Kode kartu kosong. Isi kode kartu, NISN/NIS, atau nama siswa.'));
}

/* 1a. Kode kartu PERSIS (scan barcode) */
$baris = lookup_query($koneksi, "u.kode_kartu = ?", 's', array($kode), 2);
if (count($baris) === 1) {
    json_out(lookup_baris($baris[0]) + array('ok' => true));
}

/* 1b. NISN / NIS persis (kolom identitas) */
if (count($baris) === 0) {
    $baris = lookup_query($koneksi, "u.identitas = ?", 's', array($kode), 2);
    if (count($baris) === 1) {
        json_out(lookup_baris($baris[0]) + array('ok' => true));
    }
}

/* 1c. Fallback: NAMA mirip (siswa tidak membawa kartu) */
if (count($baris) === 0) {
    $like = '%' . $kode . '%';
    $baris = lookup_query($koneksi,
        "u.jenis = 'Siswa' AND u.status_aktif = 'aktif' AND u.nama LIKE ?",
        's', array($like), 8);
}

if (count($baris) === 0) {
    json_out(array(
        'ok'    => false,
        'pesan' => 'Tidak ditemukan. Pastikan kode kartu / NISN benar, atau ketik NAMA siswa lalu pilih dari daftar.',
    ));
}

if (count($baris) > 1) {
    /* Beberapa nama cocok -> minta pelapor memilih */
    $kandidat = array();
    foreach ($baris as $w) { $kandidat[] = lookup_baris($w); }
    json_out(array('ok' => true, 'banyak' => true, 'kandidat' => $kandidat));
}

json_out(lookup_baris($baris[0]) + array('ok' => true));
