<?php
/* ============================================================
 * E-PRESENSI - admin/titik_absen.php
 * TITIK ABSEN GPS (GEOFENCING)  - peran: Administrator
 * ------------------------------------------------------------
 * Mencegah siswa absen dari mana saja saat aplikasi di-hosting
 * di internet: presensi hanya diterima bila perangkat berada
 * di dalam radius titik absen yang ditentukan di sini.
 *
 * Isi halaman:
 *   1. PENGATURAN GEOFENCING : geo_aktif, kebijakan tanpa GPS,
 *      batas akurasi GPS, token kios resmi + TAUTAN PEMASANGAN
 *      (buka sekali di perangkat gerbang -> localStorage).
 *   2. PETA + FORM TITIK     : peta Leaflet/OpenStreetMap (tanpa
 *      API key), klik peta untuk menentukan titik, radius diatur
 *      slider/input, tombol "Pakai Lokasi Saya" (GPS admin).
 *      Bila peta gagal termuat (offline), isikan koordinat manual.
 *   3. DAFTAR TITIK          : edit / hapus / aktifkan-nonaktifkan.
 *   4. AUDIT LOKASI          : 12 scan terakhir dengan status geo.
 *
 * Validasi saat scan dilakukan DI SERVER (api/kiosk_scan.php ->
 * geo_validasi_scan(), rumus Haversine) - angka dari browser
 * hanyalah koordinat mentah, tidak bisa mengaku "dalam radius".
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin'))) {
    flash_err('Menu Titik Absen hanya dapat diakses oleh peran <b>Administrator</b>.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Simpan titik (baru / perbarui) ---------- */
    if ($aksi === 'simpan') {
        $id    = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $nama  = trim((string) (isset($_POST['nama']) ? $_POST['nama'] : ''));
        $desk  = trim((string) (isset($_POST['deskripsi']) ? $_POST['deskripsi'] : ''));
        $lat   = isset($_POST['latitude']) ? str_replace(',', '.', trim((string) $_POST['latitude'])) : '';
        $lng   = isset($_POST['longitude']) ? str_replace(',', '.', trim((string) $_POST['longitude'])) : '';
        $rad   = (int) (isset($_POST['radius_meter']) ? $_POST['radius_meter'] : 50);
        $aktif = isset($_POST['aktif']) ? 1 : 0;

        $kesalahan = array();
        if ($nama === '')                         { $kesalahan[] = 'Nama titik wajib diisi.'; }
        if ($nama !== '' && mb_strlen($nama) > 100) { $kesalahan[] = 'Nama titik maksimal 100 karakter.'; }
        if ($desk !== '' && mb_strlen($desk) > 255) { $kesalahan[] = 'Deskripsi maksimal 255 karakter.'; }
        if (!is_numeric($lat) || (float) $lat < -90 || (float) $lat > 90) {
            $kesalahan[] = 'Latitude tidak valid (-90 s.d. 90). Klik peta atau pakai tombol Lokasi Saya.';
        }
        if (!is_numeric($lng) || (float) $lng < -180 || (float) $lng > 180) {
            $kesalahan[] = 'Longitude tidak valid (-180 s.d. 180). Klik peta atau pakai tombol Lokasi Saya.';
        }
        if ($rad < 10 || $rad > 5000) { $kesalahan[] = 'Radius harus 10 - 5000 meter.'; }

        if ($kesalahan) {
            flash_err(implode(' ', $kesalahan));
            header('Location: titik_absen.php'); exit;
        }

        /* bind_param() butuh VARIABEL (by reference) - cast disimpan
         * ke variabel dulu; menulis (float) $lat langsung di bind_param
         * memicu fatal error "cannot be passed by reference".          */
        $lat_f = (float) $lat;
        $lng_f = (float) $lng;

        if ($id > 0) {
            $stmt = mysqli_prepare($koneksi,
                "UPDATE presensi_titik
                 SET nama = ?, deskripsi = ?, latitude = ?, longitude = ?, radius_meter = ?, aktif = ?, admin_id = ?
                 WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'ssddiiii', $nama, $desk, $lat_f, $lng_f, $rad, $aktif, $admin_id, $id);
            mysqli_stmt_execute($stmt);
            flash_ok('Titik absen <b>' . e($nama) . '</b> berhasil diperbarui.');
        } else {
            $stmt = mysqli_prepare($koneksi,
                "INSERT INTO presensi_titik (nama, deskripsi, latitude, longitude, radius_meter, aktif, admin_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, 'ssddiii', $nama, $desk, $lat_f, $lng_f, $rad, $aktif, $admin_id);
            mysqli_stmt_execute($stmt);
            flash_ok('Titik absen <b>' . e($nama) . '</b> berhasil ditambahkan.');
        }
        header('Location: titik_absen.php'); exit;
    }

    /* ---------- Hapus titik ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $stmt = mysqli_prepare($koneksi, "DELETE FROM presensi_titik WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        flash_ok('Titik absen dihapus. Scan di area titik tersebut kini tidak lagi diterima.');
        header('Location: titik_absen.php'); exit;
    }

    /* ---------- Aktifkan / nonaktifkan titik ---------- */
    if ($aksi === 'status') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $stmt = mysqli_prepare($koneksi, "UPDATE presensi_titik SET aktif = 1 - aktif, admin_id = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'ii', $admin_id, $id);
        mysqli_stmt_execute($stmt);
        flash_ok('Status titik absen diubah.');
        header('Location: titik_absen.php'); exit;
    }

    /* ---------- Simpan pengaturan geofencing ---------- */
    if ($aksi === 'pengaturan') {
        $aktifBaru = isset($_POST['geo_aktif']) ? '1' : '0';
        $tanpaGps  = (isset($_POST['geo_tanpa_gps']) && $_POST['geo_tanpa_gps'] === 'terima') ? 'terima' : 'tolak';
        $akurasi   = (int) (isset($_POST['geo_akurasi_maks']) ? $_POST['geo_akurasi_maks'] : 150);
        if ($akurasi < 0 || $akurasi > 10000) { $akurasi = 150; }

        simpan_setting('geo_aktif', $aktifBaru);
        simpan_setting('geo_tanpa_gps', $tanpaGps);
        simpan_setting('geo_akurasi_maks', (string) $akurasi);

        if ($aktifBaru === '1') {
            $jumlahAktif = count(geo_daftar_titik());
            flash_ok('Geofencing <b>AKTIF</b>: presensi hanya diterima di radius titik absen.'
                . ($jumlahAktif === 0 ? ' <b>Perhatian:</b> belum ada titik aktif - sementara semua scan diterima dengan status "Tanpa Titik". Tambahkan titik sekarang.' : ' Titik aktif: ' . $jumlahAktif . '.'));
        } else {
            flash_ok('Geofencing <b>NONAKTIF</b>: presensi bisa dilakukan dari perangkat mana pun (mode lama).');
        }
        header('Location: titik_absen.php'); exit;
    }

    /* ---------- Buat token kios baru (menimpa lama) ---------- */
    if ($aksi === 'token') {
        $tokenBaru = bin2hex(random_bytes(12));
        simpan_setting('geo_token_kios', $tokenBaru);
        flash_ok('Token kios baru dibuat: <b>' . e($tokenBaru) . '</b>. Perangkat gerbang yang lama harus dipasang ulang dengan tautan baru.');
        header('Location: titik_absen.php'); exit;
    }

    header('Location: titik_absen.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$geoAktif       = geo_aktif();
$geoTanpaGps    = get_setting('geo_tanpa_gps', 'tolak');
$geoAkurasiMaks = get_setting('geo_akurasi_maks', '150');
$geoToken       = get_setting('geo_token_kios', '');

/* Tautan pemasangan kios (dibuka sekali di perangkat gerbang) */
$skema   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host    = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
$folder  = preg_replace('#/admin$#', '', rtrim(dirname($_SERVER['SCRIPT_NAME']), '/'));
$tautanKios = $skema . '://' . $host . $folder . '/index.php' . ($geoToken !== '' ? '?kios=' . $geoToken : '');

/* Daftar seluruh titik (termasuk nonaktif) */
$daftar_titik = array();
$res = mysqli_query($koneksi,
    "SELECT t.*, ad.nama AS admin_nama
     FROM presensi_titik t
     LEFT JOIN admins ad ON ad.id = t.admin_id
     ORDER BY t.nama ASC");
if ($res) { while ($r = mysqli_fetch_assoc($res)) { $daftar_titik[] = $r; } }

/* Pusat peta: titik pertama bila ada, fallback Jakarta (Monas) */
$petaAwal = array('lat' => -6.1753920, 'lng' => 106.8271530, 'zoom' => 16);
if (count($daftar_titik) > 0) {
    $petaAwal['lat'] = (float) $daftar_titik[0]['latitude'];
    $petaAwal['lng'] = (float) $daftar_titik[0]['longitude'];
}

/* Audit: 12 scan terakhir yang membawa informasi lokasi */
$audit_geo = array();
$res = mysqli_query($koneksi,
    "SELECT pl.tanggal, pl.jam_datang, pl.jam_pulang, pl.sumber,
            pl.geo_d_status, pl.geo_d_jarak, pl.geo_p_status, pl.geo_p_jarak,
            u.nama, u.identitas,
            td.nama AS titik_datang, tp.nama AS titik_pulang
     FROM presensi_log pl
     JOIN users u ON u.id = pl.user_id
     LEFT JOIN presensi_titik td ON td.id = pl.geo_d_titik_id
     LEFT JOIN presensi_titik tp ON tp.id = pl.geo_p_titik_id
     WHERE pl.geo_d_status IS NOT NULL OR pl.geo_p_status IS NOT NULL
     ORDER BY pl.id DESC
     LIMIT 12");
if ($res) { while ($r = mysqli_fetch_assoc($res)) { $audit_geo[] = $r; } }

$aktif    = 'titik';
$judul    = 'Titik Absen (GPS)';
$subjudul = 'Geofencing: presensi hanya diterima di radius titik yang ditentukan admin - mencegah absen dari mana saja';
require_once '_header.php';
?>

<style>
  .jam-angka { font-variant-numeric: tabular-nums; }
  #peta-pilih { cursor: crosshair; }
</style>

<!-- ---------- KARTU PENJELASAN ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5">
  <div class="flex flex-wrap items-start gap-3">
    <span class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/25 flex items-center justify-center shrink-0">
      <i data-lucide="radar" class="w-5 h-5 text-emerald-600"></i>
    </span>
    <div class="flex-1 min-w-[240px]">
      <p class="text-xs font-extrabold text-slate-800">Cara Kerja Geofencing Presensi</p>
      <p class="text-[11px] text-slate-500 font-semibold mt-1 leading-relaxed">
        Saat geofencing aktif, layar kiosk &amp; scan mobile membaca <b>lokasi GPS perangkat</b> lalu menyertakannya pada setiap scan.
        Server menghitung jarak (rumus Haversine) ke titik absen di bawah: dalam radius = <b>diterima</b>, di luar radius = <b>ditolak</b> dengan pesan jarak titik terdekat.
        Perangkat gerbang tanpa GPS (komputer + alat scan USB) tetap bisa absen melalui <b>Tautan Pemasangan Kios</b> di bawah.
      </p>
    </div>
    <?php echo badge_pill($geoAktif ? 'Geofencing AKTIF' : 'Geofencing NONAKTIF', $geoAktif ? 'emerald' : 'slate'); ?>
  </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-5">

  <!-- ---------- PENGATURAN GEOFENCING ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-4">
      <i data-lucide="settings-2" class="w-5 h-5 text-sky-600"></i> Pengaturan Geofencing
    </h2>

    <form method="POST" action="titik_absen.php" class="space-y-4">
      <input type="hidden" name="aksi" value="pengaturan">

      <label class="flex items-start gap-3 rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 cursor-pointer hover:bg-slate-100 transition">
        <input type="checkbox" name="geo_aktif" <?php echo $geoAktif ? 'checked' : ''; ?>
               class="mt-0.5 w-4 h-4 accent-emerald-600 shrink-0">
        <span>
          <span class="block text-xs font-extrabold text-slate-800">Aktifkan validasi titik absen GPS</span>
          <span class="block text-[10.5px] text-slate-500 font-semibold mt-0.5">Scan di luar radius semua titik aktif akan DITOLAK. Layar kiosk &amp; scan mobile otomatis meminta izin lokasi.</span>
        </span>
      </label>

      <div>
        <label class="lbl">Kebijakan scan TANPA koordinat GPS</label>
        <select name="geo_tanpa_gps" class="inp w-full">
          <option value="tolak" <?php echo $geoTanpaGps === 'tolak' ? 'selected' : ''; ?>>Tolak - wajib koordinat GPS (paling aman, cocok kios HP/tablet)</option>
          <option value="terima" <?php echo $geoTanpaGps === 'terima' ? 'selected' : ''; ?>>Terima &amp; catat "Tanpa GPS" - untuk kios komputer tanpa GPS (audit di bawah)</option>
        </select>
        <p class="text-[10px] text-slate-400 font-semibold mt-1.5 leading-relaxed">
          Bila perangkat gerbang adalah komputer tanpa GPS, gunakan "Terima" ATAU pasang <b>Tautan Kios Resmi</b> di bawah (lebih aman: hanya perangkat yang pernah dibuka tautannya yang lolos).
        </p>
      </div>

      <div>
        <label class="lbl">Batas akurasi GPS (meter)</label>
        <input type="number" name="geo_akurasi_maks" min="0" max="10000" value="<?php echo e($geoAkurasiMaks); ?>"
               class="inp w-full" placeholder="150">
        <p class="text-[10px] text-slate-400 font-semibold mt-1.5">
          Koordinat dengan akurasi lebih buruk dari nilai ini dianggap tidak valid (sinyal liar/di dalam gedung). Isi <b>0</b> untuk tanpa batas. Disarankan 100-200.
        </p>
      </div>

      <button type="submit" class="h-11 px-6 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="save" class="w-4 h-4"></i> Simpan Pengaturan
      </button>
    </form>

    <!-- Token kios resmi -->
    <div class="mt-6 pt-5 border-t border-slate-200">
      <p class="text-xs font-extrabold text-slate-800 flex items-center gap-2">
        <i data-lucide="monitor-check" class="w-4 h-4 text-violet-600"></i> Perangkat Kios Gerbang Resmi
        <?php echo $geoToken !== '' ? badge_pill('Token terpasang', 'cyan') : badge_pill('Belum ada token', 'amber'); ?>
      </p>
      <p class="text-[10.5px] text-slate-500 font-semibold mt-1.5 leading-relaxed">
        Komputer gerbang biasanya tidak punya GPS. Pasang dengan langkah berikut di perangkat gerbang:
        (1) klik <b>Salin Tautan</b> &rarr; (2) buka tautan itu di browser kios &rarr; (3) halaman kiosk terbuka dan token tersimpan otomatis (URL langsung dibersihkan).
        Scan dari perangkat itu diterima tanpa GPS dengan status <b>Kios Resmi</b>.
      </p>

      <?php if ($geoToken !== ''): ?>
      <div class="mt-3 space-y-2">
        <div class="flex gap-2">
          <input type="text" id="tautan-kios" readonly value="<?php echo e($tautanKios); ?>"
                 class="inp flex-1 !text-[11px] font-bold text-slate-600 bg-slate-50 select-all">
          <button type="button" onclick="salinTautan()" title="Salin tautan"
                  class="h-11 px-4 rounded-xl border border-emerald-300 bg-emerald-50 text-emerald-700 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-emerald-100 transition shrink-0">
            <i data-lucide="copy" class="w-3.5 h-3.5"></i> Salin
          </button>
          <a href="<?php echo e($tautanKios); ?>" target="_blank" rel="noopener" title="Buka di tab baru"
             class="h-11 px-4 rounded-xl border border-sky-300 bg-sky-50 text-sky-700 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-sky-100 transition shrink-0">
            <i data-lucide="external-link" class="w-3.5 h-3.5"></i> Buka
          </a>
        </div>
        <form method="POST" action="titik_absen.php" onsubmit="return confirm('Buat token baru? Perangkat gerbang yang sudah dipasang dengan tautan lama TIDAK lagi diterima dan harus dipasang ulang.');">
          <input type="hidden" name="aksi" value="token">
          <button type="submit" class="h-9 px-4 rounded-lg border border-rose-300 bg-rose-50 text-rose-700 text-[10.5px] font-extrabold flex items-center gap-1.5 hover:bg-rose-100 transition">
            <i data-lucide="refresh-ccw" class="w-3.5 h-3.5"></i> Buat Token Baru (cabut akses perangkat lama)
          </button>
        </form>
      </div>
      <?php else: ?>
      <form method="POST" action="titik_absen.php" class="mt-3">
        <input type="hidden" name="aksi" value="token">
        <button type="submit" class="h-10 px-5 rounded-xl border border-violet-300 bg-violet-50 text-violet-700 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-violet-100 transition">
          <i data-lucide="key-round" class="w-4 h-4"></i> Buat Token Kios Sekarang
        </button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- ---------- PETA + FORM TITIK ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-3">
      <i data-lucide="map-pin" class="w-5 h-5 text-emerald-600"></i> <span id="judul-form-titik">Tambah Titik Absen</span>
      <span id="tanda-edit" class="hidden badge border-amber-400/40 text-amber-600 bg-amber-400/10">mode edit</span>
    </h2>

    <div id="peta-pilih" class="rounded-2xl overflow-hidden border border-slate-200 h-[280px] sm:h-[320px] bg-slate-100 relative z-0"></div>
    <p id="peta-kosong" class="hidden rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 mt-2 text-[11px] font-semibold text-amber-800">
      Peta tidak dapat dimuat (koneksi internet terputus). Isikan koordinat manual di bawah - format desimal, contoh: <b>-6.2088000</b> dan <b>106.8456000</b>.
    </p>
    <p class="text-[10px] text-slate-400 font-semibold mt-2">
      Klik lokasi di peta untuk menentukan titik &middot; lingkaran hijau = radius presensi diterima &middot; peta: &copy; OpenStreetMap
    </p>

    <form method="POST" action="titik_absen.php" id="form-titik" class="mt-4 space-y-3">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" id="in-id" value="0">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="sm:col-span-2">
          <label class="lbl">Nama Titik <span class="text-rose-500">*</span></label>
          <input type="text" name="nama" id="in-nama" required maxlength="100" placeholder="Gerbang Utama, Gerbang Belakang, Kantor Guru..."
                 class="inp w-full">
        </div>
        <div>
          <label class="lbl">Latitude <span class="text-rose-500">*</span></label>
          <input type="text" name="latitude" id="in-lat" required placeholder="-6.2088000" class="inp w-full font-bold">
        </div>
        <div>
          <label class="lbl">Longitude <span class="text-rose-500">*</span></label>
          <input type="text" name="longitude" id="in-lng" required placeholder="106.8456000" class="inp w-full font-bold">
        </div>
        <div>
          <label class="lbl">Radius (meter, 10-5000) <span class="text-rose-500">*</span></label>
          <input type="number" name="radius_meter" id="in-radius" required min="10" max="5000" value="50"
                 oninput="gambarLingkaran()" class="inp w-full">
        </div>
        <div>
          <label class="lbl">Status</label>
          <label class="flex items-center gap-2 h-11 rounded-xl bg-slate-50 border border-slate-200 px-3 cursor-pointer">
            <input type="checkbox" name="aktif" id="in-aktif" checked class="w-4 h-4 accent-emerald-600">
            <span class="text-xs font-bold text-slate-700">Titik aktif (dipakai validasi)</span>
          </label>
        </div>
        <div class="sm:col-span-2">
          <label class="lbl">Deskripsi (opsional)</label>
          <input type="text" name="deskripsi" id="in-desk" maxlength="255" placeholder="Petugas piket pagi, dekat pos jaga..."
                 class="inp w-full">
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 pt-1">
        <button type="button" onclick="pakaiLokasiSaya()"
                class="h-11 px-5 rounded-xl border border-sky-300 bg-sky-50 text-sky-700 text-xs font-extrabold flex items-center gap-2 hover:bg-sky-100 transition">
          <i data-lucide="locate-fixed" class="w-4 h-4"></i> Pakai Lokasi Saya
        </button>
        <button type="submit" id="btn-simpan-titik"
                class="h-11 px-6 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
          <i data-lucide="plus" id="ikon-simpan" class="w-4 h-4"></i> <span id="teks-simpan">Tambah Titik</span>
        </button>
        <button type="button" id="btn-batal-edit" onclick="batalEdit()" class="hidden h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-600 flex items-center gap-2">
          <i data-lucide="x" class="w-4 h-4"></i> Batal
        </button>
      </div>
    </form>
  </div>
</div>

<!-- ---------- DAFTAR TITIK ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="map-pinned" class="w-5 h-5 text-violet-600"></i> Daftar Titik Absen
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_titik); ?> titik</span>
    </h2>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[860px]">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Nama Titik</th>
          <th class="px-3 py-3 font-extrabold">Koordinat</th>
          <th class="px-3 py-3 font-extrabold">Radius</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold">Terakhir Diubah</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_titik) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">
          Belum ada titik absen. Tentukan titik pertama lewat peta di atas - mis. <b>Gerbang Utama</b>.
        </td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_titik as $t): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition" data-titik="<?php echo e(json_encode(array(
            'id' => (int) $t['id'], 'nama' => $t['nama'], 'deskripsi' => (string) $t['deskripsi'],
            'latitude' => (float) $t['latitude'], 'longitude' => (float) $t['longitude'],
            'radius_meter' => (int) $t['radius_meter'], 'aktif' => (int) $t['aktif'],
        ), JSON_HEX_APOS | JSON_HEX_QUOT)); ?>">
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight flex items-center gap-2">
              <i data-lucide="map-pin" class="w-3.5 h-3.5 text-emerald-500 shrink-0"></i> <?php echo e($t['nama']); ?>
            </p>
            <?php if ((string) $t['deskripsi'] !== ''): ?>
            <p class="text-[10px] text-slate-400 font-semibold mt-0.5"><?php echo e($t['deskripsi']); ?></p>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 font-bold text-slate-600 text-xs jam-angka">
            <?php echo e(number_format((float) $t['latitude'], 7, '.', '')); ?><br>
            <?php echo e(number_format((float) $t['longitude'], 7, '.', '')); ?>
          </td>
          <td class="px-3 py-3"><span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><?php echo (int) $t['radius_meter']; ?> m</span></td>
          <td class="px-3 py-3"><?php echo (int) $t['aktif'] === 1 ? badge_pill('Aktif', 'emerald') : badge_pill('Nonaktif', 'slate'); ?></td>
          <td class="px-3 py-3 text-[10px] text-slate-400 font-semibold">
            <?php echo e($t['admin_nama'] !== null ? $t['admin_nama'] : '-'); ?><br><?php echo e(format_tanggal($t['created_at'], false)); ?>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" onclick="editTitik(this)" title="Edit titik"
                      class="h-8 px-2.5 rounded-lg border border-sky-400/30 bg-sky-500/10 text-sky-700 text-[11px] font-extrabold flex items-center gap-1 hover:bg-sky-500/25 transition">
                <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit
              </button>
              <form method="POST" action="titik_absen.php">
                <input type="hidden" name="aksi" value="status">
                <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>">
                <button type="submit" title="Aktifkan / nonaktifkan"
                        class="h-8 px-2.5 rounded-lg border <?php echo (int) $t['aktif'] === 1 ? 'border-amber-400/30 bg-amber-500/10 text-amber-700 hover:bg-amber-500/25' : 'border-emerald-400/30 bg-emerald-500/10 text-emerald-700 hover:bg-emerald-500/25'; ?> text-[11px] font-extrabold flex items-center gap-1 transition">
                  <i data-lucide="<?php echo (int) $t['aktif'] === 1 ? 'power-off' : 'power'; ?>" class="w-3.5 h-3.5"></i>
                  <?php echo (int) $t['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan'; ?>
                </button>
              </form>
              <form method="POST" action="titik_absen.php" onsubmit="return confirm('Hapus titik ini? Scan di area tersebut tidak lagi diterima.');">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>">
                <button type="submit" title="Hapus titik"
                        class="h-8 px-2.5 rounded-lg border border-rose-400/30 bg-rose-500/10 text-rose-700 text-[11px] font-extrabold flex items-center gap-1 hover:bg-rose-500/25 transition">
                  <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                </button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ---------- AUDIT LOKASI ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1">
    <i data-lucide="radar" class="w-5 h-5 text-emerald-600"></i> Audit Lokasi Scan Terakhir
    <span class="badge border-slate-300 text-slate-600 bg-slate-50">12 terbaru</span>
  </h2>
  <p class="text-[10.5px] text-slate-500 font-semibold mb-4">
    Scan yang membawa informasi lokasi: <b>Dalam Radius</b> = terverifikasi di titik, <b>Tanpa GPS</b> / <b>Kios Resmi</b> = tanpa koordinat (periksa bila mencurigakan).
  </p>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[820px]">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tanggal</th>
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Sumber</th>
          <th class="px-3 py-3 font-extrabold">Scan Datang</th>
          <th class="px-3 py-3 font-extrabold">Scan Pulang</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($audit_geo) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">
          Belum ada scan dengan informasi lokasi. Audit terisi setelah geofencing aktif dan scan dimulai.
        </td></tr>
        <?php endif; ?>
        <?php foreach ($audit_geo as $a): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-700 text-xs whitespace-nowrap"><?php echo e(tgl_id($a['tanggal'], false)); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($a['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e($a['identitas']); ?></p>
          </td>
          <td class="px-3 py-3"><span class="text-[11px] font-bold text-slate-500"><?php echo e($a['sumber']); ?></span></td>
          <td class="px-3 py-3">
            <?php if ($a['geo_d_status'] !== null): ?>
            <div class="flex flex-wrap items-center gap-1.5">
              <?php echo badge_geo_status($a['geo_d_status']); ?>
              <?php if ($a['geo_d_jarak'] !== null): ?><span class="text-[10px] font-bold text-slate-400"><?php echo (int) $a['geo_d_jarak']; ?> m</span><?php endif; ?>
              <?php if ($a['titik_datang'] !== null): ?><span class="text-[10px] font-semibold text-slate-500"><?php echo e($a['titik_datang']); ?></span><?php endif; ?>
              <span class="text-[10px] font-bold text-slate-400"><?php echo $a['jam_datang'] ? e(date('H:i', strtotime($a['jam_datang']))) : '-'; ?></span>
            </div>
            <?php else: ?><span class="text-[10px] text-slate-400 font-semibold">-</span><?php endif; ?>
          </td>
          <td class="px-3 py-3">
            <?php if ($a['geo_p_status'] !== null): ?>
            <div class="flex flex-wrap items-center gap-1.5">
              <?php echo badge_geo_status($a['geo_p_status']); ?>
              <?php if ($a['geo_p_jarak'] !== null): ?><span class="text-[10px] font-bold text-slate-400"><?php echo (int) $a['geo_p_jarak']; ?> m</span><?php endif; ?>
              <?php if ($a['titik_pulang'] !== null): ?><span class="text-[10px] font-semibold text-slate-500"><?php echo e($a['titik_pulang']); ?></span><?php endif; ?>
              <span class="text-[10px] font-bold text-slate-400"><?php echo $a['jam_pulang'] ? e(date('H:i', strtotime($a['jam_pulang']))) : '-'; ?></span>
            </div>
            <?php else: ?><span class="text-[10px] text-slate-400 font-semibold">-</span><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Leaflet (peta OpenStreetMap, tanpa API key) -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
/* ---------- Peta pemilih titik ---------- */
var PETA_AWAL = { lat: <?php echo json_encode($petaAwal['lat']); ?>, lng: <?php echo json_encode($petaAwal['lng']); ?> };
var peta = null, marker = null, lingkaran = null;

function initPeta() {
  var wadah = document.getElementById('peta-pilih');
  if (typeof L === 'undefined' || !wadah) {
    document.getElementById('peta-kosong').classList.remove('hidden');
    return;
  }
  peta = L.map('peta-pilih').setView([PETA_AWAL.lat, PETA_AWAL.lng], 16);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap'
  }).addTo(peta);
  peta.on('click', function (e) { isiTitik(e.latlng.lat, e.latlng.lng); });

  /* Tampilkan lingkaran semua titik yang sudah ada */
  var daftar = document.querySelectorAll('tr[data-titik]');
  daftar.forEach(function (tr) {
    try {
      var t = JSON.parse(tr.getAttribute('data-titik'));
      L.circle([t.latitude, t.longitude], {
        radius: t.radius_meter, color: '#94a3b8', fillColor: '#94a3b8', fillOpacity: 0.08, weight: 1
      }).addTo(peta).bindTooltip(t.nama, { direction: 'top' });
    } catch (e) {}
  });
}

function gambarMarker(lat, lng) {
  if (!peta) { return; }
  if (marker) { peta.removeLayer(marker); }
  marker = L.marker([lat, lng], { draggable: true }).addTo(peta);
  marker.on('dragend', function () {
    var p = marker.getLatLng();
    document.getElementById('in-lat').value = p.lat.toFixed(7);
    document.getElementById('in-lng').value = p.lng.toFixed(7);
    gambarLingkaran();
  });
  gambarLingkaran();
}

function gambarLingkaran() {
  var lat = parseFloat(document.getElementById('in-lat').value);
  var lng = parseFloat(document.getElementById('in-lng').value);
  var rad = parseInt(document.getElementById('in-radius').value || '50', 10);
  if (isNaN(lat) || isNaN(lng)) { return; }
  if (lingkaran) { peta.removeLayer(lingkaran); }
  lingkaran = L.circle([lat, lng], { radius: rad, color: '#10b981', fillColor: '#10b981', fillOpacity: 0.15, weight: 2 }).addTo(peta);
}

function isiTitik(lat, lng) {
  document.getElementById('in-lat').value = parseFloat(lat).toFixed(7);
  document.getElementById('in-lng').value = parseFloat(lng).toFixed(7);
  gambarMarker(lat, lng);
  pesanToast('Koordinat terisi dari peta. Jangan lupa isi nama titik.', 'ok');
}

function pakaiLokasiSaya() {
  if (!navigator.geolocation) { pesanToast('Browser tidak mendukung GPS.', 'salah'); return; }
  pesanToast('Mengambil lokasi GPS Anda...', 'ok');
  navigator.geolocation.getCurrentPosition(function (p) {
    isiTitik(p.coords.latitude, p.coords.longitude);
    if (peta) { peta.setView([p.coords.latitude, p.coords.longitude], 17); }
  }, function () {
    pesanToast('Lokasi GPS tidak dapat diambil. Izinkan akses lokasi atau isi koordinat manual.', 'salah');
  }, { enableHighAccuracy: true, timeout: 15000 });
}

/* ---------- Mode edit titik dari tabel ---------- */
function editTitik(btn) {
  try { var t = JSON.parse(btn.closest('tr').getAttribute('data-titik')); } catch (e) { return; }
  document.getElementById('in-id').value = t.id;
  document.getElementById('in-nama').value = t.nama;
  document.getElementById('in-desk').value = t.deskripsi || '';
  document.getElementById('in-lat').value = parseFloat(t.latitude).toFixed(7);
  document.getElementById('in-lng').value = parseFloat(t.longitude).toFixed(7);
  document.getElementById('in-radius').value = t.radius_meter;
  document.getElementById('in-aktif').checked = t.aktif === 1;
  document.getElementById('teks-simpan').textContent = 'Perbarui Titik';
  document.getElementById('judul-form-titik').textContent = 'Edit: ' + t.nama;
  document.getElementById('tanda-edit').classList.remove('hidden');
  document.getElementById('btn-batal-edit').classList.remove('hidden');
  gambarMarker(t.latitude, t.longitude);
  if (peta) { peta.setView([t.latitude, t.longitude], 17); }
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function batalEdit() {
  document.getElementById('form-titik').reset();
  document.getElementById('in-id').value = 0;
  document.getElementById('in-radius').value = 50;
  document.getElementById('in-aktif').checked = true;
  document.getElementById('teks-simpan').textContent = 'Tambah Titik';
  document.getElementById('judul-form-titik').textContent = 'Tambah Titik Absen';
  document.getElementById('tanda-edit').classList.add('hidden');
  document.getElementById('btn-batal-edit').classList.add('hidden');
  if (lingkaran && peta) { peta.removeLayer(lingkaran); lingkaran = null; }
  if (marker && peta) { peta.removeLayer(marker); marker = null; }
}

/* ---------- Salin tautan kios ---------- */
function salinTautan() {
  var input = document.getElementById('tautan-kios');
  input.select();
  input.setSelectionRange(0, 99999);
  var berhasil = false;
  try {
    berhasil = document.execCommand('copy');
  } catch (e) {}
  if (!berhasil && navigator.clipboard) {
    navigator.clipboard.writeText(input.value).then(function () { berhasil = true; }).catch(function () {});
  }
  pesanToast(berhasil ? 'Tautan pemasangan tersalin. Buka di perangkat gerbang.' : 'Tautan tidak bisa disalin otomatis - blok teks dan salin manual.', berhasil ? 'ok' : 'salah');
}

initPeta();
</script>

<?php require_once '_footer.php'; ?>
