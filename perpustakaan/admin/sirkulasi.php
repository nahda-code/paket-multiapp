<?php
/* ============================================================
 * E-Perpustakaan - admin/sirkulasi.php
 * SIRKULASI SCAN KILAT (2 TAB: Pinjam / Kembali):
 *   - TAB PINJAM : scan kartu anggota -> kartu member (jumlah
 *     pinjaman aktif + badge TERBLOKIR) -> scan kode buku ->
 *     daftar peminjaman (validasi Tersedia, tidak duplikat,
 *     kuota maks) -> Selesaikan Peminjaman -> struk modal.
 *   - TAB KEMBALI: scan kode buku -> kartu pinjaman aktif
 *     (jatuh tempo + estimasi terlambat) -> Kembalikan ->
 *     struk pengembalian (terlambat + denda).
 *   - Tabel "Pinjaman Aktif" di bawah (initTabel).
 * Semua komunikasi lewat api/sirkulasi.php (JSON + pesanToast),
 * alat scan PANDA ditangkap hidScanner() dari assets/app.js.
 * ============================================================ */
require_once '_init.php';

/* ---------- Badge jatuh tempo pinjaman (tabel bawah) ---------- */
function badge_tempo_sirkulasi($jatuh_tempo) {
    if ($jatuh_tempo === null || $jatuh_tempo === '' || $jatuh_tempo === '0000-00-00') {
        return '<span class="badge border-slate-300 text-slate-600 bg-slate-50">-</span>';
    }
    $selisih = (int) floor((strtotime(date('Y-m-d')) - strtotime($jatuh_tempo)) / 86400);
    if ($selisih > 0) {
        return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-pulse"></span>Terlambat ' . $selisih . ' hr</span>';
    }
    if ($selisih === 0) {
        return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>Hari ini</span>';
    }
    return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10">' . tgl_id($jatuh_tempo, false) . '</span>';
}

/* ---------- Daftar pinjaman aktif (tabel bawah) ---------- */
$daftarAktif = array();
$resAktif = mysqli_query($koneksi,
    "SELECT p.id, p.tgl_pinjam, p.jatuh_tempo, u.nama, u.identitas, e.kode, b.judul
     FROM perpus_pinjam p
     JOIN users u ON u.id = p.user_id
     JOIN perpus_eksemplar e ON e.id = p.eksemplar_id
     JOIN perpus_buku b ON b.id = e.buku_id
     WHERE p.status = 'Dipinjam'
     ORDER BY p.jatuh_tempo ASC, p.id DESC
     LIMIT 200");
if ($resAktif) { while ($r = mysqli_fetch_assoc($resAktif)) { $daftarAktif[] = $r; } }

$lamaPinjam = max(1, (int) get_setting('perpus_lama_pinjam', '7'));
$maksPinjam = max(1, (int) get_setting('perpus_maks_pinjam', '3'));
$dendaHari  = max(0, (int) get_setting('perpus_denda_hari', '500'));

$aktif    = 'sirkulasi';
$judul    = 'Sirkulasi Scan Kilat';
$subjudul = 'Peminjaman & pengembalian via alat scan PANDA - pinjam ' . $lamaPinjam . ' hari, maks ' . $maksPinjam . ' buku';
require '_header.php';
?>

<div class="max-w-3xl mx-auto space-y-4">

  <!-- ================= TAB MODE ================= -->
  <div class="glass rounded-2xl p-1.5 flex gap-1.5">
    <button id="tab-pinjam" type="button" onclick="setMode('pinjam')" class="flex-1 h-11 rounded-xl btn-glossy flex items-center justify-center gap-2 text-sm font-extrabold">
      <i data-lucide="book-up" class="w-4 h-4"></i> Pinjam
    </button>
    <button id="tab-kembali" type="button" onclick="setMode('kembali')" class="flex-1 h-11 rounded-xl flex items-center justify-center gap-2 text-sm font-bold text-slate-600 hover:text-slate-900 transition">
      <i data-lucide="book-down" class="w-4 h-4"></i> Kembali
    </button>
  </div>

  <!-- ================= KARTU PEMINDAI ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 space-y-4">
    <div class="flex items-center gap-2">
      <i data-lucide="scan-barcode" class="w-5 h-5 text-violet-600"></i>
      <h2 id="judul-scan" class="font-extrabold text-sm sm:text-base">Langkah 1 - Scan Kartu Anggota</h2>
    </div>
    <p id="deskripsi-scan" class="text-xs text-slate-500 -mt-2 leading-relaxed">
      Tembak alat scan <b>PANDA</b> ke barcode kartu anggota terlebih dahulu, lalu ke barcode stiker buku yang ingin dipinjam.
    </p>

    <!-- Kolom input scan (manual + alat PANDA otomatis Enter) -->
    <div class="relative">
      <i data-lucide="scan-barcode" class="w-6 h-6 absolute left-4 top-1/2 -translate-y-1/2 text-violet-600"></i>
      <input id="input-scan" type="text" autocomplete="off" spellcheck="false" autofocus
             placeholder="Tembak PANDA / ketik kode lalu Enter"
             class="w-full h-16 pl-14 pr-4 rounded-xl bg-slate-50 border border-slate-200 text-lg font-bold tracking-wide placeholder-slate-400 placeholder:font-normal placeholder:tracking-normal placeholder:text-base focus:border-violet-400/60 focus:bg-white focus:ring-4 focus:ring-violet-500/15 transition-all" />
    </div>
    <p class="text-[10px] text-slate-400 mt-1.5 flex items-center gap-1.5">
      <i data-lucide="zap" class="w-3 h-3"></i>
      Alat scan PANDA bekerja seperti keyboard: mengetik kode lalu menekan Enter sendiri. Ketik manual juga bisa untuk kartu yang rusak.
    </p>

    <!-- ---------- BLOK MODE PINJAM ---------- -->
    <div id="blok-pinjam" class="space-y-4">
      <!-- Kartu member terverifikasi -->
      <div id="kartu-member" class="hidden"></div>

      <!-- Daftar buku yang akan dipinjam -->
      <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-600">Daftar Buku Dipinjam</h3>
          <span id="jumlah-buku" class="badge border-violet-400/40 text-violet-600 bg-violet-400/10">0 buku</span>
        </div>
        <div id="daftar-buku" class="space-y-2"></div>
      </div>

      <div class="flex gap-3">
        <button type="button" onclick="resetSesi()" class="h-14 px-5 rounded-xl glass glass-hover flex items-center gap-2 text-sm font-bold text-slate-700">
          <i data-lucide="rotate-ccw" class="w-4 h-4"></i> Reset
        </button>
        <button id="btn-pinjam" type="button" onclick="selesaikanPinjam()" disabled
                class="flex-1 h-14 btn-glossy rounded-xl font-extrabold text-sm flex items-center justify-center gap-2 disabled:opacity-40 disabled:cursor-not-allowed">
          <i data-lucide="save" class="w-5 h-5"></i>
          Selesaikan Peminjaman
        </button>
      </div>
    </div>

    <!-- ---------- BLOK MODE KEMBALI ---------- -->
    <div id="blok-kembali" class="space-y-4 hidden">
      <div id="kartu-kembali" class="hidden"></div>
      <div id="kembali-kosong" class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-center">
        <i data-lucide="book-down" class="w-7 h-7 text-slate-300 mx-auto"></i>
        <p class="text-sm font-bold text-slate-500 mt-2">Scan kode buku yang dikembalikan.</p>
        <p class="text-[11px] text-slate-400 font-medium mt-1">Kartu pinjaman akan muncul otomatis setelah kode dikenali.</p>
      </div>
      <div class="flex gap-3">
        <button type="button" onclick="resetSesi()" class="h-14 px-5 rounded-xl glass glass-hover flex items-center gap-2 text-sm font-bold text-slate-700">
          <i data-lucide="rotate-ccw" class="w-4 h-4"></i> Reset
        </button>
        <button id="btn-kembali" type="button" onclick="kembalikan()" disabled
                class="flex-1 h-14 btn-glossy rounded-xl font-extrabold text-sm flex items-center justify-center gap-2 disabled:opacity-40 disabled:cursor-not-allowed">
          <i data-lucide="check-circle-2" class="w-5 h-5"></i>
          Kembalikan Buku
        </button>
      </div>
    </div>
  </div>

  <p class="text-[10px] text-slate-400 text-center flex items-center justify-center gap-1.5 pb-1">
    <i data-lucide="shield-check" class="w-3 h-3"></i>
    Denda keterlambatan <?php echo format_rupiah($dendaHari); ?>/hari &bull; member dengan pinjaman terlambat otomatis TERBLOKIR dari peminjaman baru
  </p>
</div>

<!-- ================= TABEL PINJAMAN AKTIF ================= -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5 max-w-5xl mx-auto">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2">
      <i data-lucide="book-marked" class="w-5 h-5 text-amber-500"></i> Pinjaman Aktif
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftarAktif); ?> transaksi</span>
    </h2>
    <div class="flex items-center gap-2">
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-aktif" type="text" placeholder="Cari nama / kode / judul..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-amber-400/60 transition-all" />
      </div>
      <button type="button" onclick="window.location.reload()" title="Segarkan data"
              class="h-10 px-3 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-1.5">
        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Segarkan
      </button>
    </div>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[760px]" id="tabel-aktif">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Peminjam</th>
          <th class="px-3 py-3 font-extrabold">Kode Eksemplar</th>
          <th class="px-3 py-3 font-extrabold">Judul Buku</th>
          <th class="px-3 py-3 font-extrabold">Tgl Pinjam</th>
          <th class="px-3 py-3 font-extrabold">Jatuh Tempo</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftarAktif) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Tidak ada pinjaman aktif saat ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftarAktif as $a): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800"><?php echo e($a['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e($a['identitas']); ?></p>
          </td>
          <td class="px-3 py-3 font-bold text-amber-700 whitespace-nowrap" data-nilai="<?php echo e($a['kode']); ?>"><?php echo e($a['kode']); ?></td>
          <td class="px-3 py-3 font-semibold text-slate-700 max-w-[280px] truncate" title="<?php echo e($a['judul']); ?>"><?php echo e($a['judul']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-500 font-semibold whitespace-nowrap" data-nilai="<?php echo format_tanggal($a['tgl_pinjam'], false); ?>"><?php echo format_tanggal($a['tgl_pinjam'], false); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($a['jatuh_tempo']); ?>"><?php echo badge_tempo_sirkulasi($a['jatuh_tempo']); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL STRUK ================= -->
<div id="modal-struk" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-struk')">
  <div class="modal-kartu" style="max-width:440px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="receipt-text" class="w-4 h-4 text-emerald-600"></i> Struk Sirkulasi Berhasil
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

<style>
  .shake { animation: shake .4s ease; }
  @keyframes shake { 0%,100% { transform: translateX(0); } 25% { transform: translateX(-6px); } 75% { transform: translateX(6px); } }
  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

  /* ---------- CETAK STRUK: hanya wadah struk yang tercetak ---------- */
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

<script src="../assets/tabel.js"></script>
<script>
/* ============================================================
 * E-Perpustakaan - logika SIRKULASI SCAN KILAT (vanilla JS)
 * ============================================================ */
var API_SIRKULASI = '../api/sirkulasi.php';
var COOLDOWN_KODE = 1200; /* anti scan-ganda: kode sama diabaikan 1,2 dtk */

var SEKOLAH = <?php echo json_encode(get_setting('nama_sekolah', 'Sekolah Nusantara')); ?>;
var LAMA_PINJAM = <?php echo (int) $lamaPinjam; ?>;
var DENDA_HARI  = <?php echo (int) $dendaHari; ?>;

var mode           = 'pinjam';
var member         = null;  /* {id,nama,jenis,sub,aktif,terlambat,blokir,maks,...} */
var keranjang      = [];    /* buku pada mode pinjam */
var pendingKembali = null;  /* {id,kode,judul,nama,jatuh_tempo,terlambat} */
var kodeTerakhir   = '';
var waktuKodeTerakhir = 0;
var sedangProses   = false;

/* ---------- Util ---------- */
function escTeks(s) {
  s = String(s == null ? '' : s);
  s = s.split('&').join('&amp;');
  s = s.split('<').join('&lt;');
  s = s.split('>').join('&gt;');
  s = s.split('"').join('&quot;');
  s = s.split("'").join('&#39;');
  return s;
}
function rupiah(n) {
  return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
}
function tglId(s) {
  if (!s) { return '-'; }
  var d = new Date(String(s).replace(' ', 'T'));
  if (isNaN(d.getTime())) { return s; }
  var hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  return hari[d.getDay()] + ', ' + ('0' + d.getDate()).slice(-2) + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + d.getFullYear();
}
function getarInput() {
  var i = document.getElementById('input-scan');
  i.classList.remove('shake'); void i.offsetWidth; i.classList.add('shake');
  i.value = ''; i.focus();
}

/* ---------- Anti scan-ganda + pintu masuk semua kode ---------- */
function prosesKode(kode) {
  var kini = Date.now();
  if (kode === kodeTerakhir && kini - waktuKodeTerakhir < COOLDOWN_KODE) { return; }
  kodeTerakhir = kode;
  waktuKodeTerakhir = kini;
  if (sedangProses) { return; }
  if (mode === 'pinjam') {
    if (!member) { cekMember(kode); } else { cekBukuPinjam(kode); }
  } else {
    cekBukuKembali(kode);
  }
}

/* Input scan manual + Enter (alat PANDA juga lewat sini) */
document.getElementById('input-scan').addEventListener('keydown', function (e) {
  if (e.key === 'Enter') {
    e.preventDefault();
    var kode = this.value.trim();
    this.value = '';
    if (kode !== '') { prosesKode(kode); }
  }
});

/* Jalur 2: tangkap global ketikan alat PANDA saat fokus tersesat.
   Kode yang sama diabaikan lewat cooldown sehingga tidak dobel
   dengan jalur input di atas. */
hidScanner(function (kode) { prosesKode(kode); });

/* ---------- GANTI TAB ---------- */
function setMode(m) {
  if (mode === m) { return; }
  mode = m;
  member = null; keranjang = []; pendingKembali = null;
  var aktifKelas = 'flex-1 h-11 rounded-xl btn-glossy flex items-center justify-center gap-2 text-sm font-extrabold';
  var matiKelas  = 'flex-1 h-11 rounded-xl flex items-center justify-center gap-2 text-sm font-bold text-slate-600 hover:text-slate-900 transition';
  document.getElementById('tab-pinjam').className  = (m === 'pinjam')  ? aktifKelas : matiKelas;
  document.getElementById('tab-kembali').className = (m === 'kembali') ? aktifKelas : matiKelas;
  document.getElementById('blok-pinjam').classList.toggle('hidden', m !== 'pinjam');
  document.getElementById('blok-kembali').classList.toggle('hidden', m !== 'kembali');
  renderSemua();
}

function resetSesi() {
  member = null; keranjang = []; pendingKembali = null;
  renderSemua();
  document.getElementById('input-scan').focus();
}

/* ============================================================
 * MODE PINJAM - scan kartu lalu scan buku
 * ============================================================ */
function cekMember(kode) {
  sedangProses = true;
  fetch(API_SIRKULASI + '?aksi=cek_member&kode=' + encodeURIComponent(kode))
    .then(function (r) { return r.json(); })
    .then(function (data) {
      sedangProses = false;
      if (data.sesi_habis) { pesanToast('Sesi berakhir, silakan login ulang.', 'salah'); window.location.href = 'login.php'; return; }
      if (!data.ok) { beep('salah'); pesanToast(data.pesan || 'Kartu tidak dikenali.', 'salah'); getarInput(); return; }
      member = data.member;
      beep('ok');
      pesanToast('Kartu valid: ' + member.nama + (member.blokir ? ' - TERBLOKIR!' : ''), member.blokir ? 'salah' : 'ok');
      renderSemua();
    })
    .catch(function () { sedangProses = false; beep('salah'); pesanToast('Gagal terhubung ke server.', 'salah'); });
}

function cekBukuPinjam(kode) {
  sedangProses = true;
  fetch(API_SIRKULASI + '?aksi=cek_buku&kode=' + encodeURIComponent(kode))
    .then(function (r) { return r.json(); })
    .then(function (data) {
      sedangProses = false;
      if (data.sesi_habis) { pesanToast('Sesi berakhir, silakan login ulang.', 'salah'); window.location.href = 'login.php'; return; }
      if (!data.ok) { beep('salah'); pesanToast(data.pesan || 'Kode tidak dikenali.', 'salah'); getarInput(); return; }
      var b = data.eksemplar;
      if (b.status !== 'Tersedia') {
        beep('salah');
        pesanToast('"' + b.kode + '" tidak bisa dipinjam (status: ' + b.status + ').', 'salah');
        getarInput(); return;
      }
      if (keranjang.some(function (x) { return x.id === b.id; })) {
        beep('salah'); pesanToast('"' + b.judul + '" sudah ada di daftar.', 'salah'); getarInput(); return;
      }
      if (member && keranjang.length + member.aktif >= member.maks) {
        beep('salah');
        pesanToast('Kuota penuh: maks ' + member.maks + ' buku (aktif ' + member.aktif + ').', 'salah');
        getarInput(); return;
      }
      keranjang.push({ id: b.id, kode: b.kode, judul: b.judul, rak: b.rak });
      beep('ok');
      pesanToast('"' + b.judul + '" ditambahkan ke daftar.', 'ok');
      renderSemua();
    })
    .catch(function () { sedangProses = false; beep('salah'); pesanToast('Gagal terhubung ke server.', 'salah'); });
}

function hapusBuku(id) {
  keranjang = keranjang.filter(function (x) { return x.id !== id; });
  renderSemua();
}

function selesaikanPinjam() {
  if (!member || keranjang.length === 0 || member.blokir) { return; }
  var btn = document.getElementById('btn-pinjam');
  btn.disabled = true;
  btn.innerHTML = '<i data-lucide="loader-2" class="w-5 h-5 animate-spin"></i> Memproses...';
  if (window.lucide) { lucide.createIcons(); }

  var fd = new FormData();
  fd.append('aksi', 'pinjam');
  fd.append('member_id', member.id);
  keranjang.forEach(function (b) { fd.append('kode[]', b.kode); });

  fetch(API_SIRKULASI, { method: 'POST', body: fd })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      btn.disabled = false;
      btn.innerHTML = '<i data-lucide="save" class="w-5 h-5"></i> Selesaikan Peminjaman';
      if (data.sesi_habis) { pesanToast('Sesi berakhir, silakan login ulang.', 'salah'); window.location.href = 'login.php'; return; }
      if (!data.ok) { beep('salah'); pesanToast(data.pesan || 'Gagal menyimpan peminjaman.', 'salah'); return; }
      beep('ok');
      if (data.gagal && data.gagal.length > 0) {
        pesanToast(data.jumlah + ' buku berhasil dipinjam, ' + data.gagal.length + ' gagal.', 'salah');
      } else {
        pesanToast(data.jumlah + ' buku berhasil dipinjam.', 'ok');
      }
      tampilStrukPinjam(data);
      member = null; keranjang = [];
      renderSemua();
    })
    .catch(function () {
      btn.disabled = false;
      btn.innerHTML = '<i data-lucide="save" class="w-5 h-5"></i> Selesaikan Peminjaman';
      beep('salah'); pesanToast('Gagal terhubung ke server.', 'salah');
    });
}

/* ============================================================
 * MODE KEMBALI - scan buku lalu kembalikan
 * ============================================================ */
function cekBukuKembali(kode) {
  sedangProses = true;
  fetch(API_SIRKULASI + '?aksi=cek_buku&kode=' + encodeURIComponent(kode))
    .then(function (r) { return r.json(); })
    .then(function (data) {
      sedangProses = false;
      if (data.sesi_habis) { pesanToast('Sesi berakhir, silakan login ulang.', 'salah'); window.location.href = 'login.php'; return; }
      if (!data.ok) { beep('salah'); pesanToast(data.pesan || 'Kode tidak dikenali.', 'salah'); getarInput(); return; }
      var b = data.eksemplar;
      if (!data.pinjaman) {
        beep('salah');
        pesanToast('"' + b.judul + '" tidak sedang dipinjam (status: ' + b.status + ').', 'salah');
        getarInput(); return;
      }
      pendingKembali = {
        id: b.id, kode: b.kode, judul: b.judul,
        nama: data.pinjaman.nama, jatuh_tempo: data.pinjaman.jatuh_tempo,
        terlambat: data.pinjaman.terlambat
      };
      beep('ok');
      pesanToast('Pinjaman ditemukan: ' + b.judul + ' - ' + data.pinjaman.nama, 'ok');
      renderSemua();
    })
    .catch(function () { sedangProses = false; beep('salah'); pesanToast('Gagal terhubung ke server.', 'salah'); });
}

function kembalikan() {
  if (!pendingKembali) { return; }
  var btn = document.getElementById('btn-kembali');
  btn.disabled = true;
  btn.innerHTML = '<i data-lucide="loader-2" class="w-5 h-5 animate-spin"></i> Memproses...';
  if (window.lucide) { lucide.createIcons(); }

  var fd = new FormData();
  fd.append('aksi', 'kembali');
  fd.append('eksemplar_id', pendingKembali.id);

  fetch(API_SIRKULASI, { method: 'POST', body: fd })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      btn.disabled = false;
      btn.innerHTML = '<i data-lucide="check-circle-2" class="w-5 h-5"></i> Kembalikan Buku';
      if (data.sesi_habis) { pesanToast('Sesi berakhir, silakan login ulang.', 'salah'); window.location.href = 'login.php'; return; }
      if (!data.ok) { beep('salah'); pesanToast(data.pesan || 'Gagal menyimpan pengembalian.', 'salah'); renderSemua(); return; }
      beep('ok');
      pesanToast('Buku "' + data.judul + '" berhasil dikembalikan.', 'ok');
      tampilStrukKembali(data);
      pendingKembali = null;
      renderSemua();
    })
    .catch(function () {
      btn.disabled = false;
      btn.innerHTML = '<i data-lucide="check-circle-2" class="w-5 h-5"></i> Kembalikan Buku';
      beep('salah'); pesanToast('Gagal terhubung ke server.', 'salah');
    });
}

/* ============================================================
 * RENDER UI
 * ============================================================ */
function renderSemua() {
  renderJudul();
  renderMember();
  renderKeranjang();
  renderKembali();
  if (window.lucide) { lucide.createIcons(); }
  document.getElementById('input-scan').focus();
}

function renderJudul() {
  var judul = document.getElementById('judul-scan');
  var desk  = document.getElementById('deskripsi-scan');
  var input = document.getElementById('input-scan');
  if (mode === 'pinjam') {
    judul.textContent = member ? 'Langkah 2 - Scan Stiker Barcode Buku' : 'Langkah 1 - Scan Kartu Anggota';
    desk.innerHTML = member
      ? 'Halo <b>' + escTeks(member.nama) + '</b>, tembak alat scan ke stiker barcode buku. Pinjam <b>' + LAMA_PINJAM + ' hari</b>, kuota maks <b>' + member.maks + ' buku</b> (aktif ' + member.aktif + ').'
      : 'Tembak alat scan <b>PANDA</b> ke barcode kartu anggota terlebih dahulu, lalu ke barcode stiker buku yang ingin dipinjam.';
    input.placeholder = member ? 'Tembak PANDA ke stiker barcode buku, otomatis Enter' : 'Tembak PANDA ke barcode kartu, otomatis Enter';
  } else {
    judul.textContent = 'Scan Buku yang Dikembalikan';
    desk.innerHTML = 'Tembak alat scan ke stiker barcode buku yang dikembalikan. Kartu pinjaman muncul otomatis, lalu tekan <b>Kembalikan Buku</b>.';
    input.placeholder = 'Tembak PANDA ke stiker barcode buku, otomatis Enter';
  }
}

function renderMember() {
  var wrap = document.getElementById('kartu-member');
  if (mode !== 'pinjam' || !member) { wrap.classList.add('hidden'); wrap.innerHTML = ''; return; }
  wrap.classList.remove('hidden');
  var html =
    '<div class="rounded-xl border px-4 py-3.5 fade-in flex items-center gap-3 ' +
      (member.blokir ? 'border-rose-400/50 bg-rose-400/[0.08]' : 'border-emerald-400/30 bg-emerald-400/[0.07]') + '">' +
      '<div class="w-10 h-10 rounded-full btn-glossy flex items-center justify-center shrink-0"><i data-lucide="user-round-check" class="w-5 h-5"></i></div>' +
      '<div class="min-w-0 flex-1">' +
        '<p class="font-extrabold text-sm truncate">' + escTeks(member.nama) + '</p>' +
        '<div class="flex flex-wrap gap-1.5 mt-1">' +
          '<span class="badge border-slate-300 text-slate-700 bg-slate-50">' + escTeks(member.jenis) + '</span>' +
          '<span class="badge border-indigo-400/40 text-indigo-600 bg-indigo-400/10">' + escTeks(member.sub) + '</span>' +
          '<span class="badge border-violet-400/40 text-violet-600 bg-violet-400/10">Aktif ' + member.aktif + '/' + member.maks + ' buku</span>' +
          (member.terlambat > 0
            ? '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10">Terlambat ' + member.terlambat + ' pinjaman</span>'
            : '') +
        '</div>' +
      '</div>' +
      (member.blokir
        ? '<span class="badge border-rose-400 bg-rose-500 text-white shrink-0 animate-pulse"><i data-lucide="lock" class="w-3 h-3"></i> TERBLOKIR</span>'
        : '<i data-lucide="badge-check" class="w-5 h-5 text-emerald-600 shrink-0"></i>') +
    '</div>' +
    (member.blokir
      ? '<p class="text-[11px] text-rose-600 font-bold mt-2 flex items-center gap-1.5"><i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i> Member terblokir karena pinjaman terlambat. Terima pengembaliannya dulu - peminjaman baru ditolak sistem.</p>'
      : '');
  wrap.innerHTML = html;
}

function renderKeranjang() {
  var list = document.getElementById('daftar-buku');
  var btn  = document.getElementById('btn-pinjam');
  document.getElementById('jumlah-buku').textContent = keranjang.length + ' buku';
  if (mode !== 'pinjam') { return; }
  if (keranjang.length === 0) {
    list.innerHTML =
      '<div class="text-center py-5 text-slate-400 text-sm flex flex-col items-center gap-2">' +
        '<i data-lucide="inbox" class="w-7 h-7"></i>' +
        (member ? 'Belum ada buku. Scan stiker barcode buku sekarang.' : 'Belum ada buku. Scan kartu anggota dulu.') +
      '</div>';
    btn.disabled = true;
    return;
  }
  list.innerHTML = keranjang.map(function (b) {
    return '<div class="flex items-center gap-3 bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 fade-in">' +
      '<div class="w-9 h-9 rounded-lg bg-amber-500/15 border border-amber-400/30 flex items-center justify-center shrink-0">' +
        '<i data-lucide="book" class="w-4 h-4 text-amber-600"></i>' +
      '</div>' +
      '<div class="min-w-0 flex-1">' +
        '<p class="text-sm font-bold truncate">' + escTeks(b.judul) + '</p>' +
        '<p class="text-[10px] text-slate-500 mt-0.5">' + escTeks(b.kode) + ' &bull; rak ' + escTeks(b.rak) + '</p>' +
      '</div>' +
      '<button type="button" onclick="hapusBuku(' + b.id + ')" title="Hapus dari daftar" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition shrink-0">' +
        '<i data-lucide="x" class="w-4 h-4"></i>' +
      '</button>' +
    '</div>';
  }).join('');
  btn.disabled = (member && member.blokir);
}

function renderKembali() {
  var wrap   = document.getElementById('kartu-kembali');
  var kosong = document.getElementById('kembali-kosong');
  var btn    = document.getElementById('btn-kembali');
  if (mode !== 'kembali') { return; }
  if (!pendingKembali) {
    wrap.classList.add('hidden'); wrap.innerHTML = '';
    kosong.classList.remove('hidden');
    btn.disabled = true;
    return;
  }
  kosong.classList.add('hidden');
  var telat = pendingKembali.terlambat;
  var estimasi = (telat > 0)
    ? '<div class="flex items-center justify-between mt-2 rounded-lg bg-rose-50 border border-rose-200 px-3 py-1.5">' +
        '<span class="text-rose-600 font-extrabold text-[11px]">ESTIMASI TERLAMBAT</span>' +
        '<b class="text-rose-700">' + telat + ' hari &bull; denda ' + rupiah(telat * DENDA_HARI) + '</b></div>'
    : '<div class="flex items-center justify-between mt-2 rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-1.5">' +
        '<span class="text-emerald-600 font-extrabold text-[11px]">ESTIMASI</span>' +
        '<b class="text-emerald-700">Tepat waktu - tanpa denda</b></div>';
  wrap.classList.remove('hidden');
  wrap.innerHTML =
    '<div class="rounded-xl border border-amber-400/40 bg-amber-400/[0.07] px-4 py-3.5 fade-in">' +
      '<div class="flex items-start gap-3">' +
        '<div class="w-10 h-10 rounded-lg bg-white/80 border border-amber-400/40 flex items-center justify-center shrink-0">' +
          '<i data-lucide="book" class="w-5 h-5 text-amber-600"></i></div>' +
        '<div class="min-w-0 flex-1">' +
          '<p class="font-extrabold text-sm truncate">' + escTeks(pendingKembali.judul) + '</p>' +
          '<p class="text-[10px] text-slate-500 mt-0.5">' + escTeks(pendingKembali.kode) + '</p>' +
          '<p class="text-xs font-bold text-slate-700 mt-1.5">Peminjam: ' + escTeks(pendingKembali.nama) + '</p>' +
          '<p class="text-[11px] ' + (telat > 0 ? 'text-rose-600' : 'text-slate-500') + ' font-semibold">Jatuh tempo: ' + tglId(pendingKembali.jatuh_tempo) + '</p>' +
        '</div>' +
      '</div>' + estimasi +
    '</div>';
  btn.disabled = false;
}

/* ============================================================
 * STRUK / BUKTI SIRKULASI (modal + cetak)
 * ============================================================ */
function tampilStrukPinjam(data) {
  var baris = (data.daftar || []).map(function (b) {
    return '<div class="flex items-start justify-between gap-3 text-left py-1">' +
      '<div class="min-w-0"><p class="text-xs font-extrabold text-slate-800 leading-snug">' + escTeks(b.judul) + '</p>' +
      '<p class="text-[10px] text-slate-400 font-bold tracking-wide">' + escTeks(b.kode) + '</p></div>' +
      '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10 shrink-0">tempo ' + escTeks(b.tempo) + '</span>' +
    '</div>';
  }).join('');

  document.getElementById('isi-struk').innerHTML =
    '<div class="rounded-2xl border-2 border-dashed border-slate-300 bg-white px-5 py-4 text-center">' +
      '<p class="text-[9px] font-extrabold uppercase tracking-[.25em] text-violet-500">BUKTI PEMINJAMAN</p>' +
      '<p class="text-sm font-extrabold text-slate-800 mt-1">' + escTeks(SEKOLAH) + '</p>' +
      '<p class="text-[9px] text-slate-400 font-semibold">Sistem Sirkulasi Perpustakaan - E-Perpustakaan</p>' +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<div class="flex items-center justify-between text-xs"><span class="text-slate-500 font-semibold">Tanggal Pinjam</span><b class="text-slate-800">' + escTeks(data.tanggal || '-') + '</b></div>' +
      '<div class="flex items-center justify-between text-xs mt-1"><span class="text-slate-500 font-semibold">Peminjam</span><b class="text-slate-800">' + escTeks(data.member ? data.member.nama : '-') + '</b></div>' +
      '<div class="flex items-center justify-between text-xs mt-1"><span class="text-slate-500 font-semibold">Kelas / Jabatan</span><b class="text-slate-800">' + escTeks(data.member ? data.member.sub : '-') + ' (' + escTeks(data.member ? data.member.jenis : '-') + ')</b></div>' +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 text-left mb-1">Daftar Buku (' + (data.daftar ? data.daftar.length : 0) + ')</p>' +
      baris +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<div class="flex items-center justify-between text-xs"><span class="text-slate-500 font-semibold">Batas Kembali</span><b class="text-amber-600">' + escTeks(data.tempo || '-') + '</b></div>' +
      '<div class="flex items-center justify-between text-xs mt-1"><span class="text-slate-500 font-semibold">Denda Keterlambatan</span><b class="text-slate-800">' + rupiah(DENDA_HARI) + '/hari</b></div>' +
      ((data.gagal && data.gagal.length > 0)
        ? '<div class="mt-2 rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-left">' +
            '<p class="text-[10px] font-extrabold text-rose-600 mb-1">TIDAK DAPAT DIPINJAM:</p>' +
            data.gagal.map(function (g) { return '<p class="text-[10px] font-bold text-rose-600">' + escTeks(g.kode) + ' - ' + escTeks(g.alasan) + '</p>'; }).join('') +
          '</div>'
        : '') +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<p class="text-[9px] text-slate-400 font-semibold">Terima kasih. Struk ini adalah bukti transaksi resmi perpustakaan sekolah.</p>' +
    '</div>';

  var cetak = '';
  cetak += '<div class="tengah" style="font-size:15px;font-weight:700">' + escTeks(SEKOLAH) + '</div>';
  cetak += '<div class="tengah" style="font-size:12px">BUKTI PEMINJAMAN - PERPUSTAKAAN SEKOLAH</div>';
  cetak += '<div class="garis"></div>';
  cetak += '<div style="font-size:12px">Tanggal Pinjam : ' + escTeks(data.tanggal || '-') + '</div>';
  cetak += '<div style="font-size:12px">Peminjam       : ' + escTeks(data.member ? data.member.nama : '-') + '</div>';
  cetak += '<div style="font-size:12px">Kelas/Jabatan  : ' + escTeks(data.member ? data.member.sub : '-') + ' (' + escTeks(data.member ? data.member.jenis : '-') + ')</div>';
  cetak += '<div class="garis"></div>';
  (data.daftar || []).forEach(function (b) {
    cetak += '<div style="font-size:12px">- ' + escTeks(b.judul) + ' [' + escTeks(b.kode) + ']</div>';
  });
  cetak += '<div class="garis"></div>';
  cetak += '<div style="font-size:12px">Batas Kembali  : ' + escTeks(data.tempo || '-') + '</div>';
  cetak += '<div style="font-size:12px">Denda Telat    : ' + rupiah(DENDA_HARI) + '/hari</div>';
  cetak += '<div class="garis"></div>';
  cetak += '<div class="tengah" style="font-size:11px">Terima kasih - bukti transaksi resmi perpustakaan sekolah</div>';
  document.getElementById('struk-cetak').innerHTML = cetak;

  bukaModal('modal-struk');
  if (window.lucide) { lucide.createIcons(); }
}

function tampilStrukKembali(data) {
  var telat = data.terlambat_hari;
  var denda = Number(data.denda || 0);
  var blokDenda = (denda > 0)
    ? '<div class="flex items-center justify-between text-xs mt-2 rounded-lg bg-rose-50 border border-rose-200 px-3 py-1.5"><span class="text-rose-600 font-extrabold text-[11px]">DENDA KETERLAMBATAN (' + telat + ' hari)</span><b class="text-rose-700">' + rupiah(denda) + '</b></div>'
    : '<div class="flex items-center justify-between text-xs mt-2 rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-1.5"><span class="text-emerald-600 font-extrabold text-[11px]">KETERLAMBATAN</span><b class="text-emerald-700">Tepat waktu - tanpa denda</b></div>';

  document.getElementById('isi-struk').innerHTML =
    '<div class="rounded-2xl border-2 border-dashed border-slate-300 bg-white px-5 py-4 text-center">' +
      '<p class="text-[9px] font-extrabold uppercase tracking-[.25em] text-emerald-500">BUKTI PENGEMBALIAN</p>' +
      '<p class="text-sm font-extrabold text-slate-800 mt-1">' + escTeks(SEKOLAH) + '</p>' +
      '<p class="text-[9px] text-slate-400 font-semibold">Sistem Sirkulasi Perpustakaan - E-Perpustakaan</p>' +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<div class="flex items-center justify-between text-xs"><span class="text-slate-500 font-semibold">Waktu Kembali</span><b class="text-slate-800">' + escTeks(data.waktu_kembali || '-') + '</b></div>' +
      '<div class="flex items-center justify-between text-xs mt-1"><span class="text-slate-500 font-semibold">Peminjam</span><b class="text-slate-800">' + escTeks(data.nama || '-') + '</b></div>' +
      '<div class="flex items-center justify-between text-xs mt-1"><span class="text-slate-500 font-semibold">Kelas / Jabatan</span><b class="text-slate-800">' + escTeks(data.sub || '-') + '</b></div>' +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<p class="text-xs font-extrabold text-slate-800 leading-snug text-left">' + escTeks(data.judul || '-') + '</p>' +
      '<p class="text-[10px] text-slate-400 font-bold tracking-wide text-left">' + escTeks(data.kode || '-') + '</p>' +
      '<div class="flex items-center justify-between text-xs mt-2"><span class="text-slate-500 font-semibold">Jatuh Tempo</span><b class="text-amber-600">' + escTeks(data.tempo || '-') + '</b></div>' +
      blokDenda +
      '<div class="my-3 border-t border-dashed border-slate-200"></div>' +
      '<p class="text-[9px] text-slate-400 font-semibold">Terima kasih. Struk ini adalah bukti transaksi resmi perpustakaan sekolah.</p>' +
    '</div>';

  var cetak = '';
  cetak += '<div class="tengah" style="font-size:15px;font-weight:700">' + escTeks(SEKOLAH) + '</div>';
  cetak += '<div class="tengah" style="font-size:12px">BUKTI PENGEMBALIAN - PERPUSTAKAAN SEKOLAH</div>';
  cetak += '<div class="garis"></div>';
  cetak += '<div style="font-size:12px">Waktu Kembali  : ' + escTeks(data.waktu_kembali || '-') + '</div>';
  cetak += '<div style="font-size:12px">Peminjam       : ' + escTeks(data.nama || '-') + '</div>';
  cetak += '<div style="font-size:12px">Kelas/Jabatan  : ' + escTeks(data.sub || '-') + '</div>';
  cetak += '<div class="garis"></div>';
  cetak += '<div style="font-size:12px">- ' + escTeks(data.judul || '-') + ' [' + escTeks(data.kode || '-') + ']</div>';
  cetak += '<div class="garis"></div>';
  cetak += '<div style="font-size:12px">Jatuh Tempo    : ' + escTeks(data.tempo || '-') + '</div>';
  cetak += '<div style="font-size:12px">Terlambat      : ' + telat + ' hari</div>';
  if (denda > 0) { cetak += '<div style="font-size:12px">DENDA          : ' + rupiah(denda) + '</div>'; }
  cetak += '<div class="garis"></div>';
  cetak += '<div class="tengah" style="font-size:11px">Terima kasih - bukti transaksi resmi perpustakaan sekolah</div>';
  document.getElementById('struk-cetak').innerHTML = cetak;

  bukaModal('modal-struk');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Inisialisasi ---------- */
initTabel({ tabel: '#tabel-aktif', cari: '#cari-aktif', perHalaman: [10, 25, 50, 0], awal: 10 });
renderSemua();
</script>

<?php require '_footer.php'; ?>
