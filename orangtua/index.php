<?php
/* ============================================================
 * PORTAL ORANG TUA - orangtua/index.php
 * ------------------------------------------------------------
 * HALAMAN LOGIN WALI / ORANG TUA (portal pencapaian anak).
 *   - Akun berasal dari tabel `wali` (dikelola admin sekolah).
 *   - Jika wali sudah pernah login lewat halaman login aplikasi
 *     mana pun (sesi `wali_id` sama), langsung diteruskan ke
 *     dashboard tanpa login dua kali.
 *   - Tampilan imut pastel emerald + aksen amber, responsif HP.
 *   - Logo & nama sekolah otomatis dari Pengaturan Identitas
 *     Sekolah yang dipakai bersama semua aplikasi.
 *   - KREDENSIAL DIPERJELAS: kotak petunjuk akun demo (bawaan
 *     database) ditampilkan; sekolah dapat menyembunyikannya
 *     dengan mengubah setting `akun_demo_ortu` menjadi '0'
 *     (tabel settings, dipakai bersama semua aplikasi).
 * ============================================================ */
session_start();

require_once __DIR__ . '/../koneksi.php';

/* ---------- Sudah login (dari sini atau aplikasi lain) ---------- */
if (isset($_SESSION['wali_setup_id']) && (int) $_SESSION['wali_setup_id'] > 0) {
    header('Location: ganti_password.php');
    exit;
}
if (isset($_SESSION['wali_id']) && (int) $_SESSION['wali_id'] > 0) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? trim($_POST['password']) : '';

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = mysqli_prepare($koneksi,
            "SELECT id, nama, username, password, password_reset_required FROM wali WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $username);
        mysqli_stmt_execute($stmt);
        $wali = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($wali && cek_password($password, $wali['password'], 'wali', (int) $wali['id'])) {
            session_regenerate_id(true);
            unset($_SESSION['wali_id'], $_SESSION['wali_nama'], $_SESSION['wali_setup_id'], $_SESSION['wali_setup_nama'], $_SESSION['wali_setup_tujuan'], $_SESSION['wali_reset_token']);
            if ((int) $wali['password_reset_required'] === 1) {
                $_SESSION['wali_setup_id'] = (int) $wali['id'];
                $_SESSION['wali_setup_nama'] = $wali['nama'];
                $_SESSION['wali_setup_tujuan'] = 'orangtua';
                header('Location: ganti_password.php');
                exit;
            }
            $_SESSION['wali_id']   = (int) $wali['id'];
            $_SESSION['wali_nama'] = $wali['nama'];
            header('Location: dashboard.php');
            exit;
        }
        $error = 'Username atau password salah. Silakan hubungi pihak sekolah.';
    }
}

$ident = identitas_sekolah(true);

/* Petunjuk akun demo (bila tabel wali bawaan belum diganti sekolah) */
$tampilkan_demo = get_setting('akun_demo_ortu', '1') === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Portal Orang Tua &mdash; <?php echo htmlspecialchars($ident['nama_sekolah']); ?></title>
<meta name="description" content="Portal orang tua: pantau kehadiran, kedisiplinan, dan pencapaian kemampuan anak.">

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
  body { font-family: 'Plus Jakarta Sans', sans-serif; }
  .blob {
    position: fixed; border-radius: 9999px; filter: blur(70px);
    opacity: .45; pointer-events: none; animation: melayang 14s ease-in-out infinite;
  }
  @keyframes melayang {
    0%, 100% { transform: translateY(0) scale(1); }
    50%      { transform: translateY(-26px) scale(1.06); }
  }
  @media (prefers-reduced-motion: reduce) { .blob { animation: none; } }
  .kartu-masuk {
    background: rgba(255,255,255,.88);
    border: 1px solid rgba(16,185,129,.25);
    box-shadow: 0 30px 80px -22px rgba(6,78,59,.35);
    backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
  }
  .tombol-masuk {
    background: linear-gradient(180deg, rgba(255,255,255,.28) 0%, rgba(255,255,255,0) 45%),
                linear-gradient(180deg, #10b981 0%, #059669 100%);
    box-shadow: 0 14px 30px -10px rgba(5,150,105,.65), inset 0 1px 0 rgba(255,255,255,.35);
    transition: transform .18s ease, filter .18s ease;
  }
  .tombol-masuk:hover { transform: translateY(-2px); filter: brightness(1.05); }
  .tombol-masuk:active { transform: translateY(0) scale(.98); }
  input { outline: none; }
  input:focus { border-color: #10b981 !important; box-shadow: 0 0 0 4px rgba(16,185,129,.14); }
  .fade-up { animation: fadeUp .6s ease both; }
  @keyframes fadeUp { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: none; } }
  .ikon-goyang { animation: goyang 3.2s ease-in-out infinite; }
  @keyframes goyang { 0%,100% { transform: rotate(-6deg); } 50% { transform: rotate(6deg); } }
  @media (prefers-reduced-motion: reduce) { .ikon-goyang, .fade-up { animation: none; } }
</style>
</head>
<body class="min-h-screen bg-gradient-to-br from-emerald-50 via-teal-50 to-amber-50 text-slate-800">

<div class="blob w-80 h-80 bg-emerald-300 top-[-90px] right-[-60px]"></div>
<div class="blob w-72 h-72 bg-amber-200 bottom-[-80px] left-[-70px]" style="animation-delay:-5s"></div>
<div class="blob w-56 h-56 bg-teal-300 top-[45%] left-[8%] opacity-30" style="animation-delay:-9s"></div>

<main class="relative min-h-screen flex items-center justify-center px-4 py-10">

  <div class="w-full max-w-md fade-up">

    <!-- Kartu salam sekolah -->
    <div class="text-center mb-6">
      <?php if ($ident['sekolah_logo'] !== ''): ?>
      <img src="<?php echo htmlspecialchars($ident['sekolah_logo']); ?>" alt="Logo sekolah"
           class="w-20 h-20 mx-auto rounded-2xl bg-white shadow-lg border border-emerald-100 object-contain p-1.5">
      <?php else: ?>
      <div class="w-20 h-20 mx-auto rounded-2xl tombol-masuk flex items-center justify-center shadow-lg">
        <i data-lucide="heart-handshake" class="w-10 h-10 text-white ikon-goyang"></i>
      </div>
      <?php endif; ?>
      <h1 class="mt-4 text-xl sm:text-2xl font-extrabold text-emerald-900 tracking-tight">
        <?php echo htmlspecialchars($ident['nama_sekolah']); ?>
      </h1>
      <p class="text-[11px] sm:text-xs font-bold text-emerald-600/80 tracking-[.18em] uppercase mt-1">Portal Orang Tua</p>
    </div>

    <!-- Kartu login -->
    <div class="kartu-masuk rounded-3xl p-6 sm:p-8">
      <div class="flex items-center gap-3 mb-1">
        <div class="w-11 h-11 rounded-2xl bg-emerald-100 border border-emerald-200 flex items-center justify-center shrink-0">
          <i data-lucide="users-round" class="w-6 h-6 text-emerald-600"></i>
        </div>
        <div>
          <h2 class="text-base font-extrabold text-slate-800 leading-tight">Masuk Akun Wali</h2>
          <p class="text-[11px] text-slate-500 font-medium">Pantau pencapaian & kehadiran anak Anda</p>
        </div>
      </div>

      <?php if ($error !== ''): ?>
      <div class="mt-4 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-start gap-2.5">
        <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-600 mt-0.5 shrink-0"></i>
        <p class="text-xs font-semibold text-rose-700 leading-snug"><?php echo htmlspecialchars($error); ?></p>
      </div>
      <?php endif; ?>

      <?php if ($tampilkan_demo): ?>
      <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 flex items-start gap-2.5">
        <i data-lucide="key-round" class="w-4 h-4 text-amber-600 mt-0.5 shrink-0"></i>
        <p class="text-[11px] font-semibold text-amber-800 leading-relaxed">
          <b>Akun demo bawaan sistem:</b> username <span class="font-mono bg-white/70 px-1.5 py-0.5 rounded border border-amber-300">wali</span>
          &bull; password <span class="font-mono bg-white/70 px-1.5 py-0.5 rounded border border-amber-300">wali123</span>
          (terhubung ke anak demo Budi Santoso &amp; Andi Pratama).<br>
          Untuk orang tua asli: akun dapat dibuat otomatis saat siswa ditambahkan, atau dikelola sekolah di
          <b>E-Presensi &rarr; menu Akun Orang Tua</b>. Kata sandi sementara wajib diganti saat login pertama.
          Petunjuk demo ini bisa disembunyikan sekolah lewat
          setting <span class="font-mono">akun_demo_ortu = 0</span>.
        </p>
      </div>
      <?php endif; ?>

      <form method="post" action="index.php" class="mt-5 space-y-4" autocomplete="off">
        <div>
          <label for="username" class="block text-[10.5px] font-extrabold tracking-[.08em] uppercase text-slate-500 mb-1.5">Username Wali</label>
          <div class="relative">
            <i data-lucide="user" class="w-4 h-4 text-emerald-500 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
            <input id="username" name="username" type="text" required
                   class="w-full h-12 rounded-2xl border border-emerald-200 bg-white/90 pl-10 pr-4 text-sm font-semibold text-slate-800 placeholder:text-slate-400 transition"
                   placeholder="username dari sekolah">
          </div>
        </div>
        <div>
          <label for="password" class="block text-[10.5px] font-extrabold tracking-[.08em] uppercase text-slate-500 mb-1.5">Password</label>
          <div class="relative">
            <i data-lucide="key-round" class="w-4 h-4 text-emerald-500 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
            <input id="password" name="password" type="password" required
                   class="w-full h-12 rounded-2xl border border-emerald-200 bg-white/90 pl-10 pr-11 text-sm font-semibold text-slate-800 placeholder:text-slate-400 transition"
                   placeholder="password Anda">
            <button type="button" id="btn-lihat" title="Lihat / sembunyikan password"
                    class="absolute right-2 top-1/2 -translate-y-1/2 w-8 h-8 rounded-xl bg-emerald-50 hover:bg-emerald-100 flex items-center justify-center transition">
              <i data-lucide="eye" class="w-4 h-4 text-emerald-600"></i>
            </button>
          </div>
        </div>

        <button type="submit"
                class="w-full h-12 rounded-2xl tombol-masuk text-white text-sm font-extrabold flex items-center justify-center gap-2">
          <i data-lucide="log-in" class="w-4 h-4"></i> Masuk Portal Orang Tua
        </button>
      </form>

      <div class="mt-5 pt-4 border-t border-emerald-100/80 flex items-start gap-2.5">
        <i data-lucide="info" class="w-3.5 h-3.5 text-amber-500 mt-0.5 shrink-0"></i>
        <p class="text-[10.5px] leading-relaxed text-slate-500 font-medium">
          Akun wali diberikan oleh pihak sekolah. Lupa password? Silakan hubungi
          wali kelas anak Anda atau kantor sekolah.
        </p>
      </div>
    </div>

    <p class="text-center text-[10px] font-semibold text-slate-400 mt-6">
      &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($ident['nama_sekolah']); ?> &bull; Portal Orang Tua
    </p>
  </div>
</main>

<script>
if (window.lucide) { lucide.createIcons(); }
function lihatPassword() {
  var i = document.getElementById('password');
  var tampil = i.type === 'password';
  i.type = tampil ? 'text' : 'password';
  this.innerHTML = '<i data-lucide="' + (tampil ? 'eye-off' : 'eye') + '" class="w-4 h-4 text-emerald-600"></i>';
  if (window.lucide) { lucide.createIcons(); }
}
document.getElementById('btn-lihat').addEventListener('click', function () { lihatPassword.call(this); });
</script>
</body>
</html>
