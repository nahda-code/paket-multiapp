<?php
/* ============================================================
 * E-SARPRAS - admin/audit.php
 * AUDIT STOCK OPNAME (mobile friendly):
 *   - Panel scan: hidScanner / input kode -> GET ?kode= tampil
 *     kartu item + form kondisi & catatan -> POST simpan.
 *   - Sesi otomatis per semester (Ganjil/Genap + tahun ajaran).
 *   - Riwayat audit (DataTables) per sesi.
 * Scope: kabeng/toolman hanya barang di ruangan yang diampu.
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

/* ---------- Sesi semester otomatis ---------- */
$bulan = (int) date('n');
$tahun = (int) date('Y');
if ($bulan <= 6) {
    $sesi_aktif = 'Genap ' . ($tahun - 1) . '/' . $tahun;
} else {
    $sesi_aktif = 'Ganjil ' . $tahun . '/' . ($tahun + 1);
}

/* ============================================================
 * AKSI POST: simpan hasil audit satu barang
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'simpan_audit') {
        $item_id  = isset($_POST['item_id']) ? (int) $_POST['item_id'] : 0;
        $kondisi  = isset($_POST['kondisi']) ? trim($_POST['kondisi']) : 'Baik';
        $catatan  = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';
        $perbarui = isset($_POST['perbarui_kondisi']) ? 1 : 0;
        if (!in_array($kondisi, daftar_kondisi(), true)) { $kondisi = 'Baik'; }

        /* Cek item + scope */
        $stmt = mysqli_prepare($koneksi,
            "SELECT id, kode_barang, nama_barang, kondisi, ruangan_id FROM items WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $item_id);
        mysqli_stmt_execute($stmt);
        $item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        $di_luar = false;
        if ($item && count($ids_diampu) > 0 && !in_array((int) $item['ruangan_id'], $ids_diampu, true)) {
            $di_luar = true;
        }

        if (!$item) {
            flash_err('Barang tidak ditemukan.');
        } elseif ($di_luar) {
            flash_err('Barang ini berada di luar ruangan yang Anda ampu.');
        } else {
            $stmt = mysqli_prepare($koneksi,
                "INSERT INTO sarpras_audit (item_id, tanggal, kondisi, sesi, catatan, admin_id)
                 VALUES (?, CURDATE(), ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE kondisi = VALUES(kondisi), tanggal = VALUES(tanggal),
                     catatan = VALUES(catatan), admin_id = VALUES(admin_id)");
            mysqli_stmt_bind_param($stmt, 'isssi', $item['id'], $kondisi, $sesi_aktif, $catatan, $admin_id);
            $ok = mysqli_stmt_execute($stmt);
            if ($ok && $perbarui === 1 && $kondisi !== $item['kondisi']) {
                $upd = mysqli_prepare($koneksi, "UPDATE items SET kondisi = ? WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'si', $kondisi, $item['id']);
                mysqli_stmt_execute($upd);
            }
            if ($ok) {
                flash_ok('Audit <b>' . e($item['kode_barang']) . ' - ' . e($item['nama_barang']) . '</b> tersimpan (sesi ' . e($sesi_aktif) . ')' .
                    ($perbarui === 1 ? ', kondisi aset diperbarui ke <b>' . e($kondisi) . '</b>.' : '.'));
            } else {
                flash_err('Gagal menyimpan hasil audit.');
            }
        }
        header('Location: audit.php');
        exit;
    }

    header('Location: audit.php');
    exit;
}

/* ============================================================
 * GET ?kode= -> kartu item siap audit
 * ============================================================ */
$kode_scan = isset($_GET['kode']) ? trim($_GET['kode']) : '';
$item_audit = null;
$item_di_luar = false;
if ($kode_scan !== '') {
    $stmt = mysqli_prepare($koneksi,
        "SELECT i.*, r.kode AS kode_ruangan, r.nama AS nama_ruangan,
                a.kondisi AS kondisi_terakhir, a.tanggal AS audit_terakhir
         FROM items i
         LEFT JOIN ruangan r ON r.id = i.ruangan_id
         LEFT JOIN sarpras_audit a ON a.item_id = i.id AND a.sesi = ?
         WHERE i.kode_barang = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ss', $sesi_aktif, $kode_scan);
    mysqli_stmt_execute($stmt);
    $item_audit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if ($item_audit && count($ids_diampu) > 0 && !in_array((int) $item_audit['ruangan_id'], $ids_diampu, true)) {
        $item_di_luar = true;
    }
}

/* ============================================================
 * RIWAYAT AUDIT
 * ============================================================ */
$condScope = '';
if (count($ids_diampu) > 0) {
    $condScope = " WHERE i.ruangan_id IN (" . implode(',', $ids_diampu) . ")";
}
$res_h = mysqli_query($koneksi,
    "SELECT a.*, i.kode_barang, i.nama_barang, r.kode AS kode_ruangan, r.nama AS nama_ruangan, a2.nama AS auditor
     FROM sarpras_audit a
     JOIN items i ON i.id = a.item_id
     LEFT JOIN ruangan r ON r.id = i.ruangan_id
     LEFT JOIN admins a2 ON a2.id = a.admin_id" . $condScope . "
     ORDER BY a.tanggal DESC, a.id DESC
     LIMIT 500");
$riwayat_audit = array();
while ($row = mysqli_fetch_assoc($res_h)) { $riwayat_audit[] = $row; }

$aktif    = 'audit';
$judul    = 'Audit Stock Opname';
$subjudul = 'Scan stiker mini tiap barang per semester (tanpa kertas)';
require '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= PANEL SCAN ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="scan-barcode" class="w-5 h-5 text-pink-600"></i> Panel Scan Audit
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">
      Bawa HP / scanner, tembak stiker mini tiap barang. Kondisi tercatat per sesi semester.
    </p>
    <div class="rounded-xl border border-pink-300 bg-pink-500/[0.06] px-4 py-3 mb-4 flex items-center gap-2">
      <i data-lucide="calendar-range" class="w-4 h-4 text-pink-600 shrink-0"></i>
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-pink-500">Sesi Berjalan (otomatis)</p>
        <p class="text-sm font-extrabold text-slate-800"><?php echo e($sesi_aktif); ?></p>
      </div>
    </div>

    <form method="GET" action="audit.php" class="space-y-3">
      <div>
        <label class="lbl">Kode Barang (scan / ketik)</label>
        <input type="text" name="kode" id="input-scan" value="<?php echo e($kode_scan); ?>" autofocus
               autocomplete="off" spellcheck="false" placeholder="tembak stiker INV-xxxx lalu Enter" class="inp !h-14 !text-base font-bold tracking-wide">
      </div>
      <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="search" class="w-4 h-4"></i> Cari Barang
      </button>
    </form>

    <div class="mt-4 rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3">
      <p class="text-[10px] text-slate-500 leading-relaxed flex items-start gap-1.5">
        <i data-lucide="smartphone" class="w-3.5 h-3.5 shrink-0 mt-0.5 text-slate-400"></i>
        <span><b>Bawa HP</b> langsung ke ruangan, scan stiker mini tiap barang satu per satu. Hasil audit tersimpan per sesi &mdash; barang yang sama di-scan ulang hanya memperbarui data.</span>
      </p>
    </div>
  </div>

  <!-- ================= KARTU BARANG SIAP AUDIT ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <?php if ($kode_scan === ''): ?>
    <div class="text-center py-14">
      <i data-lucide="clipboard-list" class="w-10 h-10 text-slate-300 mx-auto"></i>
      <p class="text-sm text-slate-400 font-semibold mt-3">Scan atau ketik kode barang untuk memulai audit.</p>
    </div>
    <?php elseif ($item_di_luar): ?>
    <div class="text-center py-14">
      <i data-lucide="shield-alert" class="w-10 h-10 text-rose-400 mx-auto"></i>
      <p class="text-sm text-rose-500 font-bold mt-3">Barang berada di luar ruangan yang Anda ampu.</p>
    </div>
    <?php elseif (!$item_audit): ?>
    <div class="text-center py-14">
      <i data-lucide="search-x" class="w-10 h-10 text-slate-300 mx-auto"></i>
      <p class="text-sm text-slate-400 font-semibold mt-3">Kode <b><?php echo e($kode_scan); ?></b> tidak ditemukan di inventaris.</p>
    </div>
    <?php else: ?>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Barang Ditemukan</p>
        <h2 class="font-extrabold text-lg leading-tight mt-0.5"><?php echo e($item_audit['nama_barang']); ?></h2>
        <p class="text-xs text-slate-500 font-semibold mt-1">
          <span class="font-bold text-cyan-700"><?php echo e($item_audit['kode_barang']); ?></span> &bull;
          <?php echo e($item_audit['nama_ruangan'] ? $item_audit['kode_ruangan'] . ' - ' . $item_audit['nama_ruangan'] : 'tanpa ruangan'); ?> &bull;
          kategori <?php echo e($item_audit['kategori']); ?>
        </p>
      </div>
      <div class="text-right">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Audit Sesi Ini</p>
        <p class="text-xs font-bold mt-1">
          <?php echo $item_audit['kondisi_terakhir'] ? badge_kondisi($item_audit['kondisi_terakhir']) : '<span class="text-slate-400 text-[10px]">belum diaudit</span>'; ?>
          <?php if ($item_audit['audit_terakhir']): ?>
          <span class="block text-[10px] text-slate-400 mt-1"><?php echo tgl_id($item_audit['audit_terakhir'], false); ?></span>
          <?php endif; ?>
        </p>
      </div>
    </div>

    <form method="POST" action="audit.php" class="space-y-3" autocomplete="off">
      <input type="hidden" name="aksi" value="simpan_audit">
      <input type="hidden" name="item_id" value="<?php echo (int) $item_audit['id']; ?>">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="lbl">Kondisi Sekarang</label>
          <select name="kondisi" id="audit-kondisi" class="inp">
            <?php foreach (daftar_kondisi() as $k): ?>
            <option value="<?php echo e($k); ?>" <?php echo $k === ($item_audit['kondisi'] ? $item_audit['kondisi'] : 'Baik') ? 'selected' : ''; ?>><?php echo e($k); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="lbl">Catatan (opsional)</label>
          <input type="text" name="catatan" class="inp" placeholder="mis. kipas berisik, keyboard minus">
        </div>
      </div>
      <label class="flex items-start gap-3 rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 cursor-pointer hover:bg-slate-100 transition">
        <input type="checkbox" name="perbarui_kondisi" class="mt-0.5 w-4 h-4 accent-pink-500" checked>
        <span class="text-xs leading-relaxed">
          <b class="text-slate-800">Perbarui kondisi aset</b><br>
          <span class="text-slate-500">Sekaligus ubah kondisi barang di data inventaris (menu Aset Inventaris).</span>
        </span>
      </label>
      <div class="flex gap-2">
        <a href="audit.php" class="h-11 px-4 rounded-xl glass glass-hover flex items-center gap-2 text-xs font-bold text-slate-700">
          <i data-lucide="rotate-ccw" class="w-4 h-4"></i> Reset
        </a>
        <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
          <i data-lucide="save" class="w-4 h-4"></i> Simpan Audit
        </button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</div>

<!-- ================= RIWAYAT AUDIT ================= -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2">
      <i data-lucide="history" class="w-5 h-5 text-pink-600"></i> Riwayat Audit
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($riwayat_audit); ?> entri</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-audit" type="text" placeholder="Cari kode / sesi / ruangan..."
             class="w-44 sm:w-60 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[860px]" id="tabel-audit">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Sesi</th>
          <th class="px-3 py-3 font-extrabold">Tanggal</th>
          <th class="px-3 py-3 font-extrabold">Kode</th>
          <th class="px-3 py-3 font-extrabold">Nama Barang</th>
          <th class="px-3 py-3 font-extrabold">Ruangan</th>
          <th class="px-3 py-3 font-extrabold">Kondisi</th>
          <th class="px-3 py-3 font-extrabold">Catatan</th>
          <th class="px-3 py-3 font-extrabold">Auditor</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($riwayat_audit) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Belum ada riwayat audit.</td></tr>
        <?php endif; ?>
        <?php foreach ($riwayat_audit as $a): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 text-xs font-bold text-slate-700 whitespace-nowrap"><?php echo e($a['sesi']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600 whitespace-nowrap" data-nilai="<?php echo e($a['tanggal']); ?>"><?php echo tgl_id($a['tanggal'], false); ?></td>
          <td class="px-3 py-3 font-bold text-cyan-700 whitespace-nowrap"><?php echo e($a['kode_barang']); ?></td>
          <td class="px-3 py-3 text-xs font-semibold"><?php echo e($a['nama_barang']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-500"><?php echo e($a['nama_ruangan'] ? $a['kode_ruangan'] . ' - ' . $a['nama_ruangan'] : '-'); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($a['kondisi']); ?>"><?php echo badge_kondisi($a['kondisi']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-500 max-w-[200px]"><?php echo e($a['catatan'] ? $a['catatan'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($a['auditor'] ? $a['auditor'] : '-'); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-audit', cari: '#cari-audit', kolomNoSort: [], perHalaman: [10, 25, 50, 0], awal: 10 });

/* Scanner HID: kode terbaca -> langsung buka kartu barang */
if (window.hidScanner) {
  hidScanner(function (kode) {
    if (kode) { window.location.href = 'audit.php?kode=' + encodeURIComponent(kode); }
  });
}
/* Enter di kolom input juga mengirim form (perilaku default) */
</script>

<?php require '_footer.php'; ?>
