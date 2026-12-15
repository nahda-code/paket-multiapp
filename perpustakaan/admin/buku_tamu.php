<?php
/* ============================================================
 * E-Perpustakaan - admin/buku_tamu.php
 * BUKU TAMU DIGITAL:
 *   - Panel scan besar (hidScanner + input manual) -> api/tamu.php
 *     -> kartu hasil (nama, jenis, jam, kunjungan ke-N / sudah
 *     tercatat) + beep ok/salah.
 *   - Kartu statistik kunjungan hari ini (total, siswa, guru).
 *   - Filter periode (hari ini / 7 hari / 30 hari / semua, GET)
 *     -> DataTable log perpus_tamu JOIN users.
 * ============================================================ */
require_once '_init.php';

/* ---------- Filter periode (GET) ---------- */
$periode = isset($_GET['periode']) ? $_GET['periode'] : 'hari';
if (!in_array($periode, array('hari', '7', '30', 'semua'), true)) { $periode = 'hari'; }

$wWhere = '';
$wLabel = 'Hari Ini';
if ($periode === 'hari')  { $wWhere = "WHERE t.tanggal = CURDATE()"; $wLabel = 'Hari Ini'; }
if ($periode === '7')     { $wWhere = "WHERE t.tanggal >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)"; $wLabel = '7 Hari Terakhir'; }
if ($periode === '30')    { $wWhere = "WHERE t.tanggal >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)"; $wLabel = '30 Hari Terakhir'; }
if ($periode === 'semua') { $wWhere = ''; $wLabel = 'Semua Waktu'; }

/* ---------- Log kunjungan ---------- */
$daftarTamu = array();
$res = mysqli_query($koneksi,
    "SELECT t.tanggal, t.jam, u.nama, u.identitas, u.jenis, u.jabatan, k.nama AS kelas_nama
     FROM perpus_tamu t
     JOIN users u ON u.id = t.user_id
     LEFT JOIN kelas k ON k.id = u.kelas_id
     $wWhere
     ORDER BY t.tanggal DESC, t.jam DESC
     LIMIT 500");
if ($res) { while ($r = mysqli_fetch_assoc($res)) { $daftarTamu[] = $r; } }

/* ---------- Statistik hari ini ---------- */
$stat = mysqli_fetch_assoc(mysqli_query($koneksi,
    "SELECT
        (SELECT COUNT(*) FROM perpus_tamu WHERE tanggal = CURDATE()) AS total,
        (SELECT COUNT(*) FROM perpus_tamu t JOIN users u ON u.id = t.user_id WHERE t.tanggal = CURDATE() AND u.jenis = 'Siswa') AS siswa,
        (SELECT COUNT(*) FROM perpus_tamu t JOIN users u ON u.id = t.user_id WHERE t.tanggal = CURDATE() AND u.jenis <> 'Siswa') AS guru_staf"));
if (!$stat) { $stat = array('total' => 0, 'siswa' => 0, 'guru_staf' => 0); }

function sub_tamu($r) {
    if ($r['jenis'] === 'Siswa' && $r['kelas_nama'] !== null && $r['kelas_nama'] !== '') { return $r['kelas_nama']; }
    if ($r['jenis'] !== 'Siswa' && $r['jabatan'] !== null && $r['jabatan'] !== '')       { return $r['jabatan']; }
    return ($r['identitas'] !== null && $r['identitas'] !== '') ? $r['identitas'] : '-';
}

function badge_jenis_tamu($jenis) {
    if ($jenis === 'Siswa') { return badge_pill('Siswa', 'sky'); }
    if ($jenis === 'Guru')  { return badge_pill('Guru', 'violet'); }
    return badge_pill('Staf', 'indigo');
}

$aktif    = 'bukutamu';
$judul    = 'Buku Tamu Digital';
$subjudul = 'Catat kunjungan pengunjung dengan scan kartu - satu kunjungan per hari per anggota';
require '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= PANEL SCAN ================= -->
  <div class="space-y-5">
    <div class="glass rounded-2xl p-5 sm:p-6">
      <div class="flex items-center gap-2 mb-1">
        <i data-lucide="scan-barcode" class="w-5 h-5 text-emerald-600"></i>
        <h2 class="font-extrabold text-sm sm:text-base">Scan Kartu Pengunjung</h2>
      </div>
      <p class="text-xs text-slate-500 leading-relaxed mb-4">
        Tempatkan kursor di kotak scan, lalu tembak alat <b>PANDA</b> ke barcode kartu.
        Kartu juga bisa diketik manual bila barcode rusak.
      </p>
      <div class="relative">
        <i data-lucide="scan-barcode" class="w-6 h-6 absolute left-4 top-1/2 -translate-y-1/2 text-emerald-600"></i>
        <input id="input-scan" type="text" autocomplete="off" spellcheck="false" autofocus
               placeholder="Tembak PANDA / ketik kode kartu lalu Enter"
               class="w-full h-16 pl-14 pr-4 rounded-xl bg-slate-50 border border-slate-200 text-lg font-bold tracking-wide placeholder-slate-400 placeholder:font-normal placeholder:tracking-normal placeholder:text-base focus:border-emerald-400/60 focus:bg-white focus:ring-4 focus:ring-emerald-500/15 transition-all" />
      </div>
      <p class="text-[10px] text-slate-400 mt-1.5 flex items-center gap-1.5">
        <i data-lucide="zap" class="w-3 h-3"></i>
        Kunjungan yang sama di hari yang sama tidak dicatat dua kali (otomatis digabung).
      </p>

      <!-- Kartu hasil scan -->
      <div id="kartu-hasil" class="hidden mt-4"></div>
    </div>

    <!-- Statistik hari ini -->
    <div class="grid grid-cols-3 gap-3">
      <div class="glass glass-hover rounded-2xl p-4 text-center">
        <div class="w-9 h-9 rounded-xl bg-emerald-500/10 text-emerald-600 border border-emerald-500/25 flex items-center justify-center mx-auto mb-2">
          <i data-lucide="users" class="w-4 h-4"></i>
        </div>
        <p class="text-2xl font-extrabold leading-none text-emerald-600"><?php echo (int) $stat['total']; ?></p>
        <p class="text-[10px] font-bold text-slate-500 mt-1.5 leading-tight">Kunjungan Hari Ini</p>
      </div>
      <div class="glass glass-hover rounded-2xl p-4 text-center">
        <div class="w-9 h-9 rounded-xl bg-sky-500/10 text-sky-600 border border-sky-500/25 flex items-center justify-center mx-auto mb-2">
          <i data-lucide="graduation-cap" class="w-4 h-4"></i>
        </div>
        <p class="text-2xl font-extrabold leading-none text-sky-600"><?php echo (int) $stat['siswa']; ?></p>
        <p class="text-[10px] font-bold text-slate-500 mt-1.5 leading-tight">Siswa</p>
      </div>
      <div class="glass glass-hover rounded-2xl p-4 text-center">
        <div class="w-9 h-9 rounded-xl bg-violet-500/10 text-violet-600 border border-violet-500/25 flex items-center justify-center mx-auto mb-2">
          <i data-lucide="user-round" class="w-4 h-4"></i>
        </div>
        <p class="text-2xl font-extrabold leading-none text-violet-600"><?php echo (int) $stat['guru_staf']; ?></p>
        <p class="text-[10px] font-bold text-slate-500 mt-1.5 leading-tight">Guru / Staf</p>
      </div>
    </div>

    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-3">
        <i data-lucide="lightbulb" class="w-5 h-5 text-amber-500"></i> Panduan Singkat
      </h2>
      <ul class="text-[11px] text-slate-600 font-medium space-y-2.5 leading-relaxed">
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Satu anggota hanya tercatat sekali per hari; scan berulang hanya menampilkan jam kunjungan pertama.</li>
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Kartu yang belum terdaftar di menu Pengguna tidak dapat dicatat.</li>
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Rekap kunjungan berguna untuk laporan layanan perpustakaan bulanan.</li>
      </ul>
    </div>
  </div>

  <!-- ================= LOG KUNJUNGAN ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="door-open" class="w-5 h-5 text-emerald-600"></i> Log Kunjungan
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo $wLabel; ?> &bull; <?php echo count($daftarTamu); ?> entri</span>
      </h2>
      <div class="flex items-center gap-2">
        <select onchange="window.location='buku_tamu.php' + (this.value === 'hari' ? '' : '?periode=' + this.value)"
                class="h-10 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 px-3">
          <option value="hari"   <?php echo $periode === 'hari'   ? 'selected' : ''; ?>>Hari Ini</option>
          <option value="7"      <?php echo $periode === '7'      ? 'selected' : ''; ?>>7 Hari Terakhir</option>
          <option value="30"     <?php echo $periode === '30'     ? 'selected' : ''; ?>>30 Hari Terakhir</option>
          <option value="semua"  <?php echo $periode === 'semua'  ? 'selected' : ''; ?>>Semua</option>
        </select>
        <button type="button" onclick="window.location.reload()" title="Segarkan data"
                class="h-10 px-3 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-1.5">
          <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
        </button>
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input id="cari-tamu" type="text" placeholder="Cari nama / kelas..."
                 class="w-40 sm:w-52 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-emerald-400/60 transition-all" />
        </div>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[680px]" id="tabel-tamu">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Tanggal</th>
            <th class="px-3 py-3 font-extrabold">Jam</th>
            <th class="px-3 py-3 font-extrabold">Nama</th>
            <th class="px-3 py-3 font-extrabold">Jenis</th>
            <th class="px-3 py-3 font-extrabold">Kelas / Jabatan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftarTamu) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Belum ada kunjungan pada periode ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftarTamu as $t): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3 text-xs font-semibold text-slate-600 whitespace-nowrap" data-nilai="<?php echo tgl_id($t['tanggal'], false); ?>"><?php echo tgl_id($t['tanggal'], false); ?></td>
            <td class="px-3 py-3 text-xs font-extrabold text-emerald-700 whitespace-nowrap"><?php echo e(substr((string) $t['jam'], 0, 5)); ?></td>
            <td class="px-3 py-3">
              <p class="font-bold text-slate-800"><?php echo e($t['nama']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold"><?php echo e($t['identitas']); ?></p>
            </td>
            <td class="px-3 py-3" data-nilai="<?php echo e($t['jenis']); ?>"><?php echo badge_jenis_tamu($t['jenis']); ?></td>
            <td class="px-3 py-3 text-xs font-bold text-slate-500"><?php echo e(sub_tamu($t)); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
/* ============================================================
 * E-Perpustakaan - logika scan buku tamu (vanilla JS)
 * ============================================================ */
var API_TAMU = '../api/tamu.php';
var kodeTerakhir = '';
var waktuKodeTerakhir = 0;
var sedangProses = false;

function escTeks(s) {
  s = String(s == null ? '' : s);
  s = s.split('&').join('&amp;');
  s = s.split('<').join('&lt;');
  s = s.split('>').join('&gt;');
  s = s.split('"').join('&quot;');
  s = s.split("'").join('&#39;');
  return s;
}

/* ---------- Anti scan-ganda + jalur scan ---------- */
function prosesKode(kode) {
  var kini = Date.now();
  if (kode === kodeTerakhir && kini - waktuKodeTerakhir < 1200) { return; }
  kodeTerakhir = kode;
  waktuKodeTerakhir = kini;
  if (sedangProses) { return; }
  catatTamu(kode);
}

document.getElementById('input-scan').addEventListener('keydown', function (e) {
  if (e.key === 'Enter') {
    e.preventDefault();
    var kode = this.value.trim();
    this.value = '';
    if (kode !== '') { prosesKode(kode); }
  }
});

/* Tangkap global ketikan alat PANDA (kode sama diabaikan via cooldown) */
hidScanner(function (kode) { prosesKode(kode); });

/* ---------- Kirim kode ke server ---------- */
function catatTamu(kode) {
  sedangProses = true;
  var fd = new FormData();
  fd.append('kode', kode);

  fetch(API_TAMU, { method: 'POST', body: fd })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      sedangProses = false;
      if (data.sesi_habis) { pesanToast('Sesi berakhir, silakan login ulang.', 'salah'); window.location.href = 'login.php'; return; }
      if (!data.ok) { beep('salah'); pesanToast(data.pesan || 'Kartu tidak dikenali.', 'salah'); tampilKartuGagal(data.pesan); return; }
      beep('ok');
      tampilKartuHasil(data);
      if (data.sudah) {
        pesanToast(data.nama + ' sudah tercatat pukul ' + data.jam + '.', 'ok');
      } else {
        pesanToast('Kunjungan ke-' + data.keN + ' hari ini: ' + data.nama, 'ok');
      }
    })
    .catch(function () {
      sedangProses = false;
      beep('salah');
      pesanToast('Gagal terhubung ke server.', 'salah');
    });
}

/* ---------- Kartu hasil scan ---------- */
function tampilKartuHasil(d) {
  var wrap = document.getElementById('kartu-hasil');
  var isi;
  if (d.sudah) {
    isi =
      '<div class="rounded-xl border border-amber-400/40 bg-amber-400/[0.08] px-4 py-3.5 fade-in">' +
        '<div class="flex items-center gap-3">' +
          '<div class="w-10 h-10 rounded-full bg-white/80 border border-amber-400/40 flex items-center justify-center shrink-0">' +
            '<i data-lucide="clock" class="w-5 h-5 text-amber-600"></i></div>' +
          '<div class="min-w-0 flex-1">' +
            '<p class="font-extrabold text-sm truncate">' + escTeks(d.nama) + '</p>' +
            '<p class="text-[11px] font-semibold text-amber-700 mt-0.5">Sudah tercatat pukul ' + escTeks(d.jam) + ' WIB</p>' +
          '</div>' +
        '</div>' +
        '<div class="flex flex-wrap gap-1.5 mt-2">' +
          '<span class="badge border-slate-300 text-slate-700 bg-white/70">' + escTeks(d.jenis) + '</span>' +
          '<span class="badge border-indigo-400/40 text-indigo-600 bg-indigo-400/10">' + escTeks(d.sub) + '</span>' +
        '</div>' +
      '</div>';
  } else {
    isi =
      '<div class="rounded-xl border border-emerald-400/40 bg-emerald-400/[0.08] px-4 py-3.5 fade-in">' +
        '<div class="flex items-center gap-3">' +
          '<div class="w-10 h-10 rounded-full btn-glossy flex items-center justify-center shrink-0">' +
            '<i data-lucide="door-open" class="w-5 h-5"></i></div>' +
          '<div class="min-w-0 flex-1">' +
            '<p class="font-extrabold text-sm truncate">' + escTeks(d.nama) + '</p>' +
            '<p class="text-[11px] font-semibold text-emerald-700 mt-0.5">Kunjungan ke-' + d.keN + ' hari ini - pukul ' + escTeks(d.jam) + ' WIB</p>' +
          '</div>' +
        '</div>' +
        '<div class="flex flex-wrap gap-1.5 mt-2">' +
          '<span class="badge border-slate-300 text-slate-700 bg-white/70">' + escTeks(d.jenis) + '</span>' +
          '<span class="badge border-indigo-400/40 text-indigo-600 bg-indigo-400/10">' + escTeks(d.sub) + '</span>' +
        '</div>' +
      '</div>';
  }
  wrap.innerHTML = isi;
  wrap.classList.remove('hidden');
  if (window.lucide) { lucide.createIcons(); }
}

function tampilKartuGagal(pesan) {
  var wrap = document.getElementById('kartu-hasil');
  wrap.innerHTML =
    '<div class="rounded-xl border border-rose-400/40 bg-rose-400/[0.08] px-4 py-3.5 fade-in flex items-center gap-3">' +
      '<div class="w-10 h-10 rounded-full bg-white/80 border border-rose-400/40 flex items-center justify-center shrink-0">' +
        '<i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600"></i></div>' +
      '<p class="text-xs font-bold text-rose-700 leading-snug">' + escTeks(pesan || 'Kartu tidak dikenali.') + '</p>' +
    '</div>';
  wrap.classList.remove('hidden');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Inisialisasi ---------- */
initTabel({ tabel: '#tabel-tamu', cari: '#cari-tamu', perHalaman: [10, 25, 50, 0], awal: 10 });
</script>

<?php require '_footer.php'; ?>
