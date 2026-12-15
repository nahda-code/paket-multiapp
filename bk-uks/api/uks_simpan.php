<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - api/uks_simpan.php
 * API SIMPAN LOG KUNJUNGAN UKS (dipanggil dari uks_scan.php /
 * integrasi lain). Wajib login STAFF (sesi admin).
 *
 * POST: user_id, keluhan, suhu, tensi, tindakan, obat_id,
 *       jumlah_obat, status_akhir
 * Jawaban JSON:
 *   { ok:true,  wa:true|false }   wa = WA orang tua terkirim?
 *   { ok:false, pesan:'...' }
 *
 * Efek samping:
 *   - Stok obat otomatis berkurang bila dipakai (ditolak bila
 *     stok kurang: { ok:false, pesan:'Stok obat tidak cukup' })
 *   - Bila status_akhir Dipulangkan / Dirujuk:
 *       presensi_log hari ini di-upsert menjadi status S sumber
 *       UKS (jam datang TIDAK ditimpa) + WA pemberitahuan dikirim
 *       ke orang tua (fallback kontak darurat).
 * ============================================================ */
session_start();

if (!isset($_SESSION['admin_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => false, 'pesan' => 'Sesi berakhir. Muat ulang halaman lalu login kembali.'));
    exit;
}

require_once __DIR__ . '/../../koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(array('ok' => false, 'pesan' => 'Metode wajib POST.'));
}

$admin_id     = (int) $_SESSION['admin_id'];
$user_id      = isset($_POST['user_id'])      ? (int) $_POST['user_id']            : 0;
$keluhan      = isset($_POST['keluhan'])      ? trim((string) $_POST['keluhan'])   : '';
$suhu_raw     = isset($_POST['suhu'])         ? trim((string) $_POST['suhu'])      : '';
$tensi        = isset($_POST['tensi'])        ? trim((string) $_POST['tensi'])     : '';
$tindakan     = isset($_POST['tindakan'])     ? trim((string) $_POST['tindakan'])  : '';
$obat_id      = isset($_POST['obat_id'])      ? (int) $_POST['obat_id']            : 0;
$jumlah       = isset($_POST['jumlah_obat'])  ? (float) $_POST['jumlah_obat']      : 0;
$status_akhir = isset($_POST['status_akhir']) ? trim((string) $_POST['status_akhir']) : 'Kembali ke Kelas';

$daftar_status = array('Kembali ke Kelas', 'Istirahat di UKS', 'Dipulangkan', 'Dirujuk');
if (!in_array($status_akhir, $daftar_status, true)) { $status_akhir = 'Kembali ke Kelas'; }

$suhu = null;
if ($suhu_raw !== '' && is_numeric($suhu_raw)) { $suhu = (float) $suhu_raw; }

/* ---------- Validasi warga sekolah ---------- */
$stmt = mysqli_prepare($koneksi, "SELECT id FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
    json_out(array('ok' => false, 'pesan' => 'Warga sekolah tidak ditemukan.'));
}

/* ---------- Obat: cek stok lalu potong ---------- */
if ($obat_id > 0 && $jumlah > 0) {
    $stmtO = mysqli_prepare($koneksi, "SELECT stok FROM bkuks_obat WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtO, 'i', $obat_id);
    mysqli_stmt_execute($stmtO);
    $obat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtO));

    if (!$obat) {
        $obat_id = 0;
        $jumlah  = 0;
    } elseif ((float) $obat['stok'] < $jumlah) {
        json_out(array('ok' => false, 'pesan' => 'Stok obat tidak cukup'));
    } else {
        $upd = mysqli_prepare($koneksi, "UPDATE bkuks_obat SET stok = stok - ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, 'di', $jumlah, $obat_id);
        mysqli_stmt_execute($upd);
    }
} else {
    $obat_id = 0;
    $jumlah  = 0;
}

/* ---------- Simpan kunjungan ---------- */
$obatSimpan    = ($obat_id > 0) ? $obat_id : null;
$jam_kunjungan = date('H:i');

$ins = mysqli_prepare($koneksi,
    "INSERT INTO bkuks_uks (user_id, tanggal, jam, keluhan, suhu, tensi, tindakan, obat_id, jumlah_obat, status_akhir, admin_id)
     VALUES (?, CURDATE(), CURTIME(), ?, ?, ?, ?, ?, ?, ?, ?)");
mysqli_stmt_bind_param($ins, 'isdssidsi', $user_id, $keluhan, $suhu, $tensi, $tindakan, $obatSimpan, $jumlah, $status_akhir, $admin_id);
if (!mysqli_stmt_execute($ins)) {
    json_out(array('ok' => false, 'pesan' => 'Gagal menyimpan kunjungan UKS.'));
}

/* ---------- Sinkron absensi + WA bila Dipulangkan / Dirujuk ---------- */
$wa_terkirim = false;
if ($status_akhir === 'Dipulangkan' || $status_akhir === 'Dirujuk') {

    /* Upsert presensi hari ini: status S (sakit), sumber UKS.
       Jam datang sengaja TIDAK disentuh agar tidak tertimpa. */
    $up = mysqli_prepare($koneksi,
        "INSERT INTO presensi_log (user_id, tanggal, status_harian, sumber)
         VALUES (?, CURDATE(), 'S', 'UKS')
         ON DUPLICATE KEY UPDATE status_harian = 'S', sumber = 'UKS'");
    mysqli_stmt_bind_param($up, 'i', $user_id);
    mysqli_stmt_execute($up);

    /* WA pemberitahuan ke orang tua (fallback kontak darurat) */
    $stmtN = mysqli_prepare($koneksi,
        "SELECT u.nama, u.no_wa, u.darurat_no, k.nama AS kelas_nama
         FROM users u
         LEFT JOIN kelas k ON k.id = u.kelas_id
         WHERE u.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtN, 'i', $user_id);
    mysqli_stmt_execute($stmtN);
    $dataN = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtN));

    if ($dataN) {
        $kelasNama = ($dataN['kelas_nama'] !== null && $dataN['kelas_nama'] !== '') ? $dataN['kelas_nama'] : '-';
        $tujuan    = ($dataN['no_wa'] !== null && $dataN['no_wa'] !== '') ? $dataN['no_wa'] : $dataN['darurat_no'];
        $ketStatus = ($status_akhir === 'Dipulangkan') ? 'Dipulangkan karena sakit' : 'Dirujuk ke fasilitas kesehatan';
        $pesanWa   = "*PEMBERITAHUAN UKS*\n"
                   . get_setting('nama_sekolah', 'Sekolah Nusantara') . "\n\n"
                   . 'Ananda ' . $dataN['nama'] . ' (' . $kelasNama . ') tercatat ' . $ketStatus . ' dari ruang UKS pukul ' . $jam_kunjungan . ".\n"
                   . 'Keluhan: ' . ($keluhan !== '' ? $keluhan : '-') . ".\n"
                   . "Mohon pendampingan. Terima kasih.\n\n"
                   . "Petugas UKS";

        $gagalWa = '';
        $wa_terkirim = (bool) kirim_wa_gateway(nomor_wa($tujuan), $pesanWa, $gagalWa);
    }
}

json_out(array('ok' => true, 'wa' => $wa_terkirim));
