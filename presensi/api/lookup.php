<?php
/* ============================================================
 * E-PRESENSI - api/lookup.php
 * Pencarian warga sekolah untuk panel Pencatatan Poin (poin_log.php)
 * dan Lapor Kejadian (lapor_kejadian.php) di admin presensi.
 * DUA MODE:
 *   1. GET kode=...   -> cari KODE KARTU persis, lalu NISN/NIS
 *      (kolom identitas), lalu (fallback) NAMA mirip.
 *      - Ketemu 1   -> { ok:true, id, nama, kode_kartu, ... }
 *      - Ketemu >1  -> { ok:true, banyak:true, kandidat:[...] }
 *        (siswa tidak membawa kartu: ketik namanya, pilih dari
 *         daftar kandidat supaya tidak salah orang)
 *   2. GET nama=...   -> SUGGESTION saat mengetik NAMA siswa
 *      (khusus jenis 'Siswa', maksimal 8 baris, urut nama)
 *      -> { ok:true, banyak:true, kandidat:[...] }
 * Respons kandidat membawa semua kolom yang sama dengan hasil
 * tunggal sehingga JS bisa langsung menampilkan kartu tanpa
 * request kedua.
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
 * MODE 2: SUGGESTION NAMA (saat petugas mengetik nama siswa)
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
 * MODE 1: KODE KARTU / NISN / NAMA (scan, ketik kode, ketik nama)
 * ============================================================ */
$kode = isset($_GET['kode']) ? trim((string) $_GET['kode']) : '';
if ($kode === '') {
    json_out(array('ok' => false, 'pesan' => 'Kode kartu kosong. Scan kartu, atau ketik NISN/NIS, atau ketik nama siswa.'));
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
        'pesan' => 'Tidak ditemukan. Scan kode kartu, atau ketik NISN/NIS, atau ketik NAMA siswa lalu pilih dari daftar.',
    ));
}

if (count($baris) > 1) {
    /* Beberapa nama cocok -> minta memilih dari daftar */
    $kandidat = array();
    foreach ($baris as $w) { $kandidat[] = lookup_baris($w); }
    json_out(array('ok' => true, 'banyak' => true, 'kandidat' => $kandidat));
}

json_out(lookup_baris($baris[0]) + array('ok' => true));
