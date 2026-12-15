<?php
/* ============================================================
 * MONITOR PUBLIK SEKOLAH - monitor/index.php
 * ------------------------------------------------------------
 * LAYAR PEMANTAUAN SEKOLAH SECARA REAL-TIME, TANPA LOGIN.
 * Cocok untuk:
 *   - Layar TV di lobi / ruang tunggu sekolah (otomatis update)
 *   - Bookmark di HP kepala sekolah & orang tua
 *   - Tautan dari website sekolah / QR code
 *
 * DESAIN: dashboard gelap premium bergaya TV (glassmorphism),
 * angka besar, ikon jelas, animasi halus, bahasa sederhana.
 * Tidak menampilkan data pribadi siswa - hanya rekap bersama.
 *
 * FITUR BUKA JURNAL: seksi "Jurnal Mengajar Hari Ini" menampilkan
 * kartu jurnal per guru; KLIK kartu/chip membuka MODAL isi lengkap
 * jurnal (topik, materi, catatan, slot JP). Petunjuk diagnosa
 * otomatis muncul bila progress jurnal kosong (jadwal belum ada,
 * akun guru belum ada, atau nama tidak cocok).
 *
 * Sumber data: monitor/api/data.php (JSON agregat), dimuat ulang
 * otomatis tiap 20 detik dengan penghitung mundur di badge LIVE.
 * Bila database tidak tersambung, layar menampilkan PETUNJUK
 * PERBAIKAN yang jelas (tidak pernah mentok di "Memuat...").
 * Koneksi dari file koneksi.php PUSAT di folder induk (satu
 * file koneksi untuk semua aplikasi, termasuk layar ini).
 * ============================================================ */

$KONEK_LEMBUT = true;   /* layar monitor menangani kegagalannya sendiri */
require_once __DIR__ . '/../koneksi.php';
list($db, $db_pesan) = mon_sambung_db();
if ($db) {
    mysqli_set_charset($db, 'utf8mb4');
}

/* ---------- Identitas sekolah (settings terpusat) ---------- */
$ident = array(
    'nama_sekolah'   => 'Sekolah Nusantara',
    'sekolah_motto'  => '',
    'sekolah_alamat' => '',
    'sekolah_logo'   => '',
);
if ($db) {
    $q = @mysqli_query($db,
        "SELECT setting_key, setting_value FROM settings
         WHERE setting_key = 'nama_sekolah' OR setting_key IN ('sekolah_motto','sekolah_alamat','sekolah_logo')");
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            if ($r['setting_value'] === '') { continue; }
            if (isset($ident[$r['setting_key']])) { $ident[$r['setting_key']] = $r['setting_value']; }
        }
    }
}

/* Hari & tanggal Indonesia untuk tampilan awal (JS ikut memperbarui) */
$HARI_ID   = array(1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu');
$BULAN_ID  = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
$tgl_tampil = $HARI_ID[(int) date('N')] . ', ' . date('j') . ' ' . $BULAN_ID[(int) date('n')] . ' ' . date('Y');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Layar Pemantauan Sekolah - <?php echo htmlspecialchars($ident['nama_sekolah']); ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <style>
    :root {
      --em: #34d399; --am: #fbbf24; --sk: #38bdf8; --ro: #fb7185; --vi: #a78bfa; --cy: #22d3ee;
    }
    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      background: #070b14; color: #e2e8f0; min-height: 100vh;
    }
    /* Latar TV: gradasi + pola jaring halus + bola cahaya melayang */
    .bg-efek {
      position: fixed; inset: 0; z-index: -1; overflow: hidden;
      background:
        radial-gradient(1100px 600px at 85% -10%, rgba(16,185,129,.14), transparent 60%),
        radial-gradient(900px 550px at -10% 25%, rgba(139,92,246,.12), transparent 60%),
        radial-gradient(900px 600px at 55% 115%, rgba(6,182,212,.11), transparent 60%),
        linear-gradient(160deg, #070b14 0%, #0a101f 55%, #0b1226 100%);
    }
    .bg-efek::before {
      content: ''; position: absolute; inset: 0;
      background-image:
        linear-gradient(rgba(255,255,255,.03) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,.03) 1px, transparent 1px);
      background-size: 46px 46px;
      -webkit-mask-image: radial-gradient(ellipse 95% 75% at 50% 0%, #000 40%, transparent 100%);
      mask-image: radial-gradient(ellipse 95% 75% at 50% 0%, #000 40%, transparent 100%);
    }
    .orb { position: absolute; border-radius: 9999px; filter: blur(75px); opacity: .45; animation: apung 16s ease-in-out infinite alternate; }
    @keyframes apung { from { transform: translateY(-20px) scale(1); } to { transform: translateY(26px) scale(1.08); } }

    .kartu {
      background: rgba(255,255,255,.055);
      backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
      border: 1px solid rgba(255,255,255,.10);
      border-radius: 1.4rem;
      box-shadow: 0 26px 60px -32px rgba(0,0,0,.75);
    }
    .angka { font-variant-numeric: tabular-nums; letter-spacing: -.02em; }
    .ikon-lingkar { width: 2.85rem; height: 2.85rem; border-radius: .95rem; display: flex; align-items: center; justify-content: center; flex: none; }

    /* Titik LIVE berdenyut */
    .titik-live { position: relative; width: .55rem; height: .55rem; border-radius: 9999px; background: #10b981; }
    .titik-live::after {
      content: ''; position: absolute; inset: -4px; border-radius: 9999px;
      background: rgba(16,185,129,.45); animation: denyut 1.6s ease-out infinite;
    }
    @keyframes denyut { 0% { transform: scale(.6); opacity: 1; } 100% { transform: scale(1.9); opacity: 0; } }

    .bar-isi { transition: width .9s cubic-bezier(.4,0,.2,1); }
    .ring-progres { transition: stroke-dashoffset 1s cubic-bezier(.4,0,.2,1), stroke .6s; }
    .kedip-masuk { animation: masuk .55s ease; }
    @keyframes masuk { from { opacity: .25; transform: translateY(6px) scale(.97); } to { opacity: 1; transform: none; } }
    .muncul { animation: muncul .4s ease both; }
    @keyframes muncul { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }

    /* Badge & chip */
    .badge {
      display: inline-flex; align-items: center; gap: .375rem; flex: none;
      height: 1.6rem; padding: 0 .65rem; border-radius: 9999px;
      border-width: 1px; border-style: solid;
      font-size: 10.5px; font-weight: 800; line-height: 1;
    }
    .chip {
      display: inline-flex; align-items: center; gap: .3rem; flex: none;
      height: 1.5rem; padding: 0 .6rem; border-radius: 9999px;
      border-width: 1px; border-style: solid;
      font-size: 10.5px; font-weight: 700; line-height: 1;
    }
    .lebar-maks { min-width: 0; }

    /* Ticker berjalan di bawah */
    .ticker-wrap { overflow: hidden; position: relative; }
    .ticker { display: inline-flex; white-space: nowrap; animation: keliling 38s linear infinite; will-change: transform; }
    .ticker > span { padding-right: 4rem; }
    @keyframes keliling { from { transform: translateX(0); } to { transform: translateX(-50%); } }

    /* Avatar inisial guru dengan gradasi */
    .avatar-guru {
      width: 2.9rem; height: 2.9rem; border-radius: 9999px; flex: none;
      display: flex; align-items: center; justify-content: center;
      font-size: .95rem; font-weight: 800; color: #fff; letter-spacing: .02em;
      box-shadow: inset 0 0 0 1.5px rgba(255,255,255,.25);
    }

    /* Chip jurnal yang bisa diklik untuk membuka isi lengkap */
    .chip-jurnal { cursor: pointer; transition: all .18s ease; }
    .chip-jurnal:hover { background: rgba(167,139,250,.22); border-color: rgba(167,139,250,.55); color: #ddd6fe; transform: translateY(-1px); }
    .chip-jurnal::after { content: '\203A'; margin-left: .1rem; font-weight: 900; opacity: .7; }

    /* Kartu feed jurnal bisa diklik */
    .kartu-jurnal-feed { cursor: pointer; text-align: left; width: 100%; transition: all .2s ease; }
    .kartu-jurnal-feed:hover { background: rgba(167,139,250,.09) !important; border-color: rgba(167,139,250,.45) !important; transform: translateY(-2px); box-shadow: 0 16px 34px -18px rgba(139,92,246,.5); }
    .kartu-jurnal-feed:focus-visible { outline: 2px solid #a78bfa; outline-offset: 2px; }

    /* ---------- MODAL ISI JURNAL (gelap glassmorphism) ---------- */
    .modal-wadah { animation: modalMasuk .28s cubic-bezier(.2,.9,.3,1.2) both; }
    @keyframes modalMasuk { from { opacity: 0; transform: translateY(14px) scale(.96); } to { opacity: 1; transform: none; } }
    .modal-latar { animation: modalLatar .25s ease both; }
    @keyframes modalLatar { from { opacity: 0; } to { opacity: 1; } }
    .modal-isian::-webkit-scrollbar { width: 9px; }
    .modal-isian::-webkit-scrollbar-thumb { background: rgba(255,255,255,.18); border-radius: 9999px; }
    @media print { .tanpa-cetak { display: none !important; } body { background: #fff; color: #000; } }
  </style>
</head>
<body class="antialiased">

<div class="bg-efek">
  <div class="orb" style="width:420px;height:420px;left:-120px;top:-80px;background:#10b981;animation-delay:0s"></div>
  <div class="orb" style="width:380px;height:380px;right:-100px;top:120px;background:#8b5cf6;animation-delay:2.5s"></div>
  <div class="orb" style="width:340px;height:340px;left:30%;bottom:-140px;background:#06b6d4;animation-delay:5s"></div>
</div>

<div class="max-w-[1500px] mx-auto px-4 sm:px-7 py-6 sm:py-9">

  <!-- ================= KOP: SEKOLAH + JAM + LIVE ================= -->
  <div class="kartu px-5 py-4 sm:px-7 sm:py-5 flex flex-col lg:flex-row items-center gap-4 lg:gap-8">
    <div class="flex items-center gap-4 min-w-0 flex-1 w-full lg:w-auto">
      <?php if ($ident['sekolah_logo'] !== ''): ?>
      <img src="<?php echo htmlspecialchars($ident['sekolah_logo']); ?>" alt="Logo sekolah"
           class="w-14 h-14 sm:w-[4.5rem] sm:h-[4.5rem] object-contain rounded-2xl bg-white/90 border border-white/40 p-1.5 shadow-lg shrink-0">
      <?php else: ?>
      <span class="ikon-lingkar w-14 h-14 sm:w-[4.5rem] sm:h-[4.5rem] rounded-2xl shadow-lg shrink-0"
            style="background: linear-gradient(180deg, #34d399, #059669); box-shadow: 0 14px 30px -10px rgba(16,185,129,.55);">
        <i data-lucide="school" class="w-8 h-8 text-white"></i>
      </span>
      <?php endif; ?>
      <div class="min-w-0 text-center lg:text-left lebar-maks">
        <h1 class="text-xl sm:text-2xl font-extrabold leading-tight text-white truncate"><?php echo htmlspecialchars($ident['nama_sekolah']); ?></h1>
        <?php if ($ident['sekolah_motto'] !== ''): ?>
        <p class="text-[11px] sm:text-xs font-bold text-emerald-300 mt-0.5 truncate">&ldquo;<?php echo htmlspecialchars($ident['sekolah_motto']); ?>&rdquo;</p>
        <?php endif; ?>
        <?php if ($ident['sekolah_alamat'] !== ''): ?>
        <p class="text-[10px] sm:text-[11px] font-semibold text-slate-400 mt-0.5 truncate"><?php echo htmlspecialchars($ident['sekolah_alamat']); ?></p>
        <?php endif; ?>
      </div>
    </div>
    <div class="flex items-center gap-4 sm:gap-7 shrink-0">
      <button id="btn-penuh" type="button" title="Tampilkan layar penuh (tekan F)"
              class="hidden sm:inline-flex items-center gap-2 h-10 px-4 rounded-full bg-white/5 border border-white/12 text-slate-300 text-xs font-extrabold hover:bg-white/12 hover:text-white transition">
        <i data-lucide="maximize" class="w-4 h-4 text-emerald-300"></i><span>Layar Penuh</span>
      </button>
      <span id="chip-tanggal" class="hidden md:inline-flex items-center gap-2 h-10 px-4 rounded-full bg-white/5 border border-white/10 text-slate-300 text-xs font-extrabold">
        <i data-lucide="calendar-days" class="w-4 h-4 text-violet-300"></i><?php echo htmlspecialchars($tgl_tampil); ?>
      </span>
      <div class="text-center lg:text-right">
        <p id="jam-besar" class="angka text-3xl sm:text-[2.9rem] leading-none font-extrabold text-white" style="text-shadow: 0 0 28px rgba(52,211,153,.35);">--:--:--</p>
        <p class="text-[10px] sm:text-[11px] font-bold text-slate-400 mt-1.5 tracking-widest uppercase">Waktu Indonesia Barat</p>
      </div>
      <div class="flex flex-col items-center gap-1.5">
        <span class="inline-flex items-center gap-2 h-9 px-4 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-[11px] font-extrabold tracking-wider">
          <span class="titik-live"></span> LIVE
        </span>
        <svg width="30" height="30" viewBox="0 0 30 30" class="-rotate-90">
          <circle cx="15" cy="15" r="11" fill="none" stroke="rgba(255,255,255,.12)" stroke-width="3"/>
          <circle id="ring-mundur" cx="15" cy="15" r="11" fill="none" stroke="#34d399" stroke-width="3"
                  stroke-linecap="round" stroke-dasharray="69.12" stroke-dashoffset="0"/>
        </svg>
      </div>
    </div>
  </div>

  <!-- ================= BANNER DATABASE GAGAL (petunjuk perbaikan) ================= -->
  <div id="banner-db" class="kartu hidden mt-4 px-5 py-4 border-rose-500/40" style="background: rgba(244,63,94,.10);">
    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-3">
      <span class="ikon-lingkar bg-rose-500/15 border border-rose-500/30"><i data-lucide="database-zap" class="w-5 h-5 text-rose-300"></i></span>
      <div class="min-w-0">
        <p class="text-sm font-extrabold text-rose-200">Database belum tersambung - layar menunggu koneksi</p>
        <p id="db-pesan-detail" class="text-[11px] font-semibold text-rose-300/80 mt-0.5"></p>
        <p class="text-[11px] font-semibold text-slate-300 mt-1.5 leading-relaxed">
          Periksa: 1) MySQL/berjalan, database <b>db_sarpras</b> sudah diimpor &bull; 2) sunting koneksi di
          <b>koneksi.php</b> di folder induk portal (satu file koneksi untuk semua aplikasi).
          Layar mencoba ulang sendiri setiap 8 detik.
        </p>
      </div>
    </div>
  </div>

  <!-- ================= BANNER HARI LIBUR (muncul otomatis) ================= -->
  <div id="banner-libur" class="kartu hidden mt-4 px-5 py-4 flex items-center gap-3 border-amber-500/40" style="background: rgba(245,158,11,.10);">
    <span class="ikon-lingkar bg-amber-500/15 border border-amber-500/30"><i data-lucide="calendar-off" class="w-5 h-5 text-amber-300"></i></span>
    <p class="text-sm font-bold text-slate-200">
      Hari ini sekolah <b class="text-amber-300">tidak masuk</b><span id="ket-libur-teks"></span>.
      Layar akan otomatis menampilkan data ulang pada hari sekolah berikutnya.
    </p>
  </div>

  <!-- ================= BARIS ATAS: SISWA + GURU ================= -->
  <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 sm:gap-5 mt-5">

    <!-- ---- Kehadiran siswa ---- -->
    <div class="kartu p-5 sm:p-7 xl:col-span-7">
      <div class="flex items-center gap-2.5 mb-5">
        <span class="ikon-lingkar bg-emerald-500/12 border border-emerald-500/25 !w-9 !h-9"><i data-lucide="users" class="w-4.5 h-4.5 text-emerald-300"></i></span>
        <h2 class="text-base sm:text-lg font-extrabold text-white">Kehadiran Siswa Hari Ini</h2>
        <span id="jam-masuk-info" class="ml-auto inline-flex items-center gap-1.5 chip border-white/15 text-slate-300 bg-white/5"></span>
      </div>
      <div class="flex flex-col md:flex-row items-center gap-6">
        <div class="relative shrink-0">
          <svg width="185" height="185" viewBox="0 0 120 120" class="-rotate-90" style="filter: drop-shadow(0 0 14px rgba(52,211,153,.35));">
            <circle cx="60" cy="60" r="54" fill="none" stroke="rgba(255,255,255,.09)" stroke-width="11"/>
            <circle id="ring-progres" cx="60" cy="60" r="54" fill="none" stroke="#34d399" stroke-width="11"
                    stroke-linecap="round" stroke-dasharray="339.29" stroke-dashoffset="339.29" class="ring-progres"/>
          </svg>
          <div class="absolute inset-0 flex flex-col items-center justify-center">
            <p class="angka text-[2.6rem] leading-none font-extrabold text-white"><span id="persen-hadir">0</span>%</p>
            <p class="text-[10px] font-extrabold text-slate-400 tracking-wider uppercase mt-1.5">Siswa Hadir</p>
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3 flex-1 w-full">
          <div class="rounded-2xl bg-emerald-500/10 border border-emerald-500/25 p-3.5 text-center">
            <span class="ikon-lingkar mx-auto !w-8 !h-8 bg-emerald-500/15"><i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-300"></i></span>
            <p class="angka text-3xl sm:text-[2.3rem] leading-none font-extrabold text-emerald-300 mt-2"><span id="n-hadir">0</span></p>
            <p class="text-[11px] sm:text-xs font-extrabold text-slate-300 mt-1.5">Hadir</p>
            <p class="text-[10px] font-semibold text-slate-400 mt-0.5" id="cap-hadir">dari 0 siswa</p>
          </div>
          <div class="rounded-2xl bg-amber-500/10 border border-amber-500/25 p-3.5 text-center">
            <span class="ikon-lingkar mx-auto !w-8 !h-8 bg-amber-500/15"><i data-lucide="alarm-clock" class="w-4 h-4 text-amber-300"></i></span>
            <p class="angka text-3xl sm:text-[2.3rem] leading-none font-extrabold text-amber-300 mt-2"><span id="n-telat">0</span></p>
            <p class="text-[11px] sm:text-xs font-extrabold text-slate-300 mt-1.5">Terlambat</p>
            <p class="text-[10px] font-semibold text-slate-400 mt-0.5">datang lewat jam</p>
          </div>
          <div class="rounded-2xl bg-sky-500/10 border border-sky-500/25 p-3.5 text-center">
            <span class="ikon-lingkar mx-auto !w-8 !h-8 bg-sky-500/15"><i data-lucide="file-heart" class="w-4 h-4 text-sky-300"></i></span>
            <p class="angka text-3xl sm:text-[2.3rem] leading-none font-extrabold text-sky-300 mt-2"><span id="n-sakitizin">0</span></p>
            <p class="text-[11px] sm:text-xs font-extrabold text-slate-300 mt-1.5">Izin &amp; Sakit</p>
            <p class="text-[10px] font-semibold text-slate-400 mt-0.5">sudah ada keterangan</p>
          </div>
          <div class="rounded-2xl bg-rose-500/10 border border-rose-500/25 p-3.5 text-center">
            <span class="ikon-lingkar mx-auto !w-8 !h-8 bg-rose-500/15"><i data-lucide="user-x" class="w-4 h-4 text-rose-300"></i></span>
            <p class="angka text-3xl sm:text-[2.3rem] leading-none font-extrabold text-rose-300 mt-2"><span id="n-belum">0</span></p>
            <p class="text-[11px] sm:text-xs font-extrabold text-slate-300 mt-1.5">Belum Hadir</p>
            <p class="text-[10px] font-semibold text-slate-400 mt-0.5">belum tercatat masuk</p>
          </div>
        </div>
      </div>
    </div>

    <!-- ---- Guru & staf + rekap jurnal ---- -->
    <div class="kartu p-5 sm:p-7 xl:col-span-5 flex flex-col">
      <div class="flex items-center gap-2.5 mb-5">
        <span class="ikon-lingkar bg-violet-500/12 border border-violet-500/25 !w-9 !h-9"><i data-lucide="graduation-cap" class="w-4.5 h-4.5 text-violet-300"></i></span>
        <h2 class="text-base sm:text-lg font-extrabold text-white">Guru &amp; Staf Hari Ini</h2>
      </div>
      <div class="flex items-end gap-3">
        <p class="angka text-6xl leading-none font-extrabold text-violet-300"><span id="n-guru-hadir">0</span></p>
        <p class="text-sm font-bold text-slate-400 pb-1.5">dari <b class="angka text-slate-200 text-lg" id="n-guru-total">0</b> orang tercatat hadir</p>
      </div>
      <div class="mt-3 h-3 w-full rounded-full bg-white/8 overflow-hidden">
        <div id="bar-guru" class="bar-isi h-full rounded-full" style="width:0%; background: linear-gradient(90deg, #a78bfa, #7c3aed); box-shadow: 0 0 12px rgba(167,139,250,.5);"></div>
      </div>
      <div class="mt-6 pt-5 border-t border-white/10">
        <p class="text-[11px] font-extrabold text-slate-400 tracking-wider uppercase mb-3">Status Jurnal Mengajar (SIAKAD)</p>
        <div class="grid grid-cols-3 gap-3">
          <div class="rounded-2xl bg-emerald-500/10 border border-emerald-500/25 p-3 text-center">
            <p class="angka text-2xl sm:text-3xl font-extrabold text-emerald-300"><span id="n-jurnal-lengkap">0</span></p>
            <p class="text-[10px] font-extrabold text-slate-300 mt-1 leading-tight">Guru<br>Lengkap</p>
          </div>
          <div class="rounded-2xl bg-amber-500/10 border border-amber-500/25 p-3 text-center">
            <p class="angka text-2xl sm:text-3xl font-extrabold text-amber-300"><span id="n-jurnal-sebagian">0</span></p>
            <p class="text-[10px] font-extrabold text-slate-300 mt-1 leading-tight">Baru<br>Sebagian</p>
          </div>
          <div class="rounded-2xl bg-rose-500/10 border border-rose-500/25 p-3 text-center">
            <p class="angka text-2xl sm:text-3xl font-extrabold text-rose-300"><span id="n-jurnal-belum">0</span></p>
            <p class="text-[10px] font-extrabold text-slate-300 mt-1 leading-tight">Belum<br>Mengisi</p>
          </div>
        </div>
        <p class="text-[11px] font-semibold text-slate-400 mt-3.5 text-center">Total <b class="angka text-slate-200" id="n-jurnal-total">0</b> jurnal mengajar sudah diisi hari ini</p>
        <div id="diag-jurnal" class="hidden mt-3 rounded-xl bg-amber-500/10 border border-amber-500/30 px-3.5 py-2.5 flex items-start gap-2">
          <i data-lucide="info" class="w-4 h-4 text-amber-300 mt-0.5 shrink-0"></i>
          <p id="diag-jurnal-teks" class="text-[11px] font-bold text-amber-200 leading-relaxed"></p>
        </div>
      </div>
    </div>
  </div>

  <!-- ================= KEHADIRAN GURU & JURNAL MENGAJAR ================= -->
  <div class="kartu mt-4 sm:mt-5 p-5 sm:p-7">
    <div class="flex flex-wrap items-center gap-2.5">
      <span class="ikon-lingkar bg-violet-500/12 border border-violet-500/25 !w-9 !h-9"><i data-lucide="presentation" class="w-4.5 h-4.5 text-violet-300"></i></span>
      <h2 class="text-base sm:text-lg font-extrabold text-white">Kehadiran &amp; Jurnal Mengajar Guru</h2>
      <div class="ml-auto flex flex-wrap items-center gap-1.5">
        <span class="chip border-emerald-400/40 text-emerald-300 bg-emerald-400/10">hijau = jurnal lengkap</span>
        <span class="chip border-amber-400/40 text-amber-300 bg-amber-400/10">kuning = sebagian</span>
        <span class="chip border-rose-400/40 text-rose-300 bg-rose-400/10">merah = belum isi</span>
      </div>
    </div>
    <p class="text-[11px] sm:text-xs font-semibold text-slate-400 mt-1.5 mb-4">
      Guru yang paling perlu diperhatikan ditampilkan di atas (belum mengisi jurnal). Jam datang dari kartu presensi, jurnal dari SIAKAD.
    </p>
    <div id="daftar-guru-jurnal" class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-3.5">
      <div class="col-span-full text-center text-sm font-bold text-slate-400 py-6" id="guru-memuat">
        <span class="inline-flex items-center gap-2"><span class="titik-live" style="background:#a78bfa"></span> Memuat data guru...</span>
      </div>
    </div>
  </div>

  <!-- ================= FEED JURNAL MENGAJAR HARI INI (bisa dibuka) ================= -->
  <div class="kartu mt-4 sm:mt-5 p-5 sm:p-7">
    <div class="flex flex-wrap items-center gap-2.5">
      <span class="ikon-lingkar bg-emerald-500/12 border border-emerald-500/25 !w-9 !h-9"><i data-lucide="notebook-text" class="w-4.5 h-4.5 text-emerald-300"></i></span>
      <h2 class="text-base sm:text-lg font-extrabold text-white">Jurnal Mengajar Hari Ini</h2>
      <span class="chip border-emerald-400/40 text-emerald-300 bg-emerald-400/10">klik kartu untuk membuka isi jurnal</span>
      <span id="n-feed-jumlah" class="ml-auto chip border-white/15 text-slate-300 bg-white/5">0 jurnal</span>
    </div>
    <p class="text-[11px] sm:text-xs font-semibold text-slate-400 mt-1.5 mb-4">
      Kronologi jurnal yang ditulis guru lewat SIAKAD, terbaru di depan. Isi lengkap: topik, materi, catatan, dan slot JP.
    </p>
    <div id="feed-jurnal" class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-3.5">
      <div class="col-span-full text-center text-sm font-bold text-slate-400 py-6" id="feed-memuat">
        <span class="inline-flex items-center gap-2"><span class="titik-live" style="background:#34d399"></span> Memuat jurnal...</span>
      </div>
    </div>
  </div>

  <!-- ================= KELAS + AKTIVITAS ================= -->
  <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 sm:gap-5 mt-4 sm:mt-5">
    <!-- ---- Kehadiran per kelas ---- -->
    <div class="kartu p-5 sm:p-7 xl:col-span-8">
      <div class="flex items-center gap-2.5 mb-5">
        <span class="ikon-lingkar bg-cyan-500/12 border border-cyan-500/25 !w-9 !h-9"><i data-lucide="layout-grid" class="w-4.5 h-4.5 text-cyan-300"></i></span>
        <h2 class="text-base sm:text-lg font-extrabold text-white">Kehadiran per Kelas</h2>
        <span class="ml-auto text-[10px] font-bold text-slate-400 hidden sm:block">bintang = semua siswa sudah hadir</span>
      </div>
      <div id="daftar-kelas" class="grid grid-cols-2 sm:grid-cols-3 2xl:grid-cols-4 gap-3">
        <div class="col-span-full text-center text-sm font-bold text-slate-400 py-6" id="kelas-memuat">
          <span class="inline-flex items-center gap-2"><span class="titik-live" style="background:#22d3ee"></span> Memuat data kelas...</span>
        </div>
      </div>
    </div>
    <!-- ---- Aktivitas sekolah ---- -->
    <div class="kartu p-5 sm:p-7 xl:col-span-4">
      <div class="flex items-center gap-2.5 mb-5">
        <span class="ikon-lingkar bg-amber-500/12 border border-amber-500/25 !w-9 !h-9"><i data-lucide="activity" class="w-4.5 h-4.5 text-amber-300"></i></span>
        <h2 class="text-base sm:text-lg font-extrabold text-white">Aktivitas Hari Ini</h2>
      </div>
      <div class="flex flex-col gap-2.5">
        <div class="rounded-2xl bg-amber-500/8 border border-amber-500/20 px-4 py-3 flex items-center gap-3">
          <span class="ikon-lingkar !w-9 !h-9 bg-amber-500/15"><i data-lucide="library" class="w-4 h-4 text-amber-300"></i></span>
          <div class="min-w-0">
            <p class="text-xs font-extrabold text-slate-200">Kunjungan Perpustakaan</p>
            <p class="text-[10px] font-semibold text-slate-400">buku tamu digital</p>
          </div>
          <p class="angka text-2xl font-extrabold text-amber-300 ml-auto"><span id="n-perpus-kunjungan">0</span></p>
        </div>
        <div class="rounded-2xl bg-orange-500/8 border border-orange-500/20 px-4 py-3 flex items-center gap-3">
          <span class="ikon-lingkar !w-9 !h-9 bg-orange-500/15"><i data-lucide="book-marked" class="w-4 h-4 text-orange-300"></i></span>
          <div class="min-w-0">
            <p class="text-xs font-extrabold text-slate-200">Buku Dipinjam</p>
            <p class="text-[10px] font-semibold text-slate-400"><span id="n-perpus-aktif">0</span> masih dipinjam</p>
          </div>
          <p class="angka text-2xl font-extrabold text-orange-300 ml-auto"><span id="n-perpus-pinjam">0</span></p>
        </div>
        <div class="rounded-2xl bg-cyan-500/8 border border-cyan-500/20 px-4 py-3 flex items-center gap-3">
          <span class="ikon-lingkar !w-9 !h-9 bg-cyan-500/15"><i data-lucide="boxes" class="w-4 h-4 text-cyan-300"></i></span>
          <div class="min-w-0">
            <p class="text-xs font-extrabold text-slate-200">Barang Lab Dipinjam</p>
            <p class="text-[10px] font-semibold text-slate-400"><span id="n-sarpras-aktif">0</span> belum kembali</p>
          </div>
          <p class="angka text-2xl font-extrabold text-cyan-300 ml-auto"><span id="n-sarpras-pinjam">0</span></p>
        </div>
        <div class="rounded-2xl bg-rose-500/8 border border-rose-500/20 px-4 py-3 flex items-center gap-3">
          <span class="ikon-lingkar !w-9 !h-9 bg-rose-500/15"><i data-lucide="heart-pulse" class="w-4 h-4 text-rose-300"></i></span>
          <div class="min-w-0">
            <p class="text-xs font-extrabold text-slate-200">Kunjungan UKS</p>
            <p class="text-[10px] font-semibold text-slate-400">murid diperiksa petugas</p>
          </div>
          <p class="angka text-2xl font-extrabold text-rose-300 ml-auto"><span id="n-uks">0</span></p>
        </div>
      </div>
    </div>
  </div>

  <!-- ================= TICKER BAWAH ================= -->
  <div class="kartu tanpa-cetak mt-4 sm:mt-5 px-5 py-3 flex items-center gap-4">
    <span class="chip border-emerald-400/40 text-emerald-300 bg-emerald-400/10 shrink-0">INFO SEKOLAH</span>
    <div class="ticker-wrap flex-1 min-w-0">
      <div class="ticker text-xs font-bold text-slate-300" id="ticker-isi"></div>
    </div>
    <div class="hidden sm:flex items-center gap-2 shrink-0">
      <a href="../presensi/" class="h-9 px-3.5 rounded-xl bg-white/5 border border-white/10 text-[11px] font-extrabold text-slate-300 flex items-center gap-2 hover:bg-white/10 transition">
        <i data-lucide="monitor-play" class="w-4 h-4 text-emerald-300"></i> Layar Kiosk
      </a>
      <a href="../index.php" class="h-9 px-3.5 rounded-xl text-[11px] font-extrabold text-white flex items-center gap-2 shadow-lg"
         style="background: linear-gradient(180deg, rgba(255,255,255,.22) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981 0%, #059669 100%);">
        <i data-lucide="home" class="w-4 h-4"></i> Portal
      </a>
    </div>
  </div>

  <p class="text-center text-[10px] font-semibold text-slate-500 mt-4 tanpa-cetak">
    Menampilkan data <b class="text-slate-300"><span id="tgl-data"><?php echo htmlspecialchars($tgl_tampil); ?></span></b> saja (memperbarui sendiri setiap 20 detik)
    &bull; hanya rekap bersama, tanpa data pribadi siswa &bull;
    status: <span id="status-koneksi" class="text-emerald-400 font-extrabold">tersambung</span>
  </p>
</div>

<!-- ================= MODAL ISI JURNAL MENGAJAR ================= -->
<div id="modal-jurnal" class="fixed inset-0 z-[60] hidden items-center justify-center p-4 sm:p-6">
  <div id="mj-latar" class="modal-latar absolute inset-0 bg-black/70 backdrop-blur-sm"></div>
  <div class="modal-wadah relative w-full max-w-2xl max-h-[88vh] flex flex-col kartu overflow-hidden">
    <div class="sticky top-0 z-10 px-6 pt-5 pb-4 border-b border-white/10" style="background: rgba(13,19,34,.92); backdrop-filter: blur(10px);">
      <div class="flex items-start gap-3">
        <span class="ikon-lingkar bg-violet-500/15 border border-violet-500/30"><i data-lucide="notebook-text" class="w-5 h-5 text-violet-300"></i></span>
        <div class="min-w-0 flex-1">
          <div class="flex items-center gap-2 flex-wrap">
            <span id="mj-mapel" class="badge" style="background:#8B5CF61A;color:#a78bfa;border-color:#8B5CF655">-</span>
            <span id="mj-slot" class="badge border-white/15 text-slate-300 bg-white/5">-</span>
          </div>
          <p class="text-sm font-extrabold text-white mt-1.5">Isi Jurnal Mengajar</p>
          <p id="mj-tanggal" class="text-[11px] font-bold text-slate-400 mt-0.5">-</p>
        </div>
        <button type="button" id="mj-tutup" title="Tutup (Esc)"
                class="w-9 h-9 rounded-xl bg-white/5 border border-white/15 text-slate-400 flex items-center justify-center hover:bg-rose-500/15 hover:border-rose-400/40 hover:text-rose-300 transition shrink-0">
          <i data-lucide="x" class="w-4.5 h-4.5"></i>
        </button>
      </div>
      <div id="mj-garis" class="h-1 rounded-full mt-3" style="background:linear-gradient(90deg,#a78bfa,#a78bfa00)"></div>
    </div>

    <div class="modal-isian overflow-y-auto px-6 py-5 space-y-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="rounded-2xl bg-white/[.05] border border-white/10 px-4 py-3 flex items-center gap-3">
          <span class="ikon-lingkar !w-9 !h-9 bg-cyan-500/15 border border-cyan-500/30"><i data-lucide="users" class="w-4 h-4 text-cyan-300"></i></span>
          <div class="min-w-0">
            <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Kelas</p>
            <p id="mj-kelas" class="text-sm font-extrabold text-white truncate">-</p>
          </div>
        </div>
        <div class="rounded-2xl bg-white/[.05] border border-white/10 px-4 py-3 flex items-center gap-3">
          <span class="ikon-lingkar !w-9 !h-9 bg-violet-500/15 border border-violet-500/30"><i data-lucide="user-round" class="w-4 h-4 text-violet-300"></i></span>
          <div class="min-w-0">
            <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Guru Pengajar</p>
            <p id="mj-guru" class="text-sm font-extrabold text-white truncate">-</p>
          </div>
        </div>
      </div>

      <div class="rounded-2xl bg-violet-500/10 border border-violet-500/25 px-4 py-3.5">
        <p class="text-[10px] font-extrabold text-violet-300 uppercase tracking-wider mb-1">Topik Pembelajaran</p>
        <p id="mj-topik" class="text-sm font-extrabold text-white leading-snug">-</p>
      </div>

      <div class="rounded-2xl bg-white/[.05] border border-white/10 px-4 py-3.5">
        <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5 flex items-center gap-1.5">
          <i data-lucide="book-open" class="w-3.5 h-3.5"></i> Materi / Kegiatan
        </p>
        <p id="mj-materi" class="text-sm text-slate-200 font-medium whitespace-pre-line leading-relaxed">-</p>
      </div>

      <div id="mj-catatan-wadah" class="rounded-2xl bg-amber-500/10 border border-amber-500/25 px-4 py-3.5">
        <p class="text-[10px] font-extrabold text-amber-300 uppercase tracking-wider mb-1.5 flex items-center gap-1.5">
          <i data-lucide="clipboard-pen" class="w-3.5 h-3.5"></i> Catatan Guru
        </p>
        <p id="mj-catatan" class="text-sm text-slate-200 font-medium leading-relaxed">-</p>
      </div>
    </div>
  </div>
</div>

<script>
/* ============================================================
 * LOGIKA LAYAR PEMANTAUAN (vanilla JS)
 *   - Jam & tanggal berjalan tiap detik
 *   - Data diambil dari api/data.php tiap 20 detik (8 detik saat
 *     bermasalah), dengan penghitung mundur pada ring LIVE
 *   - Bila database gagal: banner petunjuk perbaikan tampil -
 *     TIDAK ADA lagi tulisan "Memuat..." yang mentok selamanya
 *   - Bila jaringan lambat: timeout 12 detik lalu dicoba ulang
 * ============================================================ */
if (window.lucide) { lucide.createIcons(); }

/* ---------- Jam & tanggal berjalan ---------- */
var HARI_ID  = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
var BULAN_ID = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
function duaDigit(n) { return (n < 10 ? '0' : '') + n; }
function berjalanJam() {
  var d = new Date();
  document.getElementById('jam-besar').textContent =
    duaDigit(d.getHours()) + ':' + duaDigit(d.getMinutes()) + ':' + duaDigit(d.getSeconds());
  var tgl = HARI_ID[d.getDay()] + ', ' + d.getDate() + ' ' + BULAN_ID[d.getMonth()] + ' ' + d.getFullYear();
  var chipTgl = document.getElementById('chip-tanggal');
  if (chipTgl && chipTgl.lastChild) { chipTgl.lastChild.textContent = ' ' + tgl; }
}
berjalanJam();
setInterval(berjalanJam, 1000);

/* ---------- Util dasar ---------- */
function escapeHtml(s) {
  return String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
function angka(id, v) {
  var el = document.getElementById(id);
  if (el && el.textContent !== String(v)) {
    el.textContent = v;
    var kartu = el.closest('p');
    if (kartu) { kartu.classList.remove('kedip-masuk'); void kartu.offsetWidth; kartu.classList.add('kedip-masuk'); }
  }
}

/* ---------- Lingkaran persentase siswa (keliling r=54 -> 339.29) ---------- */
function pasangRing(persen) {
  var p = Math.max(0, Math.min(100, persen));
  document.getElementById('ring-progres').style.strokeDashoffset = (339.29 * (1 - p / 100)).toFixed(2);
  var warna = p >= 90 ? '#34d399' : (p >= 75 ? '#fbbf24' : '#fb7185');
  document.getElementById('ring-progres').setAttribute('stroke', warna);
}

/* ---------- Warna bar kelas sesuai persentase ---------- */
function warnaBar(p) {
  return p >= 90 ? 'linear-gradient(90deg,#34d399,#059669)'
       : p >= 75 ? 'linear-gradient(90deg,#fbbf24,#d97706)'
       :           'linear-gradient(90deg,#fb7185,#e11d48)';
}

/* ---------- Avatar inisial guru + gradasi dari nama ---------- */
var GRAD_AVATAR = [
  'linear-gradient(135deg,#34d399,#059669)', 'linear-gradient(135deg,#60a5fa,#2563eb)',
  'linear-gradient(135deg,#a78bfa,#7c3aed)', 'linear-gradient(135deg,#fbbf24,#d97706)',
  'linear-gradient(135deg,#f472b6,#db2777)', 'linear-gradient(135deg,#22d3ee,#0891b2)',
  'linear-gradient(135deg,#fb7185,#e11d48)', 'linear-gradient(135deg,#4ade80,#16a34a)'
];
function hashNama(n) {
  var h = 0; n = String(n || '');
  for (var i = 0; i < n.length; i++) { h = (h * 31 + n.charCodeAt(i)) >>> 0; }
  return h % GRAD_AVATAR.length;
}
function inisial(n) {
  var p = String(n || '').split(' ').filter(Boolean);
  var a = p[0] ? p[0].charAt(0) : '?';
  var b = p[1] ? p[1].charAt(0) : '';
  return (a + b).toUpperCase();
}

/* ---------- Daftar guru: kehadiran + jurnal mengajar ---------- */
function urutanKelompok(g) {
  if (g.ket !== '') { return 30; }               /* sakit/izin/alpa */
  if (!g.hadir)     { return 0;  }               /* belum scan - paling dicari */
  if (g.jp > 0) {
    if (g.jurnal === 0)  { return 10; }          /* hadir tapi belum isi jurnal */
    if (g.jurnal < g.jp) { return 20; }          /* baru sebagian */
    return 40;                                    /* lengkap */
  }
  return g.jurnal > 0 ? 40 : 50;                 /* tanpa jadwal */
}
function gambarGuruJurnal(daftar, diag) {
  diag = diag || {};
  var wadah = document.getElementById('daftar-guru-jurnal');
  if (!wadah) { return; }
  if (!daftar || daftar.length === 0) {
    var alasan;
    if (diag.guru_users === 0) {
      alasan = 'Belum ada akun Guru di menu Pengguna (aplikasi Presensi). Tambahkan akun dengan jenis <b>Guru</b> dan nama SAMA dengan akun guru di SIAKAD, lalu layar otomatis memperbarui diri.';
    } else {
      alasan = 'Belum ada data guru. Data muncul setelah guru tersimpan di menu Pengguna (jenis Guru) dan layar memuat ulang.';
    }
    wadah.innerHTML = '<div class="col-span-full rounded-2xl bg-white/[.04] border border-white/10 px-5 py-6 text-center text-sm font-bold text-slate-300 leading-relaxed">' + alasan + '</div>';
    return;
  }
  var tersusun = daftar.slice().sort(function (a, b) {
    var ka = urutanKelompok(a), kb = urutanKelompok(b);
    if (ka !== kb) { return ka - kb; }
    return String(a.nama).localeCompare(String(b.nama));
  });
  var html = '';
  tersusun.forEach(function (g) {
    /* Badge kehadiran */
    var badge;
    if (g.ket !== '') {
      badge = '<span class="badge border-sky-400/40 text-sky-300 bg-sky-400/10"><span class="w-1.5 h-1.5 rounded-full bg-sky-400"></span>' + escapeHtml(g.ket) + '</span>';
    } else if (g.hadir) {
      badge = g.telat
        ? '<span class="badge border-amber-400/40 text-amber-300 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>Terlambat ' + escapeHtml(g.jam) + '</span>'
        : '<span class="badge border-emerald-400/40 text-emerald-300 bg-emerald-400/10"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>Hadir ' + escapeHtml(g.jam) + '</span>';
    } else {
      badge = '<span class="badge border-slate-500/40 text-slate-400 bg-slate-500/10"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Belum scan</span>';
    }
    if (g.pulang !== '' && g.hadir) {
      badge += ' <span class="badge border-white/15 text-slate-400 bg-white/5">pulang ' + escapeHtml(g.pulang) + '</span>';
    }
    /* Status & bar jurnal mengajar */
    var teks, warnaBarJ, lebar, label;
    if (g.jp > 0) {
      if (g.jurnal >= g.jp) {
        teks = 'Jurnal lengkap ' + g.jurnal + '/' + g.jp + ' JP'; warnaBarJ = 'linear-gradient(90deg,#34d399,#059669)'; lebar = 100; label = 'text-emerald-300';
      } else if (g.jurnal > 0) {
        teks = 'Jurnal ' + g.jurnal + ' dari ' + g.jp + ' JP'; warnaBarJ = 'linear-gradient(90deg,#fbbf24,#d97706)'; lebar = Math.round(g.jurnal / g.jp * 100); label = 'text-amber-300';
      } else {
        teks = 'Belum mengisi jurnal (' + g.jp + ' JP terjadwal)'; warnaBarJ = 'linear-gradient(90deg,#fb7185,#e11d48)'; lebar = 0; label = 'text-rose-300';
      }
    } else {
      teks = g.jurnal > 0 ? ('Jurnal terisi ' + g.jurnal) : 'Belum ada jadwal / jurnal hari ini';
      warnaBarJ = g.jurnal > 0 ? 'linear-gradient(90deg,#34d399,#059669)' : 'rgba(255,255,255,.18)';
      lebar = g.jurnal > 0 ? 100 : 0; label = g.jurnal > 0 ? 'text-emerald-300' : 'text-slate-400';
    }
    /* Chip kelas - mapel - jam diisi (KLIK = buka isi jurnal lengkap) */
    var chips = '';
    (g.detail || []).slice(0, 4).forEach(function (x) {
      var isi = escapeHtml(x.kelas) + ' &bull; ' + escapeHtml(x.mapel);
      if (x.jam_isi) { isi += ' &bull; ' + escapeHtml(x.jam_isi); }
      chips += '<button type="button" data-buka-jurnal="' + (x.id || 0) + '" title="Klik untuk melihat isi jurnal" class="chip chip-jurnal border-violet-400/30 text-violet-200 bg-violet-400/10">' + isi + '</button>';
    });
    if (g.detail_lagi > 0) {
      chips += '<span class="chip border-white/15 text-slate-400 bg-white/5">+' + g.detail_lagi + ' lainnya</span>';
    }
    html +=
      '<div class="rounded-2xl bg-white/[.04] border border-white/10 p-4 muncul">' +
        '<div class="flex items-center gap-3">' +
          '<div class="avatar-guru" style="background:' + GRAD_AVATAR[hashNama(g.nama)] + '">' + escapeHtml(inisial(g.nama)) + '</div>' +
          '<div class="min-w-0 flex-1">' +
            '<p class="text-sm font-extrabold text-white truncate">' + escapeHtml(g.nama) + '</p>' +
            (g.jabatan ? '<p class="text-[10px] font-bold text-slate-400 mt-0.5 truncate">' + escapeHtml(g.jabatan) + '</p>' : '<p class="text-[10px] font-bold text-transparent mt-0.5">.</p>') +
          '</div>' +
          '<div class="flex flex-col items-end gap-1 shrink-0">' + badge + '</div>' +
        '</div>' +
        '<div class="mt-3 flex items-center gap-2.5">' +
          '<div class="h-2.5 flex-1 rounded-full bg-white/8 overflow-hidden">' +
            '<div class="bar-isi h-full rounded-full" style="width:' + lebar + '%; background:' + warnaBarJ + '"></div>' +
          '</div>' +
          '<p class="text-[10px] font-extrabold ' + label + ' shrink-0 whitespace-nowrap">' + teks + '</p>' +
        '</div>' +
        (chips !== '' ? '<div class="flex flex-wrap gap-1.5 mt-2.5">' + chips + '</div>' : '') +
      '</div>';
  });
  wadah.innerHTML = html;
  if (window.lucide) { lucide.createIcons(); }
}

/* ============================================================
 * FEED JURNAL MENGAJAR HARI INI + MODAL ISI JURNAL
 * Semua jurnal hari ini (jurnal_semua dari api/data.php) masuk
 * REGISTRI_JURNAL. Kartu feed dan chip di kartu guru memanggil
 * bukaJurnalMonitor(id) untuk menampilkan isi lengkap jurnal.
 * ============================================================ */
var REGISTRI_JURNAL = {};

function gambarFeedJurnal(jurnalSemua) {
  var wadah = document.getElementById('feed-jurnal');
  if (!wadah) { return; }
  REGISTRI_JURNAL = {};
  (jurnalSemua || []).forEach(function (e) { REGISTRI_JURNAL[e.id] = e; });

  var chipJumlah = document.getElementById('n-feed-jumlah');
  if (chipJumlah) {
    chipJumlah.textContent = (jurnalSemua ? jurnalSemua.length : 0) + ' jurnal';
  }

  if (!jurnalSemua || jurnalSemua.length === 0) {
    wadah.innerHTML =
      '<div class="col-span-full rounded-2xl bg-white/[.04] border border-white/10 px-5 py-6 text-center text-sm font-bold text-slate-300 leading-relaxed">' +
        'Belum ada jurnal yang diisi hari ini. Guru mengisi lewat <b>SIAKAD &rarr; Jurnal Mengajar</b>; ' +
        'begitu tersimpan, kartu jurnal muncul di sini dan bisa langsung dibuka.' +
      '</div>';
    return;
  }
  /* Terbaru di depan: urutkan menurun menurut jam diisi */
  var tersusun = jurnalSemua.slice().sort(function (a, b) {
    return String(b.jam_isi || '').localeCompare(String(a.jam_isi || '')) || (b.id - a.id);
  });
  var html = '';
  tersusun.forEach(function (e) {
    var jam = e.jam_isi ? escapeHtml(e.jam_isi) : '--:--';
    var sub = escapeHtml(e.kelas) + ' &bull; ' + escapeHtml(e.mapel) + (e.slot ? ' &bull; ' + escapeHtml(e.slot) : '');
    var cuplikan = e.topik ? escapeHtml(String(e.topik).length > 90 ? String(e.topik).slice(0, 90) + '...' : e.topik) : '';
    var adaIsi = (e.materi && e.materi !== '') || (e.catatan && e.catatan !== '');
    html +=
      '<button type="button" data-buka-jurnal="' + e.id + '" title="Klik untuk melihat isi jurnal" class="kartu-jurnal-feed rounded-2xl bg-white/[.04] border border-white/10 p-4 muncul">' +
        '<div class="flex items-center gap-3">' +
          '<div class="flex flex-col items-center shrink-0 w-12">' +
            '<span class="angka text-lg leading-none font-extrabold text-white">' + jam + '</span>' +
            '<span class="text-[9px] font-extrabold text-slate-500 uppercase tracking-widest mt-1">diisi</span>' +
          '</div>' +
          '<div class="w-px self-stretch bg-white/10"></div>' +
          '<div class="min-w-0 flex-1">' +
            '<p class="text-sm font-extrabold text-white truncate">' + escapeHtml(e.guru) + '</p>' +
            '<p class="text-[10px] font-bold text-slate-400 mt-0.5 truncate">' + sub + '</p>' +
            (cuplikan !== '' ? '<p class="text-[11px] font-semibold text-emerald-200/90 mt-1.5 line-clamp-2">' + cuplikan + '</p>' : '') +
          '</div>' +
          '<span class="ikon-lingkar !w-8 !h-8 shrink-0" style="background:' + escapeHtml(e.warna || '#8B5CF6') + '22; border:1px solid ' + escapeHtml(e.warna || '#8B5CF6') + '55">' +
            '<i data-lucide="book-open-text" class="w-4 h-4" style="color:' + escapeHtml(e.warna || '#a78bfa') + '"></i>' +
          '</span>' +
        '</div>' +
        (adaIsi ? '<p class="text-[10px] font-extrabold text-emerald-300 mt-2.5 flex items-center gap-1.5"><i data-lucide="circle-check" class="w-3.5 h-3.5"></i> Ada materi/catatan - klik untuk membaca</p>' : '') +
      '</button>';
  });
  wadah.innerHTML = html;
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Modal isi jurnal (buka/tutup) ---------- */
function bukaJurnalMonitor(id) {
  var e = REGISTRI_JURNAL[id];
  if (!e) { return; }
  var warna = /^#[0-9A-Fa-f]{6}$/.test(e.warna || '') ? e.warna : '#8B5CF6';
  document.getElementById('mj-mapel').textContent = e.mapel;
  document.getElementById('mj-mapel').style.background = warna + '1A';
  document.getElementById('mj-mapel').style.color = warna;
  document.getElementById('mj-mapel').style.borderColor = warna + '55';
  document.getElementById('mj-garis').style.background = 'linear-gradient(90deg,' + warna + ',' + warna + '00)';
  document.getElementById('mj-slot').textContent = e.slot ? e.slot : (e.jp_ke > 0 ? 'Slot ' + e.jp_ke : 'Tanpa slot JP');
  document.getElementById('mj-tanggal').textContent = 'Hari ini' + (e.jam_isi ? '  \u2022  diisi ' + e.jam_isi + ' WIB' : '');
  document.getElementById('mj-kelas').textContent = e.kelas;
  document.getElementById('mj-guru').textContent = e.guru;
  document.getElementById('mj-topik').textContent = e.topik && e.topik !== '' ? e.topik : '(tidak ada topik)';
  var matEl = document.getElementById('mj-materi');
  if (e.materi && e.materi !== '') {
    matEl.textContent = e.materi;
    matEl.className = 'text-sm text-slate-200 font-medium whitespace-pre-line leading-relaxed';
  } else {
    matEl.textContent = '(materi tidak diisi guru - hanya topik)';
    matEl.className = 'text-sm text-slate-400 font-medium italic';
  }
  var katWadah = document.getElementById('mj-catatan-wadah');
  if (e.catatan && e.catatan !== '') {
    katWadah.classList.remove('hidden');
    document.getElementById('mj-catatan').textContent = e.catatan;
  } else {
    katWadah.classList.add('hidden');
  }
  var modal = document.getElementById('modal-jurnal');
  modal.classList.remove('hidden');
  modal.classList.add('flex');
}
function tutupJurnalMonitor() {
  var modal = document.getElementById('modal-jurnal');
  if (modal && !modal.classList.contains('hidden')) {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
  }
}

/* Klik kartu feed / chip jurnal di kartu guru (delegation) */
document.addEventListener('click', function (ev) {
  var t = ev.target.closest('[data-buka-jurnal]');
  if (t) { bukaJurnalMonitor(parseInt(t.getAttribute('data-buka-jurnal'), 10)); }
});
document.getElementById('mj-tutup').addEventListener('click', tutupJurnalMonitor);
document.getElementById('mj-latar').addEventListener('click', tutupJurnalMonitor);
document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { tutupJurnalMonitor(); } });

/* ---------- Layar penuh (tombol / tekan F) ---------- */
var btnPenuh = document.getElementById('btn-penuh');
if (btnPenuh) {
  btnPenuh.addEventListener('click', function () {
    if (!document.fullscreenElement) {
      if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
    } else if (document.exitFullscreen) {
      document.exitFullscreen();
    }
  });
  document.addEventListener('fullscreenchange', function () {
    var lbl = btnPenuh.querySelector('span');
    if (lbl) { lbl.textContent = document.fullscreenElement ? 'Keluar Penuh' : 'Layar Penuh'; }
  });
}
document.addEventListener('keydown', function (ev) {
  if ((ev.key === 'f' || ev.key === 'F') && !ev.ctrlKey && !ev.altKey && !ev.metaKey && !ev.shiftKey) {
    if (btnPenuh && document.getElementById('modal-jurnal').classList.contains('hidden')) { btnPenuh.click(); }
  }
});

/* ---------- Petunjuk diagnosa: mengapa progress jurnal kosong ---------- */
function pasangDiagnosa(dg) {
  var kotak = document.getElementById('diag-jurnal');
  if (!kotak) { return; }
  var teks = '';
  if (dg.guru_users === 0) {
    teks = 'Belum ada akun berjenis <b>Guru</b> di menu Pengguna (aplikasi Presensi), jadi kartu guru tidak bisa dibangun.';
  } else if (dg.guru_admins === 0) {
    teks = 'Belum ada akun guru di SIAKAD. Buat akun guru dulu, lalu susun jadwal mengajar.';
  } else if (dg.jadwal_hari === 0) {
    teks = 'Jadwal mengajar <b>hari ini belum diatur</b> di SIAKAD (Generate Jadwal), sehingga progress jurnal belum bisa dihitung - kemungkinan bukan hari sekolah atau jadwal belum dibuat.';
  } else if (dg.nama_cocok === 0) {
    teks = 'Jadwal ada (' + dg.jadwal_hari + ' JP) tetapi <b>nama guru di menu Pengguna tidak cocok</b> dengan akun guru di SIAKAD. Samakan nama (tanpa beda gelar) agar progress terbaca.';
  } else if (dg.jurnal_hari === 0) {
    teks = 'Semua JP sudah terjadwal (' + dg.jadwal_hari + ' JP) dan menunggu guru mengisi jurnal lewat SIAKAD.';
  }
  if (teks !== '') {
    kotak.classList.remove('hidden');
    document.getElementById('diag-jurnal-teks').innerHTML = teks;
  } else {
    kotak.classList.add('hidden');
  }
}

/* ---------- Indikator koneksi (teks + warna ring LIVE) ---------- */
var keadaanTerakhir = 'ok';
function tandaKoneksi(mode) {
  var el = document.getElementById('status-koneksi');
  var ring = document.getElementById('ring-mundur');
  var warnaRing = '#34d399';
  if (mode === 'db')      { keadaanTerakhir = 'db';  warnaRing = '#fb7185'; }
  else if (mode === 'net'){ if (keadaanTerakhir !== 'db') { keadaanTerakhir = 'net'; } warnaRing = (keadaanTerakhir === 'db') ? '#fb7185' : '#fbbf24'; }
  else                    { keadaanTerakhir = 'ok';  warnaRing = '#34d399'; }
  if (el) {
    el.textContent = keadaanTerakhir === 'ok' ? 'tersambung' : (keadaanTerakhir === 'db' ? 'database gagal' : 'menunggu jaringan...');
    el.className = 'font-extrabold ' + (keadaanTerakhir === 'ok' ? 'text-emerald-400' : (keadaanTerakhir === 'db' ? 'text-rose-400' : 'text-amber-400'));
  }
  if (ring) { ring.setAttribute('stroke', warnaRing); }
}

/* ---------- Penandaan bagian yang menunggu data ---------- */
function tungguGuru(t) {
  var el = document.getElementById('guru-memuat');
  if (el && el.parentNode) { el.innerHTML = '<span class="inline-flex items-center gap-2"><span class="titik-live" style="background:#a78bfa"></span> ' + t + '</span>'; }
}
function tungguKelas(t) {
  var el = document.getElementById('kelas-memuat');
  if (el && el.parentNode) { el.innerHTML = '<span class="inline-flex items-center gap-2"><span class="titik-live" style="background:#22d3ee"></span> ' + t + '</span>'; }
}
function tungguFeed(t) {
  var el = document.getElementById('feed-memuat');
  if (el && el.parentNode) { el.innerHTML = '<span class="inline-flex items-center gap-2"><span class="titik-live" style="background:#34d399"></span> ' + t + '</span>'; }
}

/* ---------- Render data ke layar ---------- */
function renderData(d) {
  if (!d || d.siap === false) {
    /* DATABASE GAGAL: tampilkan petunjuk perbaikan, jangan diam */
    document.getElementById('banner-db').classList.remove('hidden');
    document.getElementById('db-pesan-detail').textContent =
      d && d.db_pesan ? ('Kesalahan koneksi: ' + d.db_pesan) : 'Kesalahan koneksi: server tidak menjawab dengan data yang benar.';
    tungguGuru('Menunggu koneksi database...');
    tungguKelas('Menunggu koneksi database...');
    tungguFeed('Menunggu koneksi database...');
    tandaKoneksi('db');
    aturSiklus(false);
    return;
  }
  document.getElementById('banner-db').classList.add('hidden');
  tandaKoneksi('ok');
  aturSiklus(true);

  /* Label tanggal data: layar SELALU menampilkan hari itu saja */
  if (d.tanggal && d.tanggal.teks) {
    var elTgl = document.getElementById('tgl-data');
    if (elTgl) { elTgl.textContent = d.tanggal.teks; }
  }

  angka('n-hadir',  d.siswa.hadir);
  angka('n-telat',  d.siswa.telat);
  angka('n-sakitizin', d.siswa.sakit + d.siswa.izin);
  angka('n-belum',  d.siswa.belum);
  angka('persen-hadir', d.siswa.persen);
  document.getElementById('cap-hadir').textContent = 'dari ' + d.siswa.total + ' siswa';
  pasangRing(d.siswa.persen);

  /* Chip jam sekolah */
  var chipJam = document.getElementById('jam-masuk-info');
  if (chipJam) {
    var teksJam = '';
    if (d.jam_sekolah && d.jam_sekolah.masuk) {
      teksJam = '<i data-lucide="clock" class="w-3.5 h-3.5 text-emerald-300"></i>Jam masuk ' + escapeHtml(d.jam_sekolah.masuk);
      if (d.jam_sekolah.pulang) { teksJam += ' &bull; pulang ' + escapeHtml(d.jam_sekolah.pulang); }
    }
    chipJam.innerHTML = teksJam;
  }

  angka('n-guru-hadir', d.guru.hadir);
  angka('n-guru-total', d.guru.total);
  document.getElementById('bar-guru').style.width =
    (d.guru.total > 0 ? Math.round(d.guru.hadir / d.guru.total * 100) : 0) + '%';

  /* Rekap jurnal */
  var rk = d.jurnal_rekap || {};
  angka('n-jurnal-lengkap',  rk.guru_lengkap || 0);
  angka('n-jurnal-sebagian', rk.guru_sebagian || 0);
  angka('n-jurnal-belum',    rk.guru_belum || 0);
  angka('n-jurnal-total',    rk.total_jurnal || 0);

  /* Daftar guru: kehadiran + jurnal mengajar hari ini */
  var dg = d.diag || {};
  gambarGuruJurnal(d.guru_jurnal, dg);
  pasangDiagnosa(dg);

  /* Feed jurnal hari ini (kartu klik = buka isi jurnal) */
  gambarFeedJurnal(d.jurnal_semua);

  /* Banner hari libur */
  var banner = document.getElementById('banner-libur');
  if (d.hari_aktif === false) {
    banner.classList.remove('hidden');
    document.getElementById('ket-libur-teks').textContent =
      d.ket_libur !== '' ? ' (' + d.ket_libur + ')' : '';
  } else {
    banner.classList.add('hidden');
  }

  /* Daftar kelas */
  var wadah = document.getElementById('daftar-kelas');
  if (!d.kelas || d.kelas.length === 0) {
    wadah.innerHTML = '<div class="col-span-full text-center text-sm font-bold text-slate-400 py-6">Belum ada data kelas. Kelas muncul setelah diisi di SIAKAD.</div>';
  } else {
    var html = '';
    d.kelas.forEach(function (k) {
      var penuh = (k.total > 0 && k.hadir >= k.total);
      html +=
        '<div class="rounded-2xl bg-white/[.04] border border-white/10 p-3.5 muncul">' +
          '<div class="flex items-center gap-1.5 mb-2">' +
            '<p class="text-xs font-extrabold text-white truncate">' + escapeHtml(k.nama) + '</p>' +
            (penuh ? '<i data-lucide="star" class="w-3.5 h-3.5 text-amber-300 shrink-0" style="fill:#fbbf24"></i>' : '') +
            '<p class="ml-auto text-[10px] font-extrabold text-slate-400 shrink-0"><b class="angka text-slate-100">' + k.hadir + '</b>/' + k.total + ' hadir</p>' +
          '</div>' +
          '<div class="h-2 rounded-full bg-white/8 overflow-hidden">' +
            '<div class="bar-isi h-full rounded-full" style="width:' + k.persen + '%; background:' + warnaBar(k.persen) + '"></div>' +
          '</div>' +
          '<p class="text-[10px] font-bold mt-1.5 ' + (k.persen >= 90 ? 'text-emerald-300' : (k.persen >= 75 ? 'text-amber-300' : 'text-rose-300')) + '">' + k.persen + '% kehadiran</p>' +
        '</div>';
    });
    wadah.innerHTML = html;
    if (window.lucide) { lucide.createIcons(); }
  }

  /* Aktivitas */
  angka('n-perpus-kunjungan', d.perpus.kunjungan);
  angka('n-perpus-pinjam',    d.perpus.pinjam_hari);
  angka('n-perpus-aktif',     d.perpus.dipinjam);
  angka('n-sarpras-pinjam',   d.sarpras.pinjam_hari);
  angka('n-sarpras-aktif',    d.sarpras.dipinjam);
  angka('n-uks',              d.uks.kunjungan);
}

/* ---------- Ticker info sekolah (sekali dibangun) ---------- */
(function bangunTicker() {
  var nama = document.querySelector('h1') ? document.querySelector('h1').textContent : 'Sekolah';
  var isi = 'Selamat datang di ' + nama +
    ' &bull; Layar pemantauan kehadiran &amp; jurnal mengajar &bull; Klik kartu jurnal untuk membuka isi lengkapnya &bull; Data diperbarui otomatis setiap 20 detik &bull; Hanya rekap bersama, tanpa data pribadi siswa &bull; Selamat belajar dan bekerja!';
  var wadah = document.getElementById('ticker-isi');
  if (wadah) { wadah.innerHTML = '<span>' + isi + '</span><span>' + isi + '</span>'; }
})();

/* ---------- Muat data (timeout 12 detik, ulang otomatis) ---------- */
function muatData() {
  var ctl = (typeof AbortController === 'function') ? new AbortController() : null;
  var selesai = false;
  if (ctl) { setTimeout(function () { if (!selesai) { try { ctl.abort(); } catch (e) {} } }, 12000); }
  fetch('api/data.php?_=' + Date.now(), { cache: 'no-store', signal: ctl ? ctl.signal : undefined })
    .then(function (r) { return r.json(); })
    .then(function (d) { selesai = true; renderData(d); })
    .catch(function () { selesai = true; gagalMuat(); });
}
function gagalMuat() {
  tungguGuru('Menunggu jaringan / database...');
  tungguKelas('Menunggu jaringan / database...');
  tungguFeed('Menunggu jaringan / database...');
  tandaKoneksi('net');
  aturSiklus(false);
}

/* ---------- Siklus pembaruan + ring mundur pada badge LIVE ---------- */
var SIKLUS_OK = 20, SIKLUS_CEPAT = 8, KELILING_MUNDUR = 69.12;
var siklus = SIKLUS_OK, sisa = SIKLUS_OK;
function aturSiklus(ok) { siklus = ok ? SIKLUS_OK : SIKLUS_CEPAT; sisa = Math.min(sisa, siklus); }
setInterval(function () {
  sisa--;
  if (sisa <= 0) { sisa = siklus; muatData(); }
  var el = document.getElementById('ring-mundur');
  if (el) { el.style.strokeDashoffset = (KELILING_MUNDUR * (1 - sisa / siklus)).toFixed(2); }
}, 1000);

muatData();

/* Saat tab diaktifkan lagi (mis. TV/HP dibuka kembali), langsung segarkan */
document.addEventListener('visibilitychange', function () {
  if (!document.hidden) { muatData(); }
});
</script>
</body>
</html>
