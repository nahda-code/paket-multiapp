<?php
/* ============================================================
 * PORTAL APLIKASI SEKOLAH - index.php (LANDING PAGE)
 * ------------------------------------------------------------
 * SATU FILE PINTU MASUK berbentuk landing page modern:
 * navbar kaca, hero animasi (partikel + teks gradien + mockup
 * HP kiosk), statistik live dengan animasi hitung, marquee
 * fitur, kartu 5 aplikasi (muncul berurutan saat scroll),
 * fitur unggulan, alur pemasangan, catatan penting, footer.
 *
 * Struktur folder (satu folder induk berisi index + app):
 *
 *   htdocs/
 *     paket-multiapp/          <- folder induk (nama bebas)
 *       index.php              <- FILE INI (PORTAL / LANDING)
 *       database.sql           <- import sekali untuk semua app
 *       BACA-INI-DULU.md       <- panduan
 *       presensi/              <- 1. E-Presensi & Kedisiplinan
 *       siakad/                <- 2. SIAKAD & Monitoring Capaian
 *       perpustakaan/          <- 3. E-Perpustakaan
 *       sarpras/               <- 4. Sarpras, Inventaris & Lab
 *       bk-uks/                <- 5. E-Konseling (BK) & UKS
 *
 * Cara menambah aplikasi baru: buat folder baru di samping folder
 * aplikasi lain (mis. folder "ekskul/"), muat file koneksi.php pusat
 * di folder induk ini (SATU file koneksi untuk semua aplikasi) dan
 * tambahkan satu entri identitas pada $APP_DAFTAR, lalu tambahkan
 * satu blok pada $APPS_PORTAL di bawah ini.
 *
 * Statistik live dibaca langsung dari db_sarpras. Bila database
 * belum diimpor, portal TETAP TERBUKA normal - angka kosong dan
 * muncul petunjuk import.
 * ============================================================ */

/* ---------- Koneksi database (SATU FILE KONEKSI: koneksi.php) ---------- */
$KONEK_LEMBUT = true;   /* portal tetap terbuka walau database belum diimpor */
require_once __DIR__ . '/koneksi.php';
$portal_koneksi = $koneksi;
$portal_db_siap = ($portal_koneksi instanceof mysqli);

/* ============================================================
 * SESI LOGIN UNTUK MENU CEPAT (sadar-sesi):
 *   - Kartu Menu Cepat menyesuaikan tujuan & keterangan sesuai
 *     status pengunjung (sudah/belum login + perannya).
 *   - Sudah login & peran diizinkan -> klik = LANGSUNG halaman.
 *   - Belum login / siswa / wali   -> klik = halaman LOGIN aplikasi
 *     terkait, setelah login otomatis dilanjutkan.
 * ============================================================ */
session_start();
$portal_peran = isset($_SESSION['admin_role']) ? (string) $_SESSION['admin_role'] : '';
$portal_login = isset($_SESSION['admin_id']) && $portal_peran !== '';

/* Daftar peran (harus sama dengan $APP['roles'] tiap aplikasi) */
$portal_peran_lapor    = array('kesiswaan', 'piket', 'kurikulum', 'guru', 'pustakawan', 'sarpras', 'kabeng', 'toolman', 'bk', 'uks');
$portal_peran_dapodik  = array('kesiswaan', 'kurikulum');
$portal_peran_presensi = array('kesiswaan', 'piket', 'guru', 'kurikulum');
$portal_boleh_lapor    = $portal_login && ($portal_peran === 'admin' || in_array($portal_peran, $portal_peran_lapor, true));
$portal_boleh_dapodik  = $portal_login && ($portal_peran === 'admin' || in_array($portal_peran, $portal_peran_dapodik, true));
$portal_boleh_presensi = $portal_login && ($portal_peran === 'admin' || in_array($portal_peran, $portal_peran_presensi, true));

$stat = array('warga' => 0, 'guru' => 0, 'aset' => 0, 'buku' => 0, 'pinjaman' => 0, 'sesibk' => 0, 'wali' => 0, 'wali_anak' => 0);
$nama_sekolah_portal = 'Sekolah Nusantara';
$logo_sekolah_portal = '';
$alamat_sekolah_portal = '';
$motto_sekolah_portal = '';
if ($portal_db_siap) {
    mysqli_set_charset($portal_koneksi, 'utf8mb4');
    $q = @mysqli_query($portal_koneksi, "SELECT SUM(jenis='Siswa') AS s, SUM(jenis<>'Siswa') AS g FROM users");
    if ($q) { $r = mysqli_fetch_assoc($q); $stat['warga'] = (int) $r['s']; $stat['guru'] = (int) $r['g']; }
    $q = @mysqli_query($portal_koneksi, "SELECT COUNT(*) AS c FROM items");
    if ($q) { $stat['aset'] = (int) mysqli_fetch_assoc($q)['c']; }
    $q = @mysqli_query($portal_koneksi, "SELECT COUNT(*) AS c FROM perpus_buku");
    if ($q) { $stat['buku'] = (int) mysqli_fetch_assoc($q)['c']; }
    $q = @mysqli_query($portal_koneksi, "SELECT COUNT(*) AS c FROM transactions WHERE status='Dipinjam'");
    if ($q) { $stat['pinjaman'] = (int) mysqli_fetch_assoc($q)['c']; }
    $q = @mysqli_query($portal_koneksi, "SELECT COUNT(*) AS c FROM bkuks_sesi WHERE status='Menunggu'");
    if ($q) { $stat['sesibk'] = (int) mysqli_fetch_assoc($q)['c']; }
    $q = @mysqli_query($portal_koneksi, "SELECT COUNT(*) AS c FROM wali");
    if ($q) { $stat['wali'] = (int) mysqli_fetch_assoc($q)['c']; }
    $q = @mysqli_query($portal_koneksi, "SELECT COUNT(*) AS c FROM wali_anak");
    if ($q) { $stat['wali_anak'] = (int) mysqli_fetch_assoc($q)['c']; }
    $q = @mysqli_query($portal_koneksi, "SELECT setting_value FROM settings WHERE setting_key = 'nama_sekolah' LIMIT 1");
    if ($q) { $r = mysqli_fetch_assoc($q); if ($r && $r['setting_value'] !== '') { $nama_sekolah_portal = $r['setting_value']; } }
    $q = @mysqli_query($portal_koneksi, "SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('sekolah_logo','sekolah_alamat','sekolah_motto')");
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            if ($r['setting_value'] === '') { continue; }
            if ($r['setting_key'] === 'sekolah_logo')   { $logo_sekolah_portal = $r['setting_value']; }
            if ($r['setting_key'] === 'sekolah_alamat') { $alamat_sekolah_portal = $r['setting_value']; }
            if ($r['setting_key'] === 'sekolah_motto')  { $motto_sekolah_portal = $r['setting_value']; }
        }
    }
}

/* Daftar aplikasi pada portal (tambah aplikasi baru = tambah baris di sini) */
$APPS_PORTAL = array(
    array(
        'folder' => 'presensi', 'nama' => 'E-PRESENSI & KEDISIPLINAN',
        'sub' => 'Kehadiran Gerbang & Poin Siswa',
        'pengelola' => 'Admin Kesiswaan & Guru Piket',
        'warna1' => '#10B981', 'warna2' => '#059669',
        'ikon' => 'scan-line',
        'deskripsi' => 'Absensi scan kartu Code128 di kiosk gerbang (tepat waktu/terlambat), scan mobile via kamera HP, catatan S/I/A wali kelas, poin pelanggaran & prestasi dengan early warning BK, kartu pelajar CR80, dan portal orang tua multi-anak.',
        'fitur' => array('Kiosk Gerbang', 'Poin & Early Warning', 'Kartu CR80', 'Portal Wali'),
        'tombol_utama' => array('label' => 'Masuk Panel Admin', 'href' => 'presensi/admin/', 'ikon' => 'log-in'),
        'tombol_kedua' => array('label' => 'Layar Kiosk', 'href' => 'presensi/', 'ikon' => 'monitor-play'),
    ),
    array(
        'folder' => 'siakad', 'nama' => 'SIAKAD & MONITORING CAPAIAN',
        'sub' => 'Jadwal, Jurnal & Penilaian',
        'pengelola' => 'Waka Kurikulum & Guru',
        'warna1' => '#8B5CF6', 'warna2' => '#7C3AED',
        'ikon' => 'book-open',
        'deskripsi' => 'Generator jadwal pelajaran otomatis 100% bebas bentrok (slot JP, blokir guru, block period praktik, anti-bentrok lab), jurnal mengajar tersinkron absensi, bank CP/TP, penilaian BB-MB-BSH-SB, deskripsi e-Rapor otomatis, dan portofolio karya siswa.',
        'fitur' => array('Auto-Timetable', 'Jurnal KBM', 'CP/TP & BB-SB', 'Deskripsi e-Rapor'),
        'tombol_utama' => array('label' => 'Masuk Panel Admin', 'href' => 'siakad/admin/', 'ikon' => 'log-in'),
        'tombol_kedua' => array('label' => '', 'href' => '', 'ikon' => ''),
    ),
    array(
        'folder' => 'perpustakaan', 'nama' => 'E-PERPUSTAKAAN / E-LIBRARY',
        'sub' => 'Katalog, Sirkulasi & E-Book',
        'pengelola' => 'Pustakawan',
        'warna1' => '#F59E0B', 'warna2' => '#D97706',
        'ikon' => 'library',
        'deskripsi' => 'Katalog buku fisik & e-book (OPAC publik), sirkulasi peminjaman kilat <5 detik dengan scan kartu + barcode buku, stiker label 40x20 mm, buku tamu digital, perpanjangan mandiri via HP, dan surat bebas pustaka bernomor.',
        'fitur' => array('OPAC Publik', 'Sirkulasi Kilat', 'Stiker Barcode', 'Surat Bebas'),
        'tombol_utama' => array('label' => 'Masuk Panel Admin', 'href' => 'perpustakaan/admin/', 'ikon' => 'log-in'),
        'tombol_kedua' => array('label' => 'Katalog Publik', 'href' => 'perpustakaan/', 'ikon' => 'globe'),
    ),
    array(
        'folder' => 'sarpras', 'nama' => 'SARPRAS, INVENTARIS & LAB',
        'sub' => 'Aset, Peminjaman & Tiket Kerusakan',
        'pengelola' => 'Waka Sarpras, Kabeng & Toolman',
        'warna1' => '#06B6D4', 'warna2' => '#0891B2',
        'ikon' => 'boxes',
        'deskripsi' => 'Aset inventaris per ruangan & lab dengan hak akses kabeng/toolman terkunci per lab, PC spec tracking + riwayat servis, bahan habis pakai, peminjaman scan PANDA + pengingat WA otomatis, booking ruangan anti-bentrok, tiket kerusakan via HP, stiker mini 3x1,5 cm, KIR, dan audit stock opname.',
        'fitur' => array('Scan PANDA + WA', 'PC Spec & Servis', 'Booking & Tiket', 'Stiker & KIR'),
        'tombol_utama' => array('label' => 'Masuk Panel Admin', 'href' => 'sarpras/admin/', 'ikon' => 'log-in'),
        'tombol_kedua' => array('label' => 'Katalog Publik', 'href' => 'sarpras/', 'ikon' => 'store'),
    ),
    array(
        'folder' => 'orangtua', 'nama' => 'PORTAL ORANG TUA',
        'sub' => 'Pencapaian Anak, Kehadiran & Kedisiplinan',
        'pengelola' => 'Orang Tua / Wali Siswa',
        'warna1' => '#14B8A6', 'warna2' => '#0D9488',
        'ikon' => 'heart-handshake',
        'deskripsi' => 'Portal khusus orang tua: pantau kemampuan yang sudah dikuasai anak per mata pelajaran (deskripsi capaian — tanpa angka nilai), kehadiran bulanan, poin kedisiplinan beserta tahap tindak lanjut sekolah, portofolio karya, peminjaman perpustakaan, catatan wali kelas, serta laporan pencapaian siap cetak dengan kop sekolah.',
        'fitur' => array('Capaian Tanpa Nilai', 'Kehadiran Anak', 'Tahap BK & WA', 'Laporan Siap Cetak'),
        'tombol_utama' => array('label' => 'Masuk Portal Orang Tua', 'href' => 'orangtua/', 'ikon' => 'log-in'),
        'tombol_kedua' => array('label' => 'Ajukan Izin Anak', 'href' => 'presensi/portal_ortu.php', 'ikon' => 'paper-plane'),
    ),
    array(
        'folder' => 'bk-uks', 'nama' => 'E-KONSELING (BK) & UKS',
        'sub' => 'Kesehatan, Konseling & Karier',
        'pengelola' => 'Guru BK & Petugas UKS',
        'warna1' => '#F43F5E', 'warna2' => '#E11D48',
        'ikon' => 'heart-pulse',
        'deskripsi' => 'Kartu peringatan medis <300ms saat scan (golongan darah, alergi, kontak darurat), log kunjungan UKS tersinkron ke absensi & WA ortu, stok obat dengan alert kedaluwarsa, antrean BK otomatis dari early warning, catatan kasus terenkripsi privat, booking konseling mandiri, dan surat panggilan.',
        'fitur' => array('Alert Medis', 'Sinkron Absensi', 'Catatan Privat', 'Booking BK'),
        'tombol_utama' => array('label' => 'Masuk Panel Admin', 'href' => 'bk-uks/admin/', 'ikon' => 'log-in'),
        'tombol_kedua' => array('label' => 'Booking BK Siswa', 'href' => 'bk-uks/booking.php', 'ikon' => 'calendar-plus'),
    ),
);

/* Statistik kecil per kartu */
$stat_app = array(
    'presensi'     => array(array('label' => 'Siswa', 'v' => $stat['warga']), array('label' => 'Guru & Staf', 'v' => $stat['guru'])),
    'siakad'       => array(array('label' => 'Kelas Aktif', 'v' => 0), array('label' => 'Mata Pelajaran', 'v' => 0)),
    'perpustakaan' => array(array('label' => 'Judul Buku', 'v' => $stat['buku']), array('label' => 'Sedang Dipinjam', 'v' => $stat['pinjaman'])),
    'sarpras'      => array(array('label' => 'Aset Inventaris', 'v' => $stat['aset']), array('label' => 'Sedang Dipinjam', 'v' => $stat['pinjaman'])),
    'bk-uks'       => array(array('label' => 'Antrean BK', 'v' => $stat['sesibk']), array('label' => 'Warga Sekolah', 'v' => $stat['warga'] + $stat['guru'])),
    'orangtua'     => array(array('label' => 'Akun Wali Terdaftar', 'v' => $stat['wali']), array('label' => 'Anak Terhubung', 'v' => $stat['wali_anak'])),
);
if ($portal_db_siap) {
    $q = @mysqli_query($portal_koneksi, "SELECT COUNT(*) AS c FROM kelas WHERE tahun_ajaran_id = (SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1)");
    if ($q) { $stat_app['siakad'][0]['v'] = (int) mysqli_fetch_assoc($q)['c']; }
    $q = @mysqli_query($portal_koneksi, "SELECT COUNT(*) AS c FROM siakad_mapel");
    if ($q) { $stat_app['siakad'][1]['v'] = (int) mysqli_fetch_assoc($q)['c']; }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Portal Aplikasi Sekolah - Enam Aplikasi Satu Database</title>
<meta name="description" content="Portal 6 aplikasi sekolah: E-Presensi, SIAKAD, E-Perpustakaan, Sarpras & Inventaris Lab, E-Konseling BK & UKS, dan Portal Orang Tua - satu database db_sarpras.">

<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>

<style>
  * { -webkit-tap-highlight-color: transparent; }
  html { scroll-behavior: smooth; }
  body {
    font-family: 'Plus Jakarta Sans', sans-serif;
    background: #060a14; color: #e2e8f0;
    overflow-x: hidden; min-height: 100vh;
  }

  /* ---------- Latar: kanvas partikel + blob gradien ---------- */
  #kanvas-partikel { position: fixed; inset: 0; z-index: 0; pointer-events: none; }
  .blob { position: fixed; border-radius: 9999px; filter: blur(120px); opacity: .30; z-index: 0; pointer-events: none; animation: mengapung 16s ease-in-out infinite alternate; }
  @keyframes mengapung { from { transform: translateY(-30px) scale(1); } to { transform: translateY(30px) scale(1.08); } }

  /* ---------- Kaca gelap ---------- */
  .glass-d {
    background: rgba(255,255,255,.055);
    backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255,255,255,.10);
  }
  .glass-d-terang { background: rgba(255,255,255,.10); border-color: rgba(255,255,255,.16); }

  /* ---------- Teks gradien bergerak ---------- */
  .grad-teks {
    background: linear-gradient(90deg, #34d399, #38bdf8, #a78bfa, #fb7185, #fbbf24, #34d399);
    background-size: 300% 100%;
    -webkit-background-clip: text; background-clip: text; color: transparent;
    animation: geserWarna 9s linear infinite;
  }
  @keyframes geserWarna { to { background-position: 300% 0; } }

  /* ---------- Reveal saat scroll ---------- */
  .reveal { opacity: 0; transform: translateY(30px); transition: opacity .8s cubic-bezier(.2,.7,.3,1), transform .8s cubic-bezier(.2,.7,.3,1); will-change: opacity, transform; }
  .reveal.tampil { opacity: 1; transform: none; }
  .reveal-kiri  { transform: translateX(-36px); }
  .reveal-kanan { transform: translateX(36px); }
  .reveal-zoom  { transform: scale(.92); }

  /* ---------- Kartu aplikasi + kilau saat hover ---------- */
  .kartu { position: relative; overflow: hidden; transition: transform .35s cubic-bezier(.2,.7,.3,1), border-color .35s, box-shadow .35s, background .35s; }
  .kartu::after {
    content: ''; position: absolute; top: 0; left: -80%; width: 55%; height: 100%;
    background: linear-gradient(100deg, transparent, rgba(255,255,255,.10), transparent);
    transform: skewX(-18deg); transition: left .65s ease; pointer-events: none;
  }
  .kartu:hover::after { left: 130%; }
  .kartu:hover { transform: translateY(-7px); border-color: rgba(255,255,255,.20); }
  .kartu-orbit { position: absolute; inset: -1px; border-radius: inherit; padding: 1px; opacity: 0; transition: opacity .35s; pointer-events: none;
    background: linear-gradient(135deg, var(--w1), transparent 40%, transparent 60%, var(--w2)); }
  .kartu:hover .kartu-orbit { opacity: .9; }

  /* ---------- Tombol kilau ---------- */
  .btn-kilau { position: relative; overflow: hidden; }
  .btn-kilau::before {
    content: ''; position: absolute; top: 0; left: -80%; width: 45%; height: 100%;
    background: linear-gradient(100deg, transparent, rgba(255,255,255,.35), transparent);
    transform: skewX(-18deg); animation: kilau 3.4s ease-in-out infinite;
  }
  @keyframes kilau { 0% { left: -80%; } 55% { left: 130%; } 100% { left: 130%; } }

  /* ---------- Marquee ---------- */
  .marquee-track { display: flex; gap: 3rem; width: max-content; animation: jalan 32s linear infinite; }
  .marquee-track:hover { animation-play-state: paused; }
  @keyframes jalan { to { transform: translateX(-50%); } }

  /* ---------- Mockup HP kiosk ---------- */
  .hp-bingkai { position: relative; width: 272px; height: 548px; border-radius: 42px; padding: 10px;
    background: linear-gradient(160deg, #1e293b, #0f172a 60%);
    border: 1px solid rgba(255,255,255,.14);
    box-shadow: 0 40px 90px -30px rgba(16,185,129,.35), 0 20px 60px -30px rgba(56,189,248,.30);
    animation: hpMengapung 7s ease-in-out infinite; }
  @keyframes hpMengapung { 0%,100% { transform: translateY(0) rotate(0deg); } 50% { transform: translateY(-16px) rotate(1.2deg); } }
  .hp-poni { position: absolute; top: 18px; left: 50%; transform: translateX(-50%); width: 92px; height: 20px; border-radius: 9999px; background: #060a14; z-index: 2; }
  .hp-layar { width: 100%; height: 100%; border-radius: 32px; overflow: hidden;
    background: radial-gradient(400px 260px at 50% -10%, rgba(16,185,129,.22), transparent 60%), linear-gradient(180deg, #0b1220, #0d1526);
    display: flex; flex-direction: column; align-items: center; padding: 40px 16px 16px; }
  .denyut-cincin { position: relative; }
  .denyut-cincin::before, .denyut-cincin::after {
    content: ''; position: absolute; inset: -4px; border-radius: 9999px;
    border: 2px solid rgba(52,211,153,.65); animation: denyut 2.2s ease-out infinite;
  }
  .denyut-cincin::after { animation-delay: 1.1s; }
  @keyframes denyut { 0% { transform: scale(.9); opacity: 1; } 100% { transform: scale(1.55); opacity: 0; } }
  .chip-melayang { position: absolute; display: flex; align-items: center; gap: 7px; padding: 9px 14px; border-radius: 14px;
    font-size: 11px; font-weight: 800; white-space: nowrap;
    background: rgba(15,23,42,.85); border: 1px solid rgba(255,255,255,.14);
    box-shadow: 0 18px 40px -18px rgba(0,0,0,.6); backdrop-filter: blur(10px); }
  .melayang-1 { animation: mengapung 6s ease-in-out infinite alternate; }
  .melayang-2 { animation: mengapung 8s ease-in-out infinite alternate-reverse; }
  .melayang-3 { animation: mengapung 7s ease-in-out 1s infinite alternate; }

  /* ---------- Langkah alur ---------- */
  .langkah-garis { position: absolute; top: 26px; left: calc(50% + 44px); right: calc(-50% + 44px); height: 2px;
    background: linear-gradient(90deg, rgba(148,163,184,.45), rgba(148,163,184,.08)); }

  /* ---------- Lain-lain ---------- */
  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }
  .chip-fitur { font-size: 9.5px; font-weight: 800; padding: 3px 9px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }
  .ikon-app { width: 56px; height: 56px; border-radius: 17px; flex: none; display: flex; align-items: center; justify-content: center; }
  .angka-stat { font-variant-numeric: tabular-nums; }
  #progres-scroll { position: fixed; top: 0; left: 0; height: 3px; width: 0; z-index: 60;
    background: linear-gradient(90deg, #10b981, #38bdf8, #8b5cf6, #f43f5e); border-radius: 0 9999px 9999px 0; }
  #btn-keatas { opacity: 0; pointer-events: none; transition: opacity .3s, transform .3s; transform: translateY(10px); }
  #btn-keatas.nyala { opacity: 1; pointer-events: auto; transform: none; }
  .nav-utama { transition: background .3s, border-color .3s, box-shadow .3s; }
  .nav-utama.nav-nyala { background: rgba(6,10,20,.82); border-color: rgba(255,255,255,.12); box-shadow: 0 14px 40px -18px rgba(0,0,0,.7); }

  ::-webkit-scrollbar { width: 9px; }
  ::-webkit-scrollbar-track { background: #060a14; }
  ::-webkit-scrollbar-thumb { background: rgba(148,163,184,.35); border-radius: 8px; }
  ::-webkit-scrollbar-thumb:hover { background: rgba(148,163,184,.55); }
  ::selection { background: rgba(16,185,129,.4); }

  @media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; }
    html { scroll-behavior: auto; }
    .reveal { opacity: 1; transform: none; }
  }
  @media (max-width: 640px) {
    .hp-bingkai { width: 224px; height: 452px; border-radius: 36px; }
    .hp-layar { border-radius: 27px; padding-top: 34px; }
  }
</style>
</head>
<body class="font-jakarta antialiased">

<div id="progres-scroll"></div>
<canvas id="kanvas-partikel"></canvas>
<div class="blob w-[460px] h-[460px] bg-emerald-500 top-[-160px] left-[-120px]"></div>
<div class="blob w-[420px] h-[420px] bg-sky-500 top-[6%] right-[-150px]" style="animation-delay:-6s"></div>
<div class="blob w-[380px] h-[380px] bg-violet-500 bottom-[-140px] left-[28%]" style="animation-delay:-3s"></div>
<div class="blob w-[300px] h-[300px] bg-rose-500 top-[52%] right-[16%]" style="animation-delay:-9s; opacity:.18"></div>

<div class="relative z-10">

<!-- ================= NAVBAR ================= -->
<header class="nav-utama fixed top-0 inset-x-0 z-50 border-b border-transparent" id="navbar">
  <div class="max-w-6xl mx-auto px-4 sm:px-6">
    <div class="flex items-center justify-between gap-3 h-16">
      <a href="#beranda" class="flex items-center gap-2.5 shrink-0">
        <?php if ($logo_sekolah_portal !== ''): ?>
        <span class="w-9 h-9 rounded-xl overflow-hidden flex items-center justify-center shadow-lg bg-white/95 border border-white/30 p-0.5 shrink-0">
          <img src="<?php echo $logo_sekolah_portal; ?>" alt="Logo sekolah" class="w-full h-full object-contain">
        </span>
        <?php else: ?>
        <span class="w-9 h-9 rounded-xl flex items-center justify-center shadow-lg" style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #38bdf8 0%, #2563eb 100%);">
          <i data-lucide="layout-grid" class="w-4.5 h-4.5 w-5 h-5 text-white"></i>
        </span>
        <?php endif; ?>
        <span class="hidden sm:block">
          <span class="block text-[13px] font-extrabold text-white leading-tight truncate max-w-[240px]"><?php echo htmlspecialchars($nama_sekolah_portal); ?></span>
          <span class="block text-[10px] font-bold text-slate-400 leading-tight"><?php echo ($motto_sekolah_portal !== '') ? htmlspecialchars($motto_sekolah_portal) : '5 Aplikasi &bull; 1 Database'; ?></span>
        </span>
      </a>
      <nav class="hidden md:flex items-center gap-1 text-[12.5px] font-bold text-slate-300">
        <a href="#aplikasi" class="px-3 py-2 rounded-lg hover:text-white hover:bg-white/10 transition">Aplikasi</a>
        <a href="#fitur" class="px-3 py-2 rounded-lg hover:text-white hover:bg-white/10 transition">Fitur</a>
        <a href="#alur" class="px-3 py-2 rounded-lg hover:text-white hover:bg-white/10 transition">Alur Pemasangan</a>
        <a href="#catatan" class="px-3 py-2 rounded-lg hover:text-white hover:bg-white/10 transition">Catatan</a>
      </nav>
      <a href="presensi/admin/" class="btn-kilau h-10 px-4 rounded-xl text-xs font-extrabold text-white flex items-center gap-2 shrink-0"
         style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981 0%, #059669 100%); box-shadow: 0 10px 26px -8px rgba(16,185,129,.7);">
        <i data-lucide="log-in" class="w-4 h-4"></i> <span class="hidden sm:inline">Masuk Portal</span><span class="sm:hidden">Masuk</span>
      </a>
    </div>
  </div>
</header>

<!-- ================= HERO ================= -->
<section id="beranda" class="pt-32 pb-16 sm:pt-40 sm:pb-24 px-4 sm:px-6 relative">
  <div class="max-w-6xl mx-auto grid grid-cols-1 lg:grid-cols-2 gap-14 items-center">

    <!-- Kolom teks -->
    <div class="text-center lg:text-left">
      <div class="glass-d rounded-2xl inline-flex items-center gap-2 px-4 py-2 mb-6 reveal">
        <span class="relative flex w-2 h-2"><span class="absolute inline-flex w-full h-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span><span class="relative inline-flex w-2 h-2 rounded-full bg-emerald-400"></span></span>
        <p class="text-[10.5px] font-extrabold text-slate-300 tracking-wider uppercase">Portal Aplikasi &bull; 6 Aplikasi &bull; Satu Database (db_sarpras)</p>
      </div>

      <h1 class="text-4xl sm:text-5xl xl:text-[3.4rem] font-extrabold tracking-tight leading-[1.12] reveal" style="transition-delay:.08s">
        Satu Portal untuk<br>
        <span class="grad-teks">Seluruh Layanan Sekolah</span>
      </h1>

      <p class="mt-4 text-base sm:text-lg text-slate-400 font-semibold reveal" style="transition-delay:.16s">
        <?php echo htmlspecialchars($nama_sekolah_portal); ?> &mdash; mengelola
        <span class="inline-block align-baseline"><span id="kata-putar" class="inline-block font-extrabold text-emerald-400 border-b-2 border-emerald-400/60">Presensi Gerbang</span><span class="text-emerald-400 font-extrabold">_</span></span>
        dalam satu sistem terpadu.
      </p>

      <p class="mt-3 text-[13px] text-slate-500 leading-relaxed max-w-xl mx-auto lg:mx-0 reveal" style="transition-delay:.22s">
        Dibangun dengan <b class="text-slate-300">PHP Native + MySQL</b> (satu database), antarmuka glassmorphism responsif,
        siap dipakai dari komputer gerbang, laptop guru, maupun <b class="text-slate-300">HP (kamera sebagai pemindai barcode)</b>.
      </p>

      <div class="flex flex-wrap items-center justify-center lg:justify-start gap-3 mt-8 reveal" style="transition-delay:.28s">
        <a href="#aplikasi" class="btn-kilau h-12 px-6 rounded-xl text-sm font-extrabold text-white flex items-center gap-2"
           style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #38bdf8 0%, #2563eb 100%); box-shadow: 0 14px 30px -8px rgba(37,99,235,.55);">
          <i data-lucide="compass" class="w-4.5 h-4.5 w-5 h-5"></i> Jelajahi Aplikasi
        </a>
        <a href="presensi/" class="h-12 px-6 rounded-xl glass-d glass-d-terang text-sm font-extrabold text-slate-200 flex items-center gap-2 hover:bg-white/15 transition">
          <i data-lucide="monitor-play" class="w-5 h-5 text-emerald-400"></i> Buka Kiosk Gerbang <span class="hidden sm:inline text-slate-500 font-bold">(bisa dari HP)</span>
        </a>
        <a href="monitor/" class="h-12 px-6 rounded-xl glass-d glass-d-terang text-sm font-extrabold text-slate-200 flex items-center gap-2 hover:bg-white/15 transition">
          <span class="relative flex w-2 h-2"><span class="absolute inline-flex w-full h-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span><span class="relative inline-flex w-2 h-2 rounded-full bg-emerald-400"></span></span>
          <i data-lucide="radio-tower" class="w-5 h-5 text-emerald-400"></i> Layar Pemantauan Live
        </a>
      </div>

      <?php if (!$portal_db_siap): ?>
      <div class="glass-d rounded-xl px-4 py-3 mt-6 inline-flex items-start gap-3 text-left max-w-xl reveal" style="transition-delay:.34s">
        <i data-lucide="database-zap" class="w-4 h-4 text-amber-400 shrink-0 mt-0.5"></i>
        <p class="text-[11px] text-slate-400 leading-relaxed text-left">
          Database <b class="text-amber-300">db_sarpras</b> belum terbaca. Buka <b>phpMyAdmin</b> &rarr; <b>Import</b> &rarr; file
          <b>database.sql</b> di folder induk ini (cukup <b>sekali</b> untuk semua aplikasi), lalu muat ulang halaman.
        </p>
      </div>
      <?php endif; ?>

      <!-- Statistik live (animasi hitung) -->
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-10 reveal" style="transition-delay:.36s">
        <div class="glass-d rounded-2xl p-4 text-center lg:text-left">
          <p class="text-2xl font-extrabold angka-stat text-fuchsia-300" data-target="<?php echo $portal_db_siap ? $stat['warga'] : '-'; ?>">0</p>
          <p class="text-[10px] text-slate-400 font-bold mt-0.5">Siswa terdaftar</p>
        </div>
        <div class="glass-d rounded-2xl p-4 text-center lg:text-left">
          <p class="text-2xl font-extrabold angka-stat text-cyan-300" data-target="<?php echo $portal_db_siap ? $stat['guru'] : '-'; ?>">0</p>
          <p class="text-[10px] text-slate-400 font-bold mt-0.5">Guru &amp; Staf</p>
        </div>
        <div class="glass-d rounded-2xl p-4 text-center lg:text-left">
          <p class="text-2xl font-extrabold angka-stat text-sky-300" data-target="<?php echo $portal_db_siap ? $stat['aset'] : '-'; ?>">0</p>
          <p class="text-[10px] text-slate-400 font-bold mt-0.5">Aset inventaris</p>
        </div>
        <div class="glass-d rounded-2xl p-4 text-center lg:text-left">
          <p class="text-2xl font-extrabold angka-stat text-amber-300" data-target="<?php echo $portal_db_siap ? $stat['buku'] : '-'; ?>">0</p>
          <p class="text-[10px] text-slate-400 font-bold mt-0.5">Judul buku</p>
        </div>
      </div>
    </div>

    <!-- Kolom mockup HP kiosk -->
    <div class="hidden lg:flex items-center justify-center relative reveal reveal-zoom" style="transition-delay:.2s; min-height:600px;">
      <div class="hp-bingkai">
        <div class="hp-poni"></div>
        <div class="hp-layar">
          <p class="text-[9px] font-extrabold tracking-[.28em] uppercase text-emerald-400/90">Kiosk Presensi</p>
          <p id="jam-hero" class="text-3xl font-extrabold text-white angka-stat mt-1">--:--:--</p>
          <p class="text-[9px] font-bold text-slate-500 mt-0.5">Sentuhkan kartu &mdash; hasil <b class="text-slate-300">&lt; 300 ms</b></p>

          <div class="glass-d rounded-2xl w-full mt-4 p-3.5 text-center">
            <div class="denyut-cincin w-14 h-14 mx-auto rounded-full overflow-hidden ring-2 ring-emerald-400/60 flex items-center justify-center text-lg font-extrabold text-white" style="background: linear-gradient(180deg, #34d399, #059669);">AP</div>
            <p class="text-sm font-extrabold text-white mt-2">Andi Pratama</p>
            <p class="text-[10px] font-bold text-slate-400">X RPL 1 &bull; Siswa</p>
            <p class="text-xl font-extrabold text-slate-200 angka-stat mt-1">07:05:12</p>
            <span class="badge mt-2 border-emerald-400/50 text-emerald-300 bg-emerald-400/10"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>TEPAT WAKTU</span>
          </div>

          <div class="glass-d rounded-xl w-full mt-2.5 px-3 py-2 flex items-center gap-2">
            <span class="w-7 h-7 rounded-full flex items-center justify-center text-[9px] font-extrabold text-white shrink-0" style="background: linear-gradient(180deg, #38bdf8, #0284c7);">SR</span>
            <span class="flex-1 min-w-0 text-[10px] font-bold text-slate-300 truncate">Sari Rahma &bull; Pulang</span>
            <span class="text-[10px] font-extrabold text-slate-400 angka-stat">15:30</span>
          </div>
          <div class="glass-d rounded-xl w-full mt-1.5 px-3 py-2 flex items-center gap-2">
            <span class="w-7 h-7 rounded-full flex items-center justify-center text-[9px] font-extrabold text-white shrink-0" style="background: linear-gradient(180deg, #a78bfa, #7c3aed);">BW</span>
            <span class="flex-1 min-w-0 text-[10px] font-bold text-slate-300 truncate">Budi Wawan &bull; Datang</span>
            <span class="text-[10px] font-extrabold text-amber-400 angka-stat">07:22</span>
          </div>

          <p class="mt-auto text-[8.5px] font-semibold text-slate-600 text-center w-full">Mode Kiosk &bull; Alat Scan USB &bull; Kamera HP</p>
        </div>
      </div>

      <div class="chip-melayang melayang-1 top-[14%] left-[2%]"><i data-lucide="zap" class="w-3.5 h-3.5 text-emerald-400"></i> Hasil &lt; 300 ms</div>
      <div class="chip-melayang melayang-2 bottom-[24%] left-[-2%]"><i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-sky-400"></i> Auto Datang / Pulang</div>
      <div class="chip-melayang melayang-3 top-[44%] right-[-4%]"><i data-lucide="message-circle" class="w-3.5 h-3.5 text-violet-400"></i> WA ke Orang Tua</div>
      <div class="chip-melayang melayang-2 top-[8%] right-[6%]"><i data-lucide="smartphone" class="w-3.5 h-3.5 text-amber-400"></i> Kamera HP siap</div>
    </div>
  </div>
</section>

<!-- ================= MARQUEE FITUR ================= -->
<div class="border-y border-white/10 bg-white/[.03] py-3.5 overflow-hidden reveal" id="marquee">
  <div class="marquee-track">
    <?php for ($m = 0; $m < 2; $m++): ?>
    <div class="flex items-center gap-12 shrink-0">
      <span class="flex items-center gap-2 text-[11px] font-extrabold text-slate-400"><i data-lucide="scan-line" class="w-3.5 h-3.5 text-emerald-400"></i> Kiosk Gerbang &lt;300 ms</span>
      <span class="flex items-center gap-2 text-[11px] font-extrabold text-slate-400"><i data-lucide="smartphone" class="w-3.5 h-3.5 text-emerald-400"></i> Scan Kamera HP</span>
      <span class="flex items-center gap-2 text-[11px] font-extrabold text-slate-400"><i data-lucide="calendar-cog" class="w-3.5 h-3.5 text-violet-400"></i> Jadwal Otomatis Anti-Bentrok</span>
      <span class="flex items-center gap-2 text-[11px] font-extrabold text-slate-400"><i data-lucide="book-open" class="w-3.5 h-3.5 text-amber-400"></i> Sirkulasi Perpustakaan &lt;5 Detik</span>
      <span class="flex items-center gap-2 text-[11px] font-extrabold text-slate-400"><i data-lucide="boxes" class="w-3.5 h-3.5 text-cyan-400"></i> Inventaris &amp; Peminjaman Lab</span>
      <span class="flex items-center gap-2 text-[11px] font-extrabold text-slate-400"><i data-lucide="heart-pulse" class="w-3.5 h-3.5 text-rose-400"></i> Kartu Peringatan Medis</span>
      <span class="flex items-center gap-2 text-[11px] font-extrabold text-slate-400"><i data-lucide="message-circle" class="w-3.5 h-3.5 text-sky-400"></i> Notifikasi WhatsApp Orang Tua</span>
      <span class="flex items-center gap-2 text-[11px] font-extrabold text-slate-400"><i data-lucide="shield-check" class="w-3.5 h-3.5 text-emerald-400"></i> Catatan BK Terenkripsi</span>
    </div>
    <?php endfor; ?>
  </div>
</div>

<!-- ================= BANNER LAYAR PEMANTAUAN PUBLIK ================= -->
<section class="px-4 sm:px-6 pb-4 sm:pb-8 scroll-mt-20" id="monitor">
  <div class="max-w-6xl mx-auto reveal">
    <div class="kartu glass-d rounded-3xl p-6 sm:p-8 relative overflow-hidden border border-emerald-400/25" style="--w1: #10b981; --w2: #059669;">
      <div class="kartu-orbit rounded-3xl"></div>
      <div class="relative flex flex-col lg:flex-row lg:items-center gap-6">
        <div class="flex items-start gap-4 min-w-0">
          <div class="ikon-app shadow-lg shrink-0" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); box-shadow: 0 14px 30px -10px #10b98180;">
            <i data-lucide="radio-tower" class="w-7 h-7 text-white"></i>
          </div>
          <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
              <h3 class="text-[15px] sm:text-base font-extrabold text-white leading-snug">LAYAR PEMANTAUAN SEKOLAH</h3>
              <span class="badge !text-[9px] border-emerald-400/50 text-emerald-300 bg-emerald-400/10 inline-flex items-center gap-1.5"><span class="relative flex w-1.5 h-1.5"><span class="absolute inline-flex w-full h-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span><span class="relative inline-flex w-1.5 h-1.5 rounded-full bg-emerald-400"></span></span>REAL-TIME</span>
              <span class="badge !text-[9px] border-white/25 text-slate-300 bg-white/10">TANPA LOGIN</span>
            </div>
            <p class="text-[11px] text-slate-400 font-bold mt-1">Untuk Kepala Sekolah &amp; Orang Tua &bull; <span class="font-mono text-emerald-400">monitor/</span></p>
            <p class="text-xs text-slate-400 leading-relaxed mt-3 max-w-2xl">
              Satu halaman sederhana berisi angka besar dan warna jelas: kehadiran siswa hari ini (hadir, terlambat,
              izin/sakit, belum hadir), kehadiran per kelas, guru &amp; staf, serta aktivitas perpustakaan, lab, dan UKS.
              Cocok dipasang di <b class="text-slate-300">layar TV lobi sekolah</b> atau dibuka dari HP &mdash; data diperbarui
              sendiri setiap 20 detik dan <b class="text-slate-300">hanya menampilkan rekap, tanpa data pribadi siswa</b>.
            </p>
          </div>
        </div>
        <a href="monitor/" class="h-12 px-6 rounded-xl text-sm font-extrabold text-white flex items-center justify-center gap-2 shrink-0 hover:brightness-110 transition"
           style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981 0%, #059669 100%); box-shadow: 0 10px 26px -8px #10b98188;">
          <i data-lucide="external-link" class="w-4 h-4"></i> Buka Layar Pemantauan
        </a>
      </div>
    </div>
  </div>
</section>

<!-- ================= APLIKASI (5 KARTU) ================= -->
<section id="aplikasi" class="py-16 sm:py-24 px-4 sm:px-6 scroll-mt-20">
  <div class="max-w-6xl mx-auto">
    <div class="text-center max-w-2xl mx-auto reveal">
      <p class="text-[11px] font-extrabold tracking-[.28em] uppercase text-emerald-400">Aplikasi Terpadu</p>
      <h2 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-white mt-2">Enam Aplikasi, <span class="grad-teks">Satu Fondasi Data</span></h2>
      <p class="text-sm text-slate-400 font-medium mt-3">Siswa, guru, dan kelas cukup diinput sekali di Data Master &mdash; langsung dikenali oleh semua aplikasi di bawah ini.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 mt-12">
      <?php foreach ($APPS_PORTAL as $i => $app): ?>
      <div class="reveal" style="transition-delay:<?php echo ($i * 0.08); ?>s">
        <div class="kartu glass-d rounded-3xl p-6 h-full flex flex-col" style="--w1: <?php echo $app['warna1']; ?>; --w2: <?php echo $app['warna2']; ?>;">
          <div class="kartu-orbit rounded-3xl"></div>
          <div class="relative flex items-start gap-4">
            <div class="ikon-app shadow-lg" style="background: linear-gradient(135deg, <?php echo $app['warna1']; ?> 0%, <?php echo $app['warna2']; ?> 100%); box-shadow: 0 14px 30px -10px <?php echo $app['warna1']; ?>80;">
              <i data-lucide="<?php echo $app['ikon']; ?>" class="w-7 h-7 text-white"></i>
            </div>
            <div class="min-w-0">
              <div class="flex items-center gap-2 flex-wrap">
                <h3 class="text-[15px] font-extrabold text-white leading-snug"><?php echo $app['nama']; ?></h3>
                <span class="badge !text-[9px]" style="border-color: <?php echo $app['warna1']; ?>66; color: <?php echo $app['warna2']; ?>; background: <?php echo $app['warna1']; ?>1A;">AKTIF</span>
              </div>
              <p class="text-[11px] text-slate-400 font-bold mt-1"><?php echo $app['sub']; ?> &bull; <?php echo $app['pengelola']; ?></p>
            </div>
          </div>
          <p class="text-xs text-slate-400 leading-relaxed mt-4 relative"><?php echo $app['deskripsi']; ?></p>
          <div class="flex flex-wrap gap-2 mt-4 relative">
            <?php foreach ($app['fitur'] as $f): ?>
            <span class="chip-fitur" style="border-color: <?php echo $app['warna1']; ?>44; color: <?php echo $app['warna1']; ?>; background: <?php echo $app['warna1']; ?>12;"><?php echo $f; ?></span>
            <?php endforeach; ?>
          </div>
          <div class="grid <?php echo $app['tombol_kedua']['href'] !== '' ? 'grid-cols-2' : 'grid-cols-1'; ?> gap-2.5 mt-5 relative">
            <a href="<?php echo $app['tombol_utama']['href']; ?>" class="h-11 rounded-xl text-xs font-extrabold flex items-center justify-center gap-2 text-white hover:brightness-110 transition"
               style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, <?php echo $app['warna1']; ?> 0%, <?php echo $app['warna2']; ?> 100%); box-shadow: 0 10px 26px -8px <?php echo $app['warna1']; ?>88;">
              <i data-lucide="<?php echo $app['tombol_utama']['ikon']; ?>" class="w-4 h-4"></i> <?php echo $app['tombol_utama']['label']; ?>
            </a>
            <?php if ($app['tombol_kedua']['href'] !== ''): ?>
            <a href="<?php echo $app['tombol_kedua']['href']; ?>" class="h-11 rounded-xl glass-d glass-d-terang text-xs font-extrabold text-slate-200 flex items-center justify-center gap-2 hover:bg-white/15 transition">
              <i data-lucide="<?php echo $app['tombol_kedua']['ikon']; ?>" class="w-4 h-4" style="color: <?php echo $app['warna1']; ?>"></i> <?php echo $app['tombol_kedua']['label']; ?>
            </a>
            <?php endif; ?>
          </div>
          <div class="flex items-center gap-4 mt-4 flex-wrap relative">
            <?php foreach ($stat_app[$app['folder']] as $s): ?>
            <p class="text-[10px] text-slate-500 font-bold"><span class="text-slate-200 tabular-nums"><?php echo $portal_db_siap ? $s['v'] : '-'; ?></span> <?php echo $s['label']; ?></p>
            <?php endforeach; ?>
            <p class="text-[10px] text-slate-500 font-semibold flex items-center gap-1.5 ml-auto">
              <i data-lucide="folder" class="w-3 h-3"></i> <span class="font-mono"><?php echo $app['folder']; ?>/</span>
            </p>
          </div>
        </div>
      </div>
      <?php endforeach; ?>

      <!-- Kartu ke-6: ajakan menambah aplikasi -->
      <div class="reveal" style="transition-delay:.4s">
        <div class="kartu glass-d rounded-3xl p-6 h-full flex flex-col items-center justify-center text-center border-dashed border-white/15">
          <div class="ikon-app mb-3" style="background: rgba(148,163,184,.12); border: 1px dashed rgba(148,163,184,.4);">
            <i data-lucide="plus" class="w-7 h-7 text-slate-400"></i>
          </div>
          <h3 class="text-[15px] font-extrabold text-slate-300">Punya Ide Aplikasi Berikutnya?</h3>
          <p class="text-xs text-slate-500 leading-relaxed mt-2 max-w-[240px]">Buat <b class="text-slate-400">folder baru</b> di samping aplikasi lain, arahkan ke <span class="font-mono text-slate-400">db_sarpras</span>, pakai awalan tabel sendiri &mdash; lalu tambahkan satu blok kartu di sini.</p>
          <a href="#catatan" class="mt-4 text-[11px] font-extrabold text-emerald-400 hover:text-emerald-300 transition inline-flex items-center gap-1.5">Baca caranya <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i></a>
        </div>
      </div>
    </div>

    <!-- ---------- MENU CEPAT WARGA SEKOLAH (kecuali siswa) ---------- -->
    <div class="reveal mt-6">
      <div class="glass-d rounded-3xl p-5 sm:p-6">
        <div class="flex flex-wrap items-center gap-3">
          <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background: linear-gradient(135deg, #10B981 0%, #059669 100%);">
            <i data-lucide="zap" class="w-5 h-5 text-white"></i>
          </span>
          <div class="min-w-0 mr-auto">
            <h3 class="text-sm font-extrabold text-white leading-tight">Menu Cepat</h3>
            <p class="text-[11px] text-slate-400 font-bold">Aksi harian tanpa masuk panel - cukup sekali klik</p>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4">
          <a href="<?php echo $portal_boleh_lapor ? 'lapor/admin/lapor_kejadian.php' : 'lapor/index.php'; ?>" class="group rounded-2xl border border-pink-400/25 bg-pink-400/5 hover:bg-pink-400/10 transition p-4 flex items-start gap-3">
            <span class="w-9 h-9 rounded-xl bg-pink-400/15 border border-pink-400/30 flex items-center justify-center shrink-0"><i data-lucide="megaphone" class="w-4 h-4 text-pink-400"></i></span>
            <span class="min-w-0">
              <span class="block text-xs font-extrabold text-pink-300">Lapor Kejadian Siswa</span>
              <?php if ($portal_boleh_lapor): ?>
              <span class="block text-[10px] text-slate-400 font-semibold leading-relaxed mt-0.5">Anda sudah masuk &mdash; klik untuk <b class="text-pink-300">langsung membuka halaman lapor</b>. Scan kartu pelajar &rarr; pilih pelanggaran / prestasi &rarr; tanggal kejadian tercatat otomatis.</span>
              <?php else: ?>
              <span class="block text-[10px] text-slate-400 font-semibold leading-relaxed mt-0.5">Masuk dulu dengan akun guru / staff / waka (bukan siswa) &mdash; setelah login Anda <b class="text-pink-300">langsung dibawa ke halaman lapor</b>. Bisa scan kartu, ketik NISN, atau ketik nama siswa.</span>
              <?php endif; ?>
            </span>
          </a>
          <a href="<?php echo $portal_boleh_dapodik ? 'presensi/admin/dapodik.php' : 'presensi/admin/login.php'; ?>" class="group rounded-2xl border border-cyan-400/25 bg-cyan-400/5 hover:bg-cyan-400/10 transition p-4 flex items-start gap-3">
            <span class="w-9 h-9 rounded-xl bg-cyan-400/15 border border-cyan-400/30 flex items-center justify-center shrink-0"><i data-lucide="refresh-cw" class="w-4 h-4 text-cyan-400"></i></span>
            <span class="min-w-0">
              <span class="block text-xs font-extrabold text-cyan-300">Sinkron Data Dapodik</span>
              <?php if ($portal_boleh_dapodik): ?>
              <span class="block text-[10px] text-slate-400 font-semibold leading-relaxed mt-0.5">Klik untuk membuka halaman sinkron &amp; verifikasi kecocokan data (siswa, guru, mapel, jadwal) dengan Dapodik.</span>
              <?php else: ?>
              <span class="block text-[10px] text-slate-400 font-semibold leading-relaxed mt-0.5">Ambil siswa, guru, mapel &amp; jadwal dari Dapodik (file ekspor / API) atau tetap mode manual. Masuk dengan akun <b class="text-cyan-300">Admin / Kesiswaan / Kurikulum</b> untuk membukanya.</span>
              <?php endif; ?>
            </span>
          </a>
          <a href="<?php echo $portal_boleh_presensi ? 'presensi/admin/mobile_scan.php' : 'presensi/admin/login.php'; ?>" class="group rounded-2xl border border-violet-400/25 bg-violet-400/5 hover:bg-violet-400/10 transition p-4 flex items-start gap-3">
            <span class="w-9 h-9 rounded-xl bg-violet-400/15 border border-violet-400/30 flex items-center justify-center shrink-0"><i data-lucide="smartphone" class="w-4 h-4 text-violet-400"></i></span>
            <span class="min-w-0">
              <span class="block text-xs font-extrabold text-violet-300">Presensi Mobile (HP)</span>
              <?php if ($portal_boleh_presensi): ?>
              <span class="block text-[10px] text-slate-400 font-semibold leading-relaxed mt-0.5">Klik untuk membuka pemindai kartu pakai kamera HP di gerbang atau kelas.</span>
              <?php else: ?>
              <span class="block text-[10px] text-slate-400 font-semibold leading-relaxed mt-0.5">Kamera HP menjadi pemindai kartu di gerbang atau kelas. Masuk dengan akun <b class="text-violet-300">Kesiswaan / Piket / Guru / Kurikulum</b> untuk membukanya.</span>
              <?php endif; ?>
            </span>
          </a>
        </div>
        <div class="mt-4 rounded-2xl border border-sky-400/25 bg-sky-400/5 px-4 py-3 flex items-start gap-3">
          <span class="w-8 h-8 rounded-lg bg-sky-400/15 border border-sky-400/30 flex items-center justify-center shrink-0"><i data-lucide="scan-line" class="w-4 h-4 text-sky-400"></i></span>
          <p class="text-[11px] text-slate-400 font-semibold leading-relaxed">
            <b class="text-sky-300">Login dengan scan kartu kini tersedia di semua aplikasi.</b>
            Tempelkan kartu pegawai / pelajar ke alat scan di halaman login mana pun untuk langsung masuk
            (selain username &amp; password). Kartu pegawai dihubungkan ke akun lewat menu
            <b class="text-slate-200">Akun Staf Sistem</b> &rarr; kolom <b class="text-slate-200">Kode Kartu Login</b>;
            kartu siswa otomatis dikenali untuk layanan mandiri (perpustakaan, booking BK).
          </p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ================= FITUR UNGGULAN ================= -->
<section id="fitur" class="py-16 sm:py-24 px-4 sm:px-6 scroll-mt-20 relative">
  <div class="max-w-6xl mx-auto">
    <div class="text-center max-w-2xl mx-auto reveal">
      <p class="text-[11px] font-extrabold tracking-[.28em] uppercase text-sky-400">Kenapa Sistem Ini</p>
      <h2 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-white mt-2">Fitur Unggulan <span class="grad-teks">Siap Pakai</span></h2>
      <p class="text-sm text-slate-400 font-medium mt-3">Semua alur harian sekolah sudah diotomasi &mdash; dari gerbang pagi hingga laporan akhir semester.</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 mt-12">
      <?php
      $fitur_unggulan = array(
          array('zap', 'Kiosk Gerbang Kilat', 'Cukup sentuhkan kartu: foto, nama, kelas, jam, dan status Tepat Waktu / Terlambat tampil di bawah 300 ms lengkap dengan bunyi konfirmasi berbeda.', '#10B981', '#059669'),
          array('smartphone', 'Kiosk Bisa dari HP', 'Tidak punya komputer gerbang? Buka layar kiosk dari HP dan pakai <b>kamera sebagai pemindai barcode</b> - tanpa alat tambahan, tetap responsif penuh.', '#10B981', '#0d9488'),
          array('calendar-cog', 'Jadwal Otomatis Anti-Bentrok', 'Generator timetable 100% bebas tabrakan: slot JP, blokir guru, block period praktik, dan kelas khusus dijaga otomatis; hasil bisa diseret langsung.', '#8B5CF6', '#7C3AED'),
          array('message-circle', 'Notifikasi WhatsApp Orang Tua', 'Keterlambatan, izin, kunjungan UKS, dan pengingat pengembalian terkirim ke WhatsApp wali lewat gateway - atau tautan wa.me siap kirim.', '#38BDF8', '#0284C7'),
          array('shield-check', 'Keamanan Berlapis', 'Catatan konseling terenkripsi AES-256 (hanya Guru BK pemilik kasus yang bisa baca), sandi bcrypt, dan prepared statement di seluruh query.', '#F43F5E', '#E11D48'),
          array('bar-chart-3', 'Laporan & e-Rapor Otomatis', 'Rekap kehadiran per kelas/bulan, deskripsi rapor otomatis dari capaian BB-MB-BSH-SB, KIR ruangan, sampai surat bebas pustaka bernomor - semua diekspor PDF/Excel.', '#F59E0B', '#D97706'),
      );
      foreach ($fitur_unggulan as $k => $f): ?>
      <div class="reveal" style="transition-delay:<?php echo ($k * 0.07); ?>s">
        <div class="kartu glass-d rounded-3xl p-6 h-full">
          <div class="w-12 h-12 rounded-2xl flex items-center justify-center mb-4" style="background: linear-gradient(135deg, <?php echo $f[3]; ?>22, <?php echo $f[4]; ?>14); border: 1px solid <?php echo $f[3]; ?>44;">
            <i data-lucide="<?php echo $f[0]; ?>" class="w-6 h-6" style="color: <?php echo $f[3]; ?>"></i>
          </div>
          <h3 class="text-[15px] font-extrabold text-white"><?php echo $f[1]; ?></h3>
          <p class="text-xs text-slate-400 leading-relaxed mt-2.5"><?php echo $f[2]; ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ================= ALUR PEMASANGAN ================= -->
<section id="alur" class="py-16 sm:py-24 px-4 sm:px-6 scroll-mt-20">
  <div class="max-w-6xl mx-auto">
    <div class="text-center max-w-2xl mx-auto reveal">
      <p class="text-[11px] font-extrabold tracking-[.28em] uppercase text-violet-400">Mulai Cepat</p>
      <h2 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-white mt-2">Empat Langkah <span class="grad-teks">Sampai Berjalan</span></h2>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mt-12">
      <?php
      $alur_langkah = array(
          array('database', 'Impor Database', 'Buka phpMyAdmin, buat db_sarpras, lalu impor database.sql dari folder induk. Cukup SEKALI untuk kelima aplikasi.', '#38BDF8'),
          array('users', 'Isi Data Master', 'Masuk E-Presensi &rarr; Data Master &rarr; Warga Sekolah: input manual atau impor Excel/CSV - akun &amp; barcode dibuat otomatis.', '#10B981'),
          array('printer', 'Cetak Kartu & Label', 'Cetak kartu pelajar CR80 (10 kartu/A4) untuk kiosk, label buku 40x20 mm, dan stiker aset mini 30x15 mm.', '#8B5CF6'),
          array('rocket', 'Jalankan Harian', 'Kiosk gerbang (PC atau HP), jurnal KBM guru, sirkulasi pustaka, peminjaman lab, BK & UKS - laporan tinggal ekspor.', '#F43F5E'),
      );
      foreach ($alur_langkah as $k => $al): ?>
      <div class="reveal relative" style="transition-delay:<?php echo ($k * 0.1); ?>s">
        <div class="kartu glass-d rounded-3xl p-6 h-full">
          <div class="flex items-center gap-3">
            <span class="w-11 h-11 rounded-2xl flex items-center justify-center shrink-0" style="background: <?php echo $al[3]; ?>1f; border: 1px solid <?php echo $al[3]; ?>44;">
              <i data-lucide="<?php echo $al[0]; ?>" class="w-5 h-5" style="color: <?php echo $al[3]; ?>"></i>
            </span>
            <span class="text-3xl font-extrabold angka-stat" style="color: <?php echo $al[3]; ?>55;"><?php echo ($k + 1); ?></span>
            <span class="langkah-garis hidden lg:block"></span>
          </div>
          <h3 class="text-[15px] font-extrabold text-white mt-4"><?php echo $al[1]; ?></h3>
          <p class="text-xs text-slate-400 leading-relaxed mt-2"><?php echo $al[2]; ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

<!-- ================= CATATAN PENTING ================= -->
<section id="catatan" class="py-16 sm:py-24 px-4 sm:px-6 scroll-mt-20">
  <div class="max-w-6xl mx-auto grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="kartu glass-d rounded-3xl p-6 sm:p-7 reveal reveal-kiri">
      <h3 class="font-extrabold flex items-center gap-2 text-white">
        <i data-lucide="info" class="w-4 h-4 text-amber-400"></i> Catatan Penting
      </h3>
      <ul class="mt-4 space-y-3 text-xs text-slate-400 leading-relaxed">
        <li class="flex gap-2.5">
          <i data-lucide="key-round" class="w-3.5 h-3.5 text-amber-400 shrink-0 mt-0.5"></i>
          <span>Login administrator dibagikan langsung oleh pengelola sistem sekolah. Password bawaan <b class="text-slate-200">wajib diganti</b> setelah pemasangan (menu pengguna di aplikasi).</span>
        </li>
        <li class="flex gap-2.5">
          <i data-lucide="database" class="w-3.5 h-3.5 text-sky-400 shrink-0 mt-0.5"></i>
          <span>Kelima aplikasi memakai <b class="text-slate-200">satu database</b> (db_sarpras): import <span class="font-mono">database.sql</span> di folder induk cukup <b class="text-slate-200">sekali</b>.</span>
        </li>
        <li class="flex gap-2.5">
          <i data-lucide="users" class="w-3.5 h-3.5 text-emerald-400 shrink-0 mt-0.5"></i>
          <span>Data siswa/guru/staf dikelola di aplikasi <b class="text-slate-200">E-Presensi</b> (Data Master &rarr; Warga Sekolah). Semua aplikasi lain langsung memakainya &mdash; satu kali input, dikenali di mana pun.</span>
        </li>
        <li class="flex gap-2.5">
          <i data-lucide="smartphone" class="w-3.5 h-3.5 text-cyan-400 shrink-0 mt-0.5"></i>
          <span>Layar kiosk gerbang bisa dibuka dari <b class="text-slate-200">HP</b>: pilih mode <b class="text-slate-200">Kamera HP</b> sehingga kamera menjadi pemindai barcode. Kamera hanya aktif di <span class="font-mono">localhost</span> / <b>HTTPS</b> (aturan keamanan browser).</span>
        </li>
        <li class="flex gap-2.5">
          <i data-lucide="move-folder" class="w-3.5 h-3.5 text-fuchsia-400 shrink-0 mt-0.5"></i>
          <span>Semua tautan antar-aplikasi <b class="text-slate-200">relatif</b>: nama folder induk boleh diganti tanpa merusak apa pun.</span>
        </li>
      </ul>
    </div>

    <div class="kartu glass-d rounded-3xl p-6 sm:p-7 reveal reveal-kanan" style="transition-delay:.1s">
      <h3 class="font-extrabold flex items-center gap-2 text-white">
        <i data-lucide="plus-square" class="w-4 h-4 text-indigo-400"></i> Menambah Aplikasi Baru
      </h3>
      <ol class="mt-4 space-y-3 text-xs text-slate-400 leading-relaxed list-decimal list-inside">
        <li>Buat <b class="text-slate-200">folder baru</b> di samping <span class="font-mono">presensi/</span>, <span class="font-mono">siakad/</span>, dst. (mis. <span class="font-mono">ekskul/</span>).</li>
        <li>Salin struktur dasar dari aplikasi lain: <span class="font-mono">admin/</span>, <span class="font-mono">api/</span>, <span class="font-mono">assets/</span>. Koneksi memakai <span class="font-mono">koneksi.php</span> pusat di folder induk (tanpa file koneksi di folder aplikasi), lalu tambahkan satu entri identitas pada <span class="font-mono">$APP_DAFTAR</span> di file itu (nama, aksen warna, ikon, peran yang boleh masuk).</li>
        <li>Gunakan tabel dengan <b class="text-slate-200">awalan nama aplikasi</b> (mis. <span class="font-mono">ekskul_</span>) agar tidak bertabrakan dengan tabel aplikasi lain di db_sarpras.</li>
        <li>Tambahkan satu blok pada <span class="font-mono">$APPS_PORTAL</span> di <span class="font-mono">index.php</span> portal ini &rarr; kartu aplikasi baru langsung muncul di landing page ini, lengkap dengan animasi &amp; statistik.</li>
      </ol>
      <div class="glass-d rounded-xl px-4 py-3 mt-5 flex items-start gap-3">
        <i data-lucide="lightbulb" class="w-4 h-4 text-emerald-400 shrink-0 mt-0.5"></i>
        <p class="text-[11px] text-slate-400 leading-relaxed">Panduan lengkap ada di <span class="font-mono text-slate-300">BACA-INI-DULU.md</span> pada folder induk: struktur database, daftar akun uji, dan alur tiap aplikasi.</p>
      </div>
    </div>
  </div>
</section>

<!-- ================= FOOTER ================= -->
<footer class="border-t border-white/10 bg-black/40 mt-8">
  <div class="max-w-6xl mx-auto px-4 sm:px-6 py-12 grid grid-cols-1 md:grid-cols-3 gap-8">
    <div>
      <div class="flex items-center gap-2.5">
        <span class="w-9 h-9 rounded-xl flex items-center justify-center" style="background: linear-gradient(180deg, #38bdf8 0%, #2563eb 100%);">
          <i data-lucide="layout-grid" class="w-5 h-5 text-white"></i>
        </span>
        <span>
          <span class="block text-sm font-extrabold text-white">Portal Aplikasi Sekolah</span>
          <span class="block text-[10px] font-bold text-slate-500"><?php echo htmlspecialchars($nama_sekolah_portal); ?></span>
        </span>
      </div>
      <p class="text-[11px] text-slate-500 leading-relaxed mt-4">Enam aplikasi sekolah dalam satu portal &mdash; dibangun dengan PHP Native prosedural + MySQL, tanpa framework, mudah dipindah ke hosting mana pun.</p>
    </div>
    <div>
      <p class="text-[11px] font-extrabold tracking-wider uppercase text-slate-400 mb-3">Tautan Aplikasi</p>
      <ul class="space-y-2 text-xs font-bold">
        <?php foreach ($APPS_PORTAL as $app): ?>
        <li><a href="<?php echo $app['tombol_utama']['href']; ?>" class="text-slate-400 hover:text-white transition inline-flex items-center gap-2"><i data-lucide="<?php echo $app['ikon']; ?>" class="w-3.5 h-3.5" style="color: <?php echo $app['warna1']; ?>"></i> <?php echo $app['nama']; ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div>
      <p class="text-[11px] font-extrabold tracking-wider uppercase text-slate-400 mb-3">Bantuan Cepat</p>
      <ul class="space-y-2 text-xs font-bold">
        <li><a href="monitor/" class="text-slate-400 hover:text-white transition inline-flex items-center gap-2"><i data-lucide="radio-tower" class="w-3.5 h-3.5 text-emerald-400"></i> Layar Pemantauan Publik (tanpa login)</a></li>
        <li><a href="presensi/" class="text-slate-400 hover:text-white transition inline-flex items-center gap-2"><i data-lucide="monitor-play" class="w-3.5 h-3.5 text-emerald-400"></i> Layar Kiosk Gerbang</a></li>
        <li><a href="presensi/admin/cetak_kartu.php" class="text-slate-400 hover:text-white transition inline-flex items-center gap-2"><i data-lucide="printer" class="w-3.5 h-3.5 text-emerald-400"></i> Cetak Kartu Pelajar</a></li>
        <li><span class="text-slate-500 inline-flex items-center gap-2"><i data-lucide="file-text" class="w-3.5 h-3.5 text-slate-600"></i> Panduan: BACA-INI-DULU.md</span></li>
        <li><span class="text-slate-500 inline-flex items-center gap-2"><i data-lucide="database" class="w-3.5 h-3.5 text-slate-600"></i> Skema: database.sql</span></li>
      </ul>
    </div>
  </div>
  <div class="border-t border-white/5">
    <p class="max-w-6xl mx-auto px-4 sm:px-6 py-5 text-center text-[10px] text-slate-600 font-semibold">
      &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($nama_sekolah_portal); ?> &bull; Presensi &bull; Siakad &bull; Perpustakaan &bull; Sarpras &bull; BK-UKS &bull; satu database db_sarpras
      <?php if ($alamat_sekolah_portal !== ''): ?><br><?php echo htmlspecialchars($alamat_sekolah_portal); ?><?php endif; ?>
    </p>
  </div>
</footer>

</div><!-- /z-10 -->

<!-- Tombol ke atas -->
<button id="btn-keatas" type="button" title="Kembali ke atas"
        class="fixed bottom-6 right-5 z-50 w-12 h-12 rounded-2xl glass-d glass-d-terang flex items-center justify-center text-slate-200 hover:bg-white/20 transition">
  <i data-lucide="arrow-up" class="w-5 h-5"></i>
</button>

<script>
/* ============================================================
 * ANIMASI PORTAL (vanilla JS, tanpa dependensi)
 * ============================================================ */
if (window.lucide) { lucide.createIcons(); }

/* ---------- 1. Partikel jaringan di latar ---------- */
(function () {
  var kanvas = document.getElementById('kanvas-partikel');
  if (!kanvas || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
  var ctx = kanvas.getContext('2d');
  var partikel = [], JUMLAH = 70;
  function aturUkuran() {
    kanvas.width  = window.innerWidth;
    kanvas.height = window.innerHeight;
  }
  function buatPartikel() {
    partikel = [];
    for (var i = 0; i < JUMLAH; i++) {
      partikel.push({
        x: Math.random() * kanvas.width,
        y: Math.random() * kanvas.height,
        vx: (Math.random() - 0.5) * 0.5,
        vy: (Math.random() - 0.5) * 0.5,
        r: Math.random() * 1.8 + 0.6
      });
    }
  }
  function gambar() {
    ctx.clearRect(0, 0, kanvas.width, kanvas.height);
    for (var i = 0; i < partikel.length; i++) {
      var p = partikel[i];
      p.x += p.vx; p.y += p.vy;
      if (p.x < 0 || p.x > kanvas.width)  { p.vx *= -1; }
      if (p.y < 0 || p.y > kanvas.height) { p.vy *= -1; }
      ctx.beginPath();
      ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
      ctx.fillStyle = 'rgba(148,163,184,.5)';
      ctx.fill();
      for (var j = i + 1; j < partikel.length; j++) {
        var q = partikel[j];
        var jarak = Math.hypot(p.x - q.x, p.y - q.y);
        if (jarak < 130) {
          ctx.beginPath();
          ctx.moveTo(p.x, p.y); ctx.lineTo(q.x, q.y);
          ctx.strokeStyle = 'rgba(94,234,212,' + (0.14 * (1 - jarak / 130)).toFixed(3) + ')';
          ctx.lineWidth = 1;
          ctx.stroke();
        }
      }
    }
    requestAnimationFrame(gambar);
  }
  aturUkuran(); buatPartikel(); gambar();
  var timer = null;
  window.addEventListener('resize', function () {
    clearTimeout(timer);
    timer = setTimeout(function () { aturUkuran(); buatPartikel(); }, 250);
  });
})();

/* ---------- 2. Reveal saat elemen masuk layar ---------- */
(function () {
  var els = document.querySelectorAll('.reveal');
  if (!('IntersectionObserver' in window)) {
    for (var i = 0; i < els.length; i++) { els[i].classList.add('tampil'); }
    return;
  }
  var io = new IntersectionObserver(function (entri) {
    entri.forEach(function (e) {
      if (e.isIntersecting) { e.target.classList.add('tampil'); io.unobserve(e.target); }
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
  els.forEach(function (el) { io.observe(el); });
})();

/* ---------- 3. Angka statistik naik (count-up) ---------- */
(function () {
  var angka = document.querySelectorAll('[data-target]');
  function hitung(el) {
    var target = String(el.getAttribute('data-target'));
    if (target === '-' || target === '') { el.textContent = '-'; return; }
    var tujuan = parseInt(target, 10) || 0;
    var mulai = null, DURASI = 1400;
    function langkah(ts) {
      if (!mulai) { mulai = ts; }
      var maju = Math.min(1, (ts - mulai) / DURASI);
      var mudah = 1 - Math.pow(1 - maju, 3); /* ease-out cubic */
      el.textContent = Math.round(tujuan * mudah).toLocaleString('id-ID');
      if (maju < 1) { requestAnimationFrame(langkah); }
    }
    requestAnimationFrame(langkah);
  }
  if (!('IntersectionObserver' in window)) { angka.forEach(hitung); return; }
  var io = new IntersectionObserver(function (entri) {
    entri.forEach(function (e) {
      if (e.isIntersecting) { hitung(e.target); io.unobserve(e.target); }
    });
  }, { threshold: 0.4 });
  angka.forEach(function (el) { io.observe(el); });
})();

/* ---------- 4. Kata berputar pada hero ---------- */
(function () {
  var kata = ['Presensi Gerbang', 'Jadwal Pelajaran', 'Perpustakaan', 'Inventaris & Lab', 'Konseling & UKS'];
  var el = document.getElementById('kata-putar');
  if (!el) { return; }
  var idx = 0;
  setInterval(function () {
    el.style.opacity = '0';
    el.style.transform = 'translateY(6px)';
    setTimeout(function () {
      idx = (idx + 1) % kata.length;
      el.textContent = kata[idx];
      el.style.transition = 'opacity .28s ease, transform .28s ease';
      el.style.opacity = '1';
      el.style.transform = 'none';
    }, 260);
  }, 2600);
})();

/* ---------- 5. Jam pada mockup HP ---------- */
(function () {
  var el = document.getElementById('jam-hero');
  function perbarui() {
    if (el) { el.textContent = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' }); }
  }
  perbarui();
  setInterval(perbarui, 1000);
})();

/* ---------- 6. Navbar, progres scroll, tombol ke atas ---------- */
(function () {
  var nav = document.getElementById('navbar');
  var bar = document.getElementById('progres-scroll');
  var atas = document.getElementById('btn-keatas');
  function saatScroll() {
    var atasDoc = window.scrollY || document.documentElement.scrollTop;
    var tinggi = document.documentElement.scrollHeight - window.innerHeight;
    if (bar) { bar.style.width = (tinggi > 0 ? (atasDoc / tinggi) * 100 : 0) + '%'; }
    if (nav) { nav.classList.toggle('nav-nyala', atasDoc > 24); }
    if (atas) { atas.classList.toggle('nyala', atasDoc > 480); }
  }
  window.addEventListener('scroll', saatScroll, { passive: true });
  saatScroll();
  if (atas) { atas.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); }); }
})();
</script>
</body>
</html>
