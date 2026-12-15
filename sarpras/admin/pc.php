<?php
/* ============================================================
 * E-SARPRAS - admin/pc.php
 * PC SPEC TRACKING + RIWAYAT SERVIS:
 *   - Tabel aset (fokus kategori Komputer) + spesifikasi PC
 *   - Edit Spec  : INSERT ... ON DUPLICATE KEY UPDATE (item_id unik)
 *   - Servis     : catat servis baru (tanggal, deskripsi, teknisi, biaya)
 *   - Riwayat    : modal riwayat servis per aset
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

$KATEGORI = array('Komputer', 'Elektronik', 'Alat Praktik', 'Perabot', 'Olahraga', 'Umum');
$ids_diampu = ruangan_diampu();

/* ============================================================
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi    = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $item_id = isset($_POST['item_id']) ? (int) $_POST['item_id'] : 0;

    /* Validasi item dalam scope */
    $item_ok = false;
    $stmtC = mysqli_prepare($koneksi, "SELECT ruangan_id FROM items WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtC, 'i', $item_id);
    mysqli_stmt_execute($stmtC);
    $rowC = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtC));
    if ($rowC && (count($ids_diampu) === 0 || in_array((int) $rowC['ruangan_id'], $ids_diampu, true))) {
        $item_ok = true;
    }

    if ($aksi === 'simpan_spec') {
        if (!$item_ok) {
            flash_err('Aset tidak ditemukan / di luar ruangan yang Anda ampu.');
        } else {
            $nomor_pc = isset($_POST['nomor_pc']) ? trim($_POST['nomor_pc']) : '';
            $prosesor = isset($_POST['prosesor']) ? trim($_POST['prosesor']) : '';
            $ram      = isset($_POST['ram']) ? trim($_POST['ram']) : '';
            $storage  = isset($_POST['storage']) ? trim($_POST['storage']) : '';
            $os       = isset($_POST['os']) ? trim($_POST['os']) : '';
            $stmt = mysqli_prepare($koneksi,
                "INSERT INTO sarpras_pc (item_id, nomor_pc, prosesor, ram, storage, os)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE nomor_pc = VALUES(nomor_pc), prosesor = VALUES(prosesor),
                     ram = VALUES(ram), storage = VALUES(storage), os = VALUES(os)");
            mysqli_stmt_bind_param($stmt, 'isssss', $item_id, $nomor_pc, $prosesor, $ram, $storage, $os);
            if (mysqli_stmt_execute($stmt)) {
                flash_ok('Spesifikasi PC tersimpan / diperbarui.');
            } else {
                flash_err('Gagal menyimpan spesifikasi PC.');
            }
        }
        header('Location: pc.php');
        exit;
    }

    if ($aksi === 'tambah_servis') {
        if (!$item_ok) {
            flash_err('Aset tidak ditemukan / di luar ruangan yang Anda ampu.');
        } else {
            $tanggal   = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : date('Y-m-d');
            $deskripsi = isset($_POST['deskripsi']) ? trim($_POST['deskripsi']) : '';
            $teknisi   = isset($_POST['teknisi']) ? trim($_POST['teknisi']) : '';
            $biaya     = (float) preg_replace('/[^0-9]/', '', isset($_POST['biaya']) ? $_POST['biaya'] : '0');
            $ts = strtotime($tanggal);
            if ($ts === false) { $tanggal = date('Y-m-d'); } else { $tanggal = date('Y-m-d', $ts); }
            if ($deskripsi === '') {
                flash_err('Deskripsi servis wajib diisi.');
            } else {
                $stmt = mysqli_prepare($koneksi,
                    "INSERT INTO sarpras_servis (item_id, tanggal, deskripsi, teknisi, biaya) VALUES (?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt, 'isssd', $item_id, $tanggal, $deskripsi, $teknisi, $biaya);
                if (mysqli_stmt_execute($stmt)) {
                    flash_ok('Catatan servis tersimpan.');
                } else {
                    flash_err('Gagal menyimpan catatan servis.');
                }
            }
        }
        header('Location: pc.php');
        exit;
    }

    header('Location: pc.php');
    exit;
}

/* ============================================================
 * DATA: item + spec + ruangan (filter kategori default Komputer)
 * ============================================================ */
$f_kategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : 'Komputer';
if (!in_array($f_kategori, $KATEGORI, true)) { $f_kategori = ''; }

$cond = '';
$types = '';
$params = array();
if (count($ids_diampu) > 0) { $cond .= " AND i.ruangan_id IN (" . implode(',', $ids_diampu) . ")"; }
if ($f_kategori !== '') { $cond .= " AND i.kategori = ?"; $types .= 's'; $params[] = $f_kategori; }

$stmt = mysqli_prepare($koneksi,
    "SELECT i.id, i.kode_barang, i.nama_barang, i.kategori, i.kondisi, i.status,
            r.kode AS kode_ruangan, r.nama AS nama_ruangan,
            p.nomor_pc, p.prosesor, p.ram, p.storage, p.os
     FROM items i
     LEFT JOIN ruangan r ON r.id = i.ruangan_id
     LEFT JOIN sarpras_pc p ON p.item_id = i.id
     WHERE 1=1" . $cond . "
     ORDER BY r.nama ASC, i.kode_barang ASC");
if (count($params) > 0) { mysqli_stmt_bind_param($stmt, $types, ...$params); }
mysqli_stmt_execute($stmt);
$res_pc = mysqli_stmt_get_result($stmt);
$daftar_pc = array();
while ($row = mysqli_fetch_assoc($res_pc)) { $daftar_pc[] = $row; }

/* ---------- Riwayat servis (semua item terlihat) untuk modal ---------- */
$riwayat_map = array();
if (count($daftar_pc) > 0) {
    $semuaId = array();
    foreach ($daftar_pc as $d) { $semuaId[] = (int) $d['id']; }
    $resS = mysqli_query($koneksi,
        "SELECT s.*, DATE_FORMAT(s.tanggal, '%d-%m-%Y') AS tgl_tampil
         FROM sarpras_servis s
         WHERE s.item_id IN (" . implode(',', $semuaId) . ")
         ORDER BY s.tanggal DESC, s.id DESC");
    while ($row = mysqli_fetch_assoc($resS)) {
        if (!isset($riwayat_map[$row['item_id']])) { $riwayat_map[$row['item_id']] = array(); }
        $riwayat_map[$row['item_id']][] = $row;
    }
}

$aktif    = 'pc';
$judul    = 'PC Lab & Servis';
$subjudul = 'Spesifikasi unit PC lab + log servis per aset';
require '_header.php';
?>

<!-- ================= FILTER KATEGORI ================= -->
<form method="GET" action="pc.php" class="glass rounded-2xl p-4 flex flex-wrap items-end gap-3">
  <div>
    <label class="lbl">Kategori Aset</label>
    <select name="kategori" class="inp !w-52" onchange="this.form.submit()">
      <option value="">Semua Kategori</option>
      <?php foreach ($KATEGORI as $k): ?>
      <option value="<?php echo e($k); ?>" <?php echo $f_kategori === $k ? 'selected' : ''; ?>><?php echo e($k); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <button type="submit" class="h-[42px] px-4 rounded-xl btn-glossy text-xs font-extrabold flex items-center gap-2">
    <i data-lucide="filter" class="w-4 h-4"></i> Terapkan
  </button>
  <p class="text-[11px] text-slate-500 font-medium ml-auto max-w-md">
    Spesifikasi dicatat per aset (PC lab). Pilih kategori <b>Komputer</b> untuk fokus ke unit PC.
  </p>
</form>

<!-- ================= TABEL PC ================= -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2">
      <i data-lucide="monitor" class="w-5 h-5 text-cyan-600"></i> Unit & Spesifikasi
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_pc); ?> aset</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-pc" type="text" placeholder="Cari kode / nama / PC..."
             class="w-44 sm:w-60 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[1040px]" id="tabel-pc">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Kode</th>
          <th class="px-3 py-3 font-extrabold">Nama Barang</th>
          <th class="px-3 py-3 font-extrabold">Ruangan</th>
          <th class="px-3 py-3 font-extrabold">No. PC</th>
          <th class="px-3 py-3 font-extrabold">Prosesor</th>
          <th class="px-3 py-3 font-extrabold">RAM</th>
          <th class="px-3 py-3 font-extrabold">Storage</th>
          <th class="px-3 py-3 font-extrabold">OS</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_pc) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="9" class="px-3 py-8 text-center text-slate-400">Belum ada aset pada kategori ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_pc as $p): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-cyan-700 whitespace-nowrap"><?php echo e($p['kode_barang']); ?></td>
          <td class="px-3 py-3 font-semibold"><?php echo e($p['nama_barang']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($p['nama_ruangan'] ? $p['kode_ruangan'] . ' - ' . $p['nama_ruangan'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs font-bold text-slate-700"><?php echo e($p['nomor_pc'] ? $p['nomor_pc'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($p['prosesor'] ? $p['prosesor'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($p['ram'] ? $p['ram'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($p['storage'] ? $p['storage'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600"><?php echo e($p['os'] ? $p['os'] : '-'); ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Edit spesifikasi"
                onclick='bukaSpec(<?php echo json_encode(array(
                    "id" => (int) $p["id"], "kode" => (string) $p["kode_barang"], "nama" => (string) $p["nama_barang"],
                    "nomor_pc" => (string) $p["nomor_pc"], "prosesor" => (string) $p["prosesor"],
                    "ram" => (string) $p["ram"], "storage" => (string) $p["storage"], "os" => (string) $p["os"],
                ), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                class="w-8 h-8 rounded-lg bg-cyan-500/10 border border-cyan-400/30 text-cyan-600 flex items-center justify-center hover:bg-cyan-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <button type="button" title="Catat servis" onclick='bukaServis(<?php echo json_encode(array("id" => (int) $p["id"], "kode" => (string) $p["kode_barang"], "nama" => (string) $p["nama_barang"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                class="w-8 h-8 rounded-lg bg-amber-500/10 border border-amber-400/30 text-amber-600 flex items-center justify-center hover:bg-amber-500/25 transition">
                <i data-lucide="wrench" class="w-4 h-4"></i>
              </button>
              <button type="button" title="Riwayat servis" onclick="bukaRiwayat(<?php echo (int) $p['id']; ?>)"
                class="w-8 h-8 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 flex items-center justify-center hover:bg-sky-500/25 transition">
                <i data-lucide="history" class="w-4 h-4"></i>
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL EDIT SPEC ================= -->
<div id="modal-spec" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-spec')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="cpu" class="w-4 h-4 text-cyan-600"></i> Edit Spesifikasi PC
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-spec')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="pc.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="simpan_spec">
        <input type="hidden" name="item_id" id="spec-item-id">
        <p id="spec-barang" class="text-xs font-bold text-slate-600"></p>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Nomor PC</label>
            <input type="text" name="nomor_pc" id="spec-nomor" placeholder="mis. PC-01" class="inp">
          </div>
          <div>
            <label class="lbl">Prosesor</label>
            <input type="text" name="prosesor" id="spec-prosesor" placeholder="mis. Intel Core i5-12400" class="inp">
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">RAM</label>
            <input type="text" name="ram" id="spec-ram" placeholder="mis. 16 GB DDR4" class="inp">
          </div>
          <div>
            <label class="lbl">Storage</label>
            <input type="text" name="storage" id="spec-storage" placeholder="mis. SSD 512 GB" class="inp">
          </div>
        </div>
        <div>
          <label class="lbl">Sistem Operasi</label>
          <input type="text" name="os" id="spec-os" placeholder="mis. Windows 11 Pro" class="inp">
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-spec')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Spec
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL CATAT SERVIS ================= -->
<div id="modal-servis" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-servis')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="wrench" class="w-4 h-4 text-amber-600"></i> Catat Servis
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-servis')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="pc.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tambah_servis">
        <input type="hidden" name="item_id" id="servis-item-id">
        <p id="servis-barang" class="text-xs font-bold text-slate-600"></p>
        <div>
          <label class="lbl">Tanggal</label>
          <input type="date" name="tanggal" id="servis-tanggal" value="<?php echo date('Y-m-d'); ?>" class="inp">
        </div>
        <div>
          <label class="lbl">Deskripsi Kerusakan / Perbaikan</label>
          <textarea name="deskripsi" id="servis-deskripsi" rows="3" required class="inp" placeholder="mis. Ganti PSU, RAM tidak terdeteksi"></textarea>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Teknisi</label>
            <input type="text" name="teknisi" id="servis-teknisi" placeholder="mis. Toko Komputer Jaya" class="inp">
          </div>
          <div>
            <label class="lbl">Biaya (Rp)</label>
            <input type="number" name="biaya" id="servis-biaya" min="0" step="1000" value="0" class="inp">
          </div>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-servis')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Servis
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL RIWAYAT SERVIS ================= -->
<div id="modal-riwayat" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-riwayat')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="history" class="w-4 h-4 text-sky-600"></i> Riwayat Servis
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-riwayat')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi" id="isi-riwayat"></div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-pc', cari: '#cari-pc', kolomNoSort: [8], perHalaman: [10, 25, 50, 0], awal: 10 });

/* Data riwayat servis per item_id dari PHP */
var RIWAYAT = <?php echo json_encode($riwayat_map, JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

function bukaSpec(data) {
  document.getElementById('spec-item-id').value = data.id;
  document.getElementById('spec-barang').textContent = data.kode + ' - ' + data.nama;
  document.getElementById('spec-nomor').value = data.nomor_pc;
  document.getElementById('spec-prosesor').value = data.prosesor;
  document.getElementById('spec-ram').value = data.ram;
  document.getElementById('spec-storage').value = data.storage;
  document.getElementById('spec-os').value = data.os;
  bukaModal('modal-spec');
}

function bukaServis(data) {
  document.getElementById('servis-item-id').value = data.id;
  document.getElementById('servis-barang').textContent = data.kode + ' - ' + data.nama;
  document.getElementById('servis-deskripsi').value = '';
  document.getElementById('servis-teknisi').value = '';
  document.getElementById('servis-biaya').value = '0';
  bukaModal('modal-servis');
}

function bukaRiwayat(itemId) {
  var wrap = document.getElementById('isi-riwayat');
  var rows = (RIWAYAT[String(itemId)] || []);
  var judul = '';
  judul += '<div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 mb-3">';
  judul += '<p class="text-[11px] font-extrabold text-slate-700">Total catatan servis: ' + rows.length + '</p>';
  var totalBiaya = 0;
  rows.forEach(function (r) { totalBiaya += parseFloat(r.biaya || 0); });
  if (totalBiaya > 0) {
    judul += '<p class="text-[11px] text-slate-500 mt-0.5">Total biaya: Rp ' + totalBiaya.toLocaleString('id-ID') + '</p>';
  }
  judul += '</div>';
  if (rows.length === 0) {
    judul += '<p class="text-sm text-slate-400 text-center py-6">Belum ada riwayat servis.</p>';
  } else {
    judul += '<div class="space-y-2">';
    rows.forEach(function (r) {
      judul += '<div class="rounded-xl border border-slate-200 px-3.5 py-2.5">';
      judul += '<div class="flex items-center justify-between gap-2">';
      judul += '<p class="text-xs font-bold text-slate-800">' + r.tgl_tampil + '</p>';
      if (parseFloat(r.biaya || 0) > 0) {
        judul += '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10">Rp ' + Number(r.biaya).toLocaleString('id-ID') + '</span>';
      }
      judul += '</div>';
      judul += '<p class="text-xs text-slate-600 mt-1 leading-relaxed">' + String(r.deskripsi || '') + '</p>';
      if (r.teknisi) { judul += '<p class="text-[10px] text-slate-400 mt-0.5">Teknisi: ' + String(r.teknisi) + '</p>'; }
      judul += '</div>';
    });
    judul += '</div>';
  }
  wrap.innerHTML = judul;
  bukaModal('modal-riwayat');
}
</script>

<?php require '_footer.php'; ?>
