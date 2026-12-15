<?php
/* ============================================================
 * PORTAL ORANG TUA - ganti_password.php
 * Wajib mengganti kata sandi sementara sebelum membuka portal.
 * ============================================================ */
session_start();
require_once __DIR__ . '/../koneksi.php';

$wali_setup_id = (int) (isset($_SESSION['wali_setup_id']) ? $_SESSION['wali_setup_id'] : 0);
if ($wali_setup_id <= 0) {
    header('Location: index.php');
    exit;
}

$stmtWali = mysqli_prepare($koneksi,
    "SELECT id, nama, password, password_reset_required FROM wali WHERE id = ? LIMIT 1");
if (!$stmtWali) {
    http_response_code(500);
    exit('Tidak dapat memeriksa akun orang tua. Silakan hubungi administrator.');
}
mysqli_stmt_bind_param($stmtWali, 'i', $wali_setup_id);
if (!mysqli_stmt_execute($stmtWali)) {
    mysqli_stmt_close($stmtWali);
    http_response_code(500);
    exit('Tidak dapat memeriksa akun orang tua. Silakan coba kembali.');
}
$wali = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtWali));
mysqli_stmt_close($stmtWali);

if (!$wali) {
    unset($_SESSION['wali_setup_id'], $_SESSION['wali_setup_nama'], $_SESSION['wali_setup_tujuan'], $_SESSION['wali_reset_token']);
    header('Location: index.php');
    exit;
}

$tujuanPortal = isset($_SESSION['wali_setup_tujuan']) && $_SESSION['wali_setup_tujuan'] === 'presensi'
    ? 'presensi'
    : 'orangtua';

if ((int) $wali['password_reset_required'] !== 1) {
    session_regenerate_id(true);
    $_SESSION['wali_id'] = (int) $wali['id'];
    $_SESSION['wali_nama'] = $wali['nama'];
    unset($_SESSION['wali_setup_id'], $_SESSION['wali_setup_nama'], $_SESSION['wali_setup_tujuan'], $_SESSION['wali_reset_token']);
    header('Location: ' . ($tujuanPortal === 'presensi' ? '../presensi/portal_ortu.php' : 'dashboard.php'));
    exit;
}

if (!isset($_SESSION['wali_reset_token'])) {
    $_SESSION['wali_reset_token'] = bin2hex(random_bytes(32));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $passwordSementara = isset($_POST['password_sementara']) ? (string) $_POST['password_sementara'] : '';
    $passwordBaru = isset($_POST['password_baru']) ? (string) $_POST['password_baru'] : '';
    $konfirmasi = isset($_POST['konfirmasi']) ? (string) $_POST['konfirmasi'] : '';

    $infoHash = password_get_info($wali['password']);
    $passwordSementaraValid = !empty($infoHash['algo'])
        ? password_verify($passwordSementara, $wali['password'])
        : hash_equals((string) $wali['password'], $passwordSementara);

    if (!hash_equals($_SESSION['wali_reset_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (!$passwordSementaraValid) {
        $error = 'Kata sandi sementara tidak sesuai.';
    } elseif (strlen($passwordBaru) < 10) {
        $error = 'Kata sandi baru minimal 10 karakter.';
    } elseif ($passwordBaru !== $konfirmasi) {
        $error = 'Konfirmasi kata sandi baru tidak sama.';
    } elseif ($passwordBaru === (string) $wali['username']) {
        $error = 'Kata sandi baru harus berbeda dari username (NISN).';
    } elseif (password_verify($passwordBaru, $wali['password']) || hash_equals((string) $wali['password'], $passwordBaru)) {
        $error = 'Kata sandi baru harus berbeda dari kata sandi sementara.';
    } else {
        $hashBaru = password_hash($passwordBaru, PASSWORD_DEFAULT);
        $upd = mysqli_prepare($koneksi,
            "UPDATE wali SET password = ?, password_reset_required = 0
             WHERE id = ? AND password_reset_required = 1");
        if (!$upd) {
            $error = 'Tidak dapat menyiapkan perubahan kata sandi. Silakan coba kembali.';
        } else {
            mysqli_stmt_bind_param($upd, 'si', $hashBaru, $wali_setup_id);
            if (mysqli_stmt_execute($upd) && mysqli_stmt_affected_rows($upd) === 1) {
                session_regenerate_id(true);
                $_SESSION['wali_id'] = (int) $wali['id'];
                $_SESSION['wali_nama'] = $wali['nama'];
                unset($_SESSION['wali_setup_id'], $_SESSION['wali_setup_nama'], $_SESSION['wali_setup_tujuan'], $_SESSION['wali_reset_token']);
                header('Location: ' . ($tujuanPortal === 'presensi' ? '../presensi/portal_ortu.php' : 'dashboard.php'));
                exit;
            }
            $error = 'Kata sandi gagal diperbarui. Silakan coba kembali.';
            mysqli_stmt_close($upd);
        }
    }
}

$namaWali = htmlspecialchars((string) $wali['nama'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ganti Kata Sandi - Portal Orang Tua</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  body { font-family: 'Plus Jakarta Sans', sans-serif; }
  .kartu { background: rgba(255,255,255,.9); border: 1px solid rgba(16,185,129,.22); box-shadow: 0 28px 80px -24px rgba(6,78,59,.28); backdrop-filter: blur(14px); }
  .tombol { background: linear-gradient(180deg, #34d399, #059669); box-shadow: 0 12px 26px -10px rgba(5,150,105,.65); transition: transform .18s ease, filter .18s ease; }
  .tombol:hover { transform: translateY(-1px); filter: brightness(1.04); }
  input { outline: none; }
  input:focus { border-color: #10b981 !important; box-shadow: 0 0 0 4px rgba(16,185,129,.14); }
</style>
</head>
<body class="min-h-screen bg-gradient-to-br from-emerald-50 via-teal-50 to-amber-50 text-slate-800">
<main class="min-h-screen flex items-center justify-center px-4 py-10">
  <section class="kartu w-full max-w-md rounded-3xl p-6 sm:p-8">
    <div class="w-12 h-12 rounded-2xl bg-emerald-100 border border-emerald-200 text-emerald-700 flex items-center justify-center font-extrabold text-lg">1</div>
    <h1 class="mt-4 text-xl font-extrabold">Buat kata sandi baru</h1>
    <p class="mt-1 text-sm text-slate-500">Halo <?php echo $namaWali; ?>. Demi keamanan, ganti kata sandi sementara sebelum masuk ke portal.</p>

    <?php if ($error !== ''): ?>
    <div class="mt-4 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form method="post" action="ganti_password.php" class="mt-5 space-y-4" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['wali_reset_token'], ENT_QUOTES, 'UTF-8'); ?>">
      <div>
        <label for="password_sementara" class="block text-xs font-extrabold text-slate-600 mb-1.5">Kata sandi sementara</label>
        <input id="password_sementara" name="password_sementara" type="password" required autocomplete="current-password"
               class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-sm">
      </div>
      <div>
        <label for="password_baru" class="block text-xs font-extrabold text-slate-600 mb-1.5">Kata sandi baru</label>
        <input id="password_baru" name="password_baru" type="password" minlength="10" required autocomplete="new-password"
               class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-sm">
        <p class="mt-1 text-[10px] text-slate-400">Minimal 10 karakter dan berbeda dari kata sandi sementara.</p>
      </div>
      <div>
        <label for="konfirmasi" class="block text-xs font-extrabold text-slate-600 mb-1.5">Ulangi kata sandi baru</label>
        <input id="konfirmasi" name="konfirmasi" type="password" minlength="10" required autocomplete="new-password"
               class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-sm">
      </div>
      <button type="submit" class="tombol w-full h-11 rounded-xl text-sm font-extrabold text-white">Simpan &amp; masuk portal</button>
    </form>
  </section>
</main>
</body>
</html>
