<?php
/* ============================================================
 * E-SARPRAS - admin/bahan.php
 * BAHAN HABIS PAKAI (consumables lab):
 *   - CRUD bahan (nama, satuan, stok awal, min stok, ruangan)
 *   - Banner stok kritis (stok <= min_stok)
 *   - Tambah Stok (log Masuk) & Pakai (log Keluar, validasi stok)
 *   - Riwayat log 15 terakhir
 * Scope: kabeng/toolman hanya ruangan yang diampu.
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

$SATUAN = array('pcs', 'roll', 'gram', 'rim', 'liter', 'unit');
$ids_diampu = ruangan_diampu();

/* Cek bahan masih dalam scope (untuk POST) */
function bahan_dalam_scope($koneksi, $ids_diampu, $bahan_id) {
    $stmt = mysqli_prepare($koneksi, "SELECT ruangan_id FROM sarpras_bahan WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $bahan_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$row) { return false; }
    if (count($ids_diampu) === 0) { return true; }
    return in_array((int) $row['ruangan_id'], $ids_diampu, true);
}

/* ============================================================
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $bahan_id = isset($_POST['bahan_id']) ? (int) $_POST['bahan_id'] : 0;
    $ruangan_id = isset($_POST['ruangan_id']) ? (int) $_POST['ruangan_id'] : 0;
    if ($ruangan_id > 0 && count($ids_diampu) > 0 && !in_array($ruangan_id, $ids_diampu, true)) {
        $ruangan_id = 0;
    }

    if ($aksi === 'tambah_bahan') {
        $nama     = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $satuan   = isset($_POST['satuan']) ? trim($_POST['satuan']) : 'pcs';
        $stok     = (float) str_replace(',', '.', isset($_POST['stok']) ? $_POST['stok'] : '0');
        $min_stok = (float) str_replace(',', '.', isset($_POST['min_stok']) ? $_POST['min_stok'] : '0');
        if (!in_array($satuan, $SATUAN, true)) { $satuan = 'pcs'; }
        if ($stok < 0) { $stok = 0; }
        if ($min_stok < 0) { $min_stok = 0; }

        if ($nama === '') {
            flash_err('Nama bahan wajib diisi.');
        } else {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO sarpras_bahan (nama, satuan, stok, min_stok, ruangan_id) VALUES (?, ?, ?, ?, ?)");
            $ruanganNull = ($ruangan_id > 0) ? $ruangan_id : null;
            mysqli_stmt_bind_param($ins, 'ssddi', $nama, $satuan, $stok, $min_stok, $ruanganNull);
            if (mysqli_stmt_execute($ins)) {
                flash_ok('Bahan <b>' . e($nama) . '</b> tersimpan.');
            } else {
                flash_err('Gagal menyimpan bahan.');
            }
        }
        header('Location: bahan.php');
        exit;
    }

    if ($aksi === 'edit_bahan') {
        if (!bahan_dalam_scope($koneksi, $ids_diampu, $bahan_id)) {
            flash_err('Bahan tidak ditemukan / di luar ruangan yang Anda ampu.');
        } else {
            $nama     = isset($_POST['nama']) ? trim($_POST['nama']) : '';
            $satuan   = isset($_POST['satuan']) ? trim($_POST['satuan']) : 'pcs';
            $min_stok = (float) str_replace(',', '.', isset($_POST['min_stok']) ? $_POST['min_stok'] : '0');
            if (!in_array($satuan, $SATUAN, true)) { $satuan = 'pcs'; }
            if ($min_stok < 0) { $min_stok = 0; }
            if ($nama === '') {
                flash_err('Nama bahan wajib diisi.');
            } else {
                $upd = mysqli_prepare($koneksi,
                    "UPDATE sarpras_bahan SET nama = ?, satuan = ?, min_stok = ?, ruangan_id = ? WHERE id = ?");
                $ruanganNull = ($ruangan_id > 0) ? $ruangan_id : null;
                mysqli_stmt_bind_param($upd, 'ssdii', $nama, $satuan, $min_stok, $ruanganNull, $bahan_id);
                if (mysqli_stmt_execute($upd)) {
                    flash_ok('Data bahan diperbarui.');
                } else {
                    flash_err('Gagal memperbarui bahan.');
                }
            }
        }
        header('Location: bahan.php');
        exit;
    }

    if ($aksi === 'hapus_bahan') {
        if (!bahan_dalam_scope($koneksi, $ids_diampu, $bahan_id)) {
            flash_err('Bahan tidak ditemukan / di luar ruangan yang Anda ampu.');
        } else {
            $delL = mysqli_prepare($koneksi, "DELETE FROM sarpras_bahan_log WHERE bahan_id = ?");
            mysqli_stmt_bind_param($delL, 'i', $bahan_id);
            mysqli_stmt_execute($delL);
            $del = mysqli_prepare($koneksi, "DELETE FROM sarpras_bahan WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $bahan_id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Bahan beserta riwayat lognya dihapus.');
            } else {
                flash_err('Gagal menghapus bahan.');
            }
        }
        header('Location: bahan.php');
        exit;
    }

    if ($aksi === 'tambah_stok') {
        if (!bahan_dalam_scope($koneksi, $ids_diampu, $bahan_id)) {
            flash_err('Bahan tidak ditemukan / di luar ruangan yang Anda ampu.');
        } else {
            $jumlah     = (float) str_replace(',', '.', isset($_POST['jumlah']) ? $_POST['jumlah'] : '0');
            $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
            if ($jumlah <= 0) {
                flash_err('Jumlah masuk harus lebih dari 0.');
            } else {
                $upd = mysqli_prepare($koneksi, "UPDATE sarpras_bahan SET stok = stok + ? WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'di', $jumlah, $bahan_id);
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO sarpras_bahan_log (bahan_id, jenis, jumlah, tanggal, keterangan, admin_id) VALUES (?, 'Masuk', ?, CURDATE(), ?, ?)");
                mysqli_stmt_bind_param($ins, 'idsi', $bahan_id, $jumlah, $keterangan, $admin_id);
                if (mysqli_stmt_execute($upd) && mysqli_stmt_execute($ins)) {
                    flash_ok('Stok bahan bertambah <b>' . $jumlah . '</b>.');
                } else {
                    flash_err('Gagal mencatat masuk stok.');
                }
            }
        }
        header('Location: bahan.php');
        exit;
    }

    if ($aksi === 'pakai_bahan') {
        if (!bahan_dalam_scope($koneksi, $ids_diampu, $bahan_id)) {
            flash_err('Bahan tidak ditemukan / di luar ruangan yang Anda ampu.');
        } else {
            $jumlah     = (float) str_replace(',', '.', isset($_POST['jumlah']) ? $_POST['jumlah'] : '0');
            $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
            if ($jumlah <= 0) {
                flash_err('Jumlah pemakaian harus lebih dari 0.');
            } else {
                $c = mysqli_prepare($koneksi, "SELECT nama, stok FROM sarpras_bahan WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($c, 'i', $bahan_id);
                mysqli_stmt_execute($c);
                $row = mysqli_fetch_assoc(mysqli_stmt_get_result($c));
                if (!$row || (float) $row['stok'] < $jumlah) {
                    flash_err('Stok tidak cukup. Sisa stok <b>' . e($row ? $row['nama'] : '') . '</b> hanya ' . e($row ? (string) $row['stok'] : '0') . '.');
                } else {
                    $upd = mysqli_prepare($koneksi, "UPDATE sarpras_bahan SET stok = stok - ? WHERE id = ?");
                    mysqli_stmt_bind_param($upd, 'di', $jumlah, $bahan_id);
                    $ins = mysqli_prepare($koneksi,
                        "INSERT INTO sarpras_bahan_log (bahan_id, jenis, jumlah, tanggal, keterangan, admin_id) VALUES (?, 'Keluar', ?, CURDATE(), ?, ?)");
                    mysqli_stmt_bind_param($ins, 'idsi', $bahan_id, $jumlah, $keterangan, $admin_id);
                    if (mysqli_stmt_execute($upd) && mysqli_stmt_execute($ins)) {
                        flash_ok('Pemakaian <b>' . $jumlah . '</b> tercatat (log Keluar).');
                    } else {
                        flash_err('Gagal mencatat pemakaian.');
                    }
                }
            }
        }
        header('Location: bahan.php');
        exit;
    }

    header('Location: bahan.php');
    exit;
}

/* ============================================================
 * DATA: bahan + ruangan (scope)
 * ============================================================ */
$cond = '';
if (count($ids_diampu) > 0) { $cond = " WHERE b.ruangan_id IN (" . implode(',', $ids_diampu) . ")"; }
$res_b = mysqli_query($koneksi,
    "SELECT b.*, r.kode AS kode_ruangan, r.nama AS nama_ruangan
     FROM sarpras_bahan b
     LEFT JOIN ruangan r ON r.id = b.ruangan_id" . $cond . "
     ORDER BY b.nama ASC");
$daftar_bahan = array();
$bahan_kritis = 0;
while ($row = mysqli_fetch_assoc($res_b)) {
    $daftar_bahan[] = $row;
    if ((float) $row['stok'] <= (float) $row['min_stok']) { $bahan_kritis++; }
}

$res_r = mysqli_query($koneksi,
    "SELECT id, kode, nama FROM ruangan" .
    (count($ids_diampu) > 0 ? " WHERE id IN (" . implode(',', $ids_diampu) . ")" : "") .
    " ORDER BY nama ASC");
$opsi_ruangan = array();
while ($row = mysqli_fetch_assoc($res_r)) { $opsi_ruangan[] = $row; }

/* ---------- Log 15 terakhir ---------- */
$res_log = mysqli_query($koneksi,
    "SELECT l.*, b.nama AS nama_bahan, b.satuan, a.nama AS admin_nama
     FROM sarpras_bahan_log l
     JOIN sarpras_bahan b ON b.id = l.bahan_id
     LEFT JOIN admins a ON a.id = l.admin_id" .
    (count($ids_diampu) > 0 ? " WHERE b.ruangan_id IN (" . implode(',', $ids_diampu) . ")" : "") . "
     ORDER BY l.id DESC
     LIMIT 15");
$daftar_log = array();
while ($row = mysqli_fetch_assoc($res_log)) { $daftar_log[] = $row; }

$aktif    = 'bahan';
$judul    = 'Bahan Habis Pakai';
$subjudul = 'Stok consumables lab + log masuk & pemakaian';
require '_header.php';
?>

<!-- ================= BANNER STOK KRITIS ================= -->
<?php if ($bahan_kritis > 0): ?>
<div class="fade-in mb-5 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-start gap-3">
  <i data-lucide="octagon-alert" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
  <p class="text-sm font-semibold text-rose-800 leading-snug">
    Ada <b><?php echo $bahan_kritis; ?></b> bahan dengan stok <b>kritis</b> (stok &le; batas minimum). Segera lakukan pengadaan / restock.
  </p>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= TABEL BAHAN ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="flask-conical" class="w-5 h-5 text-cyan-600"></i> Stok Bahan
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_bahan); ?> bahan</span>
      </h2>
      <div class="flex items-center gap-2">
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input id="cari-bahan" type="text" placeholder="Cari bahan..."
                 class="w-40 sm:w-52 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
        </div>
        <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 rounded-xl btn-glossy flex items-center gap-2 text-xs font-extrabold">
          <i data-lucide="plus" class="w-4 h-4"></i> Tambah Bahan
        </button>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[760px]" id="tabel-bahan">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Nama Bahan</th>
            <th class="px-3 py-3 font-extrabold">Satuan</th>
            <th class="px-3 py-3 font-extrabold">Stok</th>
            <th class="px-3 py-3 font-extrabold">Min</th>
            <th class="px-3 py-3 font-extrabold">Ruangan</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftar_bahan) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada bahan.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar_bahan as $b): $kritis = (float) $b['stok'] <= (float) $b['min_stok']; ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition <?php echo $kritis ? 'bg-rose-500/[0.04]' : ''; ?>">
            <td class="px-3 py-3 font-semibold"><?php echo e($b['nama']); ?></td>
            <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($b['satuan']); ?></td>
            <td class="px-3 py-3" data-nilai="<?php echo (float) $b['stok']; ?>">
              <?php if ($kritis): ?>
              <span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span><?php echo e((string) $b['stok']); ?> - kritis</span>
              <?php else: ?>
              <span class="font-bold tabular-nums"><?php echo e((string) $b['stok']); ?></span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-3 text-xs text-slate-500" data-nilai="<?php echo (float) $b['min_stok']; ?>"><?php echo e((string) $b['min_stok']); ?></td>
            <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($b['nama_ruangan'] ? $b['kode_ruangan'] . ' - ' . $b['nama_ruangan'] : '-'); ?></td>
            <td class="px-3 py-3">
              <div class="flex items-center justify-end gap-1.5">
                <button type="button" title="Tambah stok" onclick='bukaMasuk(<?php echo json_encode(array("id" => (int) $b["id"], "nama" => (string) $b["nama"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                  class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 flex items-center justify-center hover:bg-emerald-500/25 transition">
                  <i data-lucide="package-plus" class="w-4 h-4"></i>
                </button>
                <button type="button" title="Pakai / keluarkan stok" onclick='bukaPakai(<?php echo json_encode(array("id" => (int) $b["id"], "nama" => (string) $b["nama"], "stok" => (float) $b["stok"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                  class="w-8 h-8 rounded-lg bg-amber-500/10 border border-amber-400/30 text-amber-600 flex items-center justify-center hover:bg-amber-500/25 transition">
                  <i data-lucide="package-minus" class="w-4 h-4"></i>
                </button>
                <button type="button" title="Edit bahan"
                  onclick='bukaFormEdit(<?php echo json_encode(array(
                      "id" => (int) $b["id"], "nama" => (string) $b["nama"], "satuan" => (string) $b["satuan"],
                      "min_stok" => (float) $b["min_stok"], "ruangan" => (int) $b["ruangan_id"],
                  ), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                  class="w-8 h-8 rounded-lg bg-cyan-500/10 border border-cyan-400/30 text-cyan-600 flex items-center justify-center hover:bg-cyan-500/25 transition">
                  <i data-lucide="pencil" class="w-4 h-4"></i>
                </button>
                <form method="POST" action="bahan.php" onsubmit="return confirm('Yakin hapus bahan ini beserta lognya?');">
                  <input type="hidden" name="aksi" value="hapus_bahan">
                  <input type="hidden" name="bahan_id" value="<?php echo (int) $b['id']; ?>">
                  <button type="submit" title="Hapus bahan" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

  <!-- ================= RIWAYAT LOG ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="scroll-text" class="w-5 h-5 text-sky-600"></i> Riwayat Log Terakhir
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">15 aktivitas masuk/keluar bahan terbaru.</p>
    <div class="space-y-2 max-h-[560px] overflow-y-auto pr-1">
      <?php if (count($daftar_log) === 0): ?>
      <p class="text-sm text-slate-400 text-center py-6">Belum ada log bahan.</p>
      <?php endif; ?>
      <?php foreach ($daftar_log as $l): ?>
      <div class="rounded-xl border border-slate-200 px-3.5 py-2.5">
        <div class="flex items-center justify-between gap-2">
          <p class="text-xs font-bold text-slate-800 truncate"><?php echo e($l['nama_bahan']); ?></p>
          <?php echo badge_pill($l['jenis'], $l['jenis'] === 'Masuk' ? 'emerald' : 'amber'); ?>
        </div>
        <p class="text-[10px] text-slate-500 mt-0.5">
          <?php echo tgl_id($l['tanggal'], false); ?> &bull; <b><?php echo e((string) $l['jumlah']); ?> <?php echo e($l['satuan']); ?></b>
          <?php if ($l['admin_nama']): ?>&bull; oleh <?php echo e($l['admin_nama']); ?><?php endif; ?>
        </p>
        <?php if ($l['keterangan']): ?><p class="text-[10px] text-slate-400 mt-0.5"><?php echo e($l['keterangan']); ?></p><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- ================= MODAL TAMBAH / EDIT BAHAN ================= -->
<div id="modal-bahan" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-bahan')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 id="judul-modal-bahan" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="flask-conical" class="w-4 h-4 text-cyan-600"></i> Tambah Bahan
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-bahan')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="bahan.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="bahan-aksi" value="tambah_bahan">
        <input type="hidden" name="bahan_id" id="bahan-id" value="0">
        <div>
          <label class="lbl">Nama Bahan</label>
          <input type="text" name="nama" id="bahan-nama" required placeholder="mis. Konektor RJ45" class="inp">
        </div>
        <div class="grid grid-cols-3 gap-3">
          <div>
            <label class="lbl">Satuan</label>
            <select name="satuan" id="bahan-satuan" class="inp">
              <?php foreach ($SATUAN as $s): ?>
              <option value="<?php echo e($s); ?>"><?php echo e($s); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="lbl" id="lbl-stok">Stok Awal</label>
            <input type="number" name="stok" id="bahan-stok" min="0" step="0.01" value="0" class="inp">
          </div>
          <div>
            <label class="lbl">Min Stok</label>
            <input type="number" name="min_stok" id="bahan-min" min="0" step="0.01" value="0" class="inp">
          </div>
        </div>
        <div>
          <label class="lbl">Ruangan</label>
          <select name="ruangan_id" id="bahan-ruangan" class="inp">
            <option value="0">- Belum ditentukan -</option>
            <?php foreach ($opsi_ruangan as $r): ?>
            <option value="<?php echo (int) $r['id']; ?>"><?php echo e($r['kode'] . ' - ' . $r['nama']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-bahan')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Bahan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL TAMBAH STOK (MASUK) ================= -->
<div id="modal-masuk" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-masuk')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="package-plus" class="w-4 h-4 text-emerald-600"></i> Tambah Stok (Masuk)
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-masuk')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="bahan.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tambah_stok">
        <input type="hidden" name="bahan_id" id="masuk-id">
        <p id="masuk-barang" class="text-xs font-bold text-slate-600"></p>
        <div>
          <label class="lbl">Jumlah Masuk</label>
          <input type="number" name="jumlah" id="masuk-jumlah" min="0.01" step="0.01" required class="inp">
        </div>
        <div>
          <label class="lbl">Keterangan (mis. pengadaan BOS)</label>
          <input type="text" name="keterangan" id="masuk-ket" class="inp">
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-masuk')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Masuk
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL PAKAI (KELUAR) ================= -->
<div id="modal-pakai" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-pakai')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="package-minus" class="w-4 h-4 text-amber-600"></i> Pakai Bahan (Keluar)
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-pakai')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="bahan.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="pakai_bahan">
        <input type="hidden" name="bahan_id" id="pakai-id">
        <p id="pakai-barang" class="text-xs font-bold text-slate-600"></p>
        <div>
          <label class="lbl">Jumlah Pemakaian</label>
          <input type="number" name="jumlah" id="pakai-jumlah" min="0.01" step="0.01" required class="inp">
        </div>
        <div>
          <label class="lbl">Keterangan (sesi praktikum / keperluan)</label>
          <input type="text" name="keterangan" id="pakai-ket" class="inp" placeholder="mis. Praktikum crimping X TKJ 1">
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-pakai')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Catat Pemakaian
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-bahan', cari: '#cari-bahan', kolomNoSort: [5], perHalaman: [10, 25, 50, 0], awal: 10 });

function bukaFormTambah() {
  document.getElementById('bahan-aksi').value = 'tambah_bahan';
  document.getElementById('bahan-id').value = '0';
  document.getElementById('bahan-nama').value = '';
  document.getElementById('bahan-satuan').value = 'pcs';
  document.getElementById('bahan-stok').value = '0';
  document.getElementById('bahan-min').value = '0';
  document.getElementById('bahan-ruangan').value = '0';
  document.getElementById('bahan-stok').disabled = false;
  document.getElementById('lbl-stok').textContent = 'Stok Awal';
  document.getElementById('judul-modal-bahan').innerHTML = '<i data-lucide="flask-conical" class="w-4 h-4 text-cyan-600"></i> Tambah Bahan';
  bukaModal('modal-bahan');
  if (window.lucide) { lucide.createIcons(); }
}

function bukaFormEdit(data) {
  document.getElementById('bahan-aksi').value = 'edit_bahan';
  document.getElementById('bahan-id').value = data.id;
  document.getElementById('bahan-nama').value = data.nama;
  document.getElementById('bahan-satuan').value = data.satuan;
  document.getElementById('bahan-stok').value = '0';
  document.getElementById('bahan-min').value = data.min_stok;
  document.getElementById('bahan-ruangan').value = data.ruangan;
  document.getElementById('bahan-stok').disabled = true;
  document.getElementById('lbl-stok').textContent = 'Stok (dikelola via Masuk/Pakai)';
  document.getElementById('judul-modal-bahan').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-cyan-600"></i> Edit Bahan';
  bukaModal('modal-bahan');
  if (window.lucide) { lucide.createIcons(); }
}

function bukaMasuk(data) {
  document.getElementById('masuk-id').value = data.id;
  document.getElementById('masuk-barang').textContent = data.nama;
  document.getElementById('masuk-jumlah').value = '';
  document.getElementById('masuk-ket').value = '';
  bukaModal('modal-masuk');
}

function bukaPakai(data) {
  document.getElementById('pakai-id').value = data.id;
  document.getElementById('pakai-barang').textContent = data.nama + ' (sisa stok: ' + data.stok + ')';
  document.getElementById('pakai-jumlah').value = '';
  document.getElementById('pakai-ket').value = '';
  bukaModal('modal-pakai');
}
</script>

<?php require '_footer.php'; ?>
