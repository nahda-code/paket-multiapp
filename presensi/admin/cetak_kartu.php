<?php
/* ============================================================
 * E-PRESENSI - admin/cetak_kartu.php
 * GENERATOR KARTU ANGGOTA CR80 HORIZONTAL (85.6mm lebar x 54mm
 * tinggi - seperti kartu ID pada umumnya) + barcode:
 *   - Filter: jenis warga, kelas, pencarian instan (DataTables)
 *   - Checkbox per baris + "Pilih semua tampil" + counter
 *   - "Cetak Kartu Terpilih": panel disembunyikan, #area-cetak
 *     diisi kartu dari atribut data-* baris tercentang
 *   - TOMBOL PRINTER PER BARIS: langsung mencetak HANYA kartu
 *     orang itu (satu kartu, kartu lain tidak ikut muncul)
 *   - Halaman asal (siswa/guru/staf) mengirim ?jenis=... sehingga
 *     daftar & hasil cetak hanya berisi jenis kartu terkait
 *   - Label kartu menyesuaikan jenis: Kartu Siswa/Guru/Staf
 *   - CSS cetak teknik visibility: HANYA #area-cetak tercetak
 *   - Lembar A4 PORTRAIT: 2 kolom x 4 baris kartu per lembar
 *     (kartu mendatar 85.6mm x 54mm - 2 x 85.6mm = 171.2mm muat
 *     pada lebar A4 210mm; 4 x 54mm = 216mm muat pada tinggi A4),
 *     gap 2mm, page-break tiap 8 kartu
 *   - Barcode Code128 (JsBarcode) berisi users.kode_kartu -
 *     kode persis sama dibaca alat scan PANDA di kiosk
 * ============================================================ */
require_once '_init.php';

/* ---------- Helper inisial untuk lingkaran avatar ---------- */
function inisial_kartu($nama) {
    $bagian = preg_split('/\s+/', trim((string) $nama));
    $a = isset($bagian[0]) ? mb_substr($bagian[0], 0, 1) : '?';
    $b = isset($bagian[1]) ? mb_substr($bagian[1], 0, 1) : '';
    return mb_strtoupper($a . $b);
}

/* ---------- Filter GET: jenis + kelas ---------- */
$jenis_f  = isset($_GET['jenis']) ? trim($_GET['jenis']) : '';
if (!in_array($jenis_f, array('Siswa', 'Guru', 'Staf'), true)) { $jenis_f = ''; }
$kelas_f  = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);

/* Nama kelas terpilih (untuk banner keterangan) */
$nama_kelas_f = '';

/* ---------- Data warga + kelas untuk filter ---------- */
$daftar_kelas = array();
$res = mysqli_query($koneksi,
    "SELECT k.id, k.nama, t.aktif FROM kelas k
     JOIN tahun_ajaran t ON t.id = k.tahun_ajaran_id
     ORDER BY t.aktif DESC, k.nama ASC");
while ($r = mysqli_fetch_assoc($res)) {
    $daftar_kelas[] = $r;
    if ($kelas_f > 0 && (int) $r['id'] === $kelas_f) { $nama_kelas_f = $r['nama']; }
}

$cond  = array();
$types = '';
$vals  = array();
if ($jenis_f !== '') {
    $cond[] = "u.jenis = ?";
    $types .= 's';
    $vals[] = $jenis_f;
}
if ($kelas_f > 0) {
    $cond[] = "u.kelas_id = ?";
    $types .= 'i';
    $vals[] = $kelas_f;
}
$where = (count($cond) > 0) ? 'WHERE ' . implode(' AND ', $cond) : '';

$sql = "SELECT u.id, u.kode_kartu, u.nama, u.identitas, u.jenis, u.jabatan, u.foto,
               k.nama AS kelas_nama
        FROM users u
        LEFT JOIN kelas k ON k.id = u.kelas_id
        $where
        ORDER BY FIELD(u.jenis, 'Siswa', 'Guru', 'Staf'), u.nama ASC";

$daftar_warga = array();
$stmt = mysqli_prepare($koneksi, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$vals);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($r = mysqli_fetch_assoc($res)) { $daftar_warga[] = $r; }

$identKartu   = identitas_sekolah();
$nama_sekolah = $identKartu['nama_sekolah'];

$aktif    = 'cetak';
$judul    = 'Cetak Kartu Barcode';
$subjudul = 'Kartu CR80 (85.6mm x 54mm) barcode Code128 - cetak satu kartu langsung, atau centang beberapa sekaligus';
require_once '_header.php';
?>

<!-- ================= PANEL FILTER & TABEL (disembunyikan saat mencetak) ================= -->
<div id="panel-utama">

  <div class="glass rounded-2xl p-4 sm:p-5 mb-5">
    <div class="flex flex-wrap items-end gap-3">
      <div>
        <label class="lbl">Jenis Warga</label>
        <select id="filter-jenis" class="inp !h-10 !w-40" onchange="terapkanFilter()">
          <option value="">Semua Jenis</option>
          <option value="Siswa" <?php echo $jenis_f === 'Siswa' ? 'selected' : ''; ?>>Siswa</option>
          <option value="Guru" <?php echo $jenis_f === 'Guru' ? 'selected' : ''; ?>>Guru</option>
          <option value="Staf" <?php echo $jenis_f === 'Staf' ? 'selected' : ''; ?>>Staf</option>
        </select>
      </div>
      <div>
        <label class="lbl">Kelas</label>
        <select id="filter-kelas" class="inp !h-10 !w-44" onchange="terapkanFilter()">
          <option value="0">Semua Kelas</option>
          <?php foreach ($daftar_kelas as $k): ?>
          <option value="<?php echo (int) $k['id']; ?>" <?php echo $kelas_f === (int) $k['id'] ? 'selected' : ''; ?>><?php echo e($k['nama']); ?><?php echo ((int) $k['aktif'] === 1) ? ' (aktif)' : ''; ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="flex-1 min-w-[180px]">
        <label class="lbl">Cari Cepat</label>
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input id="cari-kartu" type="text" placeholder="Cari nama / kode / NISN..."
                 class="inp !h-10 pl-10 placeholder-slate-400" />
        </div>
      </div>
    </div>
  </div>

  <?php if ($jenis_f !== '' || $kelas_f > 0): ?>
  <div class="glass rounded-2xl px-4 py-3 mb-5 flex flex-wrap items-center gap-2 text-xs font-bold text-slate-600">
    <i data-lucide="filter" class="w-4 h-4 text-emerald-600 shrink-0"></i>
    <span class="leading-relaxed">
      Saat mencetak, <b class="text-emerald-700">hanya kartu pada daftar ini</b> yang akan keluar
      <?php if ($jenis_f !== ''): ?><span class="badge border-emerald-300 text-emerald-700 bg-emerald-50 ml-1"><?php echo e($jenis_f); ?></span><?php endif; ?>
      <?php if ($nama_kelas_f !== ''): ?><span class="badge border-emerald-300 text-emerald-700 bg-emerald-50 ml-1">Kelas <?php echo e($nama_kelas_f); ?></span><?php endif; ?>
      &mdash; kartu lain tidak ikut muncul.
    </span>
    <a href="cetak_kartu.php" class="ml-auto h-8 px-3 rounded-lg glass glass-hover inline-flex items-center gap-1.5 text-[11px] font-bold text-slate-700">
      <i data-lucide="list" class="w-3.5 h-3.5"></i> Tampilkan semua kartu
    </a>
  </div>
  <?php endif; ?>

  <div class="glass rounded-2xl p-5 sm:p-6">

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
        <i data-lucide="credit-card" class="w-5 h-5 text-violet-600"></i> Pilih Warga untuk Dicetak (kartu horizontal)
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_warga); ?> warga</span>
      </h2>
      <div class="flex flex-wrap items-center gap-2">
        <span class="badge border-emerald-300 text-emerald-600 bg-emerald-50"><span id="jumlah-terpilih">0</span> terpilih</span>
        <button type="button" onclick="pilihSemuaTampil()" class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-bold text-slate-700">
          <i data-lucide="check-check" class="w-3.5 h-3.5 text-emerald-600"></i> Pilih semua tampil
        </button>
        <button type="button" onclick="bersihkanPilihan()" class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-bold text-slate-700">
          <i data-lucide="x" class="w-3.5 h-3.5 text-rose-600"></i> Bersihkan
        </button>
        <button type="button" id="btn-cetak-terpilih" onclick="bukaAreaCetak()" disabled
                class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
          <i data-lucide="printer" class="w-4 h-4"></i> Cetak Kartu Terpilih
        </button>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[760px]" id="tabel-kartu">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold w-10"><input type="checkbox" id="chk-semua" class="w-4 h-4 accent-emerald-600" title="Pilih semua pada halaman ini"></th>
            <th class="px-3 py-3 font-extrabold">Foto</th>
            <th class="px-3 py-3 font-extrabold">Kode Kartu</th>
            <th class="px-3 py-3 font-extrabold">Nama &amp; Identitas</th>
            <th class="px-3 py-3 font-extrabold">Jenis</th>
            <th class="px-3 py-3 font-extrabold">Kelas / Jabatan</th>
            <th class="px-3 py-3 font-extrabold w-14 text-center">Cetak</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftar_warga) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Tidak ada warga pada filter ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar_warga as $u): ?>
          <?php
            $sub = ($u['kelas_nama'] !== null && $u['kelas_nama'] !== '') ? $u['kelas_nama']
                 : (($u['jabatan'] !== null && $u['jabatan'] !== '') ? $u['jabatan'] : $u['jenis']);
          ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
              data-kode="<?php echo e($u['kode_kartu']); ?>"
              data-nama="<?php echo e($u['nama']); ?>"
              data-sub="<?php echo e($sub); ?>"
              data-identitas="<?php echo e((string) $u['identitas'] !== '' ? $u['identitas'] : ''); ?>"
              data-foto="<?php echo e((string) $u['foto']); ?>"
              data-jenis="<?php echo e($u['jenis']); ?>">
            <td class="px-3 py-3"><input type="checkbox" class="chk-kartu w-4 h-4 accent-emerald-600" onchange="perbaruiCounter()"></td>
            <td class="px-3 py-3">
              <?php if ($u['foto']): ?>
              <img src="../<?php echo e($u['foto']); ?>" alt="foto" class="w-9 h-9 rounded-full object-cover ring-2 ring-white shadow">
              <?php else: ?>
              <span class="w-9 h-9 rounded-full flex items-center justify-center text-[11px] font-extrabold text-white shadow" style="background: linear-gradient(180deg, #34d399, #059669);"><?php echo e(inisial_kartu($u['nama'])); ?></span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-3 font-bold text-emerald-700 whitespace-nowrap" data-nilai="<?php echo e($u['kode_kartu']); ?>"><?php echo e($u['kode_kartu']); ?></td>
            <td class="px-3 py-3">
              <p class="font-bold text-slate-800 leading-tight"><?php echo e($u['nama']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold"><?php echo e((string) $u['identitas'] !== '' ? $u['identitas'] : '-'); ?></p>
            </td>
            <td class="px-3 py-3" data-nilai="<?php echo e($u['jenis']); ?>"><?php
              if ($u['jenis'] === 'Siswa') { echo badge_pill('Siswa', 'fuchsia'); }
              elseif ($u['jenis'] === 'Guru') { echo badge_pill('Guru', 'indigo'); }
              else { echo badge_pill('Staf', 'slate'); }
            ?></td>
            <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo e($sub); ?></td>
            <td class="px-3 py-3 text-center">
              <button type="button" onclick="cetakBarisIni(this)" title="Cetak hanya kartu <?php echo e($u['nama']); ?>"
                      class="h-8 w-8 rounded-lg glass glass-hover inline-flex items-center justify-center">
                <i data-lucide="printer" class="w-3.5 h-3.5 text-violet-600"></i>
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ================= AREA CETAK KARTU (A4 PORTRAIT, 2x4 CR80 HORIZONTAL per lembar) ================= -->
<div id="area-cetak">
  <!-- Kartu dibangun oleh JavaScript dari baris tercentang -->
</div>

<!-- Toolbar area cetak (tidak ikut tercetak) -->
<div id="toolbar-cetak" class="no-print hidden fixed bottom-5 left-1/2 -translate-x-1/2 z-[80] glass rounded-2xl px-4 py-3 flex items-center gap-3 shadow-2xl">
  <button type="button" onclick="kembaliFilter()" class="h-10 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-2">
    <i data-lucide="arrow-left" class="w-4 h-4"></i> Kembali
  </button>
  <button type="button" onclick="window.print()" class="h-10 px-5 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
    <i data-lucide="printer" class="w-4 h-4"></i> Cetak Sekarang
  </button>
</div>

<style>
  /* ---------- Kartu CR80 HORIZONTAL (85.6mm x 54mm) pada lembar A4 portrait ---------- */
  #area-cetak { display: none; }
  #area-cetak.aktif { display: block; }

  .lembar-kartu {
    width: 210mm; min-height: 297mm;
    margin: 0 auto; padding: 9mm 8mm;
    background: #ffffff;
    display: grid;
    grid-template-columns: repeat(2, 85.6mm);
    grid-auto-rows: 54mm;
    gap: 2mm;
    justify-content: center;
    align-content: start;
    page-break-after: always; break-after: page;
  }
  .lembar-kartu:last-child { page-break-after: auto; break-after: auto; }

  .kartu {
    width: 85.6mm; height: 54mm;
    background: #ffffff;
    border: 0.3mm solid #cbd5e1; border-radius: 3mm;
    overflow: hidden;
    display: flex; flex-direction: column;
    -webkit-print-color-adjust: exact; print-color-adjust: exact;
  }
  .kartu-strip { height: 2.8mm; flex: none; background: linear-gradient(90deg, #10b981 0%, #059669 60%, #0d9488 100%); }
  .kartu-kepala { display: flex; align-items: center; justify-content: space-between; gap: 2mm; padding: 1.5mm 3mm 0; }
  .kartu-logo { width: 6mm; height: 6mm; object-fit: contain; flex: none; }
  .kartu-sekolah {
    font-size: 7px; font-weight: 800; letter-spacing: .5px; text-transform: uppercase;
    color: #059669; line-height: 1.25; min-width: 0;
  }
  .kartu-label {
    flex: none; font-size: 6px; font-weight: 800; letter-spacing: 1px; text-transform: uppercase;
    color: #94a3b8; border: 0.25mm solid #cbd5e1; border-radius: 99px; padding: .5mm 1.8mm;
  }
  .kartu-tubuh { flex: 1; display: flex; align-items: center; gap: 2.6mm; padding: 1.4mm 3mm 0; min-height: 0; }
  .kartu-foto {
    width: 16mm; height: 16mm; border-radius: 50%;
    overflow: hidden; flex: none;
    background: linear-gradient(180deg, #34d399, #059669);
    color: #ffffff; display: flex; align-items: center; justify-content: center;
    font-size: 12px; font-weight: 800;
    box-shadow: 0 0 0 0.6mm rgba(16,185,129,.18);
  }
  .kartu-foto img { width: 100%; height: 100%; object-fit: cover; }
  .kartu-info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: .7mm; }
  .kartu-nama { font-weight: 800; font-size: 10.5px; color: #0f172a; line-height: 1.2; }
  .kartu-sub  { font-size: 8px; font-weight: 700; color: #475569; line-height: 1.25; }
  .kartu-identitas { font-size: 7.4px; font-weight: 600; color: #94a3b8; letter-spacing: .4px; }
  /* Baris bawah: barcode BESAR selebar kartu - modul >= 0.28mm dan ruang
     kosong (quiet zone) >= 2.5mm kiri-kanan agar scanner 1D (PANDA PRJ 333
     dll) mudah mendekode. Barcode kecil/rapat adalah penyebab utama
     "barcode tidak bisa di scan". */
  .kartu-bawah { flex: none; padding: .8mm 3mm 1.6mm; text-align: center; }
  .kartu-barcode { display: flex; justify-content: center; }
  .kartu-barcode svg { display: block; }
  .kartu-kode {
    font-family: 'Courier New', monospace;
    font-size: 9px; font-weight: 700; letter-spacing: 1.6px; color: #0f172a;
    padding-top: .5mm;
  }

  @media print {
    @page { size: A4 portrait; margin: 0; }
    /* HANYA kartu di #area-cetak yang tercetak - elemen lain
       (tabel, sidebar, toolbar) tidak muncul sama sekali */
    body * { visibility: hidden !important; }
    #area-cetak, #area-cetak * { visibility: visible !important; }
    #area-cetak {
      display: block !important;
      position: absolute; left: 0; top: 0; width: 100%;
    }
    body { background: #ffffff !important; }
    #area-konten { padding-left: 0 !important; }
    main { padding: 0 !important; max-width: none !important; }
  }
</style>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-kartu',
  cari: '#cari-kartu',
  kolomNoSort: [0, 1, 6],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Pengaman cetak langsung (Ctrl+P dari tabel) ----------
   Bila print dipicu sebelum area cetak diisi: isi dengan kartu yang
   tercentang; bila tidak ada satu pun, tampilkan halaman pemberitahuan
   agar TIDAK mencetak seluruh tabel. */
window.addEventListener('beforeprint', function () {
  var area = document.getElementById('area-cetak');
  if (area.querySelectorAll('.kartu').length > 0) { return; }
  if (document.querySelector('#tabel-kartu tbody .chk-kartu:checked')) {
    bukaAreaCetak();
  } else {
    area.innerHTML =
      '<div style="min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;font-family:Arial,sans-serif;color:#334155;">' +
        '<p style="font-size:14pt;font-weight:bold;margin:0 0 6pt;">Belum ada kartu yang dipilih</p>' +
        '<p style="font-size:10.5pt;color:#64748b;margin:0;">Klik ikon printer pada baris untuk mencetak satu kartu saja,' +
        ' atau centang kartu lalu tekan tombol "Cetak Kartu Terpilih".</p>' +
      '</div>';
  }
});

/* ---------- Filter jenis/kelas via GET ---------- */
function terapkanFilter() {
  var jenis = document.getElementById('filter-jenis').value;
  var kelas = document.getElementById('filter-kelas').value;
  var url = 'cetak_kartu.php?jenis=' + encodeURIComponent(jenis) + '&kelas=' + encodeURIComponent(kelas);
  window.location.href = url;
}

/* ---------- Pilihan baris ---------- */
function hitungTerpilih() {
  return document.querySelectorAll('#tabel-kartu tbody .chk-kartu:checked').length;
}
function perbaruiCounter() {
  var n = hitungTerpilih();
  document.getElementById('jumlah-terpilih').textContent = n;
  document.getElementById('btn-cetak-terpilih').disabled = (n === 0);
}
function pilihSemuaTampil() {
  document.querySelectorAll('#tabel-kartu tbody tr').forEach(function (tr) {
    if (tr.style.display !== 'none') {
      var c = tr.querySelector('.chk-kartu');
      if (c) { c.checked = true; }
    }
  });
  perbaruiCounter();
}
function bersihkanPilihan() {
  document.querySelectorAll('#tabel-kartu tbody .chk-kartu').forEach(function (c) { c.checked = false; });
  perbaruiCounter();
}

/* ---------- Checkbox di kepala tabel: centang baris halaman aktif ---------- */
document.getElementById('chk-semua').addEventListener('change', function () {
  var nyala = this.checked;
  document.querySelectorAll('#tabel-kartu tbody tr').forEach(function (tr) {
    if (tr.style.display !== 'none') {
      var c = tr.querySelector('.chk-kartu');
      if (c) { c.checked = nyala; }
    }
  });
  perbaruiCounter();
});

/* ---------- Render barcode Code128 pada semua kartu ----------
   UKURAN FISIK (mm) Dihitung eksak supaya hasil cetak mudah discan:
   - lebar modul 0.28-0.38 mm (11-15 mil, jauh di atas kemampuan
     minimal scanner 1D kelas PANDA PRJ 333 ~ 6-10 mil)
   - quiet zone (ruang kosong) >= 2.5mm dari kartu putih di sekeliling
   - svg memakai ukuran mm + preserveAspectRatio none agar proporsi
     batang tetap eksak saat dicetak 100% (actual size) */
function gambarSemuaBarcode() {
  if (typeof JsBarcode === 'undefined') { return; }
  document.querySelectorAll('#area-cetak .kartu-svg').forEach(function (svg) {
    var kode = svg.getAttribute('data-kode');
    if (!kode) { return; }
    try {
      JsBarcode(svg, kode, {
        format: 'CODE128',
        width: 2,
        height: 36,
        displayValue: false,
        margin: 0,
        background: '#fff',
        lineColor: '#000'
      });
      /* Total modul Code128: start + data + checksum + stop(13) */
      var modul = 11 * (kode.length + 3) + 2;
      var lebarMM = 62;                                   /* area terluas di kartu 85.6mm */
      var mmModul = (lebarMM - 5.4) / modul;              /* sisakan 2.7mm quiet kiri-kanan */
      mmModul = Math.max(0.28, Math.min(0.38, mmModul));
      lebarMM = Math.min(lebarMM, modul * mmModul);
      var w = svg.getAttribute('width');
      var h = svg.getAttribute('height');
      if (w && h) { svg.setAttribute('viewBox', '0 0 ' + parseFloat(w) + ' ' + parseFloat(h)); }
      svg.setAttribute('width', lebarMM.toFixed(2) + 'mm');
      svg.setAttribute('height', '11.5mm');
      svg.setAttribute('preserveAspectRatio', 'none');
    } catch (err) { /* kode berisi karakter di luar standar Code128 */ }
  });
}

/* ---------- Bangun SATU kartu dari atribut data-* baris ----------
   Label kartu menyesuaikan jenis: Kartu Siswa / Kartu Guru / Kartu Staf */
function bangunKartu(tr) {
  var d = tr.dataset;
  var kartu = document.createElement('div');
  kartu.className = 'kartu';
  var labelJenis = d.jenis ? 'Kartu ' + d.jenis : 'Kartu Anggota';
  var html =
    '<div class="kartu-strip"></div>' +
    '<div class="kartu-kepala">' +
      (LOGO ? '<img class="kartu-logo" src="' + LOGO + '" alt="">' : '') +
      '<p class="kartu-sekolah">' + escHtml(SEKOLAH) + '</p>' +
      '<span class="kartu-label">' + escHtml(labelJenis) + '</span>' +
    '</div>' +
    '<div class="kartu-tubuh">' +
      '<div class="kartu-foto">' + (d.foto ? '<img src="../' + escHtml(d.foto) + '" alt="foto">' : escHtml(inisialJs(d.nama))) + '</div>' +
      '<div class="kartu-info">' +
        '<p class="kartu-nama">' + escHtml(d.nama || '-') + '</p>' +
        '<p class="kartu-sub">' + escHtml(d.sub || '-') + '</p>' +
        '<p class="kartu-identitas">' + (d.identitas ? escHtml(d.identitas) : '&nbsp;') + '</p>' +
      '</div>' +
    '</div>' +
    '<div class="kartu-bawah">' +
      '<div class="kartu-barcode">' +
        '<svg class="kartu-svg" data-kode="' + escHtml(d.kode || '') + '"></svg>' +
      '</div>' +
      '<p class="kartu-kode">' + escHtml(d.kode || '-') + '</p>' +
    '</div>';
  kartu.innerHTML = html;
  return kartu;
}

/* ---------- Tampilkan area cetak (panel tabel disembunyikan) ---------- */
function tampilkanAreaCetak() {
  document.getElementById('panel-utama').classList.add('hidden');
  var area = document.getElementById('area-cetak');
  area.classList.add('aktif');
  document.getElementById('toolbar-cetak').classList.remove('hidden');
  window.scrollTo(0, 0);
  gambarSemuaBarcode();
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- CETAK INSTAN: hanya kartu pada baris ini ----------
   Dipanggil tombol printer per baris - satu kartu saja yang
   dimasukkan ke #area-cetak, kartu lain tidak ikut. */
function cetakBarisIni(btn) {
  var tr = btn.closest('tr');
  if (!tr) { return; }
  var area = document.getElementById('area-cetak');
  area.innerHTML = '';
  var lembar = document.createElement('div');
  lembar.className = 'lembar-kartu';
  lembar.appendChild(bangunKartu(tr));
  area.appendChild(lembar);
  tampilkanAreaCetak();
}

/* ---------- Bangun kartu dari baris tercentang ---------- */
function bukaAreaCetak() {
  var baris = [];
  document.querySelectorAll('#tabel-kartu tbody tr').forEach(function (tr) {
    var c = tr.querySelector('.chk-kartu');
    if (c && c.checked) { baris.push(tr); }
  });

  if (baris.length === 0) {
    pesanToast('Centang minimal satu warga terlebih dahulu, atau klik ikon printer pada baris untuk mencetak satu kartu saja.', 'salah');
    return;
  }

  var area = document.getElementById('area-cetak');
  area.innerHTML = '';

  /* Kelompokkan 8 kartu (2 kolom x 4 baris) per lembar A4 */
  for (var awal = 0; awal < baris.length; awal += 8) {
    var grup = baris.slice(awal, awal + 8);
    var lembar = document.createElement('div');
    lembar.className = 'lembar-kartu';
    grup.forEach(function (tr) { lembar.appendChild(bangunKartu(tr)); });
    area.appendChild(lembar);
  }

  tampilkanAreaCetak();
}

/* ---------- Kembali ke panel filter ---------- */
function kembaliFilter() {
  document.getElementById('area-cetak').classList.remove('aktif');
  document.getElementById('area-cetak').innerHTML = '';
  document.getElementById('toolbar-cetak').classList.add('hidden');
  document.getElementById('panel-utama').classList.remove('hidden');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Util kecil ---------- */
function escHtml(teks) {
  return String(teks === undefined || teks === null ? '' : teks)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\u0022/g, '&quot;');
}
function inisialJs(nama) {
  var bagian = String(nama || '?').trim().split(/\s+/);
  var a = bagian.length > 0 ? bagian[0].charAt(0) : '?';
  var b = bagian.length > 1 ? bagian[1].charAt(0) : '';
  return (a + b).toUpperCase();
}
var SEKOLAH = <?php echo json_encode($nama_sekolah, JSON_UNESCAPED_UNICODE); ?>;
var LOGO = <?php echo json_encode($identKartu['sekolah_logo'], JSON_UNESCAPED_UNICODE); ?>;
</script>

<?php require_once '_footer.php'; ?>
