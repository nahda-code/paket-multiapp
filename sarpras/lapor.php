<?php
/* ============================================================
 * E-SARPRAS - lapor.php (PUBLIK, MOBILE FRIENDLY)
 * Lapor kerusakan barang lewat HP: scan stiker mini INV-xxxx ->
 * kartu barang -> isi nama + deskripsi + foto -> tiket TKT-xxxx
 * otomatis masuk ke petugas sarpras/toolman lab terkait.
 * Layout mandiri (tanpa panel admin), glass pastel cyan.
 * ============================================================ */
session_start();
require_once __DIR__ . '/../koneksi.php';

$nama_sekolah = get_setting('nama_sekolah', 'Sekolah Nusantara');

/* ---------- Langkah 1: cek kode barang (GET ?cek=1&kode=) ---------- */
$kode_cek = isset($_GET['kode']) ? trim($_GET['kode']) : '';
$ada_ceks = isset($_GET['cek']);
$item = null;
$pesan_cari = '';

if ($ada_ceks && $kode_cek !== '') {
    $stmt = mysqli_prepare($koneksi,
        "SELECT i.id, i.kode_barang, i.nama_barang, i.kategori, i.kondisi, i.status,
                r.kode AS kode_ruangan, r.nama AS nama_ruangan
         FROM items i LEFT JOIN ruangan r ON r.id = i.ruangan_id
         WHERE i.kode_barang = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $kode_cek);
    mysqli_stmt_execute($stmt);
    $item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$item && preg_match('/^\d+$/', $kode_cek)) {
        $id_barang = (int) $kode_cek;
        $stmt = mysqli_prepare($koneksi,
            "SELECT i.id, i.kode_barang, i.nama_barang, i.kategori, i.kondisi, i.status,
                    r.kode AS kode_ruangan, r.nama AS nama_ruangan
             FROM items i LEFT JOIN ruangan r ON r.id = i.ruangan_id
             WHERE i.id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id_barang);
        mysqli_stmt_execute($stmt);
        $item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    }
    if (!$item) {
        $pesan_cari = 'Kode "' . $kode_cek . '" tidak ditemukan. Periksa stiker INV-xxxx pada barang.';
    }
}

/* ---------- Nama pelapor otomatis bila login siswa/guru ---------- */
$nama_login = '';
if (isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0) {
    $stmt = mysqli_prepare($koneksi, "SELECT nama FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $rowU = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if ($rowU) { $nama_login = $rowU['nama']; }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Lapor Kerusakan - <?php echo htmlspecialchars($nama_sekolah); ?> | E-SARPRAS</title>

<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
<script src="assets/app.js"></script>

<style>
  * { -webkit-tap-highlight-color: transparent; }
  body {
    font-family: 'Plus Jakarta Sans', sans-serif;
    background: linear-gradient(180deg, #f6fbfd 0%, #eaf5f9 100%);
    color: #164e63; min-height: 100vh;
  }
  .bg-ambient {
    position: fixed; inset: 0; z-index: -2;
    background:
      radial-gradient(900px 560px at 85% -10%, rgba(6,182,212,.20), transparent 60%),
      radial-gradient(760px 500px at -10% 60%, rgba(45,212,191,.14), transparent 55%),
      linear-gradient(180deg, #f6fbfd 0%, #eaf5f9 100%);
  }
  .glass {
    background: rgba(255,255,255,.78);
    backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
    border: 1px solid rgba(255,255,255,.95);
    box-shadow: 0 10px 34px -18px rgba(6,182,212,.32);
  }
  .btn-glossy {
    position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #06B6D4 0%, #0891B2 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 30px -6px rgba(6,182,212,.45);
    transition: transform .2s ease, filter .2s ease;
  }
  .btn-glossy:hover:not(:disabled) { transform: translateY(-1px); filter: brightness(1.06); }
  .btn-glossy:disabled { opacity: .5; cursor: not-allowed; }
  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }
  .badge-ok   { color: #047857; background: rgba(16,185,129,.12); border-color: rgba(5,150,105,.35); }
  .badge-warn { color: #b45309; background: rgba(245,158,11,.14); border-color: rgba(217,119,6,.35); }
  .badge-bad  { color: #be123c; background: rgba(244,63,94,.12);  border-color: rgba(225,29,72,.35); }
  .inp {
    width: 100%; height: 46px; padding: 0 14px; border-radius: 14px;
    background: rgba(255,255,255,.94); border: 1px solid #d7e8ee;
    color: #164e63; font-size: 14px; font-weight: 600;
    transition: border .15s ease, box-shadow .15s ease;
  }
  textarea.inp { height: auto; padding: 12px 14px; }
  .inp:focus { outline: none; border-color: rgba(6,182,212,.75); box-shadow: 0 0 0 4px rgba(6,182,212,.15); }
  .lbl { display: block; font-size: 10.5px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }
  .langkah {
    width: 30px; height: 30px; border-radius: 9999px; flex: none;
    display: flex; align-items: center; justify-content: center;
    font-size: 12px; font-weight: 800;
  }
  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
  .kode-mono { font-family: 'Courier New', monospace; letter-spacing: 1.5px; }
  ::-webkit-scrollbar { width: 8px; }
  ::-webkit-scrollbar-thumb { background: rgba(6,182,212,.35); border-radius: 8px; }
</style>
</head>
<body class="font-jakarta">

<div class="bg-ambient"></div>

<div class="max-w-md mx-auto px-4 py-8">

  <!-- ================= HEADER ================= -->
  <header class="text-center mb-7">
    <div class="w-14 h-14 rounded-2xl btn-glossy flex items-center justify-center mx-auto">
      <i data-lucide="wrench" class="w-7 h-7 text-white"></i>
    </div>
    <h1 class="text-xl font-extrabold text-slate-800 mt-4 leading-tight">Lapor Kerusakan Barang</h1>
    <p class="text-xs text-slate-500 font-medium mt-1.5 leading-relaxed">
      <?php echo htmlspecialchars($nama_sekolah); ?> &bull; E-SARPRAS<br>
      Tiket otomatis masuk ke petugas sarpras / toolman lab terkait.
    </p>
    <a href="index.php" class="mt-3 inline-flex items-center gap-1.5 text-[11px] font-bold text-cyan-700 hover:text-cyan-800 transition">
      <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali ke Katalog
    </a>
  </header>

  <!-- ================= LANGKAH 1: SCAN / KETIK KODE ================= -->
  <?php if (!$item): ?>
  <div class="glass rounded-3xl p-5 sm:p-6 fade-in">
    <div class="flex items-center gap-3 mb-4">
      <div class="langkah bg-cyan-500/20 border border-cyan-400/60 text-cyan-700">1</div>
      <div>
        <h2 class="text-sm font-extrabold text-slate-800 leading-tight">Scan / Ketik Kode Barang</h2>
        <p class="text-[11px] text-slate-500 font-medium">Tembak stiker mini INV-xxxx pada barang (atau ketik manual).</p>
      </div>
    </div>

    <form method="GET" action="lapor.php" class="space-y-3" autocomplete="off">
      <input type="hidden" name="cek" value="1">
      <div>
        <label class="lbl">Kode Barang</label>
        <input type="text" name="kode" id="input-kode" value="<?php echo htmlspecialchars($kode_cek); ?>"
               autofocus autocomplete="off" spellcheck="false"
               placeholder="mis. INV-0003" class="inp !h-14 !text-lg font-bold tracking-wide text-center">
      </div>
      <button type="submit" class="w-full h-12 rounded-xl btn-glossy text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="search" class="w-4 h-4"></i> Cek Barang
      </button>
    </form>

    <?php if ($pesan_cari !== ''): ?>
    <div class="mt-4 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-start gap-2.5">
      <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-600 shrink-0 mt-0.5"></i>
      <p class="text-xs font-semibold text-rose-700 leading-relaxed"><?php echo htmlspecialchars($pesan_cari); ?></p>
    </div>
    <?php endif; ?>

    <div class="mt-5 rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3">
      <p class="text-[10px] text-slate-500 leading-relaxed flex items-start gap-1.5">
        <i data-lucide="lightbulb" class="w-3.5 h-3.5 shrink-0 mt-0.5 text-amber-500"></i>
        <span>Stiker mini (3x1,5 cm) dengan barcode tertempel pada setiap barang. Kamera HP bisa dipakai memindai
        barcode lewat aplikasi pemindai, lalu tempel kodenya di kolom atas.</span>
      </p>
    </div>
  </div>

  <!-- ================= LANGKAH 1 SELESAI -> KARTU BARANG + FORM LAPOR ================= -->
  <?php else: ?>
  <div class="glass rounded-3xl p-5 sm:p-6 fade-in">
    <div class="flex items-center gap-3 mb-4">
      <div class="langkah bg-cyan-500/20 border border-cyan-400/60 text-cyan-700">1</div>
      <div class="flex-1">
        <h2 class="text-sm font-extrabold text-slate-800 leading-tight">Barang Ditemukan</h2>
        <p class="text-[11px] text-slate-500 font-medium"><?php echo htmlspecialchars($item['kode_barang']); ?></p>
      </div>
      <a href="lapor.php" class="text-[11px] font-bold text-slate-400 hover:text-slate-600 transition">ganti barang</a>
    </div>

    <!-- Kartu barang -->
    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-4 mb-5">
      <p class="font-extrabold text-slate-800 leading-snug"><?php echo htmlspecialchars($item['nama_barang']); ?></p>
      <p class="kode-mono text-[11px] font-bold text-cyan-700 mt-1"><?php echo htmlspecialchars($item['kode_barang']); ?></p>
      <div class="flex flex-wrap gap-1.5 mt-3">
        <span class="badge border-slate-200 text-slate-600 bg-slate-50"><?php echo htmlspecialchars($item['kategori']); ?></span>
        <span class="badge border-slate-200 text-slate-600 bg-slate-50">
          <i data-lucide="map-pin" class="w-3 h-3"></i>
          <?php echo htmlspecialchars($item['nama_ruangan'] ? $item['kode_ruangan'] . ' - ' . $item['nama_ruangan'] : 'tanpa ruangan'); ?>
        </span>
        <?php if ($item['kondisi'] === 'Baik'): ?>
        <span class="badge badge-ok">kondisi: Baik</span>
        <?php elseif ($item['kondisi'] === 'Rusak Ringan'): ?>
        <span class="badge badge-warn">kondisi: Rusak Ringan</span>
        <?php else: ?>
        <span class="badge badge-bad">kondisi: Rusak Berat</span>
        <?php endif; ?>
        <?php echo $item['status'] === 'Tersedia'
            ? '<span class="badge badge-ok">Tersedia</span>'
            : '<span class="badge badge-warn">Dipinjam</span>'; ?>
      </div>
    </div>

    <div class="flex items-center gap-3 mb-4">
      <div class="langkah bg-cyan-500/20 border border-cyan-400/60 text-cyan-700">2</div>
      <div>
        <h2 class="text-sm font-extrabold text-slate-800 leading-tight">Isi Laporan Kerusakan</h2>
        <p class="text-[11px] text-slate-500 font-medium">Deskripsi jelas + foto (opsional) mempercepat penanganan.</p>
      </div>
    </div>

    <form id="form-lapor" class="space-y-3" autocomplete="off">
      <div>
        <label class="lbl">Nama Pelapor</label>
        <input type="text" name="nama_pelapor" id="nama-pelapor" required value="<?php echo htmlspecialchars($nama_login); ?>" placeholder="nama lengkap" class="inp">
      </div>
      <div>
        <label class="lbl">Deskripsi Kerusakan (min. 5 karakter)</label>
        <textarea name="deskripsi" id="deskripsi" rows="4" required class="inp" placeholder="mis. monitor tidak menyala saat dinyalakan, kipas berbunyi keras"></textarea>
      </div>
      <div>
        <label class="lbl">Foto Kerusakan (opsional)</label>
        <input type="file" accept="image/*" id="foto-input" class="w-full text-xs text-slate-500 file:mr-3 file:px-3 file:py-2.5 file:rounded-xl file:border-0 file:bg-cyan-500/15 file:border file:border-cyan-400/40 file:text-cyan-700 file:font-bold file:cursor-pointer bg-white border border-slate-200 rounded-xl" />
        <input type="hidden" name="foto_base64" id="foto-base64">
        <p id="foto-status" class="text-[10px] text-slate-400 mt-1.5">Foto dikompres otomatis di HP Anda sebelum dikirim.</p>
      </div>
      <button type="submit" id="btn-lapor" class="w-full h-12 rounded-xl btn-glossy text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="send" class="w-4 h-4"></i> Kirim Laporan
      </button>
    </form>
  </div>
  <?php endif; ?>

  <!-- Info layanan -->
  <p class="text-[10px] text-slate-400 text-center mt-6 leading-relaxed">
    <i data-lucide="shield-check" class="w-3 h-3 inline align-middle"></i>
    Laporan tersimpan di sistem E-SARPRAS dan ditindaklanjuti petugas.<br>
    Layanan peminjaman tetap dilayani langsung di ruang Sarpras.
  </p>
</div>

<!-- ================= KARTU SUKSES (dibuat JS setelah terkirim) ================= -->
<script>
/* ---------- Langkah 2: kirim tiket via api/tiket_baru.php ---------- */
var KODE_BARANG = '<?php echo $item ? e($item['kode_barang']) : ''; ?>';

function setPesanFoto(teks) {
  var el = document.getElementById('foto-status');
  if (el) { el.textContent = teks; }
}

/* Foto: kompres di browser -> base64 masuk hidden input */
var inputFoto = document.getElementById('foto-input');
if (inputFoto) {
  inputFoto.addEventListener('change', function () {
    if (!inputFoto.files || !inputFoto.files[0]) { return; }
    setPesanFoto('Mengompres foto...');
    if (window.kompresFoto) {
      kompresFoto(inputFoto.files[0], function (dataURL) {
        if (dataURL) {
          document.getElementById('foto-base64').value = dataURL;
          setPesanFoto('Foto siap dikirim (terkompres).');
        } else {
          setPesanFoto('Foto tidak dapat dibaca - lanjut tanpa foto.');
        }
      }, 250);
    }
  });
}

/* Scanner HID (alat scan USB) langsung mengisi & mengirim langkah 1 */
var inputKode = document.getElementById('input-kode');
if (inputKode && window.hidScanner) {
  hidScanner(function (kode) {
    inputKode.value = kode;
    var form = inputKode.closest('form');
    if (form) { form.submit(); }
  });
}

var formLapor = document.getElementById('form-lapor');
if (formLapor) {
  formLapor.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var btn = document.getElementById('btn-lapor');
    var nama = document.getElementById('nama-pelapor').value.trim();
    var deskripsi = document.getElementById('deskripsi').value.trim();
    if (nama.length < 2) { pesanToast('Nama pelapor wajib diisi.', 'salah'); return; }
    if (deskripsi.length < 5) { pesanToast('Deskripsi minimal 5 karakter.', 'salah'); return; }

    btn.disabled = true;
    btn.innerHTML = '<i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i> Mengirim...';
    if (window.lucide) { lucide.createIcons(); }

    var fd = new FormData();
    fd.append('kode_barang', KODE_BARANG);
    fd.append('nama_pelapor', nama);
    fd.append('deskripsi', deskripsi);
    fd.append('foto_base64', document.getElementById('foto-base64').value);

    fetch('api/tiket_baru.php', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.ok) {
          beep('ok');
          pesanToast('Tiket ' + data.kode + ' berhasil dibuat!', 'ok');
          var wrap = document.createElement('div');
          wrap.className = 'glass rounded-3xl p-6 fade-in mt-5 text-center';
          wrap.innerHTML =
            '<div class="w-14 h-14 rounded-2xl bg-emerald-500/15 border border-emerald-400/40 flex items-center justify-center mx-auto">' +
              '<i data-lucide="check-circle-2" class="w-7 h-7 text-emerald-600"></i>' +
            '</div>' +
            '<h2 class="text-lg font-extrabold text-slate-800 mt-4">Laporan Terkirim</h2>' +
            '<p class="kode-mono text-2xl font-extrabold text-cyan-700 mt-2">' + data.kode + '</p>' +
            '<p class="text-xs text-slate-500 font-medium mt-3 leading-relaxed">Simpan/catat kode tiket ini. Petugas sarpras / toolman lab terkait akan memproses laporan Anda.</p>' +
            '<a href="lapor.php" class="mt-5 inline-flex items-center gap-2 h-12 px-6 rounded-xl btn-glossy text-sm font-extrabold">' +
              '<i data-lucide="plus" class="w-4 h-4"></i> Lapor Lagi' +
            '</a>';
          formLapor.parentNode.insertBefore(wrap, formLapor.nextSibling);
          formLapor.style.display = 'none';
          if (window.lucide) { lucide.createIcons(); }
        } else {
          beep('salah');
          pesanToast(data.pesan || 'Gagal mengirim laporan.', 'salah');
          btn.disabled = false;
          btn.innerHTML = '<i data-lucide="send" class="w-4 h-4"></i> Kirim Laporan';
          if (window.lucide) { lucide.createIcons(); }
        }
      })
      .catch(function () {
        beep('salah');
        pesanToast('Gagal terhubung ke server. Coba lagi.', 'salah');
        btn.disabled = false;
        btn.innerHTML = '<i data-lucide="send" class="w-4 h-4"></i> Kirim Laporan';
        if (window.lucide) { lucide.createIcons(); }
      });
  });
}

if (window.lucide) { lucide.createIcons(); }
</script>
</body>
</html>
