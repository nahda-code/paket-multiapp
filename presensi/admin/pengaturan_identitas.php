<?php
/* ============================================================
 * PORTAL SEKOLAH - admin/pengaturan_identitas.php
 * (file ini IDENTIK di semua aplikasi: presensi, siakad,
 *  perpustakaan, sarpras, bk-uks)
 *
 * PENGATURAN IDENTITAS SEKOLAH - satu sumber untuk semua:
 *   - Nama sekolah, NPSN, jenjang, alamat, telepon, email,
 *     website, kepala sekolah + NIP, motto, dan LOGO sekolah.
 *   - Disimpan di tabel `settings` (database bersama db_sarpras),
 *     logo disimpan sebagai data-URL base64.
 *   - Perubahan dari aplikasi mana pun otomatis berlaku di:
 *     Portal landing page, semua sidebar & halaman login,
 *     kiosk presensi, kartu anggota, stiker, kop surat,
 *     laporan, OPAC, booking, dan halaman publik lainnya.
 *
 * Khusus peran: admin
 * ============================================================ */
require_once '_init.php';

/* ---------- Hanya administrator ---------- */
if (!boleh(array('admin'))) {
    flash_err('Pengaturan identitas sekolah hanya dapat diubah oleh peran <b>Administrator</b>.');
    header('Location: dashboard.php');
    exit;
}

/* Pastikan kolom settings.setting_value berukuran MEDIUMTEXT
   (untuk database lama yang masih VARCHAR 250) */
pastikan_kolom_identitas();

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Hapus logo ---------- */
    if ($aksi === 'hapus_logo') {
        simpan_setting('sekolah_logo', '');
        flash_ok('Logo sekolah dihapus. Aplikasi kembali memakai ikon bawaan.');
        header('Location: pengaturan_identitas.php');
        exit;
    }

    /* ---------- Simpan seluruh identitas ---------- */
    if ($aksi === 'simpan') {
        $kesalahan = array();

        $nama   = trim((string) (isset($_POST['nama_sekolah']) ? $_POST['nama_sekolah'] : ''));
        $npsn   = trim((string) (isset($_POST['sekolah_npsn']) ? $_POST['sekolah_npsn'] : ''));
        $jenj   = trim((string) (isset($_POST['sekolah_jenjang']) ? $_POST['sekolah_jenjang'] : ''));
        $almt   = trim((string) (isset($_POST['sekolah_alamat']) ? $_POST['sekolah_alamat'] : ''));
        $telp   = trim((string) (isset($_POST['sekolah_telepon']) ? $_POST['sekolah_telepon'] : ''));
        $email  = trim((string) (isset($_POST['sekolah_email']) ? $_POST['sekolah_email'] : ''));
        $web    = trim((string) (isset($_POST['sekolah_website']) ? $_POST['sekolah_website'] : ''));
        $kepala = trim((string) (isset($_POST['sekolah_kepala']) ? $_POST['sekolah_kepala'] : ''));
        $nip    = trim((string) (isset($_POST['sekolah_kepala_nip']) ? $_POST['sekolah_kepala_nip'] : ''));
        $motto  = trim((string) (isset($_POST['sekolah_motto']) ? $_POST['sekolah_motto'] : ''));
        $logo   = trim((string) (isset($_POST['sekolah_logo_baru']) ? $_POST['sekolah_logo_baru'] : ''));

        if ($nama === '') { $kesalahan[] = 'Nama sekolah wajib diisi.'; }
        if (mb_strlen($nama) > 120)  { $nama = mb_substr($nama, 0, 120); }
        if (mb_strlen($npsn) > 20)   { $npsn = mb_substr($npsn, 0, 20); }
        if (mb_strlen($jenj) > 40)   { $jenj = mb_substr($jenj, 0, 40); }
        if (mb_strlen($almt) > 500)  { $almt = mb_substr($almt, 0, 500); }
        if (mb_strlen($telp) > 30)   { $telp = mb_substr($telp, 0, 30); }
        if (mb_strlen($email) > 100) { $email = mb_substr($email, 0, 100); }
        if (mb_strlen($web) > 120)   { $web = mb_substr($web, 0, 120); }
        if (mb_strlen($kepala) > 100){ $kepala = mb_substr($kepala, 0, 100); }
        if (mb_strlen($nip) > 30)    { $nip = mb_substr($nip, 0, 30); }
        if (mb_strlen($motto) > 200) { $motto = mb_substr($motto, 0, 200); }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $kesalahan[] = 'Format email tidak valid.';
        }
        if ($logo !== '') {
            if (strlen($logo) > 500000) {
                $kesalahan[] = 'Logo terlalu besar (maksimal sekitar 350 KB setelah kompresi).';
            } elseif (!preg_match('#^data:image/(png|jpeg|jpg|webp);base64,[A-Za-z0-9+/=]+$#', $logo)) {
                $kesalahan[] = 'Format logo tidak dikenali (gunakan PNG / JPG / WebP).';
            }
        }

        if ($kesalahan) {
            flash_err(implode(' ', $kesalahan));
            header('Location: pengaturan_identitas.php');
            exit;
        }

        simpan_setting('nama_sekolah', $nama);
        simpan_setting('sekolah_npsn', $npsn);
        simpan_setting('sekolah_jenjang', $jenj);
        simpan_setting('sekolah_alamat', $almt);
        simpan_setting('sekolah_telepon', $telp);
        simpan_setting('sekolah_email', $email);
        simpan_setting('sekolah_website', $web);
        simpan_setting('sekolah_kepala', $kepala);
        simpan_setting('sekolah_kepala_nip', $nip);
        simpan_setting('sekolah_motto', $motto);
        if ($logo !== '') { simpan_setting('sekolah_logo', $logo); }

        flash_ok('Identitas sekolah tersimpan. Perubahan otomatis berlaku di <b>Portal</b> dan <b>semua aplikasi</b> (login, kiosk, kartu, surat, laporan).');
        header('Location: pengaturan_identitas.php');
        exit;
    }

    header('Location: pengaturan_identitas.php');
    exit;
}

/* ============================================================
 * TAMPILAN
 * ============================================================ */
$ident = identitas_sekolah(true);
$aktif    = 'identitas';
$judul    = 'Identitas Sekolah';
$subjudul = 'Dipakai bersama oleh Portal & semua aplikasi';
include '_header.php';
?>

<main class="flex-1 px-4 sm:px-6 py-5 space-y-4">

  <!-- Banner informasi -->
  <div class="glass rounded-2xl px-4 py-3 flex items-start gap-3 border border-sky-200/70 bg-sky-50/60">
    <span class="w-9 h-9 rounded-xl bg-sky-500/10 border border-sky-400/25 flex items-center justify-center shrink-0">
      <i data-lucide="info" class="w-4.5 h-4.5 text-sky-600"></i>
    </span>
    <div class="text-[12px] text-slate-600 leading-relaxed">
      <b class="text-slate-800">Satu pengaturan untuk semuanya.</b> Data di bawah otomatis dipakai di
      Portal, semua halaman <b>login</b>, <b>sidebar</b>, <b>kiosk presensi</b>, <b>kartu anggota</b>,
      <b>stiker</b>, <b>kop surat</b> (bebas pustaka &amp; panggilan BK), <b>laporan</b>, OPAC,
      booking, dan halaman publik lainnya. Diubah dari aplikasi mana pun pun tetap tersimpan di
      database bersama <span class="font-mono text-[11px]">db_sarpras</span>.
    </div>
  </div>

  <form method="post" action="pengaturan_identitas.php" enctype="multipart/form-data" class="space-y-4" id="form-identitas">

    <!-- ===== Kartu LOGO ===== -->
    <div class="glass rounded-2xl p-5">
      <div class="flex flex-col sm:flex-row items-center sm:items-start gap-5">
        <div class="shrink-0 text-center">
          <div id="logo-preview" class="w-28 h-28 rounded-2xl overflow-hidden bg-white border-2 border-slate-200 flex items-center justify-center shadow-inner">
            <?php if ($ident['sekolah_logo'] !== ''): ?>
            <img src="<?php echo e($ident['sekolah_logo']); ?>" alt="Logo sekolah" class="w-full h-full object-contain">
            <?php else: ?>
            <i data-lucide="image-off" class="w-8 h-8 text-slate-300"></i>
            <?php endif; ?>
          </div>
          <p class="text-[10px] text-slate-400 font-semibold mt-2">PNG / JPG &bull; otomatis diperkecil</p>
        </div>

        <div class="flex-1 min-w-0 w-full">
          <h3 class="text-sm font-extrabold text-slate-800 flex items-center gap-2">
            <i data-lucide="badge-check" class="w-4 h-4" style="color:<?php echo $APP['aksen']; ?>"></i>
            Logo Sekolah
          </h3>
          <p class="text-[11px] text-slate-500 mt-1 leading-relaxed">
            Logo tampil di sidebar, halaman login, kiosk gerbang, kartu anggota, kop surat, dan laporan.
            Gambar akan dikecilkan otomatis menjadi maksimal 280&nbsp;px agar ringan dibuka dari HP.
          </p>
          <input type="hidden" name="sekolah_logo_baru" id="logo-data" value="">
          <input type="file" id="logo-file" accept="image/png,image/jpeg,image/webp" class="hidden">
          <div class="flex flex-wrap items-center gap-2 mt-3">
            <button type="button" onclick="document.getElementById('logo-file').click()"
                    class="btn-glossy rounded-xl px-4 py-2 text-[11.5px] font-bold text-white inline-flex items-center gap-1.5">
              <i data-lucide="upload" class="w-3.5 h-3.5"></i> Pilih Gambar
            </button>
            <?php if ($ident['sekolah_logo'] !== ''): ?>
            <button type="submit" name="aksi" value="hapus_logo" formnovalidate
                    class="rounded-xl px-4 py-2 text-[11.5px] font-bold text-rose-600 bg-rose-50 border border-rose-200 hover:bg-rose-100 transition inline-flex items-center gap-1.5">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Hapus Logo
            </button>
            <?php endif; ?>
            <span id="logo-status" class="text-[10.5px] font-bold text-emerald-600 hidden"></span>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== Data utama ===== -->
    <div class="glass rounded-2xl p-5">
      <h3 class="text-sm font-extrabold text-slate-800 flex items-center gap-2 mb-4">
        <i data-lucide="building-2" class="w-4 h-4" style="color:<?php echo $APP['aksen']; ?>"></i>
        Data Sekolah
      </h3>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="md:col-span-2">
          <label class="lbl" for="nama_sekolah">Nama Sekolah <span class="text-rose-500">*</span></label>
          <input class="inp w-full" type="text" id="nama_sekolah" name="nama_sekolah" maxlength="120" required
                 placeholder="mis. SMA Negeri 1 Nusantara" value="<?php echo e($ident['nama_sekolah']); ?>">
        </div>
        <div>
          <label class="lbl" for="sekolah_npsn">NPSN</label>
          <input class="inp w-full" type="text" id="sekolah_npsn" name="sekolah_npsn" maxlength="20"
                 placeholder="mis. 20100001" value="<?php echo e($ident['sekolah_npsn']); ?>">
        </div>
        <div>
          <label class="lbl" for="sekolah_jenjang">Jenjang</label>
          <input class="inp w-full" type="text" id="sekolah_jenjang" name="sekolah_jenjang" maxlength="40"
                 placeholder="mis. SMA / SMK / SMP" value="<?php echo e($ident['sekolah_jenjang']); ?>">
        </div>
        <div class="md:col-span-2">
          <label class="lbl" for="sekolah_alamat">Alamat Lengkap</label>
          <textarea class="inp w-full" id="sekolah_alamat" name="sekolah_alamat" rows="2" maxlength="500"
                    placeholder="Jalan, nomor, kelurahan, kota, provinsi, kode pos"><?php echo e($ident['sekolah_alamat']); ?></textarea>
        </div>
        <div>
          <label class="lbl" for="sekolah_telepon">Telepon / WhatsApp</label>
          <input class="inp w-full" type="text" id="sekolah_telepon" name="sekolah_telepon" maxlength="30"
                 placeholder="mis. (021) 1234567" value="<?php echo e($ident['sekolah_telepon']); ?>">
        </div>
        <div>
          <label class="lbl" for="sekolah_email">Email Resmi</label>
          <input class="inp w-full" type="email" id="sekolah_email" name="sekolah_email" maxlength="100"
                 placeholder="mis. info@sekolah.sch.id" value="<?php echo e($ident['sekolah_email']); ?>">
        </div>
        <div>
          <label class="lbl" for="sekolah_website">Website</label>
          <input class="inp w-full" type="text" id="sekolah_website" name="sekolah_website" maxlength="120"
                 placeholder="mis. www.sekolah.sch.id" value="<?php echo e($ident['sekolah_website']); ?>">
        </div>
        <div>
          <label class="lbl" for="sekolah_motto">Motto / Tagline</label>
          <input class="inp w-full" type="text" id="sekolah_motto" name="sekolah_motto" maxlength="200"
                 placeholder="mis. Berprestasi, Berakhlak, Berbudaya" value="<?php echo e($ident['sekolah_motto']); ?>">
        </div>
      </div>
    </div>

    <!-- ===== Kepala sekolah ===== -->
    <div class="glass rounded-2xl p-5">
      <h3 class="text-sm font-extrabold text-slate-800 flex items-center gap-2 mb-4">
        <i data-lucide="user-round-check" class="w-4 h-4" style="color:<?php echo $APP['aksen']; ?>"></i>
        Kepala Sekolah <span class="text-[10px] font-semibold text-slate-400 normal-case tracking-normal">(untuk tanda tangan surat &amp; laporan)</span>
      </h3>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label class="lbl" for="sekolah_kepala">Nama Kepala Sekolah</label>
          <input class="inp w-full" type="text" id="sekolah_kepala" name="sekolah_kepala" maxlength="100"
                 placeholder="mis. Dr. Budi Santoso, M.Pd." value="<?php echo e($ident['sekolah_kepala']); ?>">
        </div>
        <div>
          <label class="lbl" for="sekolah_kepala_nip">NIP</label>
          <input class="inp w-full" type="text" id="sekolah_kepala_nip" name="sekolah_kepala_nip" maxlength="30"
                 placeholder="mis. 197012312345678901" value="<?php echo e($ident['sekolah_kepala_nip']); ?>">
        </div>
      </div>
      <p class="text-[10.5px] text-slate-400 mt-3 flex items-center gap-1.5">
        <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
        Nama kepala sekolah otomatis muncul pada kop surat bebas pustaka, surat panggilan BK, dan halaman laporan.
      </p>
    </div>

    <!-- Tombol simpan -->
    <div class="flex flex-wrap items-center justify-end gap-3">
      <a href="dashboard.php" class="rounded-xl px-5 py-2.5 text-[12px] font-bold text-slate-600 bg-white border border-slate-200 hover:bg-slate-50 transition">Batal</a>
      <button type="submit" name="aksi" value="simpan"
              class="btn-glossy rounded-xl px-6 py-2.5 text-[12px] font-bold text-white inline-flex items-center gap-2">
        <i data-lucide="save" class="w-4 h-4"></i> Simpan Identitas
      </button>
    </div>
  </form>
</main>

<script>
/* ---------- Pratinjau + kompres logo (canvas, tanpa library) ---------- */
(function () {
  var fileInput = document.getElementById('logo-file');
  var dataInput = document.getElementById('logo-data');
  var preview   = document.getElementById('logo-preview');
  var status    = document.getElementById('logo-status');

  function kompresGambar(file) {
    if (!file || !/^image\/(png|jpeg|jpg|webp)$/.test(file.type)) {
      if (window.pesanToast) { pesanToast('Gunakan gambar PNG, JPG, atau WebP.', 'err'); }
      return;
    }
    if (file.size > 4 * 1024 * 1024) {
      if (window.pesanToast) { pesanToast('Ukuran file maksimal 4 MB.', 'err'); }
      return;
    }
    var pembaca = new FileReader();
    pembaca.onload = function (ev) {
      var img = new Image();
      img.onload = function () {
        var MAKS = 280;
        var skala = Math.min(1, MAKS / Math.max(img.width, img.height));
        var w = Math.max(1, Math.round(img.width * skala));
        var h = Math.max(1, Math.round(img.height * skala));
        var canvas = document.createElement('canvas');
        canvas.width = w; canvas.height = h;
        var ctx = canvas.getContext('2d');
        if (file.type === 'image/png' || file.type === 'image/webp') {
          ctx.clearRect(0, 0, w, h);               /* pertahankan transparansi */
        } else {
          ctx.fillStyle = '#ffffff';               /* JPG: latar putih */
          ctx.fillRect(0, 0, w, h);
        }
        ctx.drawImage(img, 0, 0, w, h);
        var hasil = (file.type === 'image/png')
          ? canvas.toDataURL('image/png')
          : canvas.toDataURL('image/jpeg', 0.88);
        dataInput.value = hasil;
        preview.innerHTML = '<img src="' + hasil + '" alt="Pratinjau logo" class="w-full h-full object-contain">';
        status.textContent = 'Logo siap disimpan (' + w + 'x' + h + ' px). Jangan lupa klik Simpan.';
        status.classList.remove('hidden');
      };
      img.src = ev.target.result;
    };
    pembaca.readAsDataURL(file);
  }

  fileInput.addEventListener('change', function () {
    if (fileInput.files && fileInput.files[0]) { kompresGambar(fileInput.files[0]); }
  });
})();
</script>

<?php include '_footer.php'; ?>
