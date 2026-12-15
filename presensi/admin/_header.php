<?php
/* ============================================================
 * PORTAL SEKOLAH - admin/_header.php
 * Kepala layout SEMUA halaman admin aplikasi ini:
 *   - <head> lengkap (Tailwind CDN, font, ikon, CSS glossy soft-light)
 *   - SIDEBAR gelap premium bergrup: bisa DICIUTKAN jadi rel ikon
 *     (desktop), drawer + backdrop di HP, tile ikon berwarna
 *   - PENYESUAIAN UKURAN TAMPILAN: Kecil / Sedang / Besar
 *     (tersimpan di browser, berlaku di semua halaman)
 *   - TOPBAR: judul halaman + tanggal + switcher ukuran +
 *     LONCENG NOTIFIKASI aplikasi + tombol keluar
 *   - Wadah konten + banner pesan flash + helper modal generik
 *
 * Tema: "Cerah Lembut Glossy" - latar pastel terang, kartu kaca putih,
 * tombol & menu aktif glossy dengan warna AKSEN khas aplikasi ini.
 *
 * Variabel yang diset halaman pemanggil SEBELUM include:
 *   $aktif    -> id menu aktif (mis. 'dashboard')
 *   $judul    -> judul halaman (mis. 'Dashboard')
 *   $subjudul -> keterangan kecil di bawah judul
 * ============================================================ */
if (!isset($aktif))    { $aktif = ''; }
if (!isset($judul))    { $judul = 'Dashboard'; }
if (!isset($subjudul)) { $subjudul = $APP['nama']; }

/* ---------- Warna aksen -> rgb untuk bayangan/gradien CSS ---------- */
$aksen_hex = ltrim($APP['aksen'], '#');
$aksen_rgb = implode(',', sscanf($aksen_hex, '%02x%02x%02x'));

/* ---------- Daftar menu sidebar (bergrup + warna tile) ---------- */
$TILE_MAP = [
    'indigo'  => 'bg-indigo-500/10 text-indigo-300 border-indigo-400/25',
    'violet'  => 'bg-violet-500/10 text-violet-300 border-violet-400/25',
    'sky'     => 'bg-sky-500/10 text-sky-300 border-sky-400/25',
    'fuchsia' => 'bg-fuchsia-500/10 text-fuchsia-300 border-fuchsia-400/25',
    'emerald' => 'bg-emerald-500/10 text-emerald-300 border-emerald-400/25',
    'cyan'    => 'bg-cyan-500/10 text-cyan-300 border-cyan-400/25',
    'pink'    => 'bg-pink-500/10 text-pink-300 border-pink-400/25',
    'amber'   => 'bg-amber-500/10 text-amber-300 border-amber-400/25',
    'rose'    => 'bg-rose-500/10 text-rose-300 border-rose-400/25',
    'slate'   => 'bg-slate-500/10 text-slate-300 border-slate-400/25',
];

$MENU = [
    
    ['grup' => 'Menu Utama'],
    ['id' => 'dashboard', 'href' => 'dashboard.php', 'ikon' => 'layout-dashboard', 'label' => 'Dashboard', 'tile' => 'indigo'],
    ['id' => 'kiosk', 'href' => '../index.php', 'ikon' => 'monitor-play', 'label' => 'Layar Kiosk Gerbang', 'tile' => 'violet', 'luar' => true],
    ['id' => 'mobile', 'href' => 'mobile_scan.php', 'ikon' => 'smartphone', 'label' => 'Scan Mobile (HP)', 'tile' => 'sky'],
    ['grup' => 'Data Siswa'],
    ['id' => 'siswa', 'href' => 'siswa.php', 'ikon' => 'graduation-cap', 'label' => 'Data Siswa', 'tile' => 'fuchsia'],
    ['id' => 'kelas', 'href' => 'kelas.php', 'ikon' => 'school', 'label' => 'Kelas & Rombel', 'tile' => 'cyan'],
    ['grup' => 'Data Pegawai'],
    ['id' => 'guru', 'href' => 'guru.php', 'ikon' => 'presentation', 'label' => 'Data Guru', 'tile' => 'indigo'],
    ['id' => 'staf', 'href' => 'staf.php', 'ikon' => 'briefcase', 'label' => 'Staf & Waka', 'tile' => 'slate'],
    ['id' => 'akunadmin', 'href' => 'akun_admin.php', 'ikon' => 'shield-user', 'label' => 'Akun Staf Sistem', 'tile' => 'amber', 'admin' => true],
    ['id' => 'wali', 'href' => 'wali.php', 'ikon' => 'heart-handshake', 'label' => 'Akun Orang Tua', 'tile' => 'pink', 'peran' => array('kesiswaan')],
    ['grup' => 'Data Master'],
    ['id' => 'import', 'href' => 'import_warga.php', 'ikon' => 'file-spreadsheet', 'label' => 'Import Excel/CSV', 'tile' => 'pink'],
    ['id' => 'dapodik', 'href' => 'dapodik.php', 'ikon' => 'refresh-cw', 'label' => 'Sinkron Dapodik', 'tile' => 'sky', 'peran' => array('kesiswaan', 'kurikulum')],
    ['id' => 'tahun', 'href' => 'tahun_ajaran.php', 'ikon' => 'calendar-range', 'label' => 'Tahun Ajaran', 'tile' => 'indigo'],
    ['id' => 'cetak', 'href' => 'cetak_kartu.php', 'ikon' => 'credit-card', 'label' => 'Cetak Kartu Barcode', 'tile' => 'violet'],
    ['grup' => 'Presensi Harian'],
    ['id' => 'absensi', 'href' => 'absensi_kelas.php', 'ikon' => 'clipboard-check', 'label' => 'Absensi Kelas (S/I/A)', 'tile' => 'emerald'],
    ['id' => 'editpresensi', 'href' => 'edit_log.php', 'ikon' => 'pencil-line', 'label' => 'Edit Data Presensi', 'tile' => 'amber', 'admin' => true],
    ['id' => 'jamlibur', 'href' => 'jam_libur.php', 'ikon' => 'clock', 'label' => 'Jam Operasional & Libur', 'tile' => 'amber'],
    ['grup' => 'Kedisiplinan'],
    ['id' => 'aturan', 'href' => 'poin_aturan.php', 'ikon' => 'scale', 'label' => 'Aturan Poin', 'tile' => 'rose'],
    ['id' => 'poinlog', 'href' => 'poin_log.php', 'ikon' => 'list-checks', 'label' => 'Pencatatan Poin (Scan)', 'tile' => 'pink'],
    ['id' => 'lapor', 'href' => 'lapor_kejadian.php', 'ikon' => 'megaphone', 'label' => 'Lapor Kejadian (Guru)', 'tile' => 'amber'],
    ['grup' => 'Laporan & Izin'],
    ['id' => 'laporan', 'href' => 'laporan.php', 'ikon' => 'printer', 'label' => 'Laporan Cetak (PDF/Word/Excel)', 'tile' => 'amber'],
    ['id' => 'rekap', 'href' => 'rekap.php', 'ikon' => 'file-bar-chart', 'label' => 'Rekapitulasi & Ekspor', 'tile' => 'emerald'],
    ['id' => 'izin', 'href' => 'izin.php', 'ikon' => 'file-check', 'label' => 'Izin Online & Verifikasi', 'tile' => 'sky', 'peran' => array('kesiswaan', 'kurikulum', 'piket')],
    ['id' => 'izinwali', 'href' => 'izin_wali.php', 'ikon' => 'badge-check', 'label' => 'Izin Kelas Binaan (Wali)', 'tile' => 'emerald', 'peran' => array('guru', 'kesiswaan', 'kurikulum')],
    ['grup' => 'Pengaturan'],
    ['id' => 'identitas', 'href' => 'pengaturan_identitas.php', 'ikon' => 'building-2', 'label' => 'Identitas Sekolah', 'tile' => 'slate', 'admin' => true],
    ['id' => 'titik', 'href' => 'titik_absen.php', 'ikon' => 'map-pin', 'label' => 'Titik Absen (GPS)', 'tile' => 'sky', 'admin' => true],
    ['id' => 'pengaturanwa', 'href' => 'pengaturan.php', 'ikon' => 'settings-2', 'label' => 'Pengaturan & WA', 'tile' => 'emerald', 'admin' => true],
];

/* ---------- Data LONCENG NOTIFIKASI (diisi per aplikasi) ---------- */
$notif_judul = '';           // judul panel, '' = tanpa lonceng
$notif_total = 0;            // jumlah item (badge merah topbar)
$notif_riwayat = [];         // [ ['nama'=>..,'sub'=>..,'badge'=>..,'wa'=>..], ... ]
$notif_menu_badge = '';      // id menu yang diberi badge jumlah di sidebar
$notif_menu_teks = '';
$notif_menu_tautan = '';

/* Wali kelas (peran guru): lonceng & pengajuan izin hanya kelas binaan.
   Pola adopsi akun ganda bernama sama seperti siakad/admin/guru_wali.php. */
$izinFilterWaliSql = '';
if ($admin_role === 'guru') {
    $idsWaliKuNotif = array((int) $admin_id);
    $stmtWaliN = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE nama = ? AND id <> ?");
    if ($stmtWaliN) {
        mysqli_stmt_bind_param($stmtWaliN, 'si', $admin_nama, $admin_id);
        mysqli_stmt_execute($stmtWaliN);
        $resWaliN = mysqli_stmt_get_result($stmtWaliN);
        while ($rWaliN = mysqli_fetch_assoc($resWaliN)) { $idsWaliKuNotif[] = (int) $rWaliN['id']; }
        mysqli_stmt_close($stmtWaliN);
    }
    $izinFilterWaliSql = " AND u.kelas_id IN (SELECT id FROM kelas WHERE wali_id IN (" . implode(',', array_map('intval', $idsWaliKuNotif)) . "))";
    $notif_menu_teks = 'Buka menu Izin Kelas Binaan';
    $notif_menu_tautan = 'izin_wali.php';
} else {
    $notif_menu_teks = 'Buka menu Izin Online';
    $notif_menu_tautan = 'izin.php';
}
$notif_judul = 'Izin Menunggu Verifikasi';
$notif_menu_badge = $admin_role === 'guru' ? 'izinwali' : 'izin';
$qNotifC = mysqli_query($koneksi,
    "SELECT COUNT(*) AS c FROM presensi_izin i JOIN users u ON u.id = i.user_id WHERE i.status = 'Menunggu'" . $izinFilterWaliSql);
if ($qNotifC) { $notif_total = (int) mysqli_fetch_assoc($qNotifC)['c']; }
$qNotif = mysqli_query($koneksi,
    "SELECT i.id, i.tanggal, i.jenis, i.keterangan, u.nama, u.identitas
     FROM presensi_izin i JOIN users u ON u.id = i.user_id
     WHERE i.status = 'Menunggu'" . $izinFilterWaliSql . " ORDER BY i.tanggal ASC, i.id ASC LIMIT 6");
if ($qNotif) {
    while ($rN = mysqli_fetch_assoc($qNotif)) {
        $notif_riwayat[] = array(
            'nama' => $rN['nama'] . ' (' . $rN['identitas'] . ')',
            'sub' => 'Izin ' . $rN['jenis'] . ' tanggal ' . tgl_id($rN['tanggal'], false) . ' - ' . ($rN['keterangan'] !== '' ? mb_substr($rN['keterangan'], 0, 46) : 'tanpa keterangan'),
            'badge' => $rN['jenis'],
            'wa' => '',
        );
    }
}
/* ---------- Identitas sekolah + saring menu khusus peran ----------
   identitas_sekolah() membaca tabel settings (database bersama) */
$ident = identitas_sekolah();
$MENU_TAMPIL = array();
$role_sekarang = isset($_SESSION['admin_role']) ? $_SESSION['admin_role'] : '';
foreach ($MENU as $mMenu) {
    if (!empty($mMenu['admin']) && $role_sekarang !== 'admin') { continue; }
    if (!empty($mMenu['peran']) && $role_sekarang !== 'admin' && !in_array($role_sekarang, (array) $mMenu['peran'], true)) { continue; }
    $MENU_TAMPIL[] = $mMenu;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars($judul); ?> - <?php echo htmlspecialchars($APP['nama']); ?></title>

<script>
/* Ukuran tampilan dipulihkan SEBELUM halaman digambar (anti kedip) */
(function () {
  var u = 'sedang';
  try { var s = localStorage.getItem('ukuran-tampilan'); if (s === 'kecil' || s === 'sedang' || s === 'besar') { u = s; } } catch (e) {}
  document.documentElement.setAttribute('data-ukuran', u);
  var t = false;
  try { t = localStorage.getItem('sidebar-tutup') === '1'; } catch (e) {}
  if (t) { document.documentElement.setAttribute('data-sidebar', 'tutup'); }
})();
</script>
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
<script src="../assets/app.js"></script>

<style>
  * { -webkit-tap-highlight-color: transparent; }
  body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f3f5fb; color: #1e293b; min-height: 100vh; }

  /* ---------- PENYESUAIAN UKURAN TAMPILAN (rem otomatis ikut) ---------- */
  html[data-ukuran="kecil"]  { font-size: 13px; }
  html[data-ukuran="sedang"] { font-size: 14px; }
  html[data-ukuran="besar"]  { font-size: 15.5px; }

  /* ---------- Latar pastel lembut (glossy soft-light) ---------- */
  .bg-ambient {
    position: fixed; inset: 0; z-index: -2;
    background:
      radial-gradient(1000px 620px at 85% -10%, rgba(<?php echo $aksen_rgb; ?>,.16), transparent 60%),
      radial-gradient(820px 520px at -10% 32%, rgba(139,124,248,.12), transparent 55%),
      radial-gradient(900px 620px at 50% 112%, rgba(14,165,233,.10), transparent 55%),
      linear-gradient(180deg, #f8f9fe 0%, #eff3fa 100%);
  }
  .blob { position: fixed; border-radius: 9999px; filter: blur(110px); opacity: .40; z-index: -1; pointer-events: none; animation: float 14s ease-in-out infinite alternate; }
  @keyframes float { from { transform: translateY(-20px); } to { transform: translateY(24px); } }

  /* ---------- Kartu kaca putih lembut ---------- */
  .glass {
    background: rgba(255,255,255,.74);
    backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255,255,255,.95);
    box-shadow: 0 10px 34px -18px rgba(15,23,42,.22);
  }
  .glass-hover { transition: transform .25s ease, background .25s ease, box-shadow .25s ease; }
  .glass-hover:hover { transform: translateY(-2px); background: rgba(255,255,255,.95); box-shadow: 0 20px 46px -18px rgba(<?php echo $aksen_rgb; ?>,.30); }

  /* ---------- Tombol glossy (warna aksen aplikasi) ---------- */
  .btn-glossy {
    position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, <?php echo $APP['aksen']; ?> 0%, <?php echo $APP['aksen2']; ?> 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 30px -6px rgba(<?php echo $aksen_rgb; ?>,.45);
    transition: transform .2s ease, filter .2s ease, box-shadow .2s ease;
  }
  .btn-glossy:hover:not(:disabled) { transform: translateY(-1px); filter: brightness(1.06); }
  .btn-glossy:active:not(:disabled) { transform: translateY(0) scale(.985); }
  .btn-glossy:disabled { opacity: .4; cursor: not-allowed; box-shadow: none; }
  .btn-putih {
    position: relative; color: #1e293b;
    background: rgba(255,255,255,.9); border: 1px solid #e2e8f0;
    box-shadow: 0 6px 18px -8px rgba(15,23,42,.18);
    transition: transform .2s ease, filter .2s ease;
  }
  .btn-putih:hover { transform: translateY(-1px); background: #fff; }
  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }

  /* ============================================================
     SIDEBAR GELAP PREMIUM (kaca gelap + glow aksen, bisa ciut)
     ============================================================ */
  #sidebar {
    position: fixed; inset-block: 0; left: 0; width: 272px; z-index: 50;
    background: linear-gradient(180deg, #142b32 0%, #17343c 55%, #122830 100%);
    box-shadow: 20px 0 50px -28px rgba(2,6,23,.42);
    display: flex; flex-direction: column;
    transition: width .28s cubic-bezier(.4,0,.2,1), transform .3s cubic-bezier(.4,0,.2,1);
  }
  #sidebar::before {
    content: ''; position: absolute; top: -140px; left: 50%; transform: translateX(-50%);
    width: 130%; height: 300px; pointer-events: none;
    background: radial-gradient(closest-side, rgba(<?php echo $aksen_rgb; ?>,.22), transparent 72%);
  }
  @media (max-width: 1023px) {
    #sidebar { transform: translateX(-105%); width: 272px !important; box-shadow: 40px 0 90px rgba(2,6,23,.48); }
    #sidebar.sidebar-terbuka { transform: translateX(0); }
  }
  @media (min-width: 1024px) {
    body.sidebar-tutup #sidebar { width: 82px; }
    body.sidebar-tutup #sidebar .sidebar-teks,
    body.sidebar-tutup #sidebar .menu-group-name { display: none; }
    body.sidebar-tutup #sidebar .menu-group-toggle { justify-content: center; padding-left: 0; padding-right: 0; pointer-events: none; }
    body.sidebar-tutup #sidebar .menu-group-arrow { display: none; }
    body.sidebar-tutup #sidebar .menu-grup-konten { display: block !important; }
    body.sidebar-tutup #sidebar .menu-item { justify-content: center; padding-left: 0; padding-right: 0; }
    body.sidebar-tutup #sidebar .grup-label { justify-content: center; }
    body.sidebar-tutup #sidebar .grup-label::after { display: none; }
    body.sidebar-tutup #sidebar .grup-label::before { display: none; }
    body.sidebar-tutup #sidebar .logo-nama { display: none; }
    body.sidebar-tutup #sidebar .logo-ket { display: none; }
    body.sidebar-tutup #sidebar .bawah-teks { display: none; }
    body.sidebar-tutup #sidebar .menu-badge { display: none; }
    body.sidebar-tutup #sidebar .menu-luar { display: none; }
    body.sidebar-tutup #sidebar .px-3.py-2 { padding-left: .5rem; padding-right: .5rem; }
  }
  .grup-label {
    font-size: 9.5px; font-weight: 800; letter-spacing: .16em; text-transform: uppercase;
    color: #64748b; padding: 15px 12px 6px;
    display: flex; align-items: center; gap: 7px;
  }
  .grup-label::after { content: ''; flex: 1; height: 1px; background: linear-gradient(90deg, rgba(148,163,184,.28), transparent); }
  .menu-group-toggle {
    width: 100%; cursor: pointer; text-align: left; background: transparent;
    border-radius: 12px; padding-top: 10px; padding-bottom: 5px;
    transition: color .2s ease, background .2s ease, transform .2s ease;
  }
  .menu-group-toggle:hover { color: #e2e8f0; background: rgba(255,255,255,.045); transform: translateX(2px); }
  .menu-group-toggle:focus-visible { outline: 2px solid rgba(110,231,183,.8); outline-offset: 2px; }
  .menu-group-icon-wrap {
    width: 25px; height: 25px; flex: none; display: flex; align-items: center; justify-content: center;
    border: 1px solid rgba(148,163,184,.18); border-radius: 9px;
    color: #9ce4d0; background: rgba(148,163,184,.08);
    transition: transform .22s ease, color .22s ease, background .22s ease, border-color .22s ease;
  }
  .menu-group-icon { transition: transform .22s ease; }
  .menu-group-arrow { margin-left: auto; transition: transform .22s ease, color .2s ease; }
  .menu-group-toggle:hover .menu-group-icon-wrap { transform: translateY(-1px) scale(1.08); color: #d1fae5; border-color: rgba(110,231,183,.35); }
  .menu-group-toggle:hover .menu-group-icon { transform: rotate(-6deg); }
  .menu-group-toggle[aria-expanded="true"] { color: #e2e8f0; background: rgba(255,255,255,.035); }
  .menu-group-toggle[aria-expanded="true"] .menu-group-icon-wrap { color: #a7f3d0; background: rgba(16,185,129,.15); border-color: rgba(110,231,183,.28); }
  .menu-group-toggle[aria-expanded="true"] .menu-group-arrow { transform: rotate(180deg); color: #a7f3d0; }
  .menu-grup-konten { padding-left: 4px; }
  .menu-item {
    display: flex; align-items: center; gap: 11px;
    padding: 8px 10px; border-radius: 14px;
    font-size: 13px; font-weight: 700; color: #cbd5e1;
    border: 1px solid transparent;
    transition: transform .2s ease, color .2s ease, background .2s ease, border-color .2s ease, box-shadow .2s ease; text-decoration: none;
    position: relative;
  }
  .menu-item:hover { color: #f8fafc; background: rgba(255,255,255,.07); transform: translateX(3px); }
  .menu-tile {
    width: 32px; height: 32px; border-radius: 10px; flex: none;
    display: flex; align-items: center; justify-content: center;
    border: 1px solid; transition: transform .2s ease, background .2s ease, color .2s ease, border-color .2s ease;
  }
  .menu-item:hover .menu-tile { transform: scale(1.08) rotate(-3deg); }
  .menu-item.menu-aktif {
    color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, <?php echo $APP['aksen']; ?> 0%, <?php echo $APP['aksen2']; ?> 100%);
    border-color: rgba(255,255,255,.30);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 12px 30px -8px rgba(<?php echo $aksen_rgb; ?>,.75);
  }
  .menu-item.menu-aktif::before {
    content: ''; position: absolute; left: -13px; top: 50%; transform: translateY(-50%);
    width: 4px; height: 62%; border-radius: 0 4px 4px 0;
    background: <?php echo $APP['aksen']; ?>; box-shadow: 0 0 12px rgba(<?php echo $aksen_rgb; ?>,.9);
  }
  .menu-item.menu-aktif .menu-tile { background: rgba(255,255,255,.22) !important; color: #fff !important; border-color: rgba(255,255,255,.35) !important; }
  .menu-item.menu-aktif:hover { color: #fff; background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, <?php echo $APP['aksen']; ?> 0%, <?php echo $APP['aksen2']; ?> 100%); }
  @media (prefers-reduced-motion: reduce) {
    .menu-group-toggle, .menu-group-icon-wrap, .menu-group-icon, .menu-group-arrow, .menu-item, .menu-tile { transition: none !important; }
  }

  /* Tombol ciutkan sidebar (desktop) */
  #btn-ciut {
    position: absolute; right: -14px; top: 76px; z-index: 55;
    width: 28px; height: 28px; border-radius: 9999px;
    background: #ffffff; border: 1px solid #e2e8f0; color: #64748b;
    display: none; align-items: center; justify-content: center;
    box-shadow: 0 8px 22px -8px rgba(15,23,42,.35);
    transition: transform .25s ease, color .2s ease;
  }
  #btn-ciut:hover { color: <?php echo $APP['aksen2']; ?>; transform: scale(1.08); }
  @media (min-width: 1024px) { #btn-ciut { display: flex; } }
  body.sidebar-tutup #btn-ciut svg { transform: rotate(180deg); }
  #btn-ciut svg { transition: transform .3s ease; }

  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
  table { border-collapse: collapse; }
  th { text-align: left; }
  input:focus, select:focus, textarea:focus { outline: none; }
  ::-webkit-scrollbar { width: 8px; height: 8px; }
  ::-webkit-scrollbar-thumb { background: rgba(148,163,184,.45); border-radius: 8px; }
  ::-webkit-scrollbar-track { background: transparent; }
  #sidebar ::-webkit-scrollbar-thumb { background: rgba(148,163,184,.25); }
  select option { color: #1e293b; background: #ffffff; }

  /* ---------- Input form seragam ---------- */
  .inp {
    width: 100%; height: 2.625rem; padding: 0 14px; border-radius: 12px;
    background: rgba(255,255,255,.92); border: 1px solid #dbe2ec;
    color: #1e293b; font-size: 13px; font-weight: 600;
    transition: border .15s ease, box-shadow .15s ease;
  }
  textarea.inp { height: auto; padding: 10px 14px; }
  .inp:focus { border-color: rgba(<?php echo $aksen_rgb; ?>,.75); box-shadow: 0 0 0 4px rgba(<?php echo $aksen_rgb; ?>,.14); }
  .lbl { display: block; font-size: 10.5px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }

  /* ---------- SWITCHER UKURAN TAMPILAN (topbar) ---------- */
  .ukuran-switch { display: flex; align-items: center; gap: 2px; padding: 3px; border-radius: 12px; }
  .ukuran-switch button {
    width: 30px; height: 30px; border-radius: 9px; display: flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 800; color: #64748b; transition: all .18s ease;
  }
  .ukuran-switch button:hover { color: #1e293b; background: rgba(255,255,255,.9); }
  .ukuran-switch button.ukuran-aktif {
    color: #fff; background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, <?php echo $APP['aksen']; ?> 0%, <?php echo $APP['aksen2']; ?> 100%);
    box-shadow: 0 6px 16px -6px rgba(<?php echo $aksen_rgb; ?>,.6);
  }

  /* ---------- LONCENG NOTIFIKASI (topbar) ---------- */
  .panel-lonceng {
    position: absolute; right: 0; top: 48px; width: 340px; max-width: calc(100vw - 32px);
    max-height: 430px; overflow-y: auto;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 18px;
    box-shadow: 0 28px 70px -18px rgba(15,23,42,.35);
    z-index: 60;
  }
  .lonceng-titik {
    position: absolute; top: -5px; right: -5px; min-width: 19px; height: 19px; padding: 0 5px;
    border-radius: 9999px; background: linear-gradient(180deg, #fb7185, #e11d48);
    color: #fff; font-size: 10px; font-weight: 800;
    display: flex; align-items: center; justify-content: center;
    box-shadow: 0 5px 12px -3px rgba(225,29,72,.65), inset 0 1px 0 rgba(255,255,255,.4);
  }

  /* ---------- MODAL generik (dipakai semua halaman) ---------- */
  .modal-overlay {
    position: fixed; inset: 0; z-index: 70;
    background: rgba(15,23,42,.45); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
    display: flex; align-items: center; justify-content: center; padding: 16px;
    opacity: 0; pointer-events: none; transition: opacity .22s ease;
  }
  .modal-overlay.terbuka { opacity: 1; pointer-events: auto; }
  .modal-kartu {
    width: 100%; max-width: 520px; max-height: 88vh; overflow-y: auto;
    background: rgba(255,255,255,.98);
    border: 1px solid #e2e8f0; border-radius: 20px; color: #1e293b;
    box-shadow: 0 30px 90px -12px rgba(15,23,42,.40);
    transform: translateY(14px) scale(.97); transition: transform .22s ease;
  }
  .modal-overlay.terbuka .modal-kartu { transform: translateY(0) scale(1); }
  .modal-kartu .modal-kepala {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    padding: 16px 20px; border-bottom: 1px solid #e8edf5;
    position: sticky; top: 0; background: rgba(255,255,255,.92); backdrop-filter: blur(8px);
    z-index: 1;
  }
  .modal-kartu .modal-isi { padding: 20px; }
  .modal-tutup {
    width: 32px; height: 32px; border-radius: 10px; border: 1px solid #e2e8f0;
    background: #f1f5f9; color: #64748b;
    display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all .15s ease;
  }
  .modal-tutup:hover { background: #e2e8f0; color: #1e293b; }

  /* ---------- Area konten mengikuti lebar sidebar ---------- */
  #area-konten { min-height: 100vh; display: flex; flex-direction: column; transition: padding-left .28s cubic-bezier(.4,0,.2,1); }
  @media (min-width: 1024px) {
    #area-konten { padding-left: 272px; }
    body.sidebar-tutup #area-konten { padding-left: 82px; }
  }
  .ta-baris-kosong td { padding: 2rem 0; text-align: center; color: #94a3b8; font-weight: 600; }
</style>
</head>
<body class="font-jakarta">

<div class="bg-ambient"></div>
<div class="blob w-[420px] h-[420px] bg-violet-300 top-[-140px] right-[-100px]"></div>
<div class="blob w-[360px] h-[360px] bg-pink-300 bottom-[-120px] left-[-120px]" style="animation-delay:-6s"></div>
<div class="blob w-[300px] h-[300px] bg-sky-300 top-[38%] left-[44%]" style="animation-delay:-3s; opacity:.30"></div>

<!-- ================= SIDEBAR ================= -->
<aside id="sidebar">
  <button id="btn-ciut" type="button" onclick="ciutSidebar()" title="Ciutkan / lebarkan menu" aria-label="Ciutkan sidebar">
    <i data-lucide="chevron-left" class="w-4 h-4"></i>
  </button>

  <!-- Logo (klik = buka Portal) -->
  <a href="../../index.php" target="_blank" rel="noopener" title="Buka Portal Aplikasi" class="px-5 pt-6 pb-5 border-b border-white/10 flex items-center gap-3 relative">
    <?php if ($ident['sekolah_logo'] !== ''): ?>
    <img src="<?php echo e($ident['sekolah_logo']); ?>" alt="Logo sekolah" class="w-11 h-11 rounded-xl object-contain shrink-0 bg-white/95 border border-white/20 p-0.5">
    <?php else: ?>
    <div class="w-11 h-11 rounded-xl btn-glossy flex items-center justify-center shrink-0">
      <i data-lucide="<?php echo $APP['ikon']; ?>" class="w-6 h-6 text-white"></i>
    </div>
    <?php endif; ?>
    <div class="min-w-0">
      <h1 class="logo-nama text-[15px] font-extrabold tracking-wide leading-tight text-white truncate"><?php echo htmlspecialchars($APP['nama']); ?></h1>
      <p class="logo-ket text-[10px] text-slate-500 font-semibold mt-0.5 flex items-center gap-1">
        <span class="truncate"><?php echo htmlspecialchars($ident['nama_sekolah']); ?></span>
        <i data-lucide="external-link" class="w-3 h-3 opacity-60 shrink-0"></i>
      </p>
    </div>
  </a>

  <!-- PROFIL SESI LOGIN: siapa yang sedang masuk -->
  <?php $nLogin = (isset($admin_nama) && trim($admin_nama) !== '') ? trim($admin_nama) : 'A'; ?>
  <div class="px-5 pt-4 pb-3 border-b border-white/10 flex items-center gap-3 relative">
    <span class="w-10 h-10 rounded-xl btn-glossy flex items-center justify-center shrink-0 text-sm font-extrabold text-white" title="<?php echo htmlspecialchars($nLogin); ?>"><?php echo htmlspecialchars(function_exists('mb_substr') ? strtoupper(mb_substr($nLogin, 0, 1)) : strtoupper(substr($nLogin, 0, 1))); ?></span>
    <div class="min-w-0 sidebar-teks">
      <p class="text-[8.5px] font-extrabold uppercase tracking-[.16em] text-slate-500 leading-none">Login sebagai</p>
      <p class="text-[12.5px] font-extrabold text-white truncate leading-snug mt-1"><?php echo htmlspecialchars($nLogin); ?></p>
      <p class="text-[10px] font-extrabold leading-none mt-1.5 flex items-center gap-1" style="color: <?php echo $APP['aksen2']; ?>">
        <i data-lucide="shield-check" class="w-3 h-3 shrink-0"></i>
        <span class="truncate"><?php echo function_exists('label_peran') ? label_peran(isset($admin_role) ? $admin_role : '') : (isset($admin_role) ? ucfirst((string) $admin_role) : ''); ?></span>
      </p>
    </div>
  </div>

  <!-- Menu bergrup dengan dropdown -->
  <nav class="flex-1 overflow-y-auto px-3 py-2 space-y-1 relative">
    <?php
      $ikonGrupMenu = array(
          'Menu Utama' => 'layout-dashboard',
          'Data Siswa' => 'graduation-cap',
          'Data Pegawai' => 'briefcase',
          'Data Master' => 'database',
          'Presensi Harian' => 'calendar-check',
          'Kedisiplinan' => 'shield-check',
          'Laporan & Izin' => 'file-bar-chart',
          'Pengaturan' => 'settings-2',
      );
      $grupMenuAktif = '';
      $grupMenuSekarang = '';
      foreach ($MENU_TAMPIL as $itemMenu) {
          if (isset($itemMenu['grup'])) {
              $grupMenuSekarang = $itemMenu['grup'];
          } elseif ($itemMenu['id'] === $aktif) {
              $grupMenuAktif = $grupMenuSekarang;
          }
      }
      $grupMenuTerbuka = false;
      $nomorGrupMenu = 0;
    ?>
    <?php foreach ($MENU_TAMPIL as $m): ?>
      <?php if (isset($m['grup'])): ?>
        <?php if ($grupMenuTerbuka): ?></div><?php endif; ?>
        <?php $nomorGrupMenu++; $idGrupMenu = 'menu-grup-' . $nomorGrupMenu; $grupMenuTerbuka = true; ?>
        <button type="button" class="grup-label menu-group-toggle"
                aria-expanded="<?php echo $m['grup'] === $grupMenuAktif ? 'true' : 'false'; ?>"
                aria-controls="<?php echo $idGrupMenu; ?>">
          <span class="menu-group-icon-wrap" aria-hidden="true">
            <i data-lucide="<?php echo isset($ikonGrupMenu[$m['grup']]) ? $ikonGrupMenu[$m['grup']] : 'folder'; ?>" class="menu-group-icon w-3.5 h-3.5"></i>
          </span>
          <span class="menu-group-name"><?php echo htmlspecialchars($m['grup']); ?></span>
          <i data-lucide="chevron-down" class="menu-group-arrow w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
        </button>
        <div id="<?php echo $idGrupMenu; ?>" class="menu-grup-konten <?php echo $m['grup'] === $grupMenuAktif ? '' : 'hidden'; ?>">
      <?php else: ?>
      <a href="<?php echo $m['href']; ?>" <?php echo isset($m['luar']) ? 'target="_blank" rel="noopener"' : ''; ?> title="<?php echo htmlspecialchars($m['label']); ?>"
         class="menu-item <?php echo $aktif === $m['id'] ? 'menu-aktif' : ''; ?>">
        <span class="menu-tile <?php echo $TILE_MAP[$m['tile']]; ?>">
          <i data-lucide="<?php echo $m['ikon']; ?>" class="w-[16px] h-[16px]"></i>
        </span>
        <span class="sidebar-teks truncate"><?php echo $m['label']; ?></span>
        <?php if (isset($m['luar'])): ?>
        <i data-lucide="external-link" class="menu-luar w-3 h-3 ml-auto shrink-0 opacity-50"></i>
        <?php elseif ($notif_menu_badge === $m['id'] && $notif_total > 0): ?>
        <span class="menu-badge ml-auto shrink-0 badge !text-[9px] !px-2 !py-0.5 border-rose-400/40 text-rose-300 bg-rose-500/15"><?php echo $notif_total; ?></span>
        <?php endif; ?>
      </a>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($grupMenuTerbuka): ?></div><?php endif; ?>
  </nav>

  <!-- Bawah sidebar: catatan kecil (bukan menu) -->
  <div class="px-4 pb-4 pt-3 border-t border-white/10">
    <p class="bawah-teks text-[9.5px] font-bold text-slate-600 text-center tracking-wide">Portal Sekolah &bull; db_sarpras &bull; v2.1</p>
    <div class="flex items-center justify-center gap-1.5 mt-1 md:hidden">
      <a href="../../index.php" target="_blank" rel="noopener" class="w-7 h-7 rounded-lg bg-white/5 border border-white/10 flex items-center justify-center text-slate-400 hover:text-white transition" title="Buka Portal Aplikasi"><i data-lucide="layout-grid" class="w-3.5 h-3.5"></i></a>
      <a href="logout.php" class="w-7 h-7 rounded-lg bg-rose-500/10 border border-rose-400/25 flex items-center justify-center text-rose-300 hover:text-rose-200 transition" title="Keluar"><i data-lucide="log-out" class="w-3.5 h-3.5"></i></a>
    </div>
  </div>
</aside>

<!-- Latar gelap di belakang sidebar (mobile) -->
<div id="sidebar-backdrop" onclick="tutupSidebar()" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-40 hidden lg:hidden"></div>

<!-- ================= AREA KONTEN ================= -->
<div id="area-konten">

  <!-- Topbar -->
  <header class="sticky top-0 z-30 glass !bg-white/75 border-b border-slate-200/80 px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
    <div class="flex items-center gap-3 min-w-0">
      <button onclick="bukaSidebar()" class="lg:hidden w-10 h-10 rounded-xl glass flex items-center justify-center shrink-0" aria-label="Buka menu">
        <i data-lucide="menu" class="w-5 h-5 text-slate-600"></i>
      </button>
      <div class="min-w-0">
        <h2 class="text-sm sm:text-base font-extrabold truncate leading-tight text-slate-800"><?php echo htmlspecialchars($judul); ?></h2>
        <p class="text-[10px] text-slate-400 font-medium truncate hidden sm:block"><?php echo htmlspecialchars($subjudul); ?></p>
      </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <!-- IDENTITAS SESI LOGIN: nama + peran -->
      <span class="glass rounded-xl px-3 py-2 text-[11px] font-extrabold text-slate-700 flex items-center gap-2 hidden md:flex" title="Sesi login saat ini">
        <i data-lucide="circle-user-round" class="w-4 h-4 shrink-0" style="color: <?php echo $APP['aksen']; ?>"></i>
        <span class="truncate max-w-[140px]"><?php echo htmlspecialchars(isset($admin_nama) ? $admin_nama : 'Pengguna'); ?></span>
        <span class="badge border-slate-200 text-slate-500 bg-slate-50 text-[9px] hidden xl:inline-flex"><?php echo function_exists('label_peran') ? label_peran(isset($admin_role) ? $admin_role : '') : ''; ?></span>
      </span>
      <span class="glass rounded-xl px-3 py-2 text-[11px] font-bold text-slate-500 flex items-center gap-1.5 hidden xl:flex">
        <i data-lucide="calendar-days" class="w-3.5 h-3.5" style="color: <?php echo $APP['aksen']; ?>"></i>
        <span id="tanggal-topbar">-</span>
      </span>

      <!-- SWITCHER UKURAN TAMPILAN: kecil / sedang / besar -->
      <div class="ukuran-switch glass" title="Ukuran tampilan">
        <button type="button" data-u="kecil"  title="Tampilan kecil"><i data-lucide="a-arrow-down" class="w-4 h-4"></i></button>
        <button type="button" data-u="sedang" title="Tampilan sedang"><i data-lucide="type" class="w-4 h-4"></i></button>
        <button type="button" data-u="besar"  title="Tampilan besar"><i data-lucide="a-arrow-up" class="w-4 h-4"></i></button>
      </div>

      <?php if ($notif_judul !== ''): ?>
      <!-- LONCENG NOTIFIKASI APLIKASI -->
      <div class="relative">
        <button id="btn-lonceng" type="button" onclick="toggleLonceng(event)" aria-label="Notifikasi"
                class="relative w-10 h-10 rounded-xl glass glass-hover flex items-center justify-center">
          <i data-lucide="bell-ring" class="w-[18px] h-[18px]" style="color: <?php echo $APP['aksen']; ?>"></i>
          <?php if ($notif_total > 0): ?>
          <span class="lonceng-titik"><?php echo $notif_total; ?></span>
          <?php endif; ?>
        </button>
        <div id="panel-lonceng" class="panel-lonceng hidden">
          <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-2 sticky top-0 bg-white/95 backdrop-blur z-[1]">
            <p class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
              <i data-lucide="alarm-clock" class="w-3.5 h-3.5 text-rose-500"></i> <?php echo htmlspecialchars($notif_judul); ?>
            </p>
            <span class="badge border-rose-300 text-rose-600 bg-rose-50 text-[9px]"><?php echo $notif_total; ?></span>
          </div>
          <?php if (count($notif_riwayat) === 0): ?>
          <div class="px-4 py-6 text-center">
            <i data-lucide="check-circle-2" class="w-7 h-7 text-emerald-500 mx-auto"></i>
            <p class="text-[11px] text-slate-500 font-semibold mt-1.5">Tidak ada yang perlu ditindak.</p>
          </div>
          <?php else: ?>
          <?php foreach ($notif_riwayat as $l): ?>
          <div class="px-4 py-2.5 border-b border-slate-100 hover:bg-slate-50/80 transition">
            <div class="flex items-center justify-between gap-2">
              <p class="text-xs font-extrabold text-slate-800 truncate"><?php echo htmlspecialchars($l['nama']); ?></p>
              <?php if ($l['badge'] !== ''): ?>
              <span class="badge border-rose-300 text-rose-600 bg-rose-50 text-[9px] shrink-0"><?php echo htmlspecialchars($l['badge']); ?></span>
              <?php endif; ?>
            </div>
            <p class="text-[10px] text-slate-500 mt-0.5 truncate"><?php echo htmlspecialchars($l['sub']); ?></p>
            <?php if ($l['wa'] !== ''): ?>
            <a href="<?php echo htmlspecialchars($l['wa']); ?>" target="_blank" rel="noopener"
               class="mt-1.5 inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-300 text-emerald-600 text-[10px] font-extrabold hover:bg-emerald-100 transition">
              <i data-lucide="message-circle" class="w-3 h-3"></i> Hubungi via WA
            </a>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
          <?php endif; ?>
          <?php if ($notif_menu_teks !== ''): ?>
          <a href="<?php echo $notif_menu_tautan; ?>" class="flex px-4 py-3 text-[11px] font-extrabold hover:bg-slate-50 transition items-center justify-center gap-1.5" style="color: <?php echo $APP['aksen2']; ?>">
            <?php echo htmlspecialchars($notif_menu_teks); ?> <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
          </a>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <a href="logout.php" title="Keluar (Logout)" class="w-10 h-10 rounded-xl flex items-center justify-center bg-rose-50 border border-rose-200 text-rose-600 hover:bg-rose-100 transition shrink-0">
        <i data-lucide="log-out" class="w-[18px] h-[18px]"></i>
      </a>
    </div>
  </header>

  <main class="flex-1 px-4 sm:px-6 py-6 w-full max-w-7xl mx-auto">

  <?php if (function_exists('get_setting') && get_setting('sumber_data', 'manual') === 'dapodik'): ?>
  <div class="fade-in mb-5 rounded-xl border border-cyan-300 bg-cyan-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="refresh-cw" class="w-5 h-5 text-cyan-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-cyan-800 leading-snug">
      <b>Mode Sinkron Dapodik aktif</b> - data induk (siswa, guru/staf, kelas, mapel, beban mengajar) dikelola lewat sinkronisasi Dapodik. Perubahan manual dapat tertimpa saat sinkron berikutnya. <a href="dapodik.php" class="underline font-extrabold">Kelola sinkronisasi</a>
    </p>
  </div>
  <?php endif; ?>

  <?php if ($flash_ok !== ''): ?>
  <div class="fade-in mb-5 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-emerald-800 leading-snug"><?php echo $flash_ok; ?></p>
  </div>
  <?php endif; ?>
  <?php if ($flash_err !== ''): ?>
  <div class="fade-in mb-5 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-rose-800 leading-snug"><?php echo $flash_err; ?></p>
  </div>
  <?php endif; ?>

<script>
/* ---------- Sidebar mobile (drawer) ---------- */
function bukaSidebar() {
  document.getElementById('sidebar').classList.add('sidebar-terbuka');
  document.getElementById('sidebar-backdrop').classList.remove('hidden');
}
function tutupSidebar() {
  document.getElementById('sidebar').classList.remove('sidebar-terbuka');
  document.getElementById('sidebar-backdrop').classList.add('hidden');
}

/* ---------- Ciut / lebarkan sidebar (desktop, tersimpan) ---------- */
function ciutSidebar() {
  var tutup = document.body.classList.toggle('sidebar-tutup');
  try { localStorage.setItem('sidebar-tutup', tutup ? '1' : '0'); } catch (e) {}
}
(function () {
  var awal = document.documentElement.getAttribute('data-sidebar') === 'tutup';
  if (awal && window.matchMedia('(min-width: 1024px)').matches) {
    document.body.classList.add('sidebar-tutup');
  }
})();

/* ---------- Tanggal di topbar ---------- */
(function () {
  var el = document.getElementById('tanggal-topbar');
  if (el) { el.textContent = new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }); }
})();
if (window.lucide) { lucide.createIcons(); }

/* ---------- Dropdown grup navigasi sidebar ---------- */
(function () {
  document.querySelectorAll('.menu-group-toggle').forEach(function (tombol) {
    tombol.addEventListener('click', function () {
      var isi = document.getElementById(tombol.getAttribute('aria-controls'));
      if (!isi) { return; }
      var buka = tombol.getAttribute('aria-expanded') !== 'true';
      tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');
      isi.classList.toggle('hidden', !buka);
    });
  });
})();

/* ---------- Switcher ukuran tampilan (kecil/sedang/besar) ---------- */
(function () {
  var tombol = document.querySelectorAll('.ukuran-switch button');
  function tandai(u) {
    tombol.forEach(function (b) { b.classList.toggle('ukuran-aktif', b.getAttribute('data-u') === u); });
  }
  function gantiUkuran(u) {
    document.documentElement.setAttribute('data-ukuran', u);
    try { localStorage.setItem('ukuran-tampilan', u); } catch (e) {}
    tandai(u);
    if (typeof pesanToast === 'function') {
      pesanToast(u === 'kecil' ? 'Tampilan kecil (imut) aktif.' : (u === 'besar' ? 'Tampilan besar aktif.' : 'Tampilan sedang aktif.'), 'ok');
    }
  }
  tombol.forEach(function (b) {
    b.addEventListener('click', function () { gantiUkuran(b.getAttribute('data-u')); });
  });
  tandai(document.documentElement.getAttribute('data-ukuran') || 'sedang');
})();

/* ---------- Lonceng notifikasi (buka/tutup + klik luar) ---------- */
function toggleLonceng(ev) {
  if (ev) { ev.stopPropagation(); }
  var panel = document.getElementById('panel-lonceng');
  if (!panel) return;
  panel.classList.toggle('hidden');
  if (!panel.classList.contains('hidden')) { lucide.createIcons(); }
}
document.addEventListener('click', function (e) {
  var panel = document.getElementById('panel-lonceng');
  var btn = document.getElementById('btn-lonceng');
  if (!panel || panel.classList.contains('hidden')) return;
  if (e.target === panel || panel.contains(e.target) || (btn && (e.target === btn || btn.contains(e.target)))) return;
  panel.classList.add('hidden');
});
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') {
    var panel = document.getElementById('panel-lonceng');
    if (panel) { panel.classList.add('hidden'); }
  }
});

/* ---------- Helper MODAL generik ---------- */
function bukaModal(id) {
  var m = document.getElementById(id);
  if (!m) return;
  m.classList.add('terbuka');
  document.body.style.overflow = 'hidden';
  lucide.createIcons();
}
function tutupModal(id) {
  var m = document.getElementById(id);
  if (!m) return;
  m.classList.remove('terbuka');
  document.body.style.overflow = '';
}
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-overlay.terbuka').forEach(function (m) {
      m.classList.remove('terbuka');
    });
    document.body.style.overflow = '';
  }
});
</script>
