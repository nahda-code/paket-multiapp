<?php
/* ============================================================
 * PORTAL SEKOLAH - admin/_init.php  (identik di semua aplikasi)
 * Dipanggil di baris awal SETIAP halaman admin.
 *   - Wajib login (akun STAFF dari tabel admins)
 *   - Gerbang peran: hanya peran yang boleh masuk aplikasi ini
 *     (didefinisikan di $APP_DAFTAR pada koneksi.php pusat di folder induk)
 *     yang bisa membuka halaman admin aplikasi. Peran 'admin'
 *     selalu boleh masuk ke semua aplikasi.
 *   - Koneksi database + identitas admin + pesan flash
 *   - Helper badge & gate peran per halaman
 * CATATAN SSO: semua aplikasi berada di satu domain/folder induk,
 * jadi satu kali login di aplikasi mana pun otomatis berlaku di
 * aplikasi lain (sesi PHP yang sama), selama perannya diizinkan.
 * ============================================================ */
session_start();

/* ---------- Wajib login ---------- */
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../../koneksi.php';

/* ---------- Gerbang peran aplikasi ---------- */
if ($_SESSION['admin_role'] !== 'admin' && !in_array($_SESSION['admin_role'], $APP['roles'], true)) {
    header('Location: login.php?err=akses');
    exit;
}

$admin_id   = (int) $_SESSION['admin_id'];
$admin_nama = isset($_SESSION['admin_nama']) ? $_SESSION['admin_nama'] : 'Admin';
$admin_role = isset($_SESSION['admin_role']) ? $_SESSION['admin_role'] : 'admin';

/* ---------- Pesan flash (pola POST-Redirect-GET) ---------- */
$flash_ok  = isset($_SESSION['flash_ok'])  ? $_SESSION['flash_ok']  : '';
$flash_err = isset($_SESSION['flash_err']) ? $_SESSION['flash_err'] : '';
unset($_SESSION['flash_ok'], $_SESSION['flash_err']);

/* ---------- Simpan pesan flash untuk request berikutnya ---------- */
function flash_ok($pesan)  { $_SESSION['flash_ok']  = $pesan; }
function flash_err($pesan) { $_SESSION['flash_err'] = $pesan; }

/* ---------- Gerbang peran PER HALAMAN ----------
   Contoh: boleh(array('admin','kesiswaan')) atau redirect dashboard. */
function boleh(array $peran) {
    global $admin_role;
    if ($admin_role === 'admin' || in_array($admin_role, $peran, true)) { return true; }
    return false;
}

/* Label peran untuk tampilan */
function label_peran($peran) {
    $daftar = array(
        'admin'      => 'Administrator',
        'kesiswaan'  => 'Admin Kesiswaan',
        'piket'      => 'Guru Piket',
        'kurikulum'  => 'Waka Kurikulum',
        'guru'       => 'Guru',
        'pustakawan' => 'Pustakawan',
        'sarpras'    => 'Waka Sarpras',
        'kabeng'     => 'Kabeng Lab',
        'toolman'    => 'Toolman Lab',
        'bk'         => 'Guru BK',
        'uks'        => 'Petugas UKS',
    );
    return isset($daftar[$peran]) ? $daftar[$peran] : ucfirst((string) $peran);
}

/* ---------- Badge umum ---------- */
function badge_pill($teks, $warna = 'slate') {
    $peta = array(
        'emerald' => 'border-emerald-400/40 text-emerald-600 bg-emerald-400/10',
        'amber'   => 'border-amber-400/40 text-amber-600 bg-amber-400/10',
        'rose'    => 'border-rose-400/40 text-rose-600 bg-rose-400/10',
        'sky'     => 'border-sky-400/40 text-sky-600 bg-sky-400/10',
        'indigo'  => 'border-indigo-400/40 text-indigo-600 bg-indigo-400/10',
        'violet'  => 'border-violet-400/40 text-violet-600 bg-violet-400/10',
        'cyan'    => 'border-cyan-400/40 text-cyan-600 bg-cyan-400/10',
        'fuchsia' => 'border-fuchsia-400/40 text-fuchsia-600 bg-fuchsia-400/10',
        'slate'   => 'border-slate-300 text-slate-600 bg-slate-50',
    );
    $kelas = isset($peta[$warna]) ? $peta[$warna] : $peta['slate'];
    return '<span class="badge ' . $kelas . '"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>' . htmlspecialchars((string) $teks) . '</span>';
}

function badge_status_warga($status) {
    if ($status === 'aktif')  { return badge_pill('Aktif', 'emerald'); }
    if ($status === 'lulus')  { return badge_pill('Lulus', 'sky'); }
    if ($status === 'mutasi') { return badge_pill('Mutasi', 'amber'); }
    return badge_pill($status, 'slate');
}

/* ---------- Daftar nilai kondisi barang ---------- */
function daftar_kondisi() {
    return array('Baik', 'Rusak Ringan', 'Rusak Berat');
}

function badge_kondisi($kondisi) {
    $kondisi = ($kondisi === '' || $kondisi === null) ? 'Baik' : $kondisi;
    if ($kondisi === 'Baik')        { return badge_pill('Baik', 'emerald'); }
    if ($kondisi === 'Rusak Ringan'){ return badge_pill('Rusak Ringan', 'amber'); }
    if ($kondisi === 'Rusak Berat') { return badge_pill('Rusak Berat', 'rose'); }
    return badge_pill((string) $kondisi, 'slate');
}
