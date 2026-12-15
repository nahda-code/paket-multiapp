<?php
/* ============================================================
 * LAPOR KEJADIAN SISWA - admin/lapor_kejadian.php
 * MINI-APLIKASI LAPOR KEJADIAN (menu cepat di PORTAL):
 *   Dibuka untuk SEMUA akun warga sekolah (admin, guru, staff,
 *   waka, pustakawan, BK, UKS, dll.) KECUALI siswa - siswa tidak
 *   dapat membuat laporan untuk dirinya / temannya.
 *   - Scan kartu pelajar (alat scan USB / ketik kode) lalu
 *     memilih jenis kejadian: pelanggaran (poin minus) atau
 *     prestasi (poin plus) dari daftar aturan yang aktif.
 *   - TANGGAL KEJADIAN dicatat sistem: bawaan HARI INI (WIB),
 *     bisa dimundur maksimal 30 hari untuk laporan menyusul.
 *   - Simpan: INSERT presensi_poin (poin aturan, tanggal, jam,
 *     admin_id = pelapor) + UPDATE akumulasi poin users.
 *   - Early warning BK otomatis (ambang SP1/SP2) + WA ambang
 *     ke wali kelas / BK / orang tua (fungsi bersama koneksi).
 *   - Riwayat laporan: semua pelapor bisa dibaca (transparan),
 *     dengan filter cepat "hanya laporan saya" (GET ?milikku=1).
 * Halaman ini sengaja dibuat sederhana dan ringan agar laporan
 * selesai dalam <30 detik langsung dari portal.
 * ============================================================ */
require_once '_init.php';

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'lapor') {
        $user_id    = (int) (isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $aturan_id  = (int) (isset($_POST['aturan_id']) ? $_POST['aturan_id'] : 0);
        $tanggal    = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        $keterangan = isset($_POST['keterangan']) ? trim((string) $_POST['keterangan']) : '';
        $kode       = isset($_POST['kode']) ? trim((string) $_POST['kode']) : '';

        $tautan = 'lapor_kejadian.php' . ($kode !== '' ? '?kode=' . urlencode($kode) : '');

        if ($user_id <= 0 || $aturan_id <= 0) {
            flash_err('Scan kartu siswa dan pilih jenis kejadian terlebih dahulu.');
            header('Location: ' . $tautan); exit;
        }

        /* Validasi tanggal kejadian: default hari ini, boleh mundur
           maksimal 30 hari, TIDAK boleh di masa depan. */
        if ($tanggal === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }
        $ts_pilih = strtotime($tanggal);
        $ts_hari  = strtotime(date('Y-m-d'));
        $ts_batas = strtotime('-30 days', $ts_hari);
        if ($ts_pilih === false || $ts_pilih > $ts_hari) {
            flash_err('Tanggal kejadian tidak boleh di masa depan.');
            header('Location: ' . $tautan); exit;
        }
        if ($ts_pilih < $ts_batas) {
            flash_err('Tanggal kejadian terlalu lama (maksimal mundur 30 hari). Gunakan menu Pencatatan Poin di aplikasi E-Presensi untuk koreksi data lama.');
            header('Location: ' . $tautan); exit;
        }

        /* Data aturan (harus aktif) */
        $stmt = mysqli_prepare($koneksi,
            "SELECT jenis, nama, poin FROM presensi_aturan WHERE id = ? AND aktif = 1 LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $aturan_id);
        mysqli_stmt_execute($stmt);
        $aturan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$aturan) {
            flash_err('Jenis kejadian tidak ditemukan / tidak aktif.');
            header('Location: ' . $tautan); exit;
        }

        /* Data siswa: laporan kejadian hanya untuk SISWA */
        $stmt = mysqli_prepare($koneksi,
            "SELECT nama, jenis, poin_pelanggaran, poin_prestasi, counseling_flag
             FROM users WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
        mysqli_stmt_execute($stmt);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$siswa) {
            flash_err('Kartu tidak dikenali sebagai siswa.');
            header('Location: ' . $tautan); exit;
        }
        if ($siswa['jenis'] !== 'Siswa') {
            flash_err('Laporan kejadian hanya untuk <b>siswa</b>. Kartu tersebut milik ' . e($siswa['nama']) . ' (' . e($siswa['jenis']) . ').');
            header('Location: ' . $tautan); exit;
        }

        $poin = (int) $aturan['poin'];
        $catatanNull = ($keterangan !== '') ? $keterangan : null;
        $pelaporNull = ($admin_id > 0) ? $admin_id : null;

        /* 1. Catat ke presensi_poin (tanggal = tanggal kejadian) */
        $ins = mysqli_prepare($koneksi,
            "INSERT INTO presensi_poin (user_id, aturan_id, poin, tanggal, jam, catatan, admin_id)
             VALUES (?, ?, ?, ?, CURRENT_TIME, ?, ?)");
        mysqli_stmt_bind_param($ins, 'iiissi', $user_id, $aturan_id, $poin, $tanggal, $catatanNull, $pelaporNull);
        mysqli_stmt_execute($ins);

        /* 2. Akumulasi poin pada users */
        if ($aturan['jenis'] === 'Pelanggaran') {
            $upd = mysqli_prepare($koneksi,
                "UPDATE users SET poin_pelanggaran = poin_pelanggaran + ? WHERE id = ?");
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE users SET poin_prestasi = poin_prestasi + ? WHERE id = ?");
        }
        mysqli_stmt_bind_param($upd, 'ii', $poin, $user_id);
        mysqli_stmt_execute($upd);

        /* 3. Baca total poin terbaru untuk EARLY WARNING */
        $stmt = mysqli_prepare($koneksi,
            "SELECT poin_pelanggaran, poin_prestasi, counseling_flag FROM users WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
        mysqli_stmt_execute($stmt);
        $baru = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        $pesan = 'Laporan tersimpan: <b>' . e($aturan['nama']) . '</b> (' . ($poin > 0 ? '+' . $poin : (string) $poin)
               . ') untuk <b>' . e($siswa['nama']) . '</b> pada <b>' . e(tgl_id($tanggal)) . '</b>.'
               . ' Total pelanggaran: <b>' . (int) $baru['poin_pelanggaran'] . '</b>, prestasi: <b>+' . (int) $baru['poin_prestasi'] . '</b>.';

        if ($aturan['jenis'] === 'Pelanggaran') {
            $sp1 = (int) get_setting('ew_sp1', '-25');
            $sp2 = (int) get_setting('ew_sp2', '-50');
            $flagSekarang = (int) $baru['counseling_flag'];
            $totalBaru    = (int) $baru['poin_pelanggaran'];

            if ($flagSekarang === 0 && ($totalBaru <= $sp2 || $totalBaru <= $sp1)) {
                mysqli_query($koneksi, "UPDATE users SET counseling_flag = 1 WHERE id = " . $user_id);
                if ($totalBaru <= $sp2) {
                    $pesan .= ' <b>PERHATIAN: siswa masuk antrean BK (SP2, total &le; ' . $sp2 . '). Segera koordinasikan dengan Guru BK.</b>';
                } else {
                    $pesan .= ' <b>PERHATIAN: siswa masuk antrean BK (SP1, total &le; ' . $sp1 . ').</b>';
                }
            }

            /* 4. WA otomatis saat melewati ambang (wali kelas / BK / ortu) */
            $wa_info = poin_proses_wa_ambang($user_id, $totalBaru);
            if (count($wa_info) > 0) {
                $pesan .= '<br>' . implode('<br>', $wa_info);
            }
        }

        flash_ok($pesan);
        header('Location: lapor_kejadian.php'); exit;
    }

    header('Location: lapor_kejadian.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
/* Aturan aktif untuk pilihan kejadian */
$aturan_pelanggaran = array();
$aturan_prestasi    = array();
$res = mysqli_query($koneksi,
    "SELECT id, jenis, nama, poin FROM presensi_aturan WHERE aktif = 1 ORDER BY poin ASC, nama ASC");
while ($r = mysqli_fetch_assoc($res)) {
    if ($r['jenis'] === 'Pelanggaran') { $aturan_pelanggaran[] = $r; }
    else { $aturan_prestasi[] = $r; }
}

/* Riwayat laporan (semua pelapor, atau milik saya saja) */
$milikku = isset($_GET['milikku']) && $_GET['milikku'] === '1';
$riwayat = array();
$sql = "SELECT pp.id, pp.tanggal, pp.jam, pp.poin, pp.catatan, pp.admin_id,
               u.nama, u.identitas, k.nama AS kelas_nama,
               a.nama AS aturan_nama, a.jenis,
               ad.nama AS pelapor
        FROM presensi_poin pp
        JOIN users u ON u.id = pp.user_id
        JOIN presensi_aturan a ON a.id = pp.aturan_id
        LEFT JOIN kelas k ON k.id = u.kelas_id
        LEFT JOIN admins ad ON ad.id = pp.admin_id";
if ($milikku) {
    $sql .= " WHERE pp.admin_id = " . $admin_id;
}
$sql .= " ORDER BY pp.tanggal DESC, pp.id DESC LIMIT 300";
$res = mysqli_query($koneksi, $sql);
while ($r = mysqli_fetch_assoc($res)) { $riwayat[] = $r; }

$kode_awal = isset($_GET['kode']) ? trim((string) $_GET['kode']) : '';
$hari_ini  = date('Y-m-d');
$min_tgl   = date('Y-m-d', strtotime('-30 days'));

$judul    = 'Lapor Kejadian Siswa';
$subjudul = 'Scan kartu pelajar, pilih jenis kejadian, tanggal tercatat otomatis - untuk semua guru, staff, dan staf sekolah (kecuali siswa)';
require_once '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-5 gap-5">

  <!-- ---------- PANEL SCAN / CARI KARTU ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-3">
      <i data-lucide="scan-line" class="w-5 h-5 text-pink-600"></i> 1. Scan Kartu Pelajar
    </h2>

    <form onsubmit="event.preventDefault(); cariDariInput();" autocomplete="off">
      <label class="lbl">Scan Kartu / Ketik NISN / Ketik Nama Siswa</label>
      <div class="relative">
        <i data-lucide="scan-line" class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-pink-500 z-10"></i>
        <input id="input-kode" type="text" autocomplete="off" value="<?php echo e($kode_awal); ?>"
               placeholder="tembak kartu / ketik NISN / ketik nama siswa..."
               class="inp !h-14 !text-base pl-12 pr-12 placeholder-slate-400 font-bold tracking-wider">
        <i data-lucide="keyboard" class="w-4 h-4 absolute right-4 top-1/2 -translate-y-1/2 text-slate-300"></i>
      </div>

      <!-- Saran siswa (muncul saat mengetik NISN/NIS/nama) -->
      <div id="daftar-kandidat" class="hidden mt-2 rounded-xl border border-pink-200 bg-white shadow-lg overflow-hidden max-h-72 overflow-y-auto"></div>

      <button type="submit" class="w-full h-11 mt-2 btn-glossy rounded-xl text-xs font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="search" class="w-4 h-4"></i> Cari
      </button>
      <p class="text-[10px] text-slate-400 mt-2">
        <b>Alat scan USB</b> terdeteksi otomatis (mode keyboard + Enter), termasuk saat fokus berada di kolom lain.
        Siswa <b>tidak bawa kartu</b>? Ketik <b class="text-pink-600">NISN / NIS</b> atau <b class="text-pink-600">nama siswa</b> di kolom ini &mdash; daftar nama muncul saat mengetik, klik yang cocok. Tanpa alat scan bisa juga pakai kamera HP di bawah.
      </p>
    </form>

      <div class="grid grid-cols-2 gap-2 mt-3">
        <button type="button" onclick="kameraKartuMulai()" class="h-12 rounded-xl glass glass-hover text-xs font-extrabold text-slate-700 flex items-center justify-center gap-1.5">
          <i data-lucide="camera" class="w-4 h-4 text-pink-600"></i> Scan pakai HP
        </button>
        <label class="h-12 rounded-xl glass glass-hover text-xs font-extrabold text-slate-700 flex items-center justify-center gap-1.5 cursor-pointer">
          <i data-lucide="image-up" class="w-4 h-4 text-pink-600"></i> Foto &amp; Pindai
          <input type="file" accept="image/*" capture="environment" class="hidden" onchange="kameraKartuFoto(this)">
        </label>
      </div>
      <div id="panel-kamera-kartu" class="mt-3 rounded-xl border border-pink-200 bg-white/70 p-3">
        <div id="pembaca-kamera-kartu" class="rounded-lg overflow-hidden"></div>
        <p id="pesan-kamera-kartu" class="text-[11px] font-bold text-slate-500 mt-2 leading-relaxed text-center px-2">Kamera belum berjalan. Tekan <b>Scan pakai HP</b> untuk membuka kamera (butuh HTTPS/localhost), atau <b>Foto &amp; Pindai</b> - jalan di semua HP meski lewat HTTP.</p>
        <button type="button" id="btn-kamera-tutup" onclick="kameraKartuBerhenti()" class="hidden mt-2 w-full h-9 rounded-lg bg-slate-800 text-white text-[11px] font-extrabold">Tutup Kamera</button>
      </div>

    <!-- Kartu siswa hasil lookup -->
    <div id="kartu-siswa" class="hidden mt-4 rounded-2xl border border-pink-200 bg-pink-50/60 p-4">
      <div class="flex items-center gap-3">
        <div id="ks-foto" class="w-14 h-14 rounded-full overflow-hidden ring-2 ring-white shadow flex items-center justify-center text-lg font-extrabold text-white shrink-0" style="background: linear-gradient(180deg, #f472b6, #db2777);">-</div>
        <div class="min-w-0">
          <p id="ks-nama" class="text-sm font-extrabold text-slate-800 leading-tight truncate">-</p>
          <p id="ks-sub" class="text-[11px] font-bold text-slate-500 truncate">-</p>
          <p id="ks-kode" class="text-[10px] font-bold text-pink-700 tracking-wider mt-0.5">-</p>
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

  <!-- ---------- FORM LAPOR KEJADIAN ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-3">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-3">
      <i data-lucide="megaphone" class="w-5 h-5 text-amber-600"></i> 2. Isi Laporan Kejadian
    </h2>

    <form method="POST" action="lapor_kejadian.php" autocomplete="off" id="form-lapor">
      <input type="hidden" name="aksi" value="lapor">
      <input type="hidden" name="user_id" id="catat-user" value="0">
      <input type="hidden" name="kode" id="catat-kode" value="">

      <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 mb-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Siswa Terpilih</p>
        <p id="catat-nama" class="text-sm font-extrabold text-slate-800">- pilih siswa dulu (scan kartu / ketik nama) -</p>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="lbl">Tanggal Kejadian *</label>
          <input type="date" name="tanggal" id="catat-tanggal" value="<?php echo e($hari_ini); ?>" min="<?php echo e($min_tgl); ?>" max="<?php echo e($hari_ini); ?>" class="inp" required>
          <p class="text-[10px] text-slate-400 mt-1">Bawaan hari ini. Bisa dimundur maks. 30 hari.</p>
        </div>
        <div>
          <label class="lbl">Jam</label>
          <div class="inp flex items-center gap-2 !bg-slate-100 text-slate-500 font-bold text-sm" id="jam-server">
            <i data-lucide="clock" class="w-4 h-4"></i> <span id="jam-tampil">--:--</span> WIB (otomatis)
          </div>
        </div>
      </div>

      <div class="mt-3">
        <label class="lbl">Jenis Kejadian *</label>
        <select name="aturan_id" id="catat-aturan" class="inp" required <?php echo (count($aturan_pelanggaran) + count($aturan_prestasi) === 0) ? 'disabled' : ''; ?>>
          <option value="">- pilih jenis kejadian -</option>
          <?php if (count($aturan_pelanggaran) > 0): ?>
          <optgroup label="Pelanggaran (mengurangi poin)">
            <?php foreach ($aturan_pelanggaran as $a): ?>
            <option value="<?php echo (int) $a['id']; ?>"><?php echo e($a['nama']); ?> (<?php echo (int) $a['poin']; ?>)</option>
            <?php endforeach; ?>
          </optgroup>
          <?php endif; ?>
          <?php if (count($aturan_prestasi) > 0): ?>
          <optgroup label="Prestasi / Keputusan Baik (menambah poin)">
            <?php foreach ($aturan_prestasi as $a): ?>
            <option value="<?php echo (int) $a['id']; ?>"><?php echo e($a['nama']); ?> (+<?php echo (int) $a['poin']; ?>)</option>
            <?php endforeach; ?>
          </optgroup>
          <?php endif; ?>
        </select>
        <p class="text-[10px] text-slate-400 mt-1">Daftar kejadian dikelola admin di aplikasi <b>E-Presensi</b> &rarr; menu <b>Aturan Poin</b>.</p>
      </div>

      <div class="mt-3">
        <label class="lbl">Keterangan / Kronologi</label>
        <textarea name="keterangan" rows="3" class="inp" placeholder="mis. datang terlambat 20 menit karena ban pecah di Jl. Ahmad Yani"></textarea>
      </div>

      <button type="submit" id="btn-simpan-lapor" class="w-full h-12 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2 mt-4" disabled>
        <i data-lucide="send" class="w-4 h-4"></i> LAPORKAN KEJADIAN
      </button>
      <p class="text-[10px] text-slate-400 mt-2">
        Pelanggaran yang membuat total poin mencapai ambang SP1 / SP2 otomatis memasukkan siswa ke antrean BK dan mengirim WhatsApp (bila gateway aktif).
      </p>
    </form>
  </div>
</div>

<!-- ---------- RIWAYAT LAPORAN ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="history" class="w-5 h-5 text-amber-600"></i> Riwayat Laporan Kejadian
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($riwayat); ?> laporan</span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <a href="lapor_kejadian.php" class="h-10 px-3.5 rounded-xl text-[11px] font-extrabold flex items-center gap-1.5 transition <?php echo !$milikku ? 'bg-amber-500/15 border border-amber-400/40 text-amber-700' : 'bg-slate-50 border border-slate-200 text-slate-500 hover:bg-slate-100'; ?>">
        <i data-lucide="users" class="w-3.5 h-3.5"></i> Semua Pelapor
      </a>
      <a href="lapor_kejadian.php?milikku=1" class="h-10 px-3.5 rounded-xl text-[11px] font-extrabold flex items-center gap-1.5 transition <?php echo $milikku ? 'bg-amber-500/15 border border-amber-400/40 text-amber-700' : 'bg-slate-50 border border-slate-200 text-slate-500 hover:bg-slate-100'; ?>">
        <i data-lucide="user" class="w-3.5 h-3.5"></i> Laporan Saya
      </a>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-lapor" type="text" placeholder="Cari nama / kejadian..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-amber-400/60 transition-all" />
      </div>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[900px]" id="tabel-lapor">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tanggal Kejadian</th>
          <th class="px-3 py-3 font-extrabold">Jam</th>
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Kejadian</th>
          <th class="px-3 py-3 font-extrabold">Jenis</th>
          <th class="px-3 py-3 font-extrabold">Poin</th>
          <th class="px-3 py-3 font-extrabold">Keterangan</th>
          <th class="px-3 py-3 font-extrabold">Pelapor</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($riwayat) === 0): ?>
        <tr><td colspan="8" class="px-3 py-8 text-center text-slate-400">Belum ada laporan kejadian.</td></tr>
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
          <td class="px-3 py-3 text-xs font-semibold text-slate-500"><?php echo ($r['pelapor'] !== null && $r['pelapor'] !== '') ? e($r['pelapor']) : '-'; ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="../assets/html5-qrcode.min.js"></script>
<script>if (typeof Html5Qrcode === 'undefined') { document.write('<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"><\/script>'); }</script>
<script src="../assets/kamera_kartu.js"></script>
<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-lapor',
  cari: '#cari-lapor',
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

/* Jam WIB berjalan (tampilan saja; jam disimpan server CURRENT_TIME) */
(function () {
  function perbaruiJam() {
    var d = new Date();
    var t = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    var el = document.getElementById('jam-tampil');
    if (el) { el.textContent = t; }
  }
  perbaruiJam();
  setInterval(perbaruiJam, 15000);
})();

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

  /* Isi form laporan */
  document.getElementById('catat-user').value = w.id;
  document.getElementById('catat-kode').value = w.kode_kartu || '';
  document.getElementById('catat-nama').textContent = (w.nama || '-') + (w.sub ? ' - ' + w.sub : '');
  document.getElementById('btn-simpan-lapor').disabled = false;

  beep('klik');
  if (window.lucide) { lucide.createIcons(); }
}

function tampilGagal(pesan) {
  document.getElementById('kartu-siswa').classList.add('hidden');
  document.getElementById('kartu-gagal').classList.remove('hidden');
  document.getElementById('kartu-gagal-pesan').textContent = pesan || 'Kartu tidak dikenali.';
  document.getElementById('catat-user').value = '0';
  document.getElementById('catat-kode').value = '';
  document.getElementById('catat-nama').textContent = '- pilih siswa terlebih dahulu -';
  document.getElementById('btn-simpan-lapor').disabled = true;
  beep('salah');
  if (window.lucide) { lucide.createIcons(); }
}

/* ============================================================
 * SISWA TIDAK BAWA KARTU -> KETIK NAMA / NISN
 * Saran muncul saat mengetik; bila pencarian menghasilkan
 * beberapa siswa, pelapor memilih dari daftar kandidat.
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
    : '<span class="w-10 h-10 rounded-full text-xs font-extrabold text-white flex items-center justify-center shrink-0" style="background: linear-gradient(180deg,#f472b6,#db2777)">' + inisial(k.nama) + '</span>';
  var nis = k.identitas ? ' &middot; NISN/NIS ' + k.identitas : '';
  return '<button type="button" onclick="pilihKandidat(' + k.id + ')" class="w-full text-left px-3 py-2.5 flex items-center gap-3 hover:bg-pink-50 transition border-b border-slate-100 last:border-0">'
    + foto
    + '<span class="min-w-0 flex-1">'
      + '<span class="block text-xs font-extrabold text-slate-800 truncate">' + (k.nama || '-') + '</span>'
      + '<span class="block text-[10px] font-semibold text-slate-400 truncate">' + (k.sub || '-') + nis + ' &middot; ' + (k.kode_kartu || '-') + '</span>'
    + '</span>'
    + '<span class="text-[10px] font-extrabold text-rose-500 shrink-0">' + (k.poin_pelanggaran || 0) + '</span>'
    + '<i data-lucide="corner-down-right" class="w-3.5 h-3.5 text-pink-400 shrink-0"></i>'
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
      document.getElementById('input-kode').value = k.kode_kartu || k.nama;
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

var sedangCari = false;
function cariKode(kode) {
  kode = String(kode || '').trim();
  if (kode === '' || sedangCari) { return; }
  sedangCari = true;

  fetch('../api/lookup.php?kode=' + encodeURIComponent(kode))
    .then(function (res) { return res.json(); })
    .then(function (d) {
      if (d.ok && d.banyak && d.kandidat && d.kandidat.length > 0) {
        /* Beberapa siswa cocok -> pilih dari daftar */
        tampilGagal('Ditemukan ' + d.kandidat.length + ' siswa dengan nama mirip. Pilih salah satu di daftar di bawah:');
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
  if (kode === '') { pesanToast('Ketik nama siswa / NISN / kode kartu terlebih dahulu.', 'salah'); return; }
  cariKode(kode);
}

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

initKameraKartu({
  area: 'pembaca-kamera-kartu', pesan: 'pesan-kamera-kartu', tutup: 'btn-kamera-tutup',
  onKode: function (kode) {
    var input = document.getElementById('input-kode');
    if (input) { input.value = kode; }
    if (typeof cariKode === 'function') { cariKode(kode); }
  }
});
</script>

<?php require_once '_footer.php'; ?>
