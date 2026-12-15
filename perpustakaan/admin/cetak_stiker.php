<?php
/* ============================================================
 * E-Perpustakaan - admin/cetak_stiker.php
 * CETAK STIKER LABEL BARCODE 40 x 20 MM:
 *   - Filter per buku (dropdown) -> daftar eksemplar dengan
 *     checkbox + pilih semua + penghitung jumlah terpilih
 *   - Panel cetak: kertas A4 (margin 5 mm), grid 5 kolom,
 *     tinggi label 20 mm, jarak antar label 2 mm. Setiap label
 *     berisi rak (kiri atas), kode eksemplar, dan barcode
 *     CODE128 (JsBarcode). Pindah halaman cetak otomatis
 *     (break-inside: avoid).
 * ============================================================ */
require_once '_init.php';

/* ---------- Daftar buku (dropdown filter) ---------- */
$semua_buku = array();
$resBuku = mysqli_query($koneksi,
    "SELECT b.id, b.judul, b.rak,
        (SELECT COUNT(*) FROM perpus_eksemplar e WHERE e.buku_id = b.id) AS jml_eks
     FROM perpus_buku b
     ORDER BY b.judul ASC");
if ($resBuku) { while ($r = mysqli_fetch_assoc($resBuku)) { $semua_buku[] = $r; } }

/* ---------- Filter buku terpilih ---------- */
$bukuPilih = isset($_GET['buku']) ? (int) $_GET['buku'] : 0;
$bukuAktif = null;
if ($bukuPilih > 0) {
    foreach ($semua_buku as $sb) {
        if ((int) $sb['id'] === $bukuPilih) { $bukuAktif = $sb; break; }
    }
}

/* ---------- Daftar eksemplar (semua / milik satu buku) ---------- */
$daftar_eks = array();
$sql = "SELECT e.id, e.kode, e.status, b.judul, IFNULL(NULLIF(b.rak, ''), '-') AS rak
        FROM perpus_eksemplar e
        JOIN perpus_buku b ON b.id = e.buku_id";
if ($bukuAktif) {
    $sql .= " WHERE e.buku_id = " . (int) $bukuAktif['id'];
}
$sql .= " ORDER BY e.kode ASC";
$res = mysqli_query($koneksi, $sql);
if ($res) { while ($r = mysqli_fetch_assoc($res)) { $daftar_eks[] = $r; } }

$aktif    = 'cetakstiker';
$judul    = 'Stiker Label Barcode';
$subjudul = 'Label 40 x 20 mm berisi rak, kode eksemplar, dan barcode CODE128 - 5 kolom per A4';
require '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= DAFTAR EKSEMPLAR + CHECKBOX ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="scan-barcode" class="w-5 h-5 text-cyan-600"></i>
        Pilih Eksemplar <?php echo $bukuAktif ? '- ' . e($bukuAktif['judul']) : '- Semua Buku'; ?>
      </h2>
      <div class="flex items-center gap-2">
        <select onchange="window.location='cetak_stiker.php' + (this.value !== '0' ? '?buku=' + this.value : '')"
                class="h-10 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 px-3 max-w-[220px] truncate">
          <option value="0" <?php echo $bukuAktif ? '' : 'selected'; ?>>Semua Buku</option>
          <?php foreach ($semua_buku as $sb): ?>
          <option value="<?php echo (int) $sb['id']; ?>" <?php echo ($bukuAktif && (int) $bukuAktif['id'] === (int) $sb['id']) ? 'selected' : ''; ?>>
            <?php echo e($sb['judul']); ?> (<?php echo (int) $sb['jml_eks']; ?>)
          </option>
          <?php endforeach; ?>
        </select>
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input id="cari-stiker" type="text" placeholder="Cari kode / judul..."
                 class="w-40 sm:w-52 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
        </div>
      </div>
    </div>

    <?php if (count($daftar_eks) === 0): ?>
    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-10 text-center">
      <i data-lucide="package-open" class="w-8 h-8 text-slate-300 mx-auto"></i>
      <p class="text-sm font-bold text-slate-500 mt-2">Belum ada eksemplar untuk dicetak.</p>
      <p class="text-xs text-slate-400 font-medium mt-1">Buat eksemplar dulu di menu <b>Eksemplar</b>.</p>
    </div>
    <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[620px]" id="tabel-stiker">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold w-10">
              <input type="checkbox" id="cek-semua" title="Pilih semua" class="w-4 h-4 rounded accent-amber-500 cursor-pointer" />
            </th>
            <th class="px-3 py-3 font-extrabold">Kode Eksemplar</th>
            <th class="px-3 py-3 font-extrabold">Judul Buku</th>
            <th class="px-3 py-3 font-extrabold">Rak</th>
            <th class="px-3 py-3 font-extrabold">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($daftar_eks as $eks): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition baris-stiker">
            <td class="px-3 py-2.5">
              <input type="checkbox" class="cek-stiker w-4 h-4 rounded accent-amber-500 cursor-pointer"
                     data-kode="<?php echo e($eks['kode']); ?>"
                     data-rak="<?php echo e($eks['rak']); ?>"
                     data-judul="<?php echo e($eks['judul']); ?>" />
            </td>
            <td class="px-3 py-2.5 font-bold text-cyan-700 whitespace-nowrap" data-nilai="<?php echo e($eks['kode']); ?>"><?php echo e($eks['kode']); ?></td>
            <td class="px-3 py-2.5 font-semibold text-slate-700 max-w-[260px] truncate" title="<?php echo e($eks['judul']); ?>"><?php echo e($eks['judul']); ?></td>
            <td class="px-3 py-2.5 text-xs font-bold text-slate-500"><?php echo e($eks['rak']); ?></td>
            <td class="px-3 py-2.5" data-nilai="<?php echo e($eks['status']); ?>">
              <?php
              if ($eks['status'] === 'Tersedia')       { echo badge_pill('Tersedia', 'emerald'); }
              elseif ($eks['status'] === 'Dipinjam')   { echo badge_pill('Dipinjam', 'amber'); }
              elseif ($eks['status'] === 'Rusak')      { echo badge_pill('Rusak', 'rose'); }
              else                                     { echo badge_pill('Hilang', 'slate'); }
              ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-400/30 bg-amber-500/[0.07] px-4 py-3">
      <p class="text-xs font-bold text-slate-600 flex items-center gap-2">
        <i data-lucide="check-square" class="w-4 h-4 text-amber-500"></i>
        Terpilih: <b id="jumlah-terpilih" class="text-amber-600">0</b> eksemplar
        <span class="text-slate-400 font-semibold">(maks 140 label per A4, sisanya pindah halaman otomatis)</span>
      </p>
      <button type="button" id="btn-cetak-stiker" onclick="bukaPanelCetak()" disabled
              class="h-11 px-5 btn-glossy rounded-xl text-sm font-extrabold flex items-center gap-2 disabled:opacity-40 disabled:cursor-not-allowed">
        <i data-lucide="printer" class="w-4 h-4"></i> Cetak Stiker Terpilih
      </button>
    </div>
    <?php endif; ?>
  </div>

  <!-- ================= KARTU INFO ================= -->
  <div class="space-y-5">
    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-1">
        <i data-lucide="ruler" class="w-5 h-5 text-violet-500"></i> Tata Letak Kertas
      </h2>
      <p class="text-xs text-slate-500 font-medium mb-4 leading-relaxed">
        Kertas <b>A4</b> (margin 5 mm). Label setinggi <b>20 mm</b> tersusun <b>5 kolom</b>
        dengan jarak 2 mm, sehingga muat sekitar 5 x 14 label per halaman. Gunakan kertas
        label stiker 40 x 20 mm atau kertas biasa lalu ditempel manual.
      </p>
      <div class="space-y-2 text-[11px] font-semibold text-slate-600">
        <p class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Isi label: rak (kiri atas), kode eksemplar (tebal), barcode CODE128.</p>
        <p class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Cetak dengan skala 100% (jangan fit to page) agar ukuran barcode akurat.</p>
        <p class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Stiker menempel di punggung/halaman belakang buku, lalu siap discan PANDA.</p>
      </div>
    </div>
    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-3">
        <i data-lucide="lightbulb" class="w-5 h-5 text-amber-500"></i> Pratinjau Langsung
      </h2>
      <div class="rounded-xl bg-white border-2 border-dashed border-slate-300 p-3 flex flex-col items-center" style="width:170px">
        <div class="w-full flex items-center justify-between text-[8px] font-bold text-slate-400">
          <span>A-01</span><span>Pemrograman Web D...</span>
        </div>
        <p class="text-[11px] font-extrabold text-slate-800 mt-0.5">BK-0001</p>
        <svg class="w-full h-[34px]" jsbarcode-example="BK-0001"></svg>
        <p class="text-[8px] text-slate-400 font-semibold -mt-1.5">contoh tampilan label</p>
      </div>
    </div>
  </div>
</div>

<!-- ================= PANEL CETAK STIKER ================= -->
<div id="panel-cetak" class="fixed inset-0 z-[80] bg-slate-900/60 backdrop-blur-sm hidden overflow-y-auto p-4 sm:p-8">
  <div class="max-w-4xl mx-auto">
    <div class="glass rounded-2xl p-5 mb-4 flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="font-extrabold flex items-center gap-2 text-base text-slate-800">
          <i data-lucide="printer" class="w-5 h-5 text-cyan-600"></i> Pratinjau Stiker
          <span id="panel-jumlah" class="badge border-cyan-400/40 text-cyan-600 bg-cyan-400/10">0 label</span>
        </h2>
        <p class="text-[11px] text-slate-500 font-semibold mt-0.5">Ukuran tiap label 40 x 20 mm - 5 kolom per kertas A4.</p>
      </div>
      <div class="flex gap-2">
        <button type="button" onclick="tutupPanelCetak()" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">
          <i data-lucide="arrow-left" class="w-4 h-4 inline"></i> Kembali
        </button>
        <button type="button" onclick="window.print()" class="h-11 px-5 btn-glossy rounded-xl text-sm font-extrabold flex items-center gap-2">
          <i data-lucide="printer" class="w-4 h-4"></i> Cetak Sekarang
        </button>
      </div>
    </div>

    <!-- Wadah label: bagian ini yang tercetak -->
    <div id="isi-stiker" class="bg-white rounded-xl shadow-2xl p-5"></div>
  </div>
</div>

<style>
  /* ---------- Gaya stiker di layar ---------- */
  #isi-stiker {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 2mm;
  }
  .stiker {
    height: 20mm;
    border: 0.35mm dashed #9aa3b2;
    border-radius: 1.5mm;
    padding: 1mm 1.6mm;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    background: #fff;
    break-inside: avoid;
    page-break-inside: avoid;
  }
  .stiker-atas { display: flex; justify-content: space-between; gap: 1mm; line-height: 1.15; }
  .stiker-rak  { font-size: 6.5px; font-weight: 700; color: #334155; text-transform: uppercase; }
  .stiker-judul{ font-size: 6px;   font-weight: 600; color: #64748b; white-space: nowrap; overflow: hidden; }
  .stiker-kode { font-size: 8.5px; font-weight: 800; color: #0f172a; text-align: center; letter-spacing: .03em; line-height: 1.2; }
  .stiker-barcode { flex: 1; width: 100%; min-height: 0; }

  /* ---------- Saat mencetak: hanya wadah stiker yang muncul ---------- */
  @media print {
    @page { size: A4; margin: 5mm; }
    body * { visibility: hidden !important; }
    #isi-stiker, #isi-stiker * { visibility: visible !important; }
    #panel-cetak {
      display: block !important;
      position: static !important;
      padding: 0 !important;
      background: #fff !important;
      backdrop-filter: none !important;
      overflow: visible !important;
    }
    #panel-cetak .glass { display: none !important; }
    #isi-stiker {
      box-shadow: none !important;
      border: none !important;
      padding: 0 !important;
      width: 100% !important;
    }
  }
</style>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-stiker',
  cari: '#cari-stiker',
  kolomNoSort: [0, 4],
  perHalaman: [25, 50, 100, 0],
  awal: 25
});

/* ---------- Pratinjau kecil di kartu info ---------- */
var elContoh = document.querySelector('svg[jsbarcode-example]');
if (elContoh && window.JsBarcode) {
  try { JsBarcode(elContoh, elContoh.getAttribute('jsbarcode-example'), { format: 'CODE128', width: 1.5, height: 26, displayValue: false, margin: 3, background: '#fff', lineColor: '#000' }); } catch (err) {}
}

/* ---------- Penghitung checkbox ---------- */
function perbaruiJumlah() {
  var n = document.querySelectorAll('.cek-stiker:checked').length;
  document.getElementById('jumlah-terpilih').textContent = n;
  document.getElementById('btn-cetak-stiker').disabled = (n === 0);
}
document.querySelectorAll('.cek-stiker').forEach(function (cb) {
  cb.addEventListener('change', perbaruiJumlah);
});
var cekSemua = document.getElementById('cek-semua');
if (cekSemua) {
  cekSemua.addEventListener('change', function () {
    document.querySelectorAll('.cek-stiker').forEach(function (cb) {
      var tr = cb.closest('tr');
      if (tr && tr.style.display === 'none') { return; } /* lewati baris yang tersembunyi oleh pencarian */
      cb.checked = cekSemua.checked;
    });
    perbaruiJumlah();
  });
}

/* ---------- Bangun label dari baris tercentang lalu tampilkan panel ---------- */
function bukaPanelCetak() {
  var terpilih = [];
  document.querySelectorAll('.cek-stiker:checked').forEach(function (cb) {
    terpilih.push({ kode: cb.getAttribute('data-kode'), rak: cb.getAttribute('data-rak'), judul: cb.getAttribute('data-judul') });
  });
  if (terpilih.length === 0) { return; }

  var html = '';
  terpilih.forEach(function (b) {
    html += '<div class="stiker">' +
              '<div class="stiker-atas"><span class="stiker-rak">' + escTeks(b.rak) + '</span>' +
              '<span class="stiker-judul">' + escTeks(b.judul) + '</span></div>' +
              '<div class="stiker-kode">' + escTeks(b.kode) + '</div>' +
              '<svg class="stiker-barcode" data-kode="' + escTeks(b.kode) + '"></svg>' +
            '</div>';
  });
  var isi = document.getElementById('isi-stiker');
  isi.innerHTML = html;
  document.getElementById('panel-jumlah').textContent = terpilih.length + ' label';

  /* Gambar barcode CODE128 untuk setiap label */
  document.querySelectorAll('#isi-stiker svg.stiker-barcode').forEach(function (svg) {
    var kode = svg.getAttribute('data-kode');
    if (window.JsBarcode) {
      try { JsBarcode(svg, kode, { format: 'CODE128', width: 1.5, height: 26, displayValue: false, margin: 3, background: '#fff', lineColor: '#000' }); } catch (err) {}
    }
  });

  document.getElementById('panel-cetak').classList.remove('hidden');
  document.body.style.overflow = 'hidden';
  window.scrollTo(0, 0);
}

function tutupPanelCetak() {
  document.getElementById('panel-cetak').classList.add('hidden');
  document.getElementById('isi-stiker').innerHTML = '';
  document.body.style.overflow = '';
}

function escTeks(s) {
  s = String(s == null ? '' : s);
  s = s.split('&').join('&amp;');
  s = s.split('<').join('&lt;');
  s = s.split('>').join('&gt;');
  s = s.split('"').join('&quot;');
  s = s.split("'").join('&#39;');
  return s;
}
</script>

<?php require '_footer.php'; ?>
