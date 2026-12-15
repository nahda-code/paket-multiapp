<?php
/* ============================================================
 * E-PRESENSI - admin/pengaturan.php
 * PENGATURAN WHATSAPP & AMBANG POIN  (peran: admin)
 * ------------------------------------------------------------
 * - GATEWAY WA (Fonnte / API kompatibel Fontee & sejenisnya):
 *     wa_gateway_url  : URL API. Mode POST standar Fonnte
 *                       (https://api.fonnte.com/send) ATAU mode GET
 *                       dengan placeholder {target} {message} {token}
 *     wa_gateway_token: token/Authorization dari gateway
 *     + tombol UJI KIRIM ke nomor pilihan sendiri
 * - AMBANG POIN (pelanggaran bernilai negatif):
 *     ew_wali  : ambang WA wali kelas (pembinaan awal, ~5-10 poin
 *                di atas ambang tindakan BK)
 *     ew_sp1/2 : ambang masuk antrean BK -> WA Guru BK + siswa +
 *                orang tua (pemberitahuan, tanpa memanggil orang tua)
 *     wa_poin_aktif : on/off WA otomatis
 *     wa_bk_nomor   : nomor WA BK cadangan bila akun Guru BK tidak
 *                     memiliki nomor di data pengguna
 * - RIWAYAT WA (wa_log): semua WA keluar dari semua aplikasi
 *   (presensi, perpus, sarpras, BK) dengan status terkirim/gagal
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin'))) {
    flash_err('Pengaturan WhatsApp hanya dapat diubah oleh peran <b>Administrator</b>.');
    header('Location: dashboard.php');
    exit;
}

/* Tabel wa_log belum ada (database lama) -> buat otomatis sekali */
if (!wa_log_tersedia()) {
    mysqli_query($koneksi,
        "CREATE TABLE IF NOT EXISTS wa_log (
            id          INT(11)      NOT NULL AUTO_INCREMENT,
            aplikasi    VARCHAR(20)  NOT NULL DEFAULT '',
            jenis       VARCHAR(40)  NOT NULL DEFAULT '',
            tujuan_nama VARCHAR(120) DEFAULT NULL,
            tujuan_no   VARCHAR(20)  DEFAULT NULL,
            pesan       TEXT,
            status      ENUM('terkirim','gagal') NOT NULL DEFAULT 'terkirim',
            waktu       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_wa_waktu (waktu)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    mysqli_query($koneksi,
        "CREATE TABLE IF NOT EXISTS presensi_poin_wa (
            id         INT(11)      NOT NULL AUTO_INCREMENT,
            user_id    INT(11)      NOT NULL,
            tahap      ENUM('wali','bk_sp1','bk_sp2') NOT NULL,
            poin_total INT(11)      NOT NULL DEFAULT 0,
            kirim_pada DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uk_poin_wa (user_id, tahap)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Simpan pengaturan gateway & ambang ---------- */
    if ($aksi === 'simpan') {
        $url    = trim((string) (isset($_POST['wa_gateway_url']) ? $_POST['wa_gateway_url'] : ''));
        $token  = trim((string) (isset($_POST['wa_gateway_token']) ? $_POST['wa_gateway_token'] : ''));
        $aktif  = isset($_POST['wa_poin_aktif']) ? '1' : '0';
        $waPres = isset($_POST['wa_notif_presensi']) ? '1' : '0';
        $ewWali = (int) (isset($_POST['ew_wali']) ? $_POST['ew_wali'] : -15);
        $ewSp1  = (int) (isset($_POST['ew_sp1']) ? $_POST['ew_sp1'] : -25);
        $ewSp2  = (int) (isset($_POST['ew_sp2']) ? $_POST['ew_sp2'] : -50);
        $noBk   = trim((string) (isset($_POST['wa_bk_nomor']) ? $_POST['wa_bk_nomor'] : ''));

        $kesalahan = array();
        if ($url !== '' && strlen($url) > 300)   { $kesalahan[] = 'URL gateway terlalu panjang.'; }
        if ($token !== '' && strlen($token) > 200) { $kesalahan[] = 'Token terlalu panjang.'; }
        if ($noBk !== '' && !preg_match('/^[0-9+\\-\\s]{8,20}$/', $noBk)) {
            $kesalahan[] = 'Format nomor WA BK tidak dikenali (contoh: 081234567890).';
        }
        /* Urutan logis ambang: 0 > ew_wali > sp1 > sp2 */
        if (!($ewWali > $ewSp1) && $ewSp1 < 0) { $kesalahan[] = 'Ambang WA Wali Kelas harus lebih tinggi (mengurangi jumlah poin lebih kecil) daripada ambang SP1.'; }
        if (!($ewSp1 > $ewSp2)) { $kesalahan[] = 'Ambang SP1 harus lebih tinggi daripada ambang SP2.'; }

        if ($kesalahan) {
            flash_err(implode(' ', $kesalahan));
            header('Location: pengaturan.php'); exit;
        }

        simpan_setting('wa_gateway_url', $url);
        simpan_setting('wa_gateway_token', $token);
        simpan_setting('wa_poin_aktif', $aktif);
        simpan_setting('wa_notif_presensi', $waPres);
        simpan_setting('ew_wali', (string) $ewWali);
        simpan_setting('ew_sp1', (string) $ewSp1);
        simpan_setting('ew_sp2', (string) $ewSp2);
        simpan_setting('wa_bk_nomor', $noBk);

        flash_ok('Pengaturan WhatsApp &amp; ambang poin tersimpan. Pengaturan ini dipakai bersama oleh <b>semua aplikasi</b>.');
        header('Location: pengaturan.php'); exit;
    }

    /* ---------- Uji kirim WA ---------- */
    if ($aksi === 'uji') {
        $no    = trim((string) (isset($_POST['uji_no']) ? $_POST['uji_no'] : ''));
        $pesan = 'Uji kirim WA dari Sistem Portal Sekolah (' . $APP['nama'] . '). '
               . 'Bila pesan ini sampai, gateway sudah terpasang dengan benar. ' . date('d/m/Y H:i');

        if ($no === '') {
            flash_err('Masukkan nomor WhatsApp tujuan uji kirim.');
            header('Location: pengaturan.php'); exit;
        }

        $gagal = null;
        $ok = kirim_wa_gateway($no, $pesan, $gagal);
        wa_catat('presensi', 'WA Uji Kirim', $admin_nama, nomor_wa($no), $pesan, $ok ? 'terkirim' : 'gagal');

        if ($ok) {
            flash_ok('WA uji kirim <b>terkirim</b> ke ' . e(nomor_wa($no)) . '. Periksa ponsel penerima.');
        } else {
            flash_err('WA uji kirim <b>gagal</b>: ' . e((string) $gagal));
        }
        header('Location: pengaturan.php'); exit;
    }

    header('Location: pengaturan.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$gw_url    = get_setting('wa_gateway_url', '');
$gw_token  = get_setting('wa_gateway_token', '');
$poinAktif = (int) get_setting('wa_poin_aktif', '1') === 1;
$waPresAktif = (int) get_setting('wa_notif_presensi', '1') === 1;
$ewWali    = get_setting('ew_wali', '-15');
$ewSp1     = get_setting('ew_sp1', '-25');
$ewSp2     = get_setting('ew_sp2', '-50');
$noBk      = get_setting('wa_bk_nomor', '');

$bk = nomor_wa_bk();

$riwayat_wa = array();
$res = mysqli_query($koneksi,
    "SELECT id, waktu, aplikasi, jenis, tujuan_nama, tujuan_no, status
     FROM wa_log
     ORDER BY waktu DESC, id DESC
     LIMIT 150");
if ($res) {
    while ($r = mysqli_fetch_assoc($res)) { $riwayat_wa[] = $r; }
}

$aktif    = 'pengaturanwa';
$judul    = 'Pengaturan & WhatsApp';
$subjudul = 'Gateway WA (Fonnte/Fontee) + ambang poin + riwayat WA - berlaku semua aplikasi';
require_once '_header.php';
?>

<main class="flex-1 px-4 sm:px-6 py-5 space-y-5">

  <!-- ---------- GATEWAY WA ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1">
      <i data-lucide="message-circle-more" class="w-5 h-5 text-emerald-600"></i> Gateway WhatsApp (Fonnte / Fontee)
    </h2>
    <p class="text-[11px] text-slate-500 font-semibold mb-4">
      Dipakai untuk <b>semua WA otomatis</b> semua aplikasi: WA poin &amp; kedisiplinan, undangan orang tua,
      pengingat perpustakaan, pengingat sarpras, dan notifikasi UKS.
    </p>

    <form method="POST" action="pengaturan.php" autocomplete="off" class="space-y-4">
      <input type="hidden" name="aksi" value="simpan">

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div>
          <label class="lbl" for="wa_gateway_url">URL API Gateway <span class="text-rose-500">*</span></label>
          <input class="inp w-full font-mono text-[11.5px]" type="text" id="wa_gateway_url" name="wa_gateway_url" maxlength="300"
                 placeholder="https://api.fonnte.com/send"
                 value="<?php echo e($gw_url); ?>">
          <p class="text-[10px] text-slate-400 mt-1.5 leading-relaxed">
            <b>Fonnte</b>: isi <span class="font-mono">https://api.fonnte.com/send</span> (mode POST + token).
            Gateway lain mendukung mode GET dengan placeholder <span class="font-mono">{target}</span> &amp; <span class="font-mono">{message}</span> di URL.
          </p>
        </div>
        <div>
          <label class="lbl" for="wa_gateway_token">Token / Key Gateway <span class="text-rose-500">*</span></label>
          <input class="inp w-full font-mono text-[11.5px]" type="text" id="wa_gateway_token" name="wa_gateway_token" maxlength="200"
                 placeholder="token dari dashboard Fonnte / gateway"
                 value="<?php echo e($gw_token); ?>">
          <p class="text-[10px] text-slate-400 mt-1.5">Token dikirim sebagai header <span class="font-mono">Authorization</span>. Ambil dari dashboard device Fonnte (Device &gt; Connect).</p>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-4 gap-4">
        <div>
          <label class="lbl" for="wa_bk_nomor">Nomor WA Guru BK (cadangan)</label>
          <input class="inp w-full" type="text" id="wa_bk_nomor" name="wa_bk_nomor" maxlength="20"
                 placeholder="0812xxxxxxx" value="<?php echo e($noBk); ?>">
          <p class="text-[10px] text-slate-400 mt-1.5">Dipakai bila akun Guru BK belum memiliki nomor di data pengguna. Nomor diakun Guru BK tetap diprioritaskan<?php echo $bk['no'] !== '' ? ' (saat ini aktif: <b>' . e($bk['no']) . '</b> - ' . e($bk['nama']) . ')' : ' (saat ini kosong)'; ?>.</p>
        </div>
        <div>
          <label class="lbl">Uji Kirim</label>
          <div class="flex gap-2">
            <input type="text" name="uji_no" maxlength="20" placeholder="0812xxxxxxx"
                   class="inp flex-1" autocomplete="off">
            <button type="submit" name="aksi" value="uji" formnovalidate
                    class="h-11 px-4 rounded-xl bg-sky-50 border border-sky-300 text-sky-700 text-xs font-extrabold inline-flex items-center gap-1.5 hover:bg-sky-100 transition shrink-0">
              <i data-lucide="send" class="w-3.5 h-3.5"></i> Uji
            </button>
          </div>
          <p class="text-[10px] text-slate-400 mt-1.5">Kirim pesan percobaan ke nomor sendiri (tidak menyimpan pengaturan).</p>
        </div>
        <div>
          <label class="lbl">WA Otomatis Poin</label>
          <label class="flex items-center gap-2.5 h-11 rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 cursor-pointer">
            <input type="checkbox" name="wa_poin_aktif" class="w-4 h-4 accent-emerald-600" <?php echo $poinAktif ? 'checked' : ''; ?>>
            <span class="text-xs font-bold text-emerald-800">Aktifkan WA otomatis ambang poin</span>
          </label>
        </div>
        <div>
          <label class="lbl">WA Presensi ke Orang Tua</label>
          <label class="flex items-center gap-2.5 h-11 rounded-xl bg-sky-50 border border-sky-200 px-3.5 cursor-pointer">
            <input type="checkbox" name="wa_notif_presensi" class="w-4 h-4 accent-sky-600" <?php echo $waPresAktif ? 'checked' : ''; ?>>
            <span class="text-xs font-bold text-sky-800">Kirim WA orang tua saat anak scan datang / pulang</span>
          </label>
        </div>
      </div>

      <div class="pt-1">
        <button type="submit" name="aksi" value="simpan"
                class="h-11 px-6 btn-glossy rounded-xl text-sm font-extrabold inline-flex items-center gap-2">
          <i data-lucide="save" class="w-4 h-4"></i> Simpan Pengaturan
        </button>
      </div>
    </form>
  </div>

  <!-- ---------- AMBANG POIN ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1">
      <i data-lucide="sliders-horizontal" class="w-5 h-5 text-rose-600"></i> Ambang Poin Kedisiplinan
    </h2>
    <p class="text-[11px] text-slate-500 font-semibold mb-4">
      Poin pelanggaran bernilai <b>negatif</b>. Ketika total poin siswa menyentuh ambang, WA otomatis dikirim
      <b>sekali per tahap</b> per siswa (tidak berulang setiap pencatatan).
    </p>

    <form method="POST" action="pengaturan.php" autocomplete="off">
      <input type="hidden" name="aksi" value="simpan">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-600 mb-2">Tahap 1 &bull; Wali Kelas</p>
          <label class="lbl" for="ew_wali">Ambang WA Wali Kelas</label>
          <input class="inp w-full" type="number" id="ew_wali" name="ew_wali" value="<?php echo e($ewWali); ?>">
          <p class="text-[10px] text-slate-500 mt-2 leading-relaxed">Wali kelas menerima WA <b>pembinaan awal</b> (jika kelas sudah diisi wali-nya). Atur 5&ndash;10 poin di atas ambang tindakan BK agar pembinaan sempat dilakukan dulu.</p>
        </div>
        <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-4">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-rose-600 mb-2">Tahap 2 &bull; Ambang BK (SP1)</p>
          <label class="lbl" for="ew_sp1">Ambang SP1</label>
          <input class="inp w-full" type="number" id="ew_sp1" name="ew_sp1" value="<?php echo e($ewSp1); ?>">
          <p class="text-[10px] text-slate-500 mt-2 leading-relaxed">Siswa masuk antrean BK. WA dikirim ke <b>Guru BK</b>, <b>siswa</b>, dan <b>orang tua</b> berupa <b>pemberitahuan</b> - orang tua <b>tidak</b> diminta datang; keputusan pemanggilan ada di menu Panggilan Orang Tua (aplikasi BK).</p>
        </div>
        <div class="rounded-xl border border-fuchsia-200 bg-fuchsia-50/70 p-4">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-fuchsia-600 mb-2">Tahap 3 &bull; Ambang Berat (SP2)</p>
          <label class="lbl" for="ew_sp2">Ambang SP2</label>
          <input class="inp w-full" type="number" id="ew_sp2" name="ew_sp2" value="<?php echo e($ewSp2); ?>">
          <p class="text-[10px] text-slate-500 mt-2 leading-relaxed">Kategori berat: WA tambahan ke BK &amp; orang tua, pendampingan intensif disarankan.</p>
        </div>
      </div>
      <div class="mt-4">
        <button type="submit" name="aksi" value="simpan"
                class="h-11 px-6 btn-glossy rounded-xl text-sm font-extrabold inline-flex items-center gap-2">
          <i data-lucide="save" class="w-4 h-4"></i> Simpan Ambang
        </button>
      </div>
    </form>
  </div>

  <!-- ---------- RIWAYAT WA ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
        <i data-lucide="history" class="w-5 h-5 text-sky-600"></i> Riwayat WA Terkirim
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($riwayat_wa); ?> entri terakhir</span>
      </h2>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-wa" type="text" placeholder="Cari tujuan / jenis..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-sky-400/60 transition-all" />
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[760px]" id="tabel-wa">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Waktu</th>
            <th class="px-3 py-3 font-extrabold">Aplikasi</th>
            <th class="px-3 py-3 font-extrabold">Jenis</th>
            <th class="px-3 py-3 font-extrabold">Tujuan</th>
            <th class="px-3 py-3 font-extrabold">Nomor</th>
            <th class="px-3 py-3 font-extrabold">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($riwayat_wa) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada riwayat WA.</td></tr>
          <?php endif; ?>
          <?php foreach ($riwayat_wa as $w): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3 font-bold text-slate-700 whitespace-nowrap" data-nilai="<?php echo e($w['waktu']); ?>"><?php echo e(format_tanggal($w['waktu'])); ?></td>
            <td class="px-3 py-3 text-xs font-semibold text-slate-500"><?php echo e($w['aplikasi']); ?></td>
            <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo e($w['jenis']); ?></td>
            <td class="px-3 py-3 font-bold text-slate-800"><?php echo e((string) $w['tujuan_nama'] !== '' ? $w['tujuan_nama'] : '-'); ?></td>
            <td class="px-3 py-3 font-mono text-[11px] text-slate-500"><?php echo e((string) $w['tujuan_no'] !== '' ? $w['tujuan_no'] : '-'); ?></td>
            <td class="px-3 py-3" data-nilai="<?php echo e($w['status']); ?>">
              <?php echo ($w['status'] === 'terkirim') ? badge_pill('Terkirim', 'emerald') : badge_pill('Gagal', 'rose'); ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-wa',
  cari: '#cari-wa',
  kolomNoSort: [],
  perHalaman: [10, 25, 50, 100],
  awal: 10
});
</script>

<?php require_once '_footer.php'; ?>
