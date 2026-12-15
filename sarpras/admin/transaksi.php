<?php
/* ============================================================
 * E-SARPRAS - admin/transaksi.php
 * STASIUN SCAN PEMINJAMAN & PENGEMBALIAN (port dari kode lama):
 *   Tab PINJAM  : scan kartu peminjam -> scan barang INV-xxxx ->
 *                 "Selesaikan Peminjaman" -> struk + WA bukti.
 *   Tab KEMBALI : scan kode barang -> kartu peminjam & jatuh tempo ->
 *                 "Kembalikan" -> denda otomatis + struk.
 * Alat scan PANDA (HID) ditangkap hidScanner() + kolom input.
 * Di bawah: tabel transaksi aktif (DataTables).
 * ============================================================ */
require_once '_init.php';

/* ---------- Scope ruangan (untuk tabel transaksi aktif) ---------- */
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
$scopeTrx = '';
if (count($ids_diampu) > 0) {
    $scopeTrx = " AND EXISTS (SELECT 1 FROM transaction_details tdx JOIN items ix ON ix.id = tdx.item_id
                 WHERE tdx.transaction_id = t.id AND ix.ruangan_id IN (" . implode(',', $ids_diampu) . "))";
}

/* ---------- Transaksi aktif (Dipinjam) ---------- */
$res_aktif = mysqli_query($koneksi,
    "SELECT t.id, t.kode_transaksi, t.waktu_pinjam, t.jatuh_tempo, t.status,
            u.nama, u.identitas, u.jenis,
            (SELECT GROUP_CONCAT(i2.nama_barang ORDER BY i2.nama_barang SEPARATOR '; ')
             FROM transaction_details td2 JOIN items i2 ON i2.id = td2.item_id
             WHERE td2.transaction_id = t.id) AS barang_list
     FROM transactions t
     JOIN users u ON u.id = t.user_id
     WHERE t.status = 'Dipinjam'" . $scopeTrx . "
     ORDER BY t.jatuh_tempo ASC");
$transaksi_aktif = array();
while ($row = mysqli_fetch_assoc($res_aktif)) { $transaksi_aktif[] = $row; }

$aktif    = 'transaksi';
$judul    = 'Scan Transaksi';
$subjudul = 'Peminjaman & pengembalian via alat scan barcode';
require '_header.php';
?>

<div class="max-w-3xl mx-auto space-y-4">

  <!-- Tab mode transaksi -->
  <div class="glass rounded-2xl p-1.5 flex gap-1.5">
    <button id="tab-pinjam" onclick="setMode('pinjam')" class="flex-1 h-11 rounded-xl btn-glossy flex items-center justify-center gap-2 text-sm font-extrabold">
      <i data-lucide="package-open" class="w-4 h-4"></i> Peminjaman
    </button>
    <button id="tab-kembali" onclick="setMode('kembali')" class="flex-1 h-11 rounded-xl flex items-center justify-center gap-2 text-sm font-bold text-slate-600 hover:text-slate-900 transition">
      <i data-lucide="undo-2" class="w-4 h-4"></i> Pengembalian
    </button>
  </div>

  <!-- Indikator langkah + reset otomatis -->
  <div class="glass rounded-2xl px-4 sm:px-6 py-3 flex items-center gap-2 sm:gap-3">
    <div id="dot-1" class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-extrabold border bg-cyan-500/25 border-cyan-400/70 text-cyan-700" style="box-shadow:0 0 14px rgba(6,182,212,.5)">1</div>
    <span id="lbl-langkah1" class="text-[10px] sm:text-xs font-bold text-slate-700 whitespace-nowrap">Scan Kartu</span>
    <div class="flex-1 h-px bg-slate-100"></div>
    <div id="dot-2" class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-extrabold border bg-slate-50 border-slate-200 text-slate-400">2</div>
    <span id="lbl-langkah2" class="text-[10px] sm:text-xs font-bold text-slate-400 whitespace-nowrap">Scan Barang</span>
    <div class="flex-1 h-px bg-slate-100"></div>
    <div id="dot-3" class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-extrabold border bg-slate-50 border-slate-200 text-slate-400">3</div>
    <span class="text-[10px] sm:text-xs font-bold text-slate-400 whitespace-nowrap">Simpan</span>
    <span id="chip-reset" class="hidden sm:flex badge border-slate-200 text-slate-500 bg-slate-50 ml-1">Reset 90s</span>
  </div>

  <!-- Kartu pemindai -->
  <div id="kartu-scanner" class="glass rounded-2xl p-5 sm:p-6 space-y-4">

    <div class="flex items-center gap-2">
      <i data-lucide="scan-barcode" class="w-5 h-5 text-cyan-600"></i>
      <h2 id="judul-scan" class="font-extrabold text-sm sm:text-base">Langkah 1 - Scan Kartu Peminjam</h2>
    </div>
    <p id="deskripsi-scan" class="text-xs text-slate-500 -mt-2 leading-relaxed">
      Tembak alat scan ke barcode kartu peminjam terlebih dahulu, lalu ke barcode barang (stiker INV-xxxx) yang ingin dipinjam.
    </p>

    <!-- Kolom alat scan -->
    <div>
      <div class="relative">
        <i data-lucide="scan-barcode" class="w-6 h-6 absolute left-4 top-1/2 -translate-y-1/2 text-cyan-600"></i>
        <input id="input-scan" type="text" autocomplete="off" spellcheck="false"
               placeholder="Tembak alat scan ke sini, kode masuk & Enter otomatis"
               class="w-full h-16 pl-14 pr-32 rounded-xl bg-slate-50 border border-slate-200 text-lg font-bold tracking-wide placeholder-slate-400 placeholder:font-normal placeholder:tracking-normal placeholder:text-base focus:border-cyan-400/60 focus:bg-slate-100 focus:ring-4 focus:ring-cyan-500/20 transition-all" />
        <span id="status-scanner" class="badge border-emerald-400/40 bg-emerald-400/10 text-emerald-600 absolute right-4 top-1/2 -translate-y-1/2 pointer-events-none">
          <span class="w-1.5 h-1.5 rounded-full animate-pulse" style="background:currentColor"></span> Scanner Siap
        </span>
      </div>
      <p class="text-[10px] text-slate-400 mt-1.5 flex items-center gap-1.5">
        <i data-lucide="zap" class="w-3 h-3"></i>
        Alat scan bekerja seperti keyboard: mengetik kode lalu menekan Enter sendiri. Fokus kolom ini dijaga otomatis.
      </p>
    </div>

    <!-- Info kartu peminjam terverifikasi -->
    <div id="kartu-user" class="hidden"></div>

    <!-- Catatan jam praktik (mode pinjam) -->
    <p id="catatan-praktik" class="hidden text-[10px] text-slate-500 bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2 leading-relaxed">
      <i data-lucide="info" class="w-3 h-3 inline align-middle"></i>
      Sesuaikan batas kembali dengan jam praktik berakhir. Pengingat WA otomatis dikirim dari Dashboard / cron bila barang melewati batas.
    </p>

    <!-- Keranjang scan -->
    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
      <div class="flex items-center justify-between mb-3">
        <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-600">Keranjang Scan</h3>
        <span id="keranjang-count" class="badge border-cyan-400/40 text-cyan-600 bg-cyan-400/10">0 barang</span>
      </div>
      <div id="keranjang-list" class="space-y-2"></div>
    </div>

    <!-- Aksi -->
    <div class="flex gap-3">
      <button onclick="resetSesi('manual')" class="h-14 px-4 sm:px-5 rounded-xl glass glass-hover flex items-center gap-2 text-xs sm:text-sm font-bold text-slate-700">
        <i data-lucide="rotate-ccw" class="w-4 h-4"></i> Reset
      </button>
      <button id="btn-simpan" onclick="konfirmasi()" disabled class="flex-1 h-14 btn-glossy rounded-xl font-extrabold text-sm sm:text-base flex items-center justify-center gap-2">
        <i data-lucide="save" class="w-5 h-5"></i>
        <span id="btn-simpan-teks">Konfirmasi &amp; Simpan Data</span>
      </button>
    </div>
  </div>
</div>

<!-- ================= TABEL TRANSAKSI AKTIF ================= -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-6 max-w-5xl mx-auto">
  <h2 class="font-extrabold flex items-center gap-2 mb-4">
    <i data-lucide="package-search" class="w-5 h-5 text-cyan-600"></i> Transaksi Aktif (Sedang Dipinjam)
    <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($transaksi_aktif); ?> transaksi</span>
  </h2>
  <div class="overflow-x-auto -mx-2">
    <table class="w-full text-sm min-w-[760px]" id="tabel-aktif">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Kode</th>
          <th class="px-3 py-3 font-extrabold">Peminjam</th>
          <th class="px-3 py-3 font-extrabold">Barang</th>
          <th class="px-3 py-3 font-extrabold">Waktu Pinjam</th>
          <th class="px-3 py-3 font-extrabold">Batas Kembali</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($transaksi_aktif) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Tidak ada transaksi aktif.</td></tr>
        <?php endif; ?>
        <?php foreach ($transaksi_aktif as $row): $telat = sudah_terlambat($row['status'], $row['jatuh_tempo']); ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition <?php echo $telat ? 'bg-rose-500/[0.04]' : ''; ?>">
          <td class="px-3 py-3 font-bold text-cyan-700 whitespace-nowrap" data-nilai="<?php echo e((string) $row['kode_transaksi']); ?>"><?php echo e($row['kode_transaksi'] ? $row['kode_transaksi'] : '-'); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold"><?php echo e($row['nama']); ?></p>
            <p class="text-[10px] text-slate-500 mt-0.5"><?php echo e($row['identitas']); ?> &bull; <?php echo e($row['jenis']); ?></p>
          </td>
          <td class="px-3 py-3 text-[11px] text-slate-700 leading-relaxed"><?php echo e($row['barang_list'] ? $row['barang_list'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs text-slate-700 whitespace-nowrap" data-nilai="<?php echo date('Y-m-d H:i:s', strtotime($row['waktu_pinjam'])); ?>"><?php echo format_tanggal($row['waktu_pinjam']); ?></td>
          <td class="px-3 py-3 text-xs whitespace-nowrap <?php echo $telat ? 'text-rose-600 font-bold' : 'text-slate-700'; ?>" data-nilai="<?php echo $row['jatuh_tempo'] ? date('Y-m-d H:i:s', strtotime($row['jatuh_tempo'])) : ''; ?>">
            <?php echo $row['jatuh_tempo'] ? format_tanggal($row['jatuh_tempo']) : '-'; ?>
            <?php if ($telat): ?><span class="block text-[9px] font-extrabold text-rose-600">+<?php echo hari_terlambat($row['jatuh_tempo']); ?> hari</span><?php endif; ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo $telat ? 'Terlambat' : $row['status']; ?>"><?php echo badge_transaksi($row['status'], $row['jatuh_tempo']); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<style>
  .scan-flash { animation: flash .55s ease; }
  @keyframes flash { 0% { box-shadow: 0 0 0 0 rgba(16,185,129,.55); } 100% { box-shadow: 0 0 0 16px rgba(16,185,129,0); } }
  .shake { animation: shake .4s ease; }
  @keyframes shake { 0%,100% { transform: translateX(0); } 25% { transform: translateX(-6px); } 75% { transform: translateX(6px); } }
  .status-scanner-kirim { animation: kirim .5s ease; }
  @keyframes kirim { 0% { box-shadow: 0 0 0 0 rgba(16,185,129,.6); } 100% { box-shadow: 0 0 0 12px rgba(16,185,129,0); } }

  /* CETAK STRUK: hanya wadah struk yang tercetak */
  #struk-cetak { display: none; }
  @media print {
    body * { visibility: hidden !important; }
    #struk-cetak, #struk-cetak * { visibility: visible !important; }
    #struk-cetak {
      display: block !important;
      position: absolute; left: 0; top: 0; width: 100%;
      padding: 10mm 12mm; background: #ffffff; color: #000000;
      font-family: 'Courier New', monospace;
    }
    #struk-cetak .garis { border-top: 1px dashed #000; margin: 7px 0; }
    #struk-cetak .tengah { text-align: center; }
    @page { margin: 0; }
  }
</style>

<!-- Wadah notifikasi toast -->
<div id="toast-wrap" class="fixed top-4 right-4 left-4 sm:left-auto sm:w-96 z-[60] space-y-2"></div>

<!-- ================= MODAL STRUK / BUKTI TRANSAKSI ================= -->
<div id="modal-struk" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-struk')">
  <div class="modal-kartu" style="max-width:420px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="receipt-text" class="w-4 h-4 text-emerald-600"></i> Struk Transaksi Berhasil
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-struk')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi" id="isi-struk"></div>
    <div class="px-5 pb-5 flex gap-2">
      <button type="button" onclick="tutupModal('modal-struk')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Selesai</button>
      <button type="button" onclick="window.print()" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="printer" class="w-4 h-4"></i> Cetak Struk
      </button>
    </div>
  </div>
</div>

<!-- Wadah khusus CETAK struk (tak terlihat di layar, muncul saat print) -->
<div id="struk-cetak"></div>

<script src="../assets/tabel.js"></script>
<script>
/* ============================================================
 * Logika Stasiun Scan (port dari E-Sarpras lama, adaptasi API)
 * ============================================================ */
initTabel({ tabel: '#tabel-aktif', kolomNoSort: [], perHalaman: [10, 25, 50, 0], awal: 10 });

const $ = (id) => document.getElementById(id);
const API_CEK    = '../api/cek_scan.php';
const API_PROSES = '../api/proses_transaksi.php';
const COOLDOWN_KODE_SAMA = 1200;
const RESET_MSEKONDI     = 90000;

let mode = 'pinjam';
let sesiMember = null;   // {id, nama, identitas, jenis, sub, aktif, terlambat}
let keranjang = [];      // barang di sesi ini
let kodeTerakhir = '';
let waktuKodeTerakhir = 0;
let resetTimer = null;
let hitungMundurTimer = null;

const esc = (s) => {
  let t = String(s == null ? '' : s);
  t = t.split('&').join('&amp;');
  t = t.split('<').join('&lt;');
  t = t.split('>').join('&gt;');
  t = t.split(String.fromCharCode(34)).join('&quot;');
  t = t.split(String.fromCharCode(39)).join('&#39;');
  return t;
};

/* ---------------- Auto-reset (90 detik idle) ---------------- */
function jadwalkanReset() {
  clearTimeout(resetTimer);
  resetTimer = setTimeout(() => resetSesi('timeout'), RESET_MSEKONDI);
  clearInterval(hitungMundurTimer);
  let sisa = Math.floor(RESET_MSEKONDI / 1000);
  const chip = $('chip-reset');
  const tampil = () => { if (chip) { chip.textContent = 'Reset ' + sisa + 's'; } };
  tampil();
  hitungMundurTimer = setInterval(() => {
    sisa--;
    if (sisa <= 0) { clearInterval(hitungMundurTimer); return; }
    tampil();
  }, 1000);
}
['click', 'keydown', 'touchstart'].forEach((ev) =>
  document.addEventListener(ev, jadwalkanReset, { passive: true })
);

function resetSesi(alasan = 'manual') {
  sesiMember = null; keranjang = [];
  kodeTerakhir = ''; waktuKodeTerakhir = 0;
  renderSemua();
  if (alasan === 'timeout') { toast('Sesi direset otomatis karena tidak ada aktivitas 90 detik.', 'info'); }
}

/* ---------------- Mode transaksi ---------------- */
function setMode(m) {
  if (mode === m) return;
  mode = m;
  sesiMember = null; keranjang = [];
  renderSemua();
}

/* ---------------- Toast ---------------- */
function toast(pesan, tipe = 'info') {
  const border = { sukses: 'border-emerald-400/40', error: 'border-rose-400/40', info: 'border-cyan-400/40' }[tipe] || 'border-cyan-400/40';
  const ikon   = { sukses: 'check-circle-2', error: 'alert-triangle', info: 'info' }[tipe] || 'info';
  const warna  = { sukses: 'text-emerald-600', error: 'text-rose-600', info: 'text-cyan-600' }[tipe] || 'text-cyan-600';
  const el = document.createElement('div');
  el.className = 'glass ' + border + ' rounded-xl px-4 py-3 flex items-start gap-3 fade-in shadow-2xl';
  el.innerHTML = '<i data-lucide="' + ikon + '" class="w-5 h-5 shrink-0 mt-0.5 ' + warna + '"></i>'
               + '<p class="text-sm font-semibold text-slate-800 leading-snug">' + pesan + '</p>';
  $('toast-wrap').appendChild(el);
  if (window.lucide) { lucide.createIcons(); }
  setTimeout(() => {
    el.style.transition = 'opacity .3s ease, transform .3s ease';
    el.style.opacity = '0'; el.style.transform = 'translateX(14px)';
    setTimeout(() => el.remove(), 320);
  }, 3800);
}

function sesiHabis() {
  toast('Sesi admin berakhir. Mengalihkan ke halaman login...', 'error');
  setTimeout(() => { window.location.href = 'login.php'; }, 1600);
}

/* ---------------- Jalur 1: kolom input scan (Enter) ---------------- */
$('input-scan').addEventListener('keydown', (e) => {
  if (e.key === 'Enter') {
    e.preventDefault();
    const kode = $('input-scan').value.trim();
    $('input-scan').value = '';
    if (kode) { prosesKode(kode); }
  }
});

/* ---------------- Jalur 2: hidScanner (tangkap global) ---------------- */
if (window.hidScanner) {
  hidScanner(function (kode) {
    if (document.activeElement === $('input-scan') && kode.length < 4) { return; }
    prosesKode(kode);
  });
}

/* ---------------- Jaga fokus kolom scanner ---------------- */
function jagaFokus() {
  if (!window.matchMedia('(pointer: fine)').matches) return;
  const tag = (document.activeElement && document.activeElement.tagName) || '';
  if (tag !== 'INPUT' && tag !== 'BUTTON') { $('input-scan').focus(); }
}
document.addEventListener('click', (e) => {
  if (!window.matchMedia('(pointer: fine)').matches) return;
  if (e.target.closest('button') || e.target.closest('a')) return;
  $('input-scan').focus();
});
setInterval(jagaFokus, 3000);

/* ---------------- Pemrosesan kode (anti scan-ganda) ---------------- */
async function prosesKode(kode) {
  const kini = Date.now();
  if (kode === kodeTerakhir && kini - waktuKodeTerakhir < COOLDOWN_KODE_SAMA) {
    return; // kode sama diabaikan sesaat (anti dobel dari jalur input + global)
  }
  kodeTerakhir = kode;
  waktuKodeTerakhir = kini;
  kilauStatus();
  jadwalkanReset();
  if (mode === 'pinjam' && !sesiMember) { await scanKartu(kode); }
  else { await scanBarang(kode); }
}

function kilauStatus() {
  const chip = $('status-scanner');
  if (!chip) return;
  chip.classList.remove('status-scanner-kirim');
  void chip.offsetWidth;
  chip.classList.add('status-scanner-kirim');
}

async function scanKartu(kode) {
  try {
    const res = await fetch(API_CEK + '?tipe=member&kode=' + encodeURIComponent(kode), { cache: 'no-store' });
    const data = await res.json();
    if (data.sesi_habis) { sesiHabis(); return; }
    if (data.ok) {
      sesiMember = data.member;
      beep('ok');
      toast('Kartu valid: <b>' + esc(data.member.nama) + '</b> (' + esc(data.member.identitas) + ')', 'sukses');
      if (data.member.terlambat > 0) {
        toast('Peminjam punya <b>' + data.member.terlambat + '</b> transaksi TERLAMBAT.', 'error');
      }
      renderSemua(); flashScanner();
    } else {
      beep('salah'); toast(esc(data.pesan || 'Kartu tidak dikenali.'), 'error'); getarInput();
    }
  } catch (err) {
    beep('salah'); toast('Gagal terhubung ke server.', 'error');
  }
}

async function scanBarang(kode) {
  try {
    const url = API_CEK + '?tipe=barang&kode=' + encodeURIComponent(kode) + (mode === 'pinjam' && sesiMember ? '&member_id=' + sesiMember.id : '');
    const res = await fetch(url, { cache: 'no-store' });
    const data = await res.json();
    if (data.sesi_habis) { sesiHabis(); return; }
    if (!data.ok) {
      beep('salah'); toast(esc(data.pesan || 'Barang tidak valid.'), 'error'); getarInput(); return;
    }
    const b = data.barang;
    if (keranjang.some((x) => x.kode_barang === b.kode_barang)) {
      beep('salah'); toast('<b>' + esc(b.nama_barang) + '</b> sudah ada di keranjang.', 'error'); getarInput(); return;
    }
    keranjang.push({
      kode_barang: b.kode_barang,
      nama_barang: b.nama_barang,
      ruangan: b.ruangan,
      status: b.status,
      peminjam: (data.barang.transaksi_aktif && data.barang.transaksi_aktif.nama) || '',
      jatuh_tempo: (data.barang.transaksi_aktif && data.barang.transaksi_aktif.jatuh_tempo) || ''
    });
    beep('ok');
    toast('<b>' + esc(b.nama_barang) + '</b> ditambahkan ke keranjang.', 'sukses');
    renderSemua(); flashScanner();
  } catch (err) {
    beep('salah'); toast('Gagal terhubung ke server.', 'error');
  }
}

function hapusKeranjang(kode) {
  keranjang = keranjang.filter((x) => x.kode_barang !== kode);
  renderSemua();
}

function flashScanner() {
  const k = $('kartu-scanner');
  k.classList.remove('scan-flash'); void k.offsetWidth; k.classList.add('scan-flash');
}
function getarInput() {
  const i = $('input-scan');
  i.classList.remove('shake'); void i.offsetWidth; i.classList.add('shake');
}

/* ---------------- Konfirmasi & simpan ---------------- */
async function konfirmasi() {
  if (mode === 'pinjam' && (!sesiMember || keranjang.length === 0)) return;
  if (mode === 'kembali' && keranjang.length === 0) return;
  const btn = $('btn-simpan');
  btn.disabled = true;
  btn.innerHTML = '<span class="animate-pulse flex items-center gap-2"><i data-lucide="loader-2" class="w-5 h-5 animate-spin"></i> Memproses...</span>';
  if (window.lucide) { lucide.createIcons(); }
  try {
    let body = null;
    if (mode === 'pinjam') {
      body = { jenis: 'pinjam', member_id: sesiMember.id, kode: keranjang.map((x) => x.kode_barang) };
    } else {
      body = { jenis: 'kembali', kode: keranjang.map((x) => x.kode_barang) };
    }
    const res = await fetch(API_PROSES, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
    const data = await res.json();
    if (data.sesi_habis) { sesiHabis(); return; }
    if (data.ok) {
      beep('ok');
      toast(esc(data.pesan || 'Transaksi tersimpan.'), 'sukses');
      (data.gagal || []).forEach((g) => toast(esc(g.kode) + ': ' + esc(g.pesan), 'error'));
      if (data.struk) { tampilStruk(data.struk); }
      resetSesi('selesai');
    } else {
      beep('salah'); toast(esc(data.pesan || 'Gagal menyimpan transaksi.'), 'error'); renderSemua();
    }
  } catch (err) {
    beep('salah'); toast('Gagal terhubung ke server.', 'error'); renderSemua();
  }
}

/* ---------------- Render UI ---------------- */
function renderSemua() {
  renderTabs(); renderLangkah(); renderUserInfo(); renderKeranjang(); renderTombol();
  if (window.lucide) { lucide.createIcons(); }
  jagaFokus();
}

function renderTabs() {
  const tp = $('tab-pinjam'), tk = $('tab-kembali');
  const aktif = 'flex-1 h-11 rounded-xl btn-glossy flex items-center justify-center gap-2 text-sm font-extrabold';
  const mati  = 'flex-1 h-11 rounded-xl flex items-center justify-center gap-2 text-sm font-bold text-slate-600 hover:text-slate-900 transition';
  if (mode === 'pinjam') { tp.className = aktif; tk.className = mati; }
  else { tp.className = mati; tk.className = aktif; }

  if (mode === 'pinjam') {
    $('lbl-langkah1').textContent = 'Scan Kartu';
    $('lbl-langkah2').textContent = 'Scan Barang';
    $('judul-scan').textContent = sesiMember ? 'Langkah 2 - Scan Barang Inventaris' : 'Langkah 1 - Scan Kartu Peminjam';
    $('deskripsi-scan').textContent = sesiMember
      ? 'Halo ' + sesiMember.nama + ', tembak alat scan ke satu atau beberapa barang (stiker INV-xxxx). Barang yang sedang dipinjam otomatis ditolak.'
      : 'Tembak alat scan ke kartu peminjam terlebih dahulu, lalu ke barang yang ingin dipinjam.';
    $('input-scan').placeholder = sesiMember ? 'Tembak alat scan ke barcode barang, otomatis Enter' : 'Tembak alat scan ke barcode kartu, otomatis Enter';
  } else {
    $('lbl-langkah1').textContent = 'Scan Barang';
    $('lbl-langkah2').textContent = 'Periksa';
    $('judul-scan').textContent = 'Pengembalian - Scan Barcode Barang';
    $('deskripsi-scan').textContent = 'Tembak alat scan ke barcode barang (stiker INV-xxxx) yang dikembalikan. Sistem mencari transaksi aktifnya otomatis.';
    $('input-scan').placeholder = 'Tembak alat scan ke barcode barang yang dikembalikan';
  }
}

function warnaStep(state) {
  if (state === 'done')   return 'w-7 h-7 rounded-full flex items-center justify-center text-xs font-extrabold border bg-emerald-500/20 border-emerald-400/60 text-emerald-600';
  if (state === 'active') return 'w-7 h-7 rounded-full flex items-center justify-center text-xs font-extrabold border bg-cyan-500/25 border-cyan-400/70 text-cyan-700';
  return 'w-7 h-7 rounded-full flex items-center justify-center text-xs font-extrabold border bg-slate-50 border-slate-200 text-slate-400';
}
function renderLangkah() {
  if (mode === 'pinjam') {
    $('dot-1').className = warnaStep(sesiMember ? 'done' : 'active');
    $('dot-2').className = warnaStep(keranjang.length > 0 ? 'done' : (sesiMember ? 'active' : 'pending'));
  } else {
    $('dot-1').className = warnaStep(keranjang.length > 0 ? 'done' : 'active');
    $('dot-2').className = warnaStep(keranjang.length > 0 ? 'done' : 'pending');
  }
  $('dot-3').className = warnaStep('pending');
}

function renderUserInfo() {
  const wrap = $('kartu-user');
  const catatan = $('catatan-praktik');
  if (mode !== 'pinjam' || !sesiMember) { wrap.classList.add('hidden'); wrap.innerHTML = ''; }
  else {
    wrap.classList.remove('hidden');
    const badgeTelat = (sesiMember.terlambat > 0)
      ? '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10">TERLAMBAT ' + sesiMember.terlambat + '</span>'
      : '';
    wrap.innerHTML =
      '<div class="flex items-center gap-3 rounded-xl border border-emerald-400/30 bg-emerald-400/[0.07] px-4 py-3 fade-in">' +
        '<div class="w-10 h-10 rounded-full btn-glossy flex items-center justify-center shrink-0"><i data-lucide="user-check" class="w-5 h-5"></i></div>' +
        '<div class="min-w-0 flex-1">' +
          '<p class="font-extrabold text-sm truncate">' + esc(sesiMember.nama) + '</p>' +
          '<div class="flex flex-wrap gap-1.5 mt-1">' +
            '<span class="badge border-slate-300 text-slate-700 bg-slate-50">' + esc(sesiMember.identitas) + '</span>' +
            '<span class="badge border-cyan-400/40 text-cyan-600 bg-cyan-400/10">' + esc(sesiMember.jenis) + (sesiMember.sub ? ' - ' + esc(sesiMember.sub) : '') + '</span>' +
            '<span class="badge border-slate-300 text-slate-600 bg-slate-50">aktif: ' + sesiMember.aktif + '</span>' +
            badgeTelat +
          '</div>' +
        '</div>' +
        '<i data-lucide="badge-check" class="w-5 h-5 text-emerald-600 shrink-0"></i>' +
      '</div>';
  }
  if (catatan) { catatan.classList.toggle('hidden', mode !== 'pinjam'); }
}

function formatTanggal(s) {
  try { return new Date(String(s).replace(' ', 'T')).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }); }
  catch (e) { return s; }
}

function renderKeranjang() {
  const list = $('keranjang-list');
  if (keranjang.length === 0) {
    list.innerHTML =
      '<div class="text-center py-6 text-slate-400 text-sm flex flex-col items-center gap-2">' +
        '<i data-lucide="inbox" class="w-7 h-7"></i>' +
        (mode === 'pinjam'
          ? (sesiMember ? 'Belum ada barang. Scan barang sekarang.' : 'Belum ada barang. Scan kartu dulu.')
          : 'Belum ada barang. Scan barcode barang yang dikembalikan.') +
      '</div>';
    return;
  }
  list.innerHTML = keranjang.map((b) =>
    '<div class="flex items-center gap-3 bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 fade-in">' +
      '<div class="w-9 h-9 rounded-lg bg-cyan-500/15 border border-cyan-400/30 flex items-center justify-center shrink-0">' +
        '<i data-lucide="' + (mode === 'pinjam' ? 'package' : 'package-check') + '" class="w-4 h-4 text-cyan-600"></i>' +
      '</div>' +
      '<div class="min-w-0 flex-1">' +
        '<p class="text-sm font-bold truncate">' + esc(b.nama_barang) + '</p>' +
        '<p class="text-[10px] text-slate-500 mt-0.5">' + esc(b.kode_barang) +
          (b.peminjam ? ' &bull; dipinjam oleh <b>' + esc(b.peminjam) + '</b>' : '') +
          (b.jatuh_tempo ? ' &bull; batas ' + formatTanggal(b.jatuh_tempo) : '') +
        '</p>' +
      '</div>' +
      '<button onclick="hapusKeranjang(\'' + b.kode_barang + '\')" title="Hapus dari keranjang" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition shrink-0">' +
        '<i data-lucide="x" class="w-4 h-4"></i>' +
      '</button>' +
    '</div>').join('');
}

function renderTombol() {
  $('keranjang-count').textContent = keranjang.length + ' barang';
  const btn = $('btn-simpan');
  btn.disabled = (mode === 'pinjam') ? (!sesiMember || keranjang.length === 0) : (keranjang.length === 0);
  btn.innerHTML = '<i data-lucide="save" class="w-5 h-5"></i><span id="btn-simpan-teks">' +
    (mode === 'pinjam'
      ? 'Selesaikan Peminjaman (' + keranjang.length + ' barang)'
      : 'Kembalikan (' + keranjang.length + ' barang)') +
    '</span>';
}

/* ---------------- STRUK / BUKTI TRANSAKSI (modal + cetak) ---------------- */
function tampilStruk(s) {
  if (!s) return;
  const judul   = s.mode === 'pinjam' ? 'BUKTI PEMINJAMAN' : 'BUKTI PENGEMBALIAN';
  const labelW1 = s.mode === 'pinjam' ? 'Waktu Pinjam'   : 'Waktu Kembali';
  const nilaiW1 = s.mode === 'pinjam' ? (s.waktu_pinjam || '-') : (s.waktu_kembali || '-');
  const barisBarang = (s.items || []).map((b) =>
    '<div class="flex items-start justify-between gap-3 text-left py-1">' +
      '<div class="min-w-0"><p class="text-xs font-extrabold text-slate-800 leading-snug">' + esc(b.nama_barang) + '</p>' +
      '<p class="text-[10px] text-slate-400 font-bold tracking-wide">' + esc(b.kode_barang) + '</p></div>' +
      '<i data-lucide="package" class="w-3.5 h-3.5 text-cyan-400 shrink-0 mt-1"></i>' +
    '</div>').join('');

  $('isi-struk').innerHTML =
    '<div class="rounded-2xl border-2 border-dashed border-slate-300 bg-white px-5 py-4 text-center">' +
      '<p class="text-[9px] font-extrabold uppercase tracking-[.25em] text-cyan-600">' + judul + '</p>' +
      '<p class="text-sm font-extrabold text-slate-800 mt-1">' + esc(s.sekolah || 'Sarpras Sekolah') + '</p>' +
      '<p class="text-[9px] text-slate-400 font-semibold">Sistem Peminjaman & Pengembalian Inventaris - E-SARPRAS</p>' +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<div class="flex items-center justify-between text-xs"><span class="text-slate-500 font-semibold">Kode Transaksi</span><b class="text-cyan-700">' + esc(s.kode || '-') + '</b></div>' +
      '<div class="flex items-center justify-between text-xs mt-1"><span class="text-slate-500 font-semibold">Peminjam</span><b class="text-slate-800">' + esc(s.nama || '-') + '</b></div>' +
      '<div class="flex items-center justify-between text-xs mt-1"><span class="text-slate-500 font-semibold">Kelas / Jabatan</span><b class="text-slate-800">' + esc(s.identitas || '-') + (s.jenis ? ' (' + esc(s.jenis) + ')' : '') + '</b></div>' +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 text-left mb-1">Daftar Barang (' + (s.items ? s.items.length : 0) + ')</p>' +
      barisBarang +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<div class="flex items-center justify-between text-xs"><span class="text-slate-500 font-semibold">' + labelW1 + '</span><b class="text-slate-800">' + esc(nilaiW1) + '</b></div>' +
      (s.mode === 'pinjam'
        ? '<div class="flex items-center justify-between text-xs mt-1"><span class="text-slate-500 font-semibold">Batas Kembali</span><b class="text-amber-600">' + esc(s.jatuh_tempo || '-') + '</b></div>'
        : '') +
      (s.denda_tampil
        ? '<div class="flex items-center justify-between text-xs mt-2 rounded-lg bg-rose-50 border border-rose-200 px-3 py-1.5"><span class="text-rose-600 font-extrabold text-[11px]">DENDA KETERLAMBATAN</span><b class="text-rose-700">' + esc(s.denda_tampil) + '</b></div>'
        : '') +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<p class="text-[9px] text-slate-400 font-semibold">Terima kasih. Struk ini adalah bukti transaksi resmi sarpras sekolah.</p>' +
    '</div>';

  let cetak = '';
  cetak += '<div class="tengah" style="font-size:15px;font-weight:700">' + esc(s.sekolah || 'Sarpras Sekolah') + '</div>';
  cetak += '<div class="tengah" style="font-size:12px">' + judul + ' - INVENTARIS SEKOLAH</div>';
  cetak += '<div class="garis"></div>';
  cetak += '<div style="font-size:12px">Kode          : ' + esc(s.kode || '-') + '</div>';
  cetak += '<div style="font-size:12px">Peminjam      : ' + esc(s.nama || '-') + '</div>';
  cetak += '<div style="font-size:12px">Kelas/Jabatan : ' + esc(s.identitas || '-') + (s.jenis ? ' (' + esc(s.jenis) + ')' : '') + '</div>';
  cetak += '<div class="garis"></div>';
  (s.items || []).forEach(function (b) {
    cetak += '<div style="font-size:12px">- ' + esc(b.nama_barang) + ' [' + esc(b.kode_barang) + ']</div>';
  });
  cetak += '<div class="garis"></div>';
  if (s.mode === 'pinjam') {
    cetak += '<div style="font-size:12px">Waktu Pinjam  : ' + esc(s.waktu_pinjam || '-') + '</div>';
    cetak += '<div style="font-size:12px">Batas Kembali : ' + esc(s.jatuh_tempo || '-') + '</div>';
  } else {
    cetak += '<div style="font-size:12px">Waktu Kembali : ' + esc(s.waktu_kembali || '-') + '</div>';
    if (s.denda_tampil) { cetak += '<div style="font-size:12px">DENDA         : ' + esc(s.denda_tampil) + '</div>'; }
  }
  cetak += '<div class="garis"></div>';
  cetak += '<div class="tengah" style="font-size:11px">Terima kasih - bukti transaksi resmi sarpras sekolah</div>';
  document.getElementById('struk-cetak').innerHTML = cetak;

  bukaModal('modal-struk');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------------- Inisialisasi ---------------- */
renderSemua();
jadwalkanReset();
if (window.matchMedia('(pointer: fine)').matches) { $('input-scan').focus(); }
</script>

<?php require '_footer.php'; ?>
