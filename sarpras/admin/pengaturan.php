<?php
/* ============================================================
 * E-SARPRAS - admin/pengaturan.php
 * PENGATURAN KHUSUS SARPRAS (peran: admin, sarpras)
 * ------------------------------------------------------------
 * Sejak pengaturan dipusatkan, halaman ini TIDAK lagi mengelola
 * WA Gateway maupun identitas sekolah. Keduanya cukup diatur
 * SEKALI di aplikasi E-Presensi (menu Identitas Sekolah dan
 * Pengaturan & WA) karena satu database dipakai semua aplikasi
 * dan sumber WA hanya SATU nomor pengirim.
 * Yang dikelola di sini:
 *   - Aturan peminjaman: lama pinjam (hari) + tarif denda
 *   - Notifikasi WA bukti pinjam / pengembalian (on/off)
 *   - Status gateway (hanya tampilan) + tautan ke pengaturan pusat
 *   - Penjadwal cron cek keterlambatan (token + URL)
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran halaman ---------- */
if (!boleh(array('admin', 'sarpras'))) {
    flash_err('Menu Pengaturan hanya untuk Administrator & Waka Sarpras.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'simpan_umum') {
        $lama      = isset($_POST['lama_pinjam_hari']) ? (int) $_POST['lama_pinjam_hari'] : 1;
        $denda     = isset($_POST['tarif_denda']) ? (int) preg_replace('/[^0-9]/', '', $_POST['tarif_denda']) : 0;
        $oto       = isset($_POST['notifikasi_otomatis']) ? '1' : '0';
        $waPinjam  = isset($_POST['wa_notif_pinjam']) ? '1' : '0';
        $waKembali = isset($_POST['wa_notif_kembali']) ? '1' : '0';

        if ($lama < 1) { $lama = 1; }
        if ($lama > 30) { $lama = 30; }
        if ($denda > 1000000) { $denda = 1000000; }

        simpan_setting('lama_pinjam_hari', (string) $lama);
        simpan_setting('tarif_denda', (string) $denda);
        simpan_setting('notifikasi_otomatis', $oto);
        simpan_setting('wa_notif_pinjam', $waPinjam);
        simpan_setting('wa_notif_kembali', $waKembali);

        flash_ok('Pengaturan sarpras disimpan. Batas kembali pinjaman baru kini <b>' . $lama . ' hari</b>, tarif denda <b>'
            . format_rupiah($denda) . '/hari</b>' . ($denda === 0 ? ' (denda nonaktif)' : '')
            . '. WA bukti pinjam: <b>' . ($waPinjam === '1' ? 'aktif' : 'nonaktif')
            . '</b>, saat kembali: <b>' . ($waKembali === '1' ? 'aktif' : 'nonaktif') . '</b>.');
        header('Location: pengaturan.php');
        exit;
    }

    if ($aksi === 'regen_cron') {
        $baru = 'cron-' . bin2hex(random_bytes(8));
        simpan_setting('cron_token', $baru);
        flash_ok('Token cron diperbarui. Jangan lupa memperbarui perintah penjadwal Anda.');
        header('Location: pengaturan.php');
        exit;
    }

    header('Location: pengaturan.php');
    exit;
}

/* ---------- Data halaman ---------- */
$nama_sekolah     = get_setting('nama_sekolah', 'Sekolah Nusantara');
$lama_pinjam      = lama_pinjam_hari();
$notif_otomatis   = get_setting('notifikasi_otomatis', '1') === '1';
$tarif_denda      = tarif_denda_hari();
$wa_notif_pinjam  = get_setting('wa_notif_pinjam', '1') === '1';
$wa_notif_kembali = get_setting('wa_notif_kembali', '1') === '1';
$gateway_url      = get_setting('wa_gateway_url', '');
$gateway_token    = get_setting('wa_gateway_token', '');
$gateway_aktif    = ($gateway_url !== '' && $gateway_token !== '');
$cron_token       = get_setting('cron_token', 'portal-cron');

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
$dir    = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '/')), '/');
$url_cron = $scheme . '://' . $host . $dir . '/../api/cek_jatuh_tempo.php?token=' . urlencode($cron_token);

$aktif    = 'pengaturan';
$judul    = 'Pengaturan Sarpras';
$subjudul = 'Aturan pinjam, notifikasi WA peminjam & penjadwal cron (khusus sarpras)';
require '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-5">

  <!-- ================= PENGATURAN UMUM SARPRAS ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="sliders-horizontal" class="w-5 h-5 text-cyan-600"></i> Aturan Peminjaman &amp; Notifikasi
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-5">Batas jatuh tempo otomatis, denda, dan pengingat WhatsApp ke peminjam.</p>

    <form method="POST" action="pengaturan.php" class="space-y-4" autocomplete="off">
      <input type="hidden" name="aksi" value="simpan_umum">
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="lbl">Lama Peminjaman (hari)</label>
          <input type="number" name="lama_pinjam_hari" min="1" max="30" value="<?php echo $lama_pinjam; ?>" required class="inp">
          <p class="text-[10px] text-slate-400 mt-1"><b class="text-emerald-600">Bawaan 1 hari</b> - jatuh tempo otomatis.</p>
        </div>
        <div>
          <label class="lbl">Tarif Denda (Rp / hari)</label>
          <input type="number" name="tarif_denda" min="0" max="1000000" step="500" value="<?php echo $tarif_denda; ?>" required class="inp">
          <p class="text-[10px] text-slate-400 mt-1"><b class="text-amber-600">0 = denda nonaktif</b>.</p>
        </div>
      </div>
      <label class="flex items-start gap-3 rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 cursor-pointer hover:bg-slate-100 transition">
        <input type="checkbox" name="notifikasi_otomatis" class="mt-0.5 w-4 h-4 accent-cyan-600" <?php echo $notif_otomatis ? 'checked' : ''; ?>>
        <span class="text-xs leading-relaxed">
          <b class="text-slate-800">Aktifkan pengingat WA terlambat otomatis</b><br>
          <span class="text-slate-500">Transaksi yang melewati batas kembali otomatis dikirim pengingat (via gateway) saat dashboard dibuka / via cron.</span>
        </span>
      </label>
      <label class="flex items-start gap-3 rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 cursor-pointer hover:bg-slate-100 transition">
        <input type="checkbox" name="wa_notif_pinjam" class="mt-0.5 w-4 h-4 accent-cyan-600" <?php echo $wa_notif_pinjam ? 'checked' : ''; ?>>
        <span class="text-xs leading-relaxed">
          <b class="text-slate-800">WA bukti saat PEMINJAMAN</b><br>
          <span class="text-slate-500">Peminjam menerima bukti pinjam + batas kembali via WA Gateway (Fonnte).</span>
        </span>
      </label>
      <label class="flex items-start gap-3 rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 cursor-pointer hover:bg-slate-100 transition">
        <input type="checkbox" name="wa_notif_kembali" class="mt-0.5 w-4 h-4 accent-cyan-600" <?php echo $wa_notif_kembali ? 'checked' : ''; ?>>
        <span class="text-xs leading-relaxed">
          <b class="text-slate-800">WA bukti saat PENGEMBALIAN</b><br>
          <span class="text-slate-500">Konfirmasi pengembalian - termasuk info denda bila terlambat.</span>
        </span>
      </label>
      <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="save" class="w-4 h-4"></i> Simpan Pengaturan Sarpras
      </button>
    </form>
  </div>

  <!-- ================= STATUS WA PUSAT (tautan) ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="send" class="w-5 h-5 text-emerald-600"></i> WhatsApp Gateway (Pusat)
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-5">
      Sekolah hanya memakai <b>satu nomor WA pengirim</b> untuk semua aplikasi, jadi URL &amp; token gateway
      cukup diatur sekali di aplikasi <b>E-Presensi</b>.
    </p>

    <div class="rounded-xl border px-4 py-3.5 mb-4 <?php echo $gateway_aktif ? 'border-emerald-300 bg-emerald-50/70' : 'border-amber-300 bg-amber-50/70'; ?>">
      <p class="text-[11px] font-extrabold mb-1 <?php echo $gateway_aktif ? 'text-emerald-700' : 'text-amber-700'; ?> flex items-center gap-1.5">
        <i data-lucide="<?php echo $gateway_aktif ? 'circle-check' : 'circle-alert'; ?>" class="w-4 h-4"></i>
        Status gateway: <?php echo $gateway_aktif ? 'AKTIF - pengingat &amp; notifikasi terkirim otomatis' : 'BELUM DIISI - memakai tombol wa.me satu klik'; ?>
      </p>
      <p class="text-[10.5px] text-slate-600 leading-relaxed">
        Diatur lewat: <b>Aplikasi E-Presensi &rarr; menu Pengaturan &amp; WA</b> (Administrator).
        Termasuk panduan menyambungkan Fonnte, uji kirim, dan riwayat seluruh WA keluar.
      </p>
    </div>

    <a href="../presensi/admin/pengaturan.php"
       class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
      <i data-lucide="arrow-right-circle" class="w-4 h-4"></i> Buka Pengaturan Pusat (E-Presensi)
    </a>

    <div class="mt-4 pt-4 border-t border-slate-200">
      <p class="text-[10.5px] text-slate-500 leading-relaxed">
        <b class="text-slate-700">Nama sekolah &amp; identitas</b> juga berpusat di sana
        (menu <b>Identitas Sekolah</b>): logo, alamat, telp, kepala sekolah, kop surat, dan tanda tangan -
        otomatis dipakai di sarpras, presensi, siakad, perpustakaan, BK-UKS, portal orang tua, dan semua dokumen cetak.
      </p>
    </div>
  </div>

  <!-- ================= CRON ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="timer" class="w-5 h-5 text-cyan-600"></i> Penjadwal Cek Keterlambatan (Cron)
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">
      Cek keterlambatan sudah berjalan otomatis setiap dashboard dibuka <b>dan tiap 5 menit selama dashboard terbuka</b>.
      Agar cek tetap jalan tanpa membuka dashboard (lebih presisi), pasang penjadwal yang memanggil URL ini berkala, mis. tiap 30 menit.
    </p>
    <div class="rounded-xl bg-slate-900 border border-slate-700 px-4 py-3 font-mono text-[11px] text-cyan-200 break-all leading-relaxed">
      <?php echo e($url_cron); ?>
    </div>
    <p class="text-[10px] text-slate-400 mt-2 leading-relaxed">
      Contoh Linux: <span class="font-mono">*/30 * * * * wget -qO- "&lt;URL di atas&gt;" &gt; /dev/null</span><br>
      Windows: pakai <b>Task Scheduler</b> memanggil curl/php dengan URL di atas.
      Endpoint juga bisa dipanggil manual dari browser sambil login sebagai petugas.
    </p>
    <form method="POST" action="pengaturan.php" class="mt-3">
      <input type="hidden" name="aksi" value="regen_cron">
      <button type="submit" onclick="return confirm('Perbarui token cron? Perintah penjadwal lama tidak berlaku lagi.');"
              class="h-10 px-4 rounded-xl glass glass-hover flex items-center gap-2 text-xs font-bold text-slate-700">
        <i data-lucide="refresh-cw" class="w-4 h-4 text-cyan-600"></i> Perbarui Token
      </button>
    </form>
  </div>
</div>

<?php require '_footer.php'; ?>
