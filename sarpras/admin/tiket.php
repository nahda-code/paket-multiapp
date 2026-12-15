<?php
/* ============================================================
 * E-SARPRAS - admin/tiket.php
 * TIKET KERUSAKAN (laporan dari HP guru/siswa via lapor.php):
 *   - Tab status: Baru (default) / Diproses / Selesai
 *   - DataTable: kode, barang, pelapor, foto thumb (klik = modal
 *     besar), deskripsi, status, aksi Proses / Selesai / Detail.
 *   - Selesai wajib mengisi penanganan.
 * Scope: kabeng/toolman hanya tiket barang di ruangan yang diampu.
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

$STATUS_LIST = array('Baru', 'Diproses', 'Selesai');
$ids_diampu = ruangan_diampu();

/* Tiket dalam scope? */
function tiket_dalam_scope($koneksi, $ids_diampu, $tiket_id) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT t.item_id, i.ruangan_id FROM sarpras_tiket t
         LEFT JOIN items i ON i.id = t.item_id WHERE t.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $tiket_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$row) { return false; }
    if (count($ids_diampu) === 0) { return true; }
    return $row['ruangan_id'] !== null && in_array((int) $row['ruangan_id'], $ids_diampu, true);
}

/* ============================================================
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $id   = isset($_POST['id']) ? (int) $_POST['id'] : 0;

    if ($aksi === 'proses_tiket') {
        if (!tiket_dalam_scope($koneksi, $ids_diampu, $id)) {
            flash_err('Tiket tidak ditemukan / di luar ruangan yang Anda ampu.');
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE sarpras_tiket SET status = 'Diproses', admin_id = ?, updated_at = NOW() WHERE id = ? AND status = 'Baru'");
            mysqli_stmt_bind_param($upd, 'ii', $admin_id, $id);
            if (mysqli_stmt_execute($upd) && mysqli_stmt_affected_rows($upd) > 0) {
                flash_ok('Tiket <b>#' . $id . '</b> kini diproses.');
            } else {
                flash_err('Gagal memproses tiket (mungkin sudah diproses sebelumnya).');
            }
        }
        header('Location: tiket.php');
        exit;
    }

    if ($aksi === 'selesaikan_tiket') {
        $penanganan = isset($_POST['penanganan']) ? trim($_POST['penanganan']) : '';
        if (!tiket_dalam_scope($koneksi, $ids_diampu, $id)) {
            flash_err('Tiket tidak ditemukan / di luar ruangan yang Anda ampu.');
        } elseif ($penanganan === '') {
            flash_err('Catatan penanganan wajib diisi saat menyelesaikan tiket.');
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE sarpras_tiket SET status = 'Selesai', penanganan = ?, admin_id = ?, updated_at = NOW()
                 WHERE id = ? AND status IN ('Baru','Diproses')");
            mysqli_stmt_bind_param($upd, 'sii', $penanganan, $admin_id, $id);
            if (mysqli_stmt_execute($upd) && mysqli_stmt_affected_rows($upd) > 0) {
                flash_ok('Tiket <b>#' . $id . '</b> selesai ditangani.');
            } else {
                flash_err('Gagal menyelesaikan tiket.');
            }
        }
        header('Location: tiket.php');
        exit;
    }

    header('Location: tiket.php');
    exit;
}

/* ============================================================
 * DATA
 * ============================================================ */
$f_status = isset($_GET['status']) ? $_GET['status'] : 'Baru';
if (!in_array($f_status, $STATUS_LIST, true)) { $f_status = 'Baru'; }

$condScope = '';
if (count($ids_diampu) > 0) {
    $condScope = " AND i.ruangan_id IN (" . implode(',', $ids_diampu) . ")";
}
$stmt = mysqli_prepare($koneksi,
    "SELECT t.*, i.kode_barang, i.nama_barang, i.kondisi AS kondisi_barang,
            r.kode AS kode_ruangan, r.nama AS nama_ruangan,
            u.nama AS nama_user, u.identitas AS identitas_user,
            a.nama AS admin_nama
     FROM sarpras_tiket t
     LEFT JOIN items i ON i.id = t.item_id
     LEFT JOIN ruangan r ON r.id = i.ruangan_id
     LEFT JOIN users u ON u.id = t.user_id
     LEFT JOIN admins a ON a.id = t.admin_id
     WHERE t.status = ?" . $condScope . "
     ORDER BY t.created_at DESC");
mysqli_stmt_bind_param($stmt, 's', $f_status);
mysqli_stmt_execute($stmt);
$res_t = mysqli_stmt_get_result($stmt);
$daftar_tiket = array();
while ($row = mysqli_fetch_assoc($res_t)) { $daftar_tiket[] = $row; }

$aktif    = 'tiket';
$judul    = 'Tiket Kerusakan';
$subjudul = 'Laporan kerusakan barang dari HP (katalog publik)';
require '_header.php';
?>

<!-- ================= TAB STATUS ================= -->
<div class="glass rounded-2xl p-1.5 flex flex-wrap gap-1.5">
  <?php foreach ($STATUS_LIST as $st): ?>
  <a href="tiket.php?status=<?php echo e($st); ?>"
     class="flex-1 min-w-[120px] h-11 rounded-xl <?php echo $f_status === $st ? 'btn-glossy' : ''; ?> flex items-center justify-center gap-2 text-sm <?php echo $f_status === $st ? 'font-extrabold' : 'font-bold text-slate-600 hover:text-slate-900'; ?> transition">
    <?php echo e($st); ?>
  </a>
  <?php endforeach; ?>
</div>

<!-- ================= TABEL TIKET ================= -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2">
      <i data-lucide="wrench" class="w-5 h-5 text-cyan-600"></i> Tiket Status: <?php echo e($f_status); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_tiket); ?> tiket</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-tiket" type="text" placeholder="Cari kode / barang / pelapor..."
             class="w-44 sm:w-60 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[1000px]" id="tabel-tiket">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Kode</th>
          <th class="px-3 py-3 font-extrabold">Barang</th>
          <th class="px-3 py-3 font-extrabold">Pelapor</th>
          <th class="px-3 py-3 font-extrabold">Foto</th>
          <th class="px-3 py-3 font-extrabold">Deskripsi</th>
          <th class="px-3 py-3 font-extrabold">Waktu Lapor</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_tiket) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Tidak ada tiket pada status ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_tiket as $t): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-cyan-700 whitespace-nowrap"><?php echo e($t['kode']); ?></td>
          <td class="px-3 py-3">
            <p class="text-xs font-bold text-slate-800"><?php echo e($t['nama_barang'] ? $t['nama_barang'] : '(barang terhapus)'); ?></p>
            <p class="text-[10px] text-slate-500 mt-0.5"><?php echo e($t['kode_barang'] ? $t['kode_barang'] . ($t['nama_ruangan'] ? ' - ' . $t['nama_ruangan'] : '') : '-'); ?></p>
          </td>
          <td class="px-3 py-3">
            <p class="text-xs font-bold"><?php echo e($t['nama_user'] ? $t['nama_user'] : $t['nama_pelapor']); ?></p>
            <p class="text-[10px] text-slate-500 mt-0.5"><?php echo e($t['nama_user'] ? ($t['identitas_user'] ? $t['identitas_user'] : 'login') : 'tanpa login'); ?></p>
          </td>
          <td class="px-3 py-3">
            <?php if ($t['foto']): ?>
            <img src="../<?php echo e($t['foto']); ?>" alt="foto tiket" onclick='bukaFoto(<?php echo json_encode(array("kode" => (string) $t["kode"], "foto" => "../" . (string) $t["foto"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                 class="w-12 h-12 object-cover rounded-lg border border-slate-200 cursor-zoom-in hover:scale-105 transition" />
            <?php else: ?>
            <span class="text-slate-300 text-[10px]">-</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 text-xs text-slate-600 max-w-[260px] leading-relaxed"><?php echo e($t['deskripsi']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-500 whitespace-nowrap" data-nilai="<?php echo date('Y-m-d H:i:s', strtotime($t['created_at'])); ?>"><?php echo format_tanggal($t['created_at']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($t['status']); ?>">
            <?php echo badge_pill($t['status'], $t['status'] === 'Baru' ? 'rose' : ($t['status'] === 'Diproses' ? 'amber' : 'emerald')); ?>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-1.5">
              <button type="button" title="Detail tiket"
                onclick='bukaDetail(<?php echo json_encode(array(
                    "kode" => (string) $t["kode"], "barang" => $t["nama_barang"] ? ((string) $t["kode_barang"] . " - " . (string) $t["nama_barang"]) : "(barang terhapus)",
                    "ruangan" => $t["nama_ruangan"] ? ((string) $t["kode_ruangan"] . " - " . (string) $t["nama_ruangan"]) : "-",
                    "pelapor" => (string) ($t["nama_user"] ? $t["nama_user"] : $t["nama_pelapor"]),
                    "deskripsi" => (string) $t["deskripsi"], "penanganan" => (string) $t["penanganan"],
                    "petugas" => (string) $t["admin_nama"], "waktu" => format_tanggal($t["created_at"]),
                    "status" => (string) $t["status"], "foto" => $t["foto"] ? ("../" . (string) $t["foto"]) : "",
                ), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                class="w-8 h-8 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 flex items-center justify-center hover:bg-sky-500/25 transition">
                <i data-lucide="eye" class="w-4 h-4"></i>
              </button>
              <?php if ($t['status'] === 'Baru'): ?>
              <form method="POST" action="tiket.php" onsubmit="return confirm('Proses tiket ini?');">
                <input type="hidden" name="aksi" value="proses_tiket">
                <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>">
                <button type="submit" title="Proses" class="w-8 h-8 rounded-lg bg-amber-500/10 border border-amber-400/30 text-amber-600 flex items-center justify-center hover:bg-amber-500/25 transition">
                  <i data-lucide="play" class="w-4 h-4"></i>
                </button>
              </form>
              <?php endif; ?>
              <?php if ($t['status'] !== 'Selesai'): ?>
              <button type="button" title="Selesaikan" onclick='bukaSelesai(<?php echo json_encode(array("id" => (int) $t["id"], "kode" => (string) $t["kode"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 flex items-center justify-center hover:bg-emerald-500/25 transition">
                <i data-lucide="check-check" class="w-4 h-4"></i>
              </button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL FOTO BESAR ================= -->
<div id="modal-foto" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-foto')">
  <div class="modal-kartu" style="max-width:640px">
    <div class="modal-kepala">
      <h3 id="foto-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="image" class="w-4 h-4 text-cyan-600"></i> Foto Kerusakan
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-foto')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi text-center">
      <img id="foto-besar" src="" alt="foto kerusakan" class="max-w-full rounded-xl border border-slate-200" />
    </div>
  </div>
</div>

<!-- ================= MODAL DETAIL TIKET ================= -->
<div id="modal-detail" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-detail')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="ticket" class="w-4 h-4 text-cyan-600"></i> Detail Tiket
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-detail')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi space-y-3">
      <div id="detail-isi" class="space-y-2"></div>
      <div id="detail-foto-wrap" class="hidden text-center">
        <img id="detail-foto" src="" alt="foto" class="max-w-full rounded-xl border border-slate-200 inline-block" />
      </div>
    </div>
  </div>
</div>

<!-- ================= MODAL SELESAIKAN TIKET ================= -->
<div id="modal-selesai" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-selesai')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="check-check" class="w-4 h-4 text-emerald-600"></i> Selesaikan Tiket
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-selesai')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="tiket.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="selesaikan_tiket">
        <input type="hidden" name="id" id="selesai-id">
        <p id="selesai-kode" class="text-xs font-bold text-slate-600"></p>
        <div>
          <label class="lbl">Catatan Penanganan</label>
          <textarea name="penanganan" rows="4" required class="inp" placeholder="mis. ganti motor fokus kamera, servis di toko, uji praktik lancar"></textarea>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-selesai')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="check" class="w-4 h-4"></i> Tandai Selesai
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-tiket', cari: '#cari-tiket', kolomNoSort: [3, 7], perHalaman: [10, 25, 50, 0], awal: 10 });

function bukaFoto(data) {
  document.getElementById('foto-judul').innerHTML = '<i data-lucide="image" class="w-4 h-4 text-cyan-600"></i> Foto Kerusakan ' + data.kode;
  document.getElementById('foto-besar').src = data.foto;
  bukaModal('modal-foto');
  if (window.lucide) { lucide.createIcons(); }
}

function barisDetail(label, nilai) {
  return '<div class="flex items-start justify-between gap-3 text-xs">' +
    '<span class="text-slate-400 font-bold shrink-0">' + label + '</span>' +
    '<span class="text-slate-700 font-semibold text-right">' + (nilai || '-') + '</span></div>';
}

function bukaDetail(d) {
  let html = '';
  html += barisDetail('Kode Tiket', d.kode) + barisDetail('Status', d.status);
  html += barisDetail('Barang', d.barang) + barisDetail('Ruangan', d.ruangan);
  html += barisDetail('Pelapor', d.pelapor) + barisDetail('Waktu Lapor', d.waktu);
  html += barisDetail('Petugas', d.petugas);
  html += '<div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5">' +
    '<p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1">Deskripsi Kerusakan</p>' +
    '<p class="text-xs text-slate-700 leading-relaxed">' + d.deskripsi + '</p></div>';
  html += '<div class="rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5">' +
    '<p class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-500 mb-1">Penanganan</p>' +
    '<p class="text-xs text-slate-700 leading-relaxed">' + (d.penanganan || 'Belum ada - tiket belum selesai.') + '</p></div>';
  document.getElementById('detail-isi').innerHTML = html;
  const wrap = document.getElementById('detail-foto-wrap');
  if (d.foto) {
    document.getElementById('detail-foto').src = d.foto;
    wrap.classList.remove('hidden');
  } else {
    wrap.classList.add('hidden');
  }
  bukaModal('modal-detail');
}

function bukaSelesai(d) {
  document.getElementById('selesai-id').value = d.id;
  document.getElementById('selesai-kode').textContent = 'Tiket ' + d.kode;
  bukaModal('modal-selesai');
}
</script>

<?php require '_footer.php'; ?>
