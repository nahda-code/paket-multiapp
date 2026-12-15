<?php
/* ============================================================
 * E-SARPRAS - api/cek_jatuh_tempo.php
 * Endpoint PENGINGAT WA OTOMATIS untuk penjadwal (cron Linux /
 * Task Scheduler Windows) DAN bisa dipanggil dashboard admin.
 *
 * Fungsi: memeriksa transaksi yang masih Dipinjam dan sudah
 * melewati jatuh tempo, lalu:
 *   1. Bila WA Gateway diisi di menu Pengaturan + notifikasi
 *      otomatis aktif -> pengingat dikirim langsung (otomatis).
 *   2. Bila tanpa gateway -> transaksi masuk antrean tombol
 *      "Ingatkan WA" di dashboard/laporan (pesan siap kirim).
 *
 * Keamanan: wajib mengirim ?token=... yang sama dengan pengaturan
 * cron_token (lihat/diubah di menu Pengaturan), ATAU sudah login
 * sebagai petugas (session admin) - dipakai polokan dashboard.
 *
 * Contoh cron tiap 30 menit:
 *   (tiap-30-menit) wget -qO- "http://localhost/paket-multiapp/sarpras/api/cek_jatuh_tempo.php?token=portal-cron" > /dev/null
 * ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
session_start();

require_once __DIR__ . '/../../koneksi.php';

/* ---------- Otorisasi: token cron ATAU session petugas ---------- */
$token_diberikan = isset($_GET['token']) ? trim($_GET['token']) : '';
$token_benar     = get_setting('cron_token', 'portal-cron');
$admin_login     = isset($_SESSION['admin_id']);

if (!$admin_login && ($token_diberikan === '' || !hash_equals((string) $token_benar, (string) $token_diberikan))) {
    http_response_code(403);
    echo json_encode(array(
        'ok'    => false,
        'pesan' => 'Akses ditolak. Kirim ?token=<cron_token> yang benar (lihat menu Pengaturan) atau login sebagai petugas.',
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- Jalankan pemeriksaan & pengiriman ---------- */
$hasil = proses_notifikasi_terlambat(true);

/* ---------- Ringkasan antrean yang masih menunggu (tanpa gateway) ---------- */
$antrean = mysqli_query($koneksi,
    "SELECT t.id, t.kode_transaksi, t.jatuh_tempo, u.nama, u.no_wa
     FROM transactions t
     JOIN users u ON u.id = t.user_id
     WHERE t.status = 'Dipinjam' AND t.jatuh_tempo IS NOT NULL AND t.jatuh_tempo < NOW() AND t.notifikasi_wa = 0
     ORDER BY t.jatuh_tempo ASC");

$daftar_antrean = array();
if ($antrean) {
    while ($row = mysqli_fetch_assoc($antrean)) {
        $daftar_antrean[] = array(
            'id'             => (int) $row['id'],
            'kode_transaksi' => $row['kode_transaksi'],
            'nama'           => $row['nama'],
            'no_wa_ada'      => (nomor_wa($row['no_wa']) !== ''),
            'jatuh_tempo'    => $row['jatuh_tempo'],
        );
    }
}

echo json_encode(array(
    'ok'              => true,
    'waktu_cek'       => date('d-m-Y H:i:s'),
    'gateway_aktif'   => (bool) $hasil['gateway_aktif'],
    'otomatis_aktif'  => (get_setting('notifikasi_otomatis', '1') === '1'),
    'total_terlambat' => (int) $hasil['terlambat'],
    'terkirim'        => (int) $hasil['terkirim'],
    'menunggu'        => count($daftar_antrean),
    'pesan_gagal'     => $hasil['pesan_gagal'],
    'daftar_menunggu' => $daftar_antrean,
), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
