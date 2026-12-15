<?php
/* ============================================================
 * E-SARPRAS - admin/barang.php
 * Aset Inventaris (port dari barang lama + field baru):
 *   kode INV otomatis, nama, kategori, ruangan (scope kabeng/
 *   toolman), kondisi, tahun perolehan, bisa_dipinjam, status.
 * Filter cepat GET: ruangan + kategori. Hapus diblokir bila aset
 * punya riwayat transaksi / tiket kerusakan.
 * ============================================================ */
require_once '_init.php';

/* ---------- Scope ruangan: kabeng/toolman hanya ruangan yang diampu ---------- */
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

$KATEGORI = array('Komputer', 'Elektronik', 'Alat Praktik', 'Perabot', 'Olahraga', 'Umum');
$ids_diampu = ruangan_diampu();

/* ============================================================
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* Validasi ruangan milik scope (bila terbatas) */
    $ruangan_id = isset($_POST['ruangan_id']) ? (int) $_POST['ruangan_id'] : 0;
    if ($ruangan_id > 0 && count($ids_diampu) > 0 && !in_array($ruangan_id, $ids_diampu, true)) {
        $ruangan_id = 0;
    }

    if ($aksi === 'tambah_barang') {
        $nama      = isset($_POST['nama_barang']) ? trim($_POST['nama_barang']) : '';
        $kategori  = isset($_POST['kategori']) ? trim($_POST['kategori']) : 'Umum';
        $kondisi   = isset($_POST['kondisi']) ? trim($_POST['kondisi']) : 'Baik';
        $tahun     = isset($_POST['tahun_perolehan']) ? trim($_POST['tahun_perolehan']) : '';
        $bisa      = isset($_POST['bisa_dipinjam']) ? 1 : 0;
        $status    = isset($_POST['status']) ? trim($_POST['status']) : 'Tersedia';
        if (!in_array($kategori, $KATEGORI, true)) { $kategori = 'Umum'; }
        if (!in_array($kondisi, daftar_kondisi(), true)) { $kondisi = 'Baik'; }
        if (!in_array($status, array('Tersedia', 'Dipinjam'), true)) { $status = 'Tersedia'; }

        if ($nama === '') {
            flash_err('Nama barang wajib diisi.');
        } else {
            $kode = kode_barang_otomatis();
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO items (kode_barang, nama_barang, kategori, ruangan_id, status, kondisi, tahun_perolehan, bisa_dipinjam)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $ruanganNull = ($ruangan_id > 0) ? $ruangan_id : null;
            $tahunNull   = ($tahun !== '') ? $tahun : null;
            mysqli_stmt_bind_param($ins, 'sssssssi', $kode, $nama, $kategori, $ruanganNull, $status, $kondisi, $tahunNull, $bisa);
            if (mysqli_stmt_execute($ins)) {
                flash_ok('Barang <b>' . e($nama) . '</b> tersimpan dengan kode otomatis <b>' . e($kode) . '</b>. Cetak stiker mini di menu <b>Stiker Mini 3x1,5 cm</b>.');
            } else {
                flash_err('Gagal menyimpan barang.');
            }
        }
        header('Location: barang.php');
        exit;
    }

    if ($aksi === 'edit_barang') {
        $id        = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $nama      = isset($_POST['nama_barang']) ? trim($_POST['nama_barang']) : '';
        $kategori  = isset($_POST['kategori']) ? trim($_POST['kategori']) : 'Umum';
        $kondisi   = isset($_POST['kondisi']) ? trim($_POST['kondisi']) : 'Baik';
        $tahun     = isset($_POST['tahun_perolehan']) ? trim($_POST['tahun_perolehan']) : '';
        $bisa      = isset($_POST['bisa_dipinjam']) ? 1 : 0;
        $status    = isset($_POST['status']) ? trim($_POST['status']) : 'Tersedia';
        if (!in_array($kategori, $KATEGORI, true)) { $kategori = 'Umum'; }
        if (!in_array($kondisi, daftar_kondisi(), true)) { $kondisi = 'Baik'; }
        if (!in_array($status, array('Tersedia', 'Dipinjam'), true)) { $status = 'Tersedia'; }

        /* Cegah edit/hapus barang di luar scope */
        $di_luar = false;
        if (count($ids_diampu) > 0) {
            $c = mysqli_prepare($koneksi, "SELECT ruangan_id FROM items WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($c, 'i', $id);
            mysqli_stmt_execute($c);
            $rowC = mysqli_fetch_assoc(mysqli_stmt_get_result($c));
            if (!$rowC || !in_array((int) $rowC['ruangan_id'], $ids_diampu, true)) { $di_luar = true; }
        }

        if ($id <= 0 || $nama === '') {
            flash_err('Data edit tidak lengkap.');
        } elseif ($di_luar) {
            flash_err('Barang ini berada di luar ruangan yang Anda ampu.');
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE items SET nama_barang = ?, kategori = ?, ruangan_id = ?, status = ?, kondisi = ?, tahun_perolehan = ?, bisa_dipinjam = ? WHERE id = ?");
            $ruanganNull = ($ruangan_id > 0) ? $ruangan_id : null;
            $tahunNull   = ($tahun !== '') ? $tahun : null;
            mysqli_stmt_bind_param($upd, 'ssssssii', $nama, $kategori, $ruanganNull, $status, $kondisi, $tahunNull, $bisa, $id);
            if (mysqli_stmt_execute($upd)) {
                flash_ok('Data barang berhasil diperbarui.');
            } else {
                flash_err('Gagal memperbarui data barang.');
            }
        }
        header('Location: barang.php');
        exit;
    }

    if ($aksi === 'hapus_barang') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $row = null;
        $cek = mysqli_prepare($koneksi, "SELECT kode_barang, nama_barang, status, ruangan_id FROM items WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'i', $id);
        mysqli_stmt_execute($cek);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));

        $di_luar = false;
        if ($row && count($ids_diampu) > 0 && !in_array((int) $row['ruangan_id'], $ids_diampu, true)) { $di_luar = true; }

        $jml_detail = 0;
        if ($row) {
            $c = mysqli_prepare($koneksi, "SELECT COUNT(*) FROM transaction_details WHERE item_id = ?");
            mysqli_stmt_bind_param($c, 'i', $id);
            mysqli_stmt_execute($c);
            $jml_detail = (int) mysqli_fetch_row(mysqli_stmt_get_result($c))[0];
        }
        $jml_tiket = 0;
        if ($row) {
            $c2 = mysqli_prepare($koneksi, "SELECT COUNT(*) FROM sarpras_tiket WHERE item_id = ?");
            mysqli_stmt_bind_param($c2, 'i', $id);
            mysqli_stmt_execute($c2);
            $jml_tiket = (int) mysqli_fetch_row(mysqli_stmt_get_result($c2))[0];
        }

        if (!$row) {
            flash_err('Barang tidak ditemukan.');
        } elseif ($di_luar) {
            flash_err('Barang ini berada di luar ruangan yang Anda ampu.');
        } elseif ($row['status'] === 'Dipinjam') {
            flash_err('Barang "' . e($row['nama_barang']) . '" sedang dipinjam. Terima pengembaliannya dulu sebelum menghapus.');
        } elseif ($jml_detail > 0 || $jml_tiket > 0) {
            flash_err('Barang "' . e($row['nama_barang']) . '" punya riwayat transaksi/tiket (' . max($jml_detail, $jml_tiket) . ' data) sehingga tidak bisa dihapus. Ubah kondisi menjadi Rusak Berat untuk pemusnahan aset.');
        } else {
            mysqli_begin_transaction($koneksi);
            $ok = true;
            foreach (array('sarpras_pc', 'sarpras_servis', 'sarpras_audit') as $tabel) {
                $del = mysqli_prepare($koneksi, "DELETE FROM " . $tabel . " WHERE item_id = ?");
                mysqli_stmt_bind_param($del, 'i', $id);
                if (!mysqli_stmt_execute($del)) { $ok = false; break; }
            }
            if ($ok) {
                $del = mysqli_prepare($koneksi, "DELETE FROM items WHERE id = ?");
                mysqli_stmt_bind_param($del, 'i', $id);
                $ok = mysqli_stmt_execute($del);
            }
            if ($ok) {
                mysqli_commit($koneksi);
                flash_ok('Barang "' . e($row['nama_barang']) . '" berhasil dihapus.');
            } else {
                mysqli_rollback($koneksi);
                flash_err('Gagal menghapus barang.');
            }
        }
        header('Location: barang.php');
        exit;
    }

    header('Location: barang.php');
    exit;
}

/* ============================================================
 * DATA BARANG + FILTER GET (ruangan, kategori) + SCOPE
 * ============================================================ */
$cond  = '';
$types = '';
$params = array();
if (count($ids_diampu) > 0) {
    $cond .= " AND i.ruangan_id IN (" . implode(',', $ids_diampu) . ")";
}
$f_ruangan = isset($_GET['ruangan']) ? (int) $_GET['ruangan'] : 0;
if ($f_ruangan > 0) { $cond .= " AND i.ruangan_id = ?"; $types .= 'i'; $params[] = $f_ruangan; }
$f_kategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
if ($f_kategori !== '' && in_array($f_kategori, $KATEGORI, true)) {
    $cond .= " AND i.kategori = ?"; $types .= 's'; $params[] = $f_kategori;
}

$stmt = mysqli_prepare($koneksi,
    "SELECT i.*, r.nama AS nama_ruangan, r.kode AS kode_ruangan
     FROM items i
     LEFT JOIN ruangan r ON r.id = i.ruangan_id
     WHERE 1=1" . $cond . "
     ORDER BY i.kode_barang ASC");
if (count($params) > 0) { mysqli_stmt_bind_param($stmt, $types, ...$params); }
mysqli_stmt_execute($stmt);
$res_barang = mysqli_stmt_get_result($stmt);
$daftar_barang = array();
while ($row = mysqli_fetch_assoc($res_barang)) { $daftar_barang[] = $row; }

/* ---------- Dropdown ruangan sesuai scope ---------- */
$res_r = mysqli_query($koneksi,
    "SELECT id, kode, nama FROM ruangan" .
    (count($ids_diampu) > 0 ? " WHERE id IN (" . implode(',', $ids_diampu) . ")" : "") .
    " ORDER BY nama ASC");
$opsi_ruangan = array();
while ($row = mysqli_fetch_assoc($res_r)) { $opsi_ruangan[] = $row; }

$kode_preview = kode_barang_otomatis();

$aktif    = 'barang';
$judul    = 'Aset Inventaris';
$subjudul = 'CRUD aset: kode INV otomatis, ruangan, kondisi & status pinjam';
require '_header.php';
?>

<!-- ================= FILTER CEPAT ================= -->
<form method="GET" action="barang.php" class="glass rounded-2xl p-4 flex flex-wrap items-end gap-3">
  <div>
    <label class="lbl">Ruangan</label>
    <select name="ruangan" class="inp !w-52">
      <option value="0">Semua Ruangan</option>
      <?php foreach ($opsi_ruangan as $r): ?>
      <option value="<?php echo (int) $r['id']; ?>" <?php echo $f_ruangan === (int) $r['id'] ? 'selected' : ''; ?>><?php echo e($r['kode'] . ' - ' . $r['nama']); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="lbl">Kategori</label>
    <select name="kategori" class="inp !w-44">
      <option value="">Semua Kategori</option>
      <?php foreach ($KATEGORI as $k): ?>
      <option value="<?php echo e($k); ?>" <?php echo $f_kategori === $k ? 'selected' : ''; ?>><?php echo e($k); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <button type="submit" class="h-[42px] px-4 rounded-xl btn-glossy text-xs font-extrabold flex items-center gap-2">
    <i data-lucide="filter" class="w-4 h-4"></i> Terapkan
  </button>
  <a href="barang.php" class="h-[42px] px-4 rounded-xl glass glass-hover flex items-center gap-2 text-xs font-bold text-slate-600">
    <i data-lucide="rotate-ccw" class="w-4 h-4"></i> Reset
  </a>
  <div class="ml-auto">
    <button type="button" onclick="bukaFormTambah()" class="h-[42px] px-4 rounded-xl btn-glossy flex items-center gap-2 text-xs font-extrabold">
      <i data-lucide="package-plus" class="w-4 h-4"></i> Tambah Barang
    </button>
  </div>
</form>

<!-- ================= TABEL BARANG ================= -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2">
      <i data-lucide="boxes" class="w-5 h-5 text-cyan-600"></i> Daftar Inventaris
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_barang); ?> aset</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-barang" type="text" placeholder="Cari kode / nama / ruangan..."
             class="w-44 sm:w-60 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[980px]" id="tabel-barang">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Kode</th>
          <th class="px-3 py-3 font-extrabold">Nama Barang</th>
          <th class="px-3 py-3 font-extrabold">Kategori</th>
          <th class="px-3 py-3 font-extrabold">Ruangan</th>
          <th class="px-3 py-3 font-extrabold">Kondisi</th>
          <th class="px-3 py-3 font-extrabold">Tahun</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold">Pinjam?</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_barang) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="9" class="px-3 py-8 text-center text-slate-400">Belum ada barang.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_barang as $b): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-cyan-700 whitespace-nowrap"><?php echo e($b['kode_barang']); ?></td>
          <td class="px-3 py-3 font-semibold"><?php echo e($b['nama_barang']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($b['kategori']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($b['nama_ruangan'] ? $b['kode_ruangan'] . ' - ' . $b['nama_ruangan'] : '-'); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($b['kondisi']); ?>"><?php echo badge_kondisi($b['kondisi']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600" data-nilai="<?php echo e((string) $b['tahun_perolehan']); ?>"><?php echo e($b['tahun_perolehan'] ? $b['tahun_perolehan'] : '-'); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($b['status']); ?>">
            <?php echo badge_pill($b['status'], $b['status'] === 'Tersedia' ? 'emerald' : 'amber'); ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $b['bisa_dipinjam']; ?>">
            <?php echo (int) $b['bisa_dipinjam'] === 1 ? badge_pill('Ya', 'cyan') : '<span class="text-slate-400 text-xs">Tidak</span>'; ?>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <a href="cetak_stiker.php?cari=<?php echo e($b['kode_barang']); ?>" title="Cetak stiker barang ini"
                 class="w-8 h-8 rounded-lg bg-cyan-500/10 border border-cyan-400/30 text-cyan-600 flex items-center justify-center hover:bg-cyan-500/25 transition">
                <i data-lucide="printer" class="w-4 h-4"></i>
              </a>
              <button type="button" title="Edit barang"
                onclick='bukaFormEdit(<?php echo json_encode(array(
                    "id" => (int) $b["id"], "kode" => (string) $b["kode_barang"], "nama" => (string) $b["nama_barang"],
                    "kategori" => (string) $b["kategori"], "ruangan" => (int) $b["ruangan_id"],
                    "status" => (string) $b["status"], "kondisi" => (string) $b["kondisi"],
                    "tahun" => (string) $b["tahun_perolehan"], "bisa" => (int) $b["bisa_dipinjam"],
                ), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                class="w-8 h-8 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 flex items-center justify-center hover:bg-sky-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="barang.php" onsubmit="return confirm('Yakin hapus barang ini?');">
                <input type="hidden" name="aksi" value="hapus_barang">
                <input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>">
                <button type="submit" title="Hapus barang" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

<!-- ================= MODAL TAMBAH / EDIT BARANG ================= -->
<div id="modal-barang" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-barang')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 id="judul-modal-barang" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="package-plus" class="w-4 h-4 text-cyan-600"></i> Tambah Barang
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-barang')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="barang.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="barang-aksi" value="tambah_barang">
        <input type="hidden" name="id" id="barang-id" value="0">
        <div>
          <label class="lbl">Kode Barang</label>
          <div id="barang-kode" class="w-full h-[42px] px-4 rounded-xl bg-emerald-500/10 border border-emerald-400/30 text-sm font-bold text-emerald-600 flex items-center gap-2">
            <i data-lucide="wand-sparkles" class="w-4 h-4"></i> <?php echo e($kode_preview); ?> (otomatis)
          </div>
        </div>
        <div>
          <label class="lbl">Nama Barang</label>
          <input type="text" name="nama_barang" id="barang-nama" required placeholder="mis. Proyektor Epson EB-X500" class="inp">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Kategori</label>
            <select name="kategori" id="barang-kategori" class="inp">
              <?php foreach ($KATEGORI as $k): ?>
              <option value="<?php echo e($k); ?>"><?php echo e($k); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="lbl">Ruangan</label>
            <select name="ruangan_id" id="barang-ruangan" class="inp">
              <option value="0">- Belum ditentukan -</option>
              <?php foreach ($opsi_ruangan as $r): ?>
              <option value="<?php echo (int) $r['id']; ?>"><?php echo e($r['kode'] . ' - ' . $r['nama']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Kondisi</label>
            <select name="kondisi" id="barang-kondisi" class="inp">
              <?php foreach (daftar_kondisi() as $k): ?>
              <option value="<?php echo e($k); ?>" <?php echo $k === 'Baik' ? 'selected' : ''; ?>><?php echo e($k); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="lbl">Status</label>
            <select name="status" id="barang-status" class="inp">
              <option value="Tersedia">Tersedia</option>
              <option value="Dipinjam">Dipinjam</option>
            </select>
          </div>
        </div>
        <div>
          <label class="lbl">Tahun Perolehan</label>
          <input type="text" name="tahun_perolehan" id="barang-tahun" maxlength="9" placeholder="mis. 2023" class="inp">
        </div>
        <label class="flex items-start gap-3 rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 cursor-pointer hover:bg-slate-100 transition">
          <input type="checkbox" name="bisa_dipinjam" id="barang-bisa" class="mt-0.5 w-4 h-4 accent-cyan-600">
          <span class="text-xs leading-relaxed">
            <b class="text-slate-800">Boleh dipinjam (bisa_dipinjam)</b><br>
            <span class="text-slate-500">Centang untuk alat umum seperti proyektor/laptop. PC lab biasanya tidak.</span>
          </span>
        </label>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-barang')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Barang
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-barang', cari: '#cari-barang', kolomNoSort: [8], perHalaman: [10, 25, 50, 100, 0], awal: 10 });

function bukaFormTambah() {
  document.getElementById('barang-aksi').value = 'tambah_barang';
  document.getElementById('barang-id').value = '0';
  document.getElementById('barang-nama').value = '';
  document.getElementById('barang-kategori').value = 'Umum';
  document.getElementById('barang-ruangan').value = '<?php echo $f_ruangan > 0 ? $f_ruangan : 0; ?>';
  document.getElementById('barang-kondisi').value = 'Baik';
  document.getElementById('barang-status').value = 'Tersedia';
  document.getElementById('barang-tahun').value = '';
  document.getElementById('barang-bisa').checked = false;
  document.getElementById('barang-kode').innerHTML = '<i data-lucide="wand-sparkles" class="w-4 h-4"></i> <?php echo e($kode_preview); ?> (otomatis)';
  document.getElementById('judul-modal-barang').innerHTML = '<i data-lucide="package-plus" class="w-4 h-4 text-cyan-600"></i> Tambah Barang';
  bukaModal('modal-barang');
  if (window.lucide) { lucide.createIcons(); }
}

function bukaFormEdit(data) {
  document.getElementById('barang-aksi').value = 'edit_barang';
  document.getElementById('barang-id').value = data.id;
  document.getElementById('barang-nama').value = data.nama;
  document.getElementById('barang-kategori').value = data.kategori;
  document.getElementById('barang-ruangan').value = data.ruangan;
  document.getElementById('barang-kondisi').value = data.kondisi;
  document.getElementById('barang-status').value = data.status;
  document.getElementById('barang-tahun').value = data.tahun;
  document.getElementById('barang-bisa').checked = data.bisa === 1;
  document.getElementById('barang-kode').innerHTML = '<i data-lucide="lock" class="w-4 h-4"></i> ' + data.kode + ' (tetap)';
  document.getElementById('judul-modal-barang').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-cyan-600"></i> Edit Barang';
  bukaModal('modal-barang');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require '_footer.php'; ?>
