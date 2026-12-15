<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/obat.php
 * STOK OBAT & P3K UKS:
 *   - Banner peringatan: stok kritis (amber), kedaluwarsa <= 60
 *     hari (amber), sudah kedaluwarsa (merah)
 *   - CRUD lengkap via modal: tambah, edit, hapus
 *   - Aksi cepat "Tambah Stok" (jumlah + catatan)
 *   - DataTable pencarian / sorting / pagination
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran: khusus petugas UKS ---------- */
if (!boleh(array('admin', 'uks'))) {
    flash_err('Khusus petugas UKS.');
    header('Location: dashboard.php');
    exit;
}

function angka_desimal($nilai) {
    $nilai = str_replace(',', '.', trim((string) $nilai));
    if ($nilai === '' || !is_numeric($nilai)) { return 0; }
    return (float) $nilai;
}

function tanggal_valid($tanggal) {
    return ($tanggal !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) && strtotime($tanggal) !== false) ? $tanggal : null;
}

/* ============================================================
 * PROSES POST (POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Tambah obat ---------- */
    if ($aksi === 'tambah_obat') {
        $nama        = isset($_POST['nama']) ? trim((string) $_POST['nama']) : '';
        $satuan      = isset($_POST['satuan']) ? trim((string) $_POST['satuan']) : 'tablet';
        $stok        = angka_desimal(isset($_POST['stok']) ? $_POST['stok'] : '0');
        $min_stok    = angka_desimal(isset($_POST['min_stok']) ? $_POST['min_stok'] : '0');
        $kedaluwarsa = tanggal_valid(isset($_POST['kedaluwarsa']) ? trim((string) $_POST['kedaluwarsa']) : '');

        if ($nama === '') {
            flash_err('Nama obat wajib diisi.');
        } else {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO bkuks_obat (nama, satuan, stok, min_stok, kedaluwarsa) VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($ins, 'ssdds', $nama, $satuan, $stok, $min_stok, $kedaluwarsa);
            if (mysqli_stmt_execute($ins)) {
                flash_ok('Obat <b>' . htmlspecialchars($nama) . '</b> berhasil ditambahkan ke stok UKS.');
            } else {
                flash_err('Gagal menyimpan obat.');
            }
        }
        header('Location: obat.php'); exit;
    }

    /* ---------- Edit obat ---------- */
    if ($aksi === 'edit_obat') {
        $id          = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $nama        = isset($_POST['nama']) ? trim((string) $_POST['nama']) : '';
        $satuan      = isset($_POST['satuan']) ? trim((string) $_POST['satuan']) : 'tablet';
        $stok        = angka_desimal(isset($_POST['stok']) ? $_POST['stok'] : '0');
        $min_stok    = angka_desimal(isset($_POST['min_stok']) ? $_POST['min_stok'] : '0');
        $kedaluwarsa = tanggal_valid(isset($_POST['kedaluwarsa']) ? trim((string) $_POST['kedaluwarsa']) : '');

        if ($id <= 0 || $nama === '') {
            flash_err('Data edit tidak lengkap (nama obat wajib diisi).');
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE bkuks_obat SET nama = ?, satuan = ?, stok = ?, min_stok = ?, kedaluwarsa = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'ssddsi', $nama, $satuan, $stok, $min_stok, $kedaluwarsa, $id);
            if (mysqli_stmt_execute($upd)) {
                flash_ok('Data obat <b>' . htmlspecialchars($nama) . '</b> berhasil diperbarui.');
            } else {
                flash_err('Gagal memperbarui data obat.');
            }
        }
        header('Location: obat.php'); exit;
    }

    /* ---------- Hapus obat ---------- */
    if ($aksi === 'hapus_obat') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $stmtN = mysqli_prepare($koneksi, "SELECT nama FROM bkuks_obat WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtN, 'i', $id);
        mysqli_stmt_execute($stmtN);
        $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtN));

        if (!$baris) {
            flash_err('Obat tidak ditemukan.');
        } else {
            $del = mysqli_prepare($koneksi, "DELETE FROM bkuks_obat WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Obat <b>' . htmlspecialchars($baris['nama']) . '</b> berhasil dihapus dari stok.');
            } else {
                flash_err('Gagal menghapus obat.');
            }
        }
        header('Location: obat.php'); exit;
    }

    /* ---------- Tambah stok cepat ---------- */
    if ($aksi === 'tambah_stok') {
        $id      = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $jumlah  = angka_desimal(isset($_POST['jumlah']) ? $_POST['jumlah'] : '0');
        $catatan = isset($_POST['catatan']) ? trim((string) $_POST['catatan']) : '';

        if ($id <= 0 || $jumlah <= 0) {
            flash_err('Jumlah tambahan stok harus lebih dari 0.');
        } else {
            $stmtN = mysqli_prepare($koneksi, "SELECT nama FROM bkuks_obat WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtN, 'i', $id);
            mysqli_stmt_execute($stmtN);
            $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtN));

            if (!$baris) {
                flash_err('Obat tidak ditemukan.');
            } else {
                $upd = mysqli_prepare($koneksi, "UPDATE bkuks_obat SET stok = stok + ? WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'di', $jumlah, $id);
                if (mysqli_stmt_execute($upd)) {
                    $pesan = 'Stok <b>' . htmlspecialchars($baris['nama']) . '</b> ditambah <b>' .
                        rtrim(rtrim(number_format($jumlah, 1, ',', '.'), '0'), ',') . '</b>.';
                    if ($catatan !== '') { $pesan .= ' Catatan: ' . htmlspecialchars($catatan); }
                    flash_ok($pesan);
                } else {
                    flash_err('Gagal menambah stok.');
                }
            }
        }
        header('Location: obat.php'); exit;
    }

    header('Location: obat.php'); exit;
}

/* ---------- Data obat ---------- */
$daftar_obat = array();
$res = mysqli_query($koneksi, "SELECT * FROM bkuks_obat ORDER BY nama ASC");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $daftar_obat[] = $row; } }

/* ---------- Kelompok peringatan ---------- */
$stok_kritis    = array();
$kedaluwarsa_60 = array();
$kedaluwarsa_lewat = array();
foreach ($daftar_obat as $o) {
    if ((float) $o['stok'] <= (float) $o['min_stok']) { $stok_kritis[] = $o; }
    if ($o['kedaluwarsa'] !== null && $o['kedaluwarsa'] !== '' && $o['kedaluwarsa'] !== '0000-00-00') {
        $tsK = strtotime($o['kedaluwarsa']);
        $hari = floor(($tsK - strtotime(date('Y-m-d'))) / 86400);
        if ($tsK < strtotime(date('Y-m-d'))) {
            $kedaluwarsa_lewat[] = $o;
        } elseif ($hari <= 60) {
            $kedaluwarsa_60[] = $o;
        }
    }
}

function badge_kedaluwarsa($tanggal) {
    if ($tanggal === null || $tanggal === '' || $tanggal === '0000-00-00') { return '<span class="text-slate-400 font-bold text-xs">-</span>'; }
    $tsK = strtotime($tanggal);
    $hari = (int) floor(($tsK - strtotime(date('Y-m-d'))) / 86400);
    if ($tsK < strtotime(date('Y-m-d'))) {
        return badge_pill('Kedaluwarsa ' . abs($hari) . ' hari lalu', 'rose');
    }
    if ($hari <= 60) {
        return badge_pill($hari . ' hari lagi', 'amber');
    }
    return '<span class="text-xs font-bold text-slate-600">' . e(tgl_id($tanggal, false)) . '</span>';
}

function format_stok($angka) {
    return rtrim(rtrim(number_format((float) $angka, 1, ',', '.'), '0'), ',');
}

$aktif    = 'obat';
$judul    = 'Stok Obat & P3K';
$subjudul = 'Persediaan obat UKS: stok kritis, kedaluwarsa, dan riwayat pemakaian';
require '_header.php';
?>

<!-- ================= BANNER PERINGATAN ================= -->
<?php if (count($stok_kritis) > 0 || count($kedaluwarsa_60) > 0 || count($kedaluwarsa_lewat) > 0): ?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-5">

  <?php if (count($kedaluwarsa_lewat) > 0): ?>
  <div class="rounded-2xl border border-rose-300 bg-rose-50/80 p-4">
    <p class="text-xs font-extrabold text-rose-700 flex items-center gap-1.5 mb-2">
      <i data-lucide="octagon-alert" class="w-4 h-4"></i> SUDAH KEDALUWARSA (<?php echo count($kedaluwarsa_lewat); ?>)
    </p>
    <div class="space-y-1.5">
      <?php foreach ($kedaluwarsa_lewat as $o): ?>
      <p class="text-[11px] font-bold text-rose-700"><?php echo e($o['nama']); ?> &mdash; <?php echo e(tgl_id($o['kedaluwarsa'], false)); ?> <span class="font-semibold text-rose-500">(segera keluarkan dari lemari)</span></p>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if (count($kedaluwarsa_60) > 0): ?>
  <div class="rounded-2xl border border-amber-300 bg-amber-50/80 p-4">
    <p class="text-xs font-extrabold text-amber-700 flex items-center gap-1.5 mb-2">
      <i data-lucide="timer" class="w-4 h-4"></i> KEDALUWARSA &le; 60 HARI (<?php echo count($kedaluwarsa_60); ?>)
    </p>
    <div class="space-y-1.5">
      <?php foreach ($kedaluwarsa_60 as $o): ?>
      <p class="text-[11px] font-bold text-amber-700"><?php echo e($o['nama']); ?> &mdash; <?php echo e(tgl_id($o['kedaluwarsa'], false)); ?></p>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if (count($stok_kritis) > 0): ?>
  <div class="rounded-2xl border border-amber-300 bg-amber-50/80 p-4">
    <p class="text-xs font-extrabold text-amber-700 flex items-center gap-1.5 mb-2">
      <i data-lucide="package-minus" class="w-4 h-4"></i> STOK KRITIS (<?php echo count($stok_kritis); ?>)
    </p>
    <div class="space-y-1.5">
      <?php foreach ($stok_kritis as $o): ?>
      <p class="text-[11px] font-bold text-amber-700"><?php echo e($o['nama']); ?> &mdash; sisa <?php echo e(format_stok($o['stok'])); ?> <?php echo e($o['satuan']); ?> (min <?php echo e(format_stok($o['min_stok'])); ?>)</p>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="rounded-2xl border border-emerald-300 bg-emerald-50/80 p-4 mb-5 flex items-center gap-3">
  <i data-lucide="shield-check" class="w-5 h-5 text-emerald-600 shrink-0"></i>
  <p class="text-xs font-bold text-emerald-700">Semua stok obat dalam kondisi aman: tidak ada yang kritis maupun mendekati kedaluwarsa (60 hari ke depan).</p>
</div>
<?php endif; ?>

<!-- ================= TABEL STOK OBAT ================= -->
<div class="glass rounded-2xl p-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold text-sm flex items-center gap-2">
      <i data-lucide="pill" class="w-4 h-4 text-emerald-500"></i> Daftar Stok Obat &amp; P3K
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_obat); ?> item</span>
    </h2>
    <div class="flex items-center gap-2">
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-obat" type="text" placeholder="Cari obat..."
               class="w-40 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-emerald-400/60 transition-all">
      </div>
      <button type="button" onclick="bukaModal('modal-tambah-obat')" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-1.5">
        <i data-lucide="plus" class="w-4 h-4 text-white"></i> Tambah Obat
      </button>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[760px]" id="tabel-obat">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Nama Obat</th>
          <th class="px-3 py-3 font-extrabold">Satuan</th>
          <th class="px-3 py-3 font-extrabold">Stok</th>
          <th class="px-3 py-3 font-extrabold">Min Stok</th>
          <th class="px-3 py-3 font-extrabold">Kedaluwarsa</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_obat) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada obat. Klik Tambah Obat untuk mengisi stok awal.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_obat as $o): ?>
        <?php $kritis = ((float) $o['stok'] <= (float) $o['min_stok']); ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-800 text-xs"><?php echo e($o['nama']); ?></td>
          <td class="px-3 py-3 text-slate-600 text-xs font-semibold"><?php echo e($o['satuan']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($o['stok']); ?>">
            <?php if ($kritis): ?>
            <span class="badge border-rose-400/50 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current animate-pulse"></span><?php echo e(format_stok($o['stok'])); ?></span>
            <?php else: ?>
            <span class="text-xs font-extrabold text-slate-700"><?php echo e(format_stok($o['stok'])); ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 text-slate-500 text-xs font-semibold"><?php echo e(format_stok($o['min_stok'])); ?></td>
          <td class="px-3 py-3 whitespace-nowrap" data-nilai="<?php echo e($o['kedaluwarsa'] !== null && $o['kedaluwarsa'] !== '' && $o['kedaluwarsa'] !== '0000-00-00' ? tgl_id($o['kedaluwarsa'], false) : ''); ?>"><?php echo badge_kedaluwarsa($o['kedaluwarsa']); ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Tambah stok"
                      onclick='bukaTambahStok(<?php echo json_encode(array("id" => (int) $o["id"], "nama" => $o["nama"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                      class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 flex items-center justify-center hover:bg-emerald-500/25 transition">
                <i data-lucide="package-plus" class="w-4 h-4"></i>
              </button>
              <button type="button" title="Edit obat"
                      onclick='bukaFormEditObat(<?php echo json_encode(array("id" => (int) $o["id"], "nama" => $o["nama"], "satuan" => $o["satuan"], "stok" => $o["stok"], "min_stok" => $o["min_stok"], "kedaluwarsa" => (string) $o["kedaluwarsa"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                      class="w-8 h-8 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 flex items-center justify-center hover:bg-indigo-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="obat.php" onsubmit="return confirm('Yakin hapus obat ini dari stok?');">
                <input type="hidden" name="aksi" value="hapus_obat">
                <input type="hidden" name="id" value="<?php echo (int) $o['id']; ?>">
                <button type="submit" title="Hapus obat"
                        class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                  <i data-lucide="trash-2" class="w-4 h-4"></i>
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

<!-- ================= MODAL TAMBAH OBAT ================= -->
<div id="modal-tambah-obat" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-tambah-obat')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="package-plus" class="w-4 h-4 text-emerald-600"></i> Tambah Obat Baru
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-tambah-obat')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="obat.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tambah_obat">
        <div>
          <label class="lbl">Nama Obat *</label>
          <input type="text" name="nama" required placeholder="mis. Paracetamol 500 mg" class="inp">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Satuan</label>
            <input type="text" name="satuan" value="tablet" placeholder="tablet / botol / pcs" class="inp">
          </div>
          <div>
            <label class="lbl">Kedaluwarsa</label>
            <input type="date" name="kedaluwarsa" class="inp">
          </div>
          <div>
            <label class="lbl">Stok Awal</label>
            <input type="number" name="stok" step="0.1" min="0" value="0" class="inp">
          </div>
          <div>
            <label class="lbl">Stok Minimum</label>
            <input type="number" name="min_stok" step="0.1" min="0" value="0" class="inp">
            <p class="text-[10px] text-slate-400 mt-1">Peringatan muncul bila stok &le; nilai ini.</p>
          </div>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-tambah-obat')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4 text-white"></i> Simpan Obat
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL EDIT OBAT ================= -->
<div id="modal-edit-obat" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-edit-obat')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i> Edit Data Obat
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-edit-obat')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="obat.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="edit_obat">
        <input type="hidden" name="id" id="edit-obat-id">
        <div>
          <label class="lbl">Nama Obat *</label>
          <input type="text" name="nama" id="edit-obat-nama" required class="inp">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Satuan</label>
            <input type="text" name="satuan" id="edit-obat-satuan" class="inp">
          </div>
          <div>
            <label class="lbl">Kedaluwarsa</label>
            <input type="date" name="kedaluwarsa" id="edit-obat-kedaluwarsa" class="inp">
          </div>
          <div>
            <label class="lbl">Stok</label>
            <input type="number" name="stok" id="edit-obat-stok" step="0.1" min="0" class="inp">
          </div>
          <div>
            <label class="lbl">Stok Minimum</label>
            <input type="number" name="min_stok" id="edit-obat-min" step="0.1" min="0" class="inp">
          </div>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-edit-obat')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4 text-white"></i> Simpan Perubahan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL TAMBAH STOK ================= -->
<div id="modal-tambah-stok" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-tambah-stok')">
  <div class="modal-kartu" style="max-width:440px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="package-plus" class="w-4 h-4 text-emerald-600"></i> Tambah Stok
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-tambah-stok')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="obat.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tambah_stok">
        <input type="hidden" name="id" id="stok-obat-id">
        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 flex items-center gap-2.5">
          <i data-lucide="pill" class="w-4 h-4 text-emerald-600 shrink-0"></i>
          <p class="text-xs font-extrabold text-slate-700" id="stok-obat-nama">-</p>
        </div>
        <div>
          <label class="lbl">Jumlah Tambahan *</label>
          <input type="number" name="jumlah" id="stok-jumlah" step="0.1" min="0.1" required placeholder="mis. 20" class="inp">
        </div>
        <div>
          <label class="lbl">Catatan Pengadaan</label>
          <input type="text" name="catatan" placeholder="mis. Beli di apotek Mitra, 2 lusin" class="inp">
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-tambah-stok')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4 text-white"></i> Simpan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-obat',
  cari: '#cari-obat',
  kolomNoSort: [5],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

function bukaFormEditObat(data) {
  document.getElementById('edit-obat-id').value          = data.id;
  document.getElementById('edit-obat-nama').value        = data.nama;
  document.getElementById('edit-obat-satuan').value      = data.satuan;
  document.getElementById('edit-obat-stok').value        = data.stok;
  document.getElementById('edit-obat-min').value         = data.min_stok;
  document.getElementById('edit-obat-kedaluwarsa').value = data.kedaluwarsa === null ? '' : data.kedaluwarsa;
  bukaModal('modal-edit-obat');
}

function bukaTambahStok(data) {
  document.getElementById('stok-obat-id').value   = data.id;
  document.getElementById('stok-obat-nama').textContent = data.nama;
  document.getElementById('stok-jumlah').value    = '';
  bukaModal('modal-tambah-stok');
}
</script>

<?php require '_footer.php'; ?>
