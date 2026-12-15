<?php
/* ============================================================
 * E-SARPRAS - admin/cetak_stiker.php
 * CETAK STIKER MINI 30x15 mm (3x1,5 cm) untuk alat scan:
 *   - Filter ruangan / kondisi / pencarian
 *   - DataTable + centang barang yang dicetak
 *   - Panel stiker A4 (6 kolom x 30mm, gap 2mm) + barcode Code128
 *     (JsBarcode width 1.2 height 24, tanpa teks)
 *   - Tombol Cetak (window.print) - hanya panel stiker tercetak
 *   - Tombol UNDUH PDF : rakit A4 210x297mm via jsPDF (barcode
 *     digambar ke canvas lalu ditanam sebagai gambar PNG)
 *   - Tombol UNDUH WORD : berkas .doc (HTML) berisi tabel stiker
 *     dengan barcode PNG - terbuka di MS Word / LibreOffice
 * Port dari cetak_kartu lama, format stiker mini baru.
 * ============================================================ */
require_once '_init.php';

/* ---------- Scope ruangan ---------- */
function ruangan_diampu() {
    global $koneksi, $admin_id, $admin_role;
    if ($admin_role === 'admin' || $admin_role === 'sarpras') { return array(); }
    $ids = array();
    $stmt = mysqli_prepare($koneksi, "SELECT id FROM ruangan WHERE pengelola_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $admin_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) { $ids[] = (int) $row['id']; }
    return $ids;
}

$ids_diampu = ruangan_diampu();

/* ---------- Data barang + filter GET ---------- */
$cond  = '';
$types = '';
$params = array();
if (count($ids_diampu) > 0) {
    $cond .= " AND i.ruangan_id IN (" . implode(',', $ids_diampu) . ")";
}
$f_ruangan = isset($_GET['ruangan']) ? (int) $_GET['ruangan'] : 0;
if ($f_ruangan > 0) { $cond .= " AND i.ruangan_id = ?"; $types .= 'i'; $params[] = $f_ruangan; }
$f_kondisi = isset($_GET['kondisi']) ? trim($_GET['kondisi']) : '';
if ($f_kondisi !== '' && in_array($f_kondisi, daftar_kondisi(), true)) {
    $cond .= " AND i.kondisi = ?"; $types .= 's'; $params[] = $f_kondisi;
}
$f_cari = isset($_GET['cari']) ? trim($_GET['cari']) : '';
if ($f_cari !== '') {
    $cond .= " AND (i.nama_barang LIKE ? OR i.kode_barang LIKE ?)";
    $likeCari = '%' . $f_cari . '%';
    $types .= 'ss';
    $params[] = $likeCari;
    $params[] = $likeCari;
}

$stmt = mysqli_prepare($koneksi,
    "SELECT i.id, i.kode_barang, i.nama_barang, i.kondisi, r.kode AS kode_ruangan, r.nama AS nama_ruangan
     FROM items i
     LEFT JOIN ruangan r ON r.id = i.ruangan_id
     WHERE 1=1" . $cond . "
     ORDER BY i.kode_barang ASC");
if (count($params) > 0) { mysqli_stmt_bind_param($stmt, $types, ...$params); }
mysqli_stmt_execute($stmt);
$res_i = mysqli_stmt_get_result($stmt);
$daftar_barang = array();
while ($row = mysqli_fetch_assoc($res_i)) { $daftar_barang[] = $row; }

$res_r = mysqli_query($koneksi,
    "SELECT id, kode, nama FROM ruangan" .
    (count($ids_diampu) > 0 ? " WHERE id IN (" . implode(',', $ids_diampu) . ")" : "") .
    " ORDER BY nama ASC");
$opsi_ruangan = array();
while ($row = mysqli_fetch_assoc($res_r)) { $opsi_ruangan[] = $row; }

$aktif    = 'cetakstiker';
$judul    = 'Stiker Mini 3x1,5 cm';
$subjudul = 'Cetak stiker barcode Code128 untuk ditempel di barang';
require '_header.php';
?>

<!-- ================= FILTER + TOOLBAR ================= -->
<form method="GET" action="cetak_stiker.php" class="glass rounded-2xl p-4 flex flex-wrap items-end gap-3">
  <div>
    <label class="lbl">Ruangan</label>
    <select name="ruangan" class="inp !w-48">
      <option value="0">Semua Ruangan</option>
      <?php foreach ($opsi_ruangan as $r): ?>
      <option value="<?php echo (int) $r['id']; ?>" <?php echo $f_ruangan === (int) $r['id'] ? 'selected' : ''; ?>><?php echo e($r['kode'] . ' - ' . $r['nama']); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="lbl">Kondisi</label>
    <select name="kondisi" class="inp !w-40">
      <option value="">Semua Kondisi</option>
      <?php foreach (daftar_kondisi() as $k): ?>
      <option value="<?php echo e($k); ?>" <?php echo $f_kondisi === $k ? 'selected' : ''; ?>><?php echo e($k); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="lbl">Cari</label>
    <input type="text" name="cari" value="<?php echo e($f_cari); ?>" placeholder="kode / nama barang" class="inp !w-56">
  </div>
  <button type="submit" class="h-[42px] px-4 rounded-xl btn-glossy text-xs font-extrabold flex items-center gap-2">
    <i data-lucide="filter" class="w-4 h-4"></i> Terapkan
  </button>
  <a href="cetak_stiker.php" class="h-[42px] px-4 rounded-xl glass glass-hover flex items-center gap-2 text-xs font-bold text-slate-600">
    <i data-lucide="rotate-ccw" class="w-4 h-4"></i> Reset
  </a>
</form>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-5 mt-5">

  <!-- ================= TABEL PILIH BARANG ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="check-square" class="w-5 h-5 text-cyan-600"></i> Pilih Barang
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><span id="jumlah-pilih">0</span> dipilih</span>
      </h2>
      <div class="flex items-center gap-2">
        <button type="button" onclick="pilihSemua(true)" class="h-9 px-3 rounded-xl glass glass-hover text-[11px] font-bold text-slate-700">Pilih Semua</button>
        <button type="button" onclick="pilihSemua(false)" class="h-9 px-3 rounded-xl glass glass-hover text-[11px] font-bold text-slate-700">Kosongkan</button>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[520px]" id="tabel-stiker">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold w-10"><input type="checkbox" id="cek-master" onchange="pilihMaster(this)" class="w-4 h-4 accent-cyan-600"></th>
            <th class="px-3 py-3 font-extrabold">Kode</th>
            <th class="px-3 py-3 font-extrabold">Nama Barang</th>
            <th class="px-3 py-3 font-extrabold">Ruangan</th>
            <th class="px-3 py-3 font-extrabold">Kondisi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftar_barang) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Tidak ada barang pada filter ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar_barang as $b): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-2.5"><input type="checkbox" class="cek-stiker w-4 h-4 accent-cyan-600" value="<?php echo (int) $b['id']; ?>" onchange="renderStiker()"></td>
            <td class="px-3 py-2.5 font-bold text-cyan-700 whitespace-nowrap"><?php echo e($b['kode_barang']); ?></td>
            <td class="px-3 py-2.5 text-xs font-semibold"><?php echo e($b['nama_barang']); ?></td>
            <td class="px-3 py-2.5 text-xs text-slate-500"><?php echo e($b['nama_ruangan'] ? $b['kode_ruangan'] : '-'); ?></td>
            <td class="px-3 py-2.5" data-nilai="<?php echo e($b['kondisi']); ?>"><?php echo badge_kondisi($b['kondisi']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="mt-3">
      <input id="cari-stiker" type="text" placeholder="Cari cepat dalam tabel..." class="inp !h-10">
    </div>
  </div>

  <!-- ================= PANEL STIKER (PRATINJAU + CETAK) ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="printer" class="w-5 h-5 text-cyan-600"></i> Panel Stiker A4
      </h2>
      <div class="flex items-center gap-2">
        <a href="dashboard.php" class="h-10 px-4 rounded-xl glass glass-hover flex items-center gap-2 text-xs font-bold text-slate-700">
          <i data-lucide="arrow-left" class="w-4 h-4"></i> Kembali
        </a>
        <button type="button" onclick="unduhWord()" title="Unduh stiker sebagai berkas Word (.doc)" class="h-10 px-4 rounded-xl btn-putih flex items-center gap-2 text-xs font-extrabold">
          <i data-lucide="file-text" class="w-4 h-4 text-sky-600"></i> <span class="hidden sm:inline">Unduh Word</span>
        </button>
        <button type="button" onclick="unduhPDF()" title="Unduh stiker sebagai berkas PDF" class="h-10 px-4 rounded-xl btn-putih flex items-center gap-2 text-xs font-extrabold">
          <i data-lucide="file-down" class="w-4 h-4 text-rose-600"></i> <span class="hidden sm:inline">Unduh PDF</span>
        </button>
        <button type="button" onclick="window.print()" class="h-10 px-4 rounded-xl btn-glossy flex items-center gap-2 text-xs font-extrabold">
          <i data-lucide="printer" class="w-4 h-4"></i> Cetak
        </button>
      </div>
    </div>
    <p class="text-[10px] text-slate-400 mb-3 leading-relaxed">
      Ukuran stiker <b>30 x 15 mm</b> (6 kolom x A4). Saat mencetak pilih skala <b>100%</b> (jangan shrink to fit).
      Stiker memakai barcode garis Code128 yang dibaca alat scan. Bisa langsung dicetak, atau <b>diunduh sebagai PDF / Word</b>.
    </p>

    <div id="panel-stiker-wrap" class="overflow-auto rounded-xl border border-slate-200 bg-white p-2">
      <div id="panel-stiker" class="stiker-grid"></div>
      <p id="stiker-kosong" class="text-xs text-slate-400 text-center py-8">Belum ada barang dipilih. Centang barang di tabel kiri.</p>
    </div>
  </div>
</div>

<style>
  /* ---------- STIKER MINI 30 x 15 MM ---------- */
  .stiker-grid {
    display: grid;
    grid-template-columns: repeat(6, 30mm);
    gap: 2mm;
  }
  .stiker {
    width: 30mm; height: 15mm;
    overflow: hidden; background: #ffffff;
    padding: 1mm 1.5mm;
    break-inside: avoid; page-break-inside: avoid;
    display: flex; flex-direction: column;
    outline: 0.2mm dashed #cbd5e1;
  }
  .st-kode { font-size: 8px; font-weight: 800; color: #0e7490; line-height: 1.1; }
  .st-nama {
    font-size: 7px; font-weight: 600; color: #1e293b; line-height: 1.15;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .st-barcode { flex: 1; min-height: 0; display: flex; align-items: center; }
  .st-barcode svg { width: 100%; height: 24px; display: block; }

  /* ---------- CETAK: hanya panel stiker ---------- */
  @media print {
    body * { visibility: hidden !important; }
    #panel-stiker-wrap, #panel-stiker-wrap * { visibility: visible !important; }
    #panel-stiker-wrap {
      position: absolute; left: 0; top: 0; width: 100%;
      border: none !important; background: #fff !important; padding: 0 !important;
    }
    #stiker-kosong { display: none !important; }
    .stiker { outline: none; }
    #sidebar, header, footer { display: none !important; }
    #area-konten { padding-left: 0 !important; }
    main { padding: 0 !important; margin: 0 !important; }
  }
  @page { size: A4; margin: 5mm; }
</style>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-stiker', cari: '#cari-stiker', kolomNoSort: [0], perHalaman: [10, 25, 50, 100, 0], awal: 25 });

/* Data barang (id -> kode & nama) untuk panel stiker */
var STIKER_MAP = <?php echo json_encode(
    array_map(function ($b) {
        return array('id' => (int) $b['id'], 'kode' => (string) $b['kode_barang'], 'nama' => (string) $b['nama_barang']);
    }, $daftar_barang)
); ?>;
var STIKER_BY_ID = {};
STIKER_MAP.forEach(function (b) { STIKER_BY_ID[b.id] = b; });

function barangTerpilih() {
  const hasil = [];
  document.querySelectorAll('.cek-stiker').forEach(function (c) {
    if (c.checked && STIKER_BY_ID[c.value]) { hasil.push(STIKER_BY_ID[c.value]); }
  });
  return hasil;
}

function pilihSemua(status) {
  document.querySelectorAll('#tabel-stiker tbody .cek-stiker').forEach(function (c) { c.checked = status; });
  renderStiker();
}

function pilihMaster(master) {
  document.querySelectorAll('#tabel-stiker tbody .cek-stiker').forEach(function (c) { c.checked = master.checked; });
  renderStiker();
}

function renderStiker() {
  const data = barangTerpilih();
  const panel = document.getElementById('panel-stiker');
  const kosong = document.getElementById('stiker-kosong');
  const jumlah = document.getElementById('jumlah-pilih');
  jumlah.textContent = data.length;
  kosong.style.display = data.length === 0 ? '' : 'none';
  let html = '';
  data.forEach(function (b) {
    html += '<div class="stiker">' +
      '<p class="st-kode">' + b.kode + '</p>' +
      '<p class="st-nama">' + b.nama + '</p>' +
      '<div class="st-barcode"><svg data-kode="' + b.kode + '"></svg></div>' +
    '</div>';
  });
  panel.innerHTML = html;
  gambarBarcode();
}

function gambarBarcode() {
  if (typeof JsBarcode === 'undefined') { return; }
  document.querySelectorAll('#panel-stiker svg[data-kode]').forEach(function (svg) {
    const kode = svg.getAttribute('data-kode');
    if (!kode) { return; }
    try {
      JsBarcode(svg, kode, {
        format: 'CODE128',
        width: 1.2,
        height: 24,
        displayValue: false,
        margin: 2,
        background: '#ffffff',
        lineColor: '#000000'
      });
    } catch (e) { /* karakter di luar standar Code128 */ }
  });
}

renderStiker();

/* ============================================================
 * UNDUH STIKER: PDF (jsPDF) dan WORD (.doc HTML)
 * Barcode digambar ke <canvas> lalu:
 *   - PDF : ditanam sebagai gambar PNG pada halaman A4 210x297mm
 *   - Word: disematkan sebagai <img> PNG dalam tabel stiker
 * ============================================================ */

/* Barcode Code128 -> dataURL PNG dari canvas */
function barcodePng(kode) {
  try {
    var c = document.createElement('canvas');
    JsBarcode(c, kode, {
      format: 'CODE128',
      width: 1.2,
      height: 24,
      displayValue: false,
      margin: 2,
      background: '#ffffff',
      lineColor: '#000000'
    });
    return c.toDataURL('image/png');
  } catch (e) { return ''; }
}

/* Nama dipangkas agar muat di stiker + buang karakter non-latin utk PDF */
function potongNama(nama, maks) {
  var t = String(nama || '');
  return t.length > maks ? t.slice(0, maks - 1) + '\u2026' : t;
}
function bersihLatin(teks) {
  return String(teks || '').replace(/[^\x20-\x7E]/g, '-');
}

function namaBerkas(ekstensi) {
  var d = new Date();
  var stempel = d.getFullYear() +
    ('0' + (d.getMonth() + 1)).slice(-2) + ('0' + d.getDate()).slice(-2) + '-' +
    ('0' + d.getHours()).slice(-2) + ('0' + d.getMinutes()).slice(-2);
  return 'stiker-sarpras-' + stempel + '.' + ekstensi;
}

function unduhPDF() {
  var data = barangTerpilih();
  if (data.length === 0) { pesanToast('Centang minimal satu barang terlebih dahulu.', 'salah'); return; }
  if (typeof JsBarcode === 'undefined') { pesanToast('Pustaka JsBarcode belum termuat.', 'salah'); return; }
  if (typeof window.jspdf === 'undefined' || typeof window.jspdf.jsPDF === 'undefined') {
    pesanToast('Pustaka jsPDF belum termuat - periksa koneksi internet.', 'salah');
    return;
  }
  pesanToast('Menyusun PDF stiker... (' + data.length + ' stiker)', 'ok');

  var doc = new window.jspdf.jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' });
  var MARGIN = 5, LEBAR = 30, TINGGI = 15, GAP = 2;
  var kolom = 6;
  var perLembar = kolom * 12; /* 6 x 12 = 72 stiker/lembar (15mm x 12 + gap = 198mm) */

  data.forEach(function (b, i) {
    var indeksDiLembar = i % perLembar;
    if (i > 0 && indeksDiLembar === 0) { doc.addPage(); }
    var bar  = Math.floor(indeksDiLembar / kolom);
    var kol  = indeksDiLembar % kolom;
    var x = MARGIN + kol * (LEBAR + GAP);
    var y = MARGIN + bar * (TINGGI + GAP);

    doc.setDrawColor(203, 213, 225);
    doc.setLineWidth(0.2);
    doc.rect(x, y, LEBAR, TINGGI);

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(7);
    doc.setTextColor(14, 116, 144);
    doc.text(bersihLatin(b.kode), x + 1.5, y + 3.2);

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(6);
    doc.setTextColor(30, 41, 59);
    doc.text(bersihLatin(potongNama(b.nama, 30)), x + 1.5, y + 6);

    var png = barcodePng(b.kode);
    if (png !== '') {
      try { doc.addImage(png, 'PNG', x + 1, y + 6.4, LEBAR - 2, TINGGI - 7.2); } catch (e) {}
    }
  });

  doc.save(namaBerkas('pdf'));
  pesanToast('PDF stiker (' + data.length + ' stiker) berhasil diunduh.', 'ok');
}

function unduhWord() {
  var data = barangTerpilih();
  if (data.length === 0) { pesanToast('Centang minimal satu barang terlebih dahulu.', 'salah'); return; }
  if (typeof JsBarcode === 'undefined') { pesanToast('Pustaka JsBarcode belum termuat.', 'salah'); return; }
  pesanToast('Menyusun berkas Word... (' + data.length + ' stiker)', 'ok');

  var kolom = 6;
  var baris = Math.ceil(data.length / kolom);
  var sel = '';
  for (var r = 0; r < baris; r++) {
    sel += '<tr>';
    for (var k = 0; k < kolom; k++) {
      var idx = r * kolom + k;
      if (idx < data.length) {
        var b = data[idx];
        var png = barcodePng(b.kode);
        var img = png !== '' ? '<img src="' + png + '" style="width:100%;height:24px;" />' : '-';
        sel += '<td style="width:85pt;height:42pt;border:0.5pt solid #cbd5e1;padding:3pt;vertical-align:top;">' +
               '<p style="font-size:7.5pt;font-weight:bold;color:#0e7490;margin:0 0 2pt 0;">' + escHtmlSt(b.kode) + '</p>' +
               '<p style="font-size:6.5pt;color:#1e293b;margin:0 0 2pt 0;">' + escHtmlSt(potongNama(b.nama, 30)) + '</p>' +
               img + '</td>';
      } else {
        sel += '<td style="width:85pt;height:42pt;border:none;"></td>';
      }
    }
    sel += '</tr>';
  }

  var html = '<!DOCTYPE html><html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word"><head>' +
    '<meta charset="UTF-8" /><title>Stiker Sarpras</title>' +
    '<style>@page { size: 21cm 29.7cm; margin: 0.5cm; } body { font-family: Arial, sans-serif; } table { border-collapse: collapse; } td { mso-cell-spacing: 5pt; }</style>' +
    '</head><body>' +
    '<p style="font-size:9pt;font-weight:bold;color:#0e7490;margin:0 0 6pt 0;">STIKER INVENTARIS (30 x 15 mm) - ' + escHtmlSt(data.length) + ' stiker</p>' +
    '<table>' + sel + '</table>' +
    '</body></html>';

  var blob = new Blob(['\ufeff', html], { type: 'application/msword' });
  var a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = namaBerkas('doc');
  document.body.appendChild(a);
  a.click();
  setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 400);
  pesanToast('Berkas Word stiker (' + data.length + ' stiker) berhasil diunduh.', 'ok');
}

function escHtmlSt(teks) {
  return String(teks === undefined || teks === null ? '' : teks)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\u0022/g, '&quot;');
}
</script>

<?php require '_footer.php'; ?>
