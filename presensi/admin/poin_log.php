<?php
/* ============================================================
 * E-PRESENSI - admin/poin_log.php
 * PENCATATAN POIN KEDISIPLINAN VIA SCAN KARTU:
 *   - Input kode kartu besar (alat scan USB hidScanner / tombol
 *     Cari) -> fetch api/lookup.php -> kartu siswa berisi nama,
 *     kelas, poin pelanggaran & prestasi, badge antrean BK
 *   - Form catat: aturan (optgroup Pelanggaran/Prestasi yang
 *     aktif) + keterangan -> POST aksi=catat:
 *       INSERT presensi_poin (poin aturan, tanggal, jam,
 *       admin_id) + UPDATE akumulasi poin users
 *   - EARLY WARNING: pelanggaran yang membuat total <= ew_sp1
 *     (atau ew_sp2) & belum ter-flag -> counseling_flag=1 +
 *     pesan SP1 / SP2 pada flash
 *   - DataTable riwayat presensi_poin JOIN users JOIN aturan
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'catat') {
        $user_id    = (int) (isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $aturan_id  = (int) (isset($_POST['aturan_id']) ? $_POST['aturan_id'] : 0);
        $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
        $kode       = isset($_POST['kode']) ? trim($_POST['kode']) : '';

        $tautan = 'poin_log.php' . ($kode !== '' ? '?kode=' . urlencode($kode) : '');

        if ($user_id <= 0 || $aturan_id <= 0) {
            flash_err('Pilih siswa (scan kartu) dan aturan poin terlebih dahulu.');
            header('Location: ' . $tautan); exit;
        }

        /* Data aturan */
        $stmt = mysqli_prepare($koneksi, "SELECT jenis, nama, poin FROM presensi_aturan WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $aturan_id);
        mysqli_stmt_execute($stmt);
        $aturan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$aturan) {
            flash_err('Aturan poin tidak ditemukan.');
            header('Location: ' . $tautan); exit;
        }

        /* Data siswa */
        $stmt = mysqli_prepare($koneksi,
            "SELECT nama, poin_pelanggaran, poin_prestasi, counseling_flag FROM users WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
        mysqli_stmt_execute($stmt);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$siswa) {
            flash_err('Siswa tidak ditemukan.');
            header('Location: ' . $tautan); exit;
        }

        $poin = (int) $aturan['poin'];
        $catatanNull = ($keterangan !== '') ? $keterangan : null;

        /* 1. Catat ke presensi_poin */
        $ins = mysqli_prepare($koneksi,
            "INSERT INTO presensi_poin (user_id, aturan_id, poin, tanggal, jam, catatan, admin_id)
             VALUES (?, ?, ?, CURDATE(), CURRENT_TIME, ?, ?)");
        mysqli_stmt_bind_param($ins, 'iiisi', $user_id, $aturan_id, $poin, $catatanNull, $admin_id);
        mysqli_stmt_execute($ins);

        /* 2. Akumulasi poin pada users */
        if ($aturan['jenis'] === 'Pelanggaran') {
            $upd = mysqli_prepare($koneksi,
                "UPDATE users SET poin_pelanggaran = poin_pelanggaran + ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'ii', $poin, $user_id);
            mysqli_stmt_execute($upd);
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE users SET poin_prestasi = poin_prestasi + ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'ii', $poin, $user_id);
            mysqli_stmt_execute($upd);
        }

        /* 3. Baca total poin terbaru untuk EARLY WARNING */
        $stmt = mysqli_prepare($koneksi,
            "SELECT poin_pelanggaran, poin_prestasi, counseling_flag FROM users WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
        mysqli_stmt_execute($stmt);
        $baru = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        $pesan = 'Poin <b>' . ($poin > 0 ? '+' . $poin : (string) $poin) . '</b> (' . e($aturan['nama']) . ') tercatat untuk <b>' . e($siswa['nama']) . '</b>. Total pelanggaran: <b>' . (int) $baru['poin_pelanggaran'] . '</b>, prestasi: <b>+' . (int) $baru['poin_prestasi'] . '</b>.';

        if ($aturan['jenis'] === 'Pelanggaran') {
            $sp1 = (int) get_setting('ew_sp1', '-25');
            $sp2 = (int) get_setting('ew_sp2', '-50');
            $flagSekarang = (int) $baru['counseling_flag'];
            $totalBaru    = (int) $baru['poin_pelanggaran'];

            if ($flagSekarang === 0 && $totalBaru <= $sp2) {
                mysqli_query($koneksi, "UPDATE users SET counseling_flag = 1 WHERE id = " . $user_id);
                $pesan .= ' <b>PERHATIAN: siswa masuk antrean BK (SP2, total &le; ' . $sp2 . '). Segera koordinasikan dengan Guru BK.</b>';
            } elseif ($flagSekarang === 0 && $totalBaru <= $sp1) {
                mysqli_query($koneksi, "UPDATE users SET counseling_flag = 1 WHERE id = " . $user_id);
                $pesan .= ' <b>PERHATIAN: siswa masuk antrean BK (SP1, total &le; ' . $sp1 . ').</b>';
            }

            /* 4. WA OTOMATIS saat poin melewati ambang:
                  - mendekati ambang BK  -> WA Wali Kelas (pembinaan awal)
                  - mencapai ambang SP1  -> WA Guru BK + siswa + orang tua
                    (pemberitahuan; orang tua TIDAK diminta datang)
                  - mencapai ambang SP2  -> WA ulang ke BK + orang tua
                  Keputusan pemanggilan orang tua ada di aplikasi BK & UKS
                  (menu Panggilan Orang Tua). */
            $wa_info = poin_proses_wa_ambang($user_id, $totalBaru);
            if (count($wa_info) > 0) {
                $pesan .= '<br>' . implode('<br>', $wa_info);
            }
        }

        flash_ok($pesan);
        header('Location: ' . $tautan); exit;
    }

    header('Location: poin_log.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
/* Aturan aktif untuk dropdown (dikelompokkan per jenis) */
$aturan_pelanggaran = array();
$aturan_prestasi    = array();
$res = mysqli_query($koneksi,
    "SELECT id, jenis, nama, poin FROM presensi_aturan WHERE aktif = 1 ORDER BY poin ASC, nama ASC");
while ($r = mysqli_fetch_assoc($res)) {
    if ($r['jenis'] === 'Pelanggaran') { $aturan_pelanggaran[] = $r; }
    else { $aturan_prestasi[] = $r; }
}

/* Riwayat pencatatan poin */
$riwayat = array();
$res = mysqli_query($koneksi,
    "SELECT pp.id, pp.tanggal, pp.jam, pp.poin, pp.catatan,
            u.nama, u.identitas, k.nama AS kelas_nama,
            a.nama AS aturan_nama, a.jenis,
            ad.nama AS petugas
     FROM presensi_poin pp
     JOIN users u ON u.id = pp.user_id
     JOIN presensi_aturan a ON a.id = pp.aturan_id
     LEFT JOIN kelas k ON k.id = u.kelas_id
     LEFT JOIN admins ad ON ad.id = pp.admin_id
     ORDER BY pp.tanggal DESC, pp.id DESC
     LIMIT 300");
while ($r = mysqli_fetch_assoc($res)) { $riwayat[] = $r; }

$kode_awal = isset($_GET['kode']) ? trim($_GET['kode']) : '';

$aktif    = 'poinlog';
$judul    = 'Pencatatan Poin (Scan)';
$subjudul = 'Tembak kartu siswa lalu catat pelanggaran / prestasi - early warning BK otomatis';
require_once '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-5 gap-5">

  <!-- ---------- PANEL SCAN / CARI KODE ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-3">
      <i data-lucide="scan-line" class="w-5 h-5 text-emerald-600"></i> Scan / Cari Kartu
    </h2>

    <form onsubmit="event.preventDefault(); cariDariInput();">
      <label class="lbl">Kode Kartu (barcode)</label>
      <div class="flex gap-2">
        <div class="relative flex-1">
          <i data-lucide="scan-line" class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-emerald-500"></i>
          <input id="input-kode" type="text" autocomplete="off" value="<?php echo e($kode_awal); ?>"
                 placeholder="tembak alat scan / ketik NISN atau nama siswa lalu Enter..."
                 class="inp !h-14 !text-base pl-12 placeholder-slate-400 font-bold tracking-wider">
        </div>
        <button type="submit" class="h-14 px-5 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
          <i data-lucide="search" class="w-4 h-4"></i> Cari
        </button>
      </div>
      <!-- Daftar saran siswa (saat mengetik NAMA tanpa kartu) -->
      <div id="daftar-kandidat" class="hidden mt-2 rounded-xl overflow-hidden border border-slate-200 bg-white shadow-sm"></div>
      <p class="text-[10px] text-slate-400 mt-2">Alat scan USB terdeteksi otomatis di halaman ini (mode keyboard + Enter), termasuk saat fokus berada di kolom lain. Siswa tidak bawa kartu? ketik <b>NISN / kode kartu / nama siswa</b> lalu pilih dari daftar saran.</p>
    </form>

    <!-- Kartu siswa hasil lookup -->
    <div id="kartu-siswa" class="hidden mt-4 rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4">
      <div class="flex items-center gap-3">
        <div id="ks-foto" class="w-14 h-14 rounded-full overflow-hidden ring-2 ring-white shadow flex items-center justify-center text-lg font-extrabold text-white shrink-0" style="background: linear-gradient(180deg, #34d399, #059669);">-</div>
        <div class="min-w-0">
          <p id="ks-nama" class="text-sm font-extrabold text-slate-800 leading-tight truncate">-</p>
          <p id="ks-sub" class="text-[11px] font-bold text-slate-500 truncate">-</p>
          <p id="ks-kode" class="text-[10px] font-bold text-emerald-700 tracking-wider mt-0.5">-</p>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2 mt-3" id="ks-badges">
        <span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10">Pelanggaran <b id="ks-pelanggaran" class="ml-1">0</b></span>
        <span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10">Prestasi <b id="ks-prestasi" class="ml-1">+0</b></span>
        <span id="ks-flag-bk" class="hidden badge border-rose-300 text-rose-600 bg-rose-50"><span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>Di Antrean BK</span>
      </div>
    </div>

    <!-- Pesan gagal lookup -->
    <div id="kartu-gagal" class="hidden mt-4 rounded-2xl border border-rose-200 bg-rose-50 p-4 flex items-center gap-3">
      <i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600 shrink-0"></i>
      <p id="kartu-gagal-pesan" class="text-xs font-bold text-rose-700">Kartu tidak dikenali.</p>
    </div>
  </div>

  <!-- ---------- FORM CATAT POIN ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-3">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-3">
      <i data-lucide="list-checks" class="w-5 h-5 text-pink-600"></i> Catat Poin
    </h2>

    <form method="POST" action="poin_log.php" autocomplete="off" id="form-catat">
      <input type="hidden" name="aksi" value="catat">
      <input type="hidden" name="user_id" id="catat-user" value="0">
      <input type="hidden" name="kode" id="catat-kode" value="">

      <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 mb-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Siswa Terpilih</p>
        <p id="catat-nama" class="text-sm font-extrabold text-slate-800">- scan kartu terlebih dahulu -</p>
      </div>

      <div>
        <label class="lbl">Aturan Poin *</label>
        <select name="aturan_id" id="catat-aturan" class="inp" required <?php echo (count($aturan_pelanggaran) + count($aturan_prestasi) === 0) ? 'disabled' : ''; ?>>
          <option value="">- pilih aturan -</option>
          <?php if (count($aturan_pelanggaran) > 0): ?>
          <optgroup label="Pelanggaran (poin minus)">
            <?php foreach ($aturan_pelanggaran as $a): ?>
            <option value="<?php echo (int) $a['id']; ?>"><?php echo e($a['nama']); ?> (<?php echo (int) $a['poin']; ?>)</option>
            <?php endforeach; ?>
          </optgroup>
          <?php endif; ?>
          <?php if (count($aturan_prestasi) > 0): ?>
          <optgroup label="Prestasi (poin plus)">
            <?php foreach ($aturan_prestasi as $a): ?>
            <option value="<?php echo (int) $a['id']; ?>"><?php echo e($a['nama']); ?> (+<?php echo (int) $a['poin']; ?>)</option>
            <?php endforeach; ?>
          </optgroup>
          <?php endif; ?>
        </select>
      </div>
      <div class="mt-3">
        <label class="lbl">Keterangan / Kronologi</label>
        <textarea name="keterangan" rows="3" class="inp" placeholder="mis. terlambat 20 menit karena kendaraan rusak"></textarea>
      </div>

      <button type="submit" id="btn-simpan-poin" class="w-full h-12 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2 mt-4">
        <i data-lucide="save" class="w-4 h-4"></i> SIMPAN CATATAN POIN
      </button>
      <p class="text-[10px] text-slate-400 mt-2">
        Pelanggaran yang membuat total poin mencapai ambang SP1 / SP2 otomatis memasukkan siswa ke antrean BK (badge <b>Di Antrean BK</b>).
      </p>
    </form>
  </div>
</div>

<!-- ---------- RIWAYAT PENCATATAN POIN ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="history" class="w-5 h-5 text-pink-600"></i> Riwayat Pencatatan Poin
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($riwayat); ?> catatan</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-poin" type="text" placeholder="Cari nama / aturan / catatan..."
             class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-pink-400/60 transition-all" />
    </div>
    <div class="w-full sm:w-auto">
      <?php tombol_laporan_format('laporan.php?jenis=poin&dari=' . date('Y-m-01') . '&sampai=' . date('Y-m-t'), 'Cetak Laporan Poin'); ?>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[900px]" id="tabel-poin">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tanggal</th>
          <th class="px-3 py-3 font-extrabold">Jam</th>
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Aturan</th>
          <th class="px-3 py-3 font-extrabold">Jenis</th>
          <th class="px-3 py-3 font-extrabold">Poin</th>
          <th class="px-3 py-3 font-extrabold">Catatan</th>
          <th class="px-3 py-3 font-extrabold">Petugas</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($riwayat) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Belum ada catatan poin.</td></tr>
        <?php endif; ?>
        <?php foreach ($riwayat as $r): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-700 whitespace-nowrap" data-nilai="<?php echo e($r['tanggal']); ?>"><?php echo e(tgl_id($r['tanggal'], false)); ?></td>
          <td class="px-3 py-3 font-bold text-slate-500" data-nilai="<?php echo e(substr((string) $r['jam'], 0, 5)); ?>"><?php echo e(substr((string) $r['jam'], 0, 5)); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($r['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e(($r['kelas_nama'] !== null && $r['kelas_nama'] !== '') ? $r['kelas_nama'] : (string) $r['identitas']); ?></p>
          </td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo e($r['aturan_nama']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($r['jenis']); ?>"><?php
            echo ($r['jenis'] === 'Pelanggaran') ? badge_pill('Pelanggaran', 'rose') : badge_pill('Prestasi', 'emerald');
          ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $r['poin']; ?>">
            <?php if ((int) $r['poin'] < 0): ?>
            <span class="text-sm font-extrabold text-rose-600"><?php echo (int) $r['poin']; ?></span>
            <?php else: ?>
            <span class="text-sm font-extrabold text-emerald-600">+<?php echo (int) $r['poin']; ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 text-xs text-slate-500 max-w-[220px] truncate"><?php echo e((string) $r['catatan'] !== '' ? $r['catatan'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-500"><?php echo ($r['petugas'] !== null && $r['petugas'] !== '') ? e($r['petugas']) : '-'; ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-poin',
  cari: '#cari-poin',
  kolomNoSort: [],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

function inisial(nama) {
  var bagian = String(nama || '?').trim().split(/\s+/);
  var a = bagian.length > 0 ? bagian[0].charAt(0) : '?';
  var b = bagian.length > 1 ? bagian[1].charAt(0) : '';
  return (a + b).toUpperCase();
}

/* ============================================================
 * LOOKUP siswa berdasar kode kartu (api/lookup.php)
 * ============================================================ */
function tampilKartu(w) {
  document.getElementById('kartu-gagal').classList.add('hidden');
  document.getElementById('kartu-siswa').classList.remove('hidden');

  var fotoEl = document.getElementById('ks-foto');
  if (w.foto) {
    fotoEl.innerHTML = '<img src="../' + w.foto + '" alt="foto" class="w-full h-full object-cover">';
  } else {
    fotoEl.innerHTML = inisial(w.nama);
  }
  document.getElementById('ks-nama').textContent    = w.nama || '-';
  document.getElementById('ks-sub').textContent     = w.sub || '-';
  document.getElementById('ks-kode').textContent    = w.kode_kartu || '-';
  document.getElementById('ks-pelanggaran').textContent = w.poin_pelanggaran || 0;
  document.getElementById('ks-prestasi').textContent    = '+' + (w.poin_prestasi || 0);
  document.getElementById('ks-flag-bk').classList.toggle('hidden', !(w.counseling_flag === 1));

  /* Isi form catat */
  document.getElementById('catat-user').value = w.id;
  document.getElementById('catat-kode').value = w.kode_kartu || '';
  document.getElementById('catat-nama').textContent = (w.nama || '-') + (w.sub ? ' - ' + w.sub : '');
  document.getElementById('btn-simpan-poin').disabled = false;

  beep('klik');
  if (window.lucide) { lucide.createIcons(); }
}

function tampilGagal(pesan) {
  document.getElementById('kartu-siswa').classList.add('hidden');
  document.getElementById('kartu-gagal').classList.remove('hidden');
  document.getElementById('kartu-gagal-pesan').textContent = pesan || 'Kartu tidak dikenali.';
  document.getElementById('catat-user').value = '0';
  document.getElementById('catat-kode').value = '';
  document.getElementById('catat-nama').textContent = '- scan kartu terlebih dahulu -';
  beep('salah');
  if (window.lucide) { lucide.createIcons(); }
}

var sedangCari = false;
function cariKode(kode) {
  kode = String(kode || '').trim();
  if (kode === '' || sedangCari) { return; }
  sedangCari = true;

  fetch('../api/lookup.php?kode=' + encodeURIComponent(kode))
    .then(function (res) { return res.json(); })
    .then(function (d) {
      if (d.ok && d.banyak && d.kandidat && d.kandidat.length > 0) {
        /* Beberapa siswa cocok -> pilih dari daftar saran */
        tampilGagal('Ditemukan ' + d.kandidat.length + ' siswa dengan nama mirip. Pilih salah satu di daftar di bawah kolom ketik:');
        tampilkanKandidat(d.kandidat, 'Pilih siswa yang dimaksud:');
      } else if (d.ok) {
        sembunyikanKandidat();
        tampilKartu(d);
      } else {
        tampilGagal(d.pesan || 'Kartu tidak dikenali.');
      }
    })
    .catch(function () {
      tampilGagal('Tidak dapat menghubungi server. Cek koneksi.');
    })
    .then(function () { sedangCari = false; });
}

function cariDariInput() {
  var input = document.getElementById('input-kode');
  var kode = String(input.value || '').trim();
  if (kode === '') { pesanToast('Masukkan kode kartu / NISN / nama siswa terlebih dahulu.', 'salah'); return; }
  cariKode(kode);
}

/* ============================================================
 * SISWA TIDAK BAWA KARTU -> KETIK NAMA (daftar saran saat mengetik)
 * ============================================================ */
var kandidatCache = [];

function sembunyikanKandidat() {
  var el = document.getElementById('daftar-kandidat');
  if (el) { el.classList.add('hidden'); el.innerHTML = ''; }
  kandidatCache = [];
}

function barisKandidat(k) {
  var foto = k.foto
    ? '<img src="../' + k.foto + '" alt="" class="w-10 h-10 rounded-full object-cover ring-2 ring-white shadow shrink-0">'
    : '<span class="w-10 h-10 rounded-full text-xs font-extrabold text-white flex items-center justify-center shrink-0" style="background: linear-gradient(180deg,#34d399,#059669)">' + inisial(k.nama) + '</span>';
  var nis = k.identitas ? ' &middot; NISN/NIS ' + k.identitas : '';
  return '<button type="button" onclick="pilihKandidat(' + k.id + ')" class="w-full text-left px-3 py-2.5 flex items-center gap-3 hover:bg-emerald-50 transition border-b border-slate-100 last:border-0">'
    + foto
    + '<span class="min-w-0 flex-1">'
      + '<span class="block text-xs font-extrabold text-slate-800 truncate">' + (k.nama || '-') + '</span>'
      + '<span class="block text-[10px] font-semibold text-slate-400 truncate">' + (k.sub || '-') + nis + ' &middot; ' + (k.kode_kartu || '-') + '</span>'
    + '</span>'
    + '<span class="text-[10px] font-extrabold text-rose-500 shrink-0">' + (k.poin_pelanggaran || 0) + '</span>'
    + '<i data-lucide="corner-down-right" class="w-3.5 h-3.5 text-emerald-400 shrink-0"></i>'
  + '</button>';
}

function tampilkanKandidat(daftar, pesanAtas) {
  var el = document.getElementById('daftar-kandidat');
  if (!el) { return; }
  kandidatCache = daftar || [];
  if (!kandidatCache.length) { sembunyikanKandidat(); return; }
  var html = pesanAtas
    ? '<p class="px-3 py-2 text-[10px] font-extrabold text-amber-700 bg-amber-50 border-b border-amber-200">' + pesanAtas + '</p>' : '';
  for (var i = 0; i < kandidatCache.length; i++) { html += barisKandidat(kandidatCache[i]); }
  el.innerHTML = html;
  el.classList.remove('hidden');
  if (window.lucide) { lucide.createIcons(); }
}

function pilihKandidat(id) {
  for (var i = 0; i < kandidatCache.length; i++) {
    if (Number(kandidatCache[i].id) === Number(id)) {
      var k = kandidatCache[i];
      sembunyikanKandidat();
      document.getElementById('input-kode').value = k.kode_kartu || k.identitas || k.nama;
      tampilKartu(k);
      return;
    }
  }
}

/* Saran LANGSUNG saat mengetik (debounce 350 ms) */
var pewaktuSaran = null;
(function () {
  var input = document.getElementById('input-kode');
  if (!input) { return; }
  input.addEventListener('input', function () {
    var q = String(input.value || '').trim();
    if (pewaktuSaran) { clearTimeout(pewaktuSaran); pewaktuSaran = null; }
    if (q.length < 3) { sembunyikanKandidat(); return; }
    pewaktuSaran = setTimeout(function () {
      fetch('../api/lookup.php?nama=' + encodeURIComponent(q))
        .then(function (res) { return res.json(); })
        .then(function (d) {
          if (d && d.ok && d.banyak && d.kandidat && d.kandidat.length > 0) {
            tampilkanKandidat(d.kandidat, '');
          } else {
            sembunyikanKandidat();
          }
        })
        .catch(function () { /* diam: saran tidak wajib */ });
    }, 350);
  });
  input.addEventListener('blur', function () {
    setTimeout(sembunyikanKandidat, 250); /* tunggu klik kandidat */
  });
})();

/* Alat scan USB: ketik cepat + Enter, terdeteksi global */
hidScanner(function (kode) {
  document.getElementById('input-kode').value = kode;
  cariKode(kode);
});

/* Auto-cari bila dibuka dengan ?kode=... (setelah POST-Redirect-GET) */
(function () {
  var awal = '<?php echo e($kode_awal); ?>';
  if (awal !== '') { cariKode(awal); }
})();
</script>

<?php require_once '_footer.php'; ?>
