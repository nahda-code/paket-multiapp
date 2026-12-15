<?php
/* ============================================================
 * E-SARPRAS - admin/ruangan.php
 * CRUD Ruangan & Lab (khusus admin/sarpras):
 *   kode, nama, tipe (Kelas/Lab/Bengkel/Aula/Gudang/Kantor/Lainnya),
 *   lokasi, pengelola (kabeng/toolman/sarpras), keterangan.
 * Hapus diblokir bila ruangan masih berisi aset.
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran halaman ---------- */
if (!boleh(array('admin', 'sarpras'))) {
    flash_err('Menu Ruangan hanya untuk Administrator & Waka Sarpras.');
    header('Location: dashboard.php');
    exit;
}

$TIPE_RUANGAN = array('Kelas', 'Lab', 'Bengkel', 'Aula', 'Gudang', 'Kantor', 'Lainnya');

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'tambah_ruangan') {
        $kode       = isset($_POST['kode']) ? trim($_POST['kode']) : '';
        $nama       = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $tipe       = isset($_POST['tipe']) ? trim($_POST['tipe']) : 'Lainnya';
        $lokasi     = isset($_POST['lokasi']) ? trim($_POST['lokasi']) : '';
        $pengelola  = isset($_POST['pengelola_id']) ? (int) $_POST['pengelola_id'] : 0;
        $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
        if (!in_array($tipe, $TIPE_RUANGAN, true)) { $tipe = 'Lainnya'; }
        if ($pengelola <= 0) { $pengelola = 0; }

        if ($kode === '' || $nama === '') {
            flash_err('Kode & nama ruangan wajib diisi.');
        } else {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM ruangan WHERE kode = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 's', $kode);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Kode ruangan <b>' . e($kode) . '</b> sudah dipakai.');
            } else {
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO ruangan (kode, nama, tipe, lokasi, pengelola_id, keterangan) VALUES (?, ?, ?, ?, ?, ?)");
                $pengelolaNull = ($pengelola > 0) ? $pengelola : null;
                mysqli_stmt_bind_param($ins, 'ssssis', $kode, $nama, $tipe, $lokasi, $pengelolaNull, $keterangan);
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Ruangan <b>' . e($nama) . '</b> berhasil ditambahkan.');
                } else {
                    flash_err('Gagal menyimpan ruangan.');
                }
            }
        }
        header('Location: ruangan.php');
        exit;
    }

    if ($aksi === 'edit_ruangan') {
        $id         = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $kode       = isset($_POST['kode']) ? trim($_POST['kode']) : '';
        $nama       = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $tipe       = isset($_POST['tipe']) ? trim($_POST['tipe']) : 'Lainnya';
        $lokasi     = isset($_POST['lokasi']) ? trim($_POST['lokasi']) : '';
        $pengelola  = isset($_POST['pengelola_id']) ? (int) $_POST['pengelola_id'] : 0;
        $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
        if (!in_array($tipe, $TIPE_RUANGAN, true)) { $tipe = 'Lainnya'; }

        if ($id <= 0 || $kode === '' || $nama === '') {
            flash_err('Data edit tidak lengkap.');
        } else {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM ruangan WHERE kode = ? AND id != ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'si', $kode, $id);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Kode ruangan <b>' . e($kode) . '</b> sudah dipakai ruangan lain.');
            } else {
                $ins = mysqli_prepare($koneksi,
                    "UPDATE ruangan SET kode = ?, nama = ?, tipe = ?, lokasi = ?, pengelola_id = ?, keterangan = ? WHERE id = ?");
                $pengelolaNull = ($pengelola > 0) ? $pengelola : null;
                mysqli_stmt_bind_param($ins, 'ssssisi', $kode, $nama, $tipe, $lokasi, $pengelolaNull, $keterangan, $id);
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Data ruangan berhasil diperbarui.');
                } else {
                    flash_err('Gagal memperbarui ruangan.');
                }
            }
        }
        header('Location: ruangan.php');
        exit;
    }

    if ($aksi === 'hapus_ruangan') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $row = null;
        $cek = mysqli_prepare($koneksi, "SELECT kode, nama FROM ruangan WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'i', $id);
        mysqli_stmt_execute($cek);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));

        if (!$row) {
            flash_err('Ruangan tidak ditemukan.');
        } else {
            $jml = 0;
            $c = mysqli_prepare($koneksi, "SELECT COUNT(*) FROM items WHERE ruangan_id = ?");
            mysqli_stmt_bind_param($c, 'i', $id);
            mysqli_stmt_execute($c);
            $jml = (int) mysqli_fetch_row(mysqli_stmt_get_result($c))[0];
            if ($jml > 0) {
                flash_err('Ruangan <b>' . e($row['nama']) . '</b> masih berisi <b>' . $jml . '</b> aset. Pindahkan asetnya dulu sebelum menghapus.');
            } else {
                $del = mysqli_prepare($koneksi, "DELETE FROM ruangan WHERE id = ?");
                mysqli_stmt_bind_param($del, 'i', $id);
                if (mysqli_stmt_execute($del)) {
                    flash_ok('Ruangan <b>' . e($row['nama']) . '</b> berhasil dihapus.');
                } else {
                    flash_err('Gagal menghapus ruangan.');
                }
            }
        }
        header('Location: ruangan.php');
        exit;
    }

    header('Location: ruangan.php');
    exit;
}

/* ---------- Data ruangan + jumlah aset + pengelola ---------- */
$ruangan_res = mysqli_query($koneksi,
    "SELECT r.*,
            (SELECT COUNT(*) FROM items i WHERE i.ruangan_id = r.id) AS jumlah_aset,
            a.nama AS pengelola_nama, a.role AS pengelola_role
     FROM ruangan r
     LEFT JOIN admins a ON a.id = r.pengelola_id
     ORDER BY r.nama ASC");
$daftar_ruangan = array();
while ($row = mysqli_fetch_assoc($ruangan_res)) { $daftar_ruangan[] = $row; }

/* ---------- Opsi pengelola (admins role kabeng/toolman/sarpras) ---------- */
$opsi_pengelola = array();
$resP = mysqli_query($koneksi,
    "SELECT id, nama, role FROM admins WHERE role IN ('kabeng','toolman','sarpras') ORDER BY nama ASC");
while ($row = mysqli_fetch_assoc($resP)) { $opsi_pengelola[] = $row; }

$aktif    = 'ruangan';
$judul    = 'Ruangan & Lab';
$subjudul = 'Master ruangan, lab & bengkel + pengelola (kabeng/toolman)';
require '_header.php';
?>

<div class="glass rounded-2xl p-5 sm:p-6">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="warehouse" class="w-5 h-5 text-cyan-600"></i> Daftar Ruangan
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_ruangan); ?> ruangan</span>
      </h2>
      <p class="text-xs text-slate-500 font-medium mt-1">Pengelola (kabeng/toolman) hanya melihat data pada ruangan yang diampunya.</p>
    </div>
    <button type="button" onclick="bukaFormTambah()" class="rounded-xl px-4 h-10 btn-glossy flex items-center gap-2 text-xs font-extrabold">
      <i data-lucide="plus" class="w-4 h-4"></i> Tambah Ruangan
    </button>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[760px]" id="tabel-ruangan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Kode</th>
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Tipe</th>
          <th class="px-3 py-3 font-extrabold">Lokasi</th>
          <th class="px-3 py-3 font-extrabold">Pengelola</th>
          <th class="px-3 py-3 font-extrabold">Aset</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_ruangan) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada ruangan.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_ruangan as $r): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-cyan-700 whitespace-nowrap"><?php echo e($r['kode']); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold"><?php echo e($r['nama']); ?></p>
            <?php if ($r['keterangan']): ?><p class="text-[10px] text-slate-400 mt-0.5"><?php echo e($r['keterangan']); ?></p><?php endif; ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($r['tipe']); ?>">
            <?php echo badge_pill($r['tipe'], $r['tipe'] === 'Lab' ? 'cyan' : ($r['tipe'] === 'Bengkel' ? 'indigo' : ($r['tipe'] === 'Gudang' ? 'slate' : 'sky'))); ?>
          </td>
          <td class="px-3 py-3 text-slate-600 text-xs"><?php echo e($r['lokasi'] ? $r['lokasi'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs">
            <?php if ($r['pengelola_nama']): ?>
            <span class="font-bold text-slate-700"><?php echo e($r['pengelola_nama']); ?></span>
            <span class="block text-[10px] text-slate-400"><?php echo e(label_peran($r['pengelola_role'])); ?></span>
            <?php else: ?>
            <span class="text-slate-400">-</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 font-bold tabular-nums" data-nilai="<?php echo (int) $r['jumlah_aset']; ?>"><?php echo (int) $r['jumlah_aset']; ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Edit ruangan"
                onclick='bukaFormEdit(<?php echo json_encode(array(
                    "id" => (int) $r["id"], "kode" => (string) $r["kode"], "nama" => (string) $r["nama"],
                    "tipe" => (string) $r["tipe"], "lokasi" => (string) $r["lokasi"],
                    "pengelola" => (int) $r["pengelola_id"], "keterangan" => (string) $r["keterangan"],
                ), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                class="w-8 h-8 rounded-lg bg-cyan-500/10 border border-cyan-400/30 text-cyan-600 flex items-center justify-center hover:bg-cyan-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="ruangan.php" onsubmit="return confirm('Yakin hapus ruangan ini?');">
                <input type="hidden" name="aksi" value="hapus_ruangan">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button type="submit" title="Hapus ruangan" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

<!-- ================= MODAL TAMBAH RUANGAN ================= -->
<div id="modal-ruangan" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-ruangan')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 id="judul-modal-ruangan" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="warehouse" class="w-4 h-4 text-cyan-600"></i> Tambah Ruangan
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-ruangan')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="ruangan.php">
      <div class="modal-isi space-y-3" autocomplete="off">
        <input type="hidden" name="aksi" id="ruangan-aksi" value="tambah_ruangan">
        <input type="hidden" name="id" id="ruangan-id" value="0">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Kode Ruangan</label>
            <input type="text" name="kode" id="ruangan-kode" required placeholder="mis. LAB-RPL" class="inp">
          </div>
          <div>
            <label class="lbl">Tipe</label>
            <select name="tipe" id="ruangan-tipe" class="inp">
              <?php foreach ($TIPE_RUANGAN as $tp): ?>
              <option value="<?php echo e($tp); ?>"><?php echo e($tp); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div>
          <label class="lbl">Nama Ruangan</label>
          <input type="text" name="nama" id="ruangan-nama" required placeholder="mis. Lab RPL" class="inp">
        </div>
        <div>
          <label class="lbl">Lokasi</label>
          <input type="text" name="lokasi" id="ruangan-lokasi" placeholder="mis. Gedung B Lt. 2" class="inp">
        </div>
        <div>
          <label class="lbl">Pengelola (opsional)</label>
          <select name="pengelola_id" id="ruangan-pengelola" class="inp">
            <option value="0">- Tanpa pengelola -</option>
            <?php foreach ($opsi_pengelola as $p): ?>
            <option value="<?php echo (int) $p['id']; ?>"><?php echo e($p['nama']); ?> - <?php echo e(label_peran($p['role'])); ?></option>
            <?php endforeach; ?>
          </select>
          <p class="text-[10px] text-slate-400 mt-1">Kabeng/toolman yang dipilih otomatis terbatas hanya melihat ruangan ini.</p>
        </div>
        <div>
          <label class="lbl">Keterangan</label>
          <textarea name="keterangan" id="ruangan-keterangan" rows="2" class="inp" placeholder="catatan singkat"></textarea>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-ruangan')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Ruangan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-ruangan', kolomNoSort: [6], perHalaman: [10, 25, 50, 0], awal: 10 });

function bukaFormTambah() {
  document.getElementById('ruangan-aksi').value = 'tambah_ruangan';
  document.getElementById('ruangan-id').value = '0';
  document.getElementById('ruangan-kode').value = '';
  document.getElementById('ruangan-nama').value = '';
  document.getElementById('ruangan-tipe').value = 'Lainnya';
  document.getElementById('ruangan-lokasi').value = '';
  document.getElementById('ruangan-pengelola').value = '0';
  document.getElementById('ruangan-keterangan').value = '';
  document.getElementById('judul-modal-ruangan').innerHTML = '<i data-lucide="warehouse" class="w-4 h-4 text-cyan-600"></i> Tambah Ruangan';
  bukaModal('modal-ruangan');
  if (window.lucide) { lucide.createIcons(); }
}

function bukaFormEdit(data) {
  document.getElementById('ruangan-aksi').value = 'edit_ruangan';
  document.getElementById('ruangan-id').value = data.id;
  document.getElementById('ruangan-kode').value = data.kode;
  document.getElementById('ruangan-nama').value = data.nama;
  document.getElementById('ruangan-tipe').value = data.tipe;
  document.getElementById('ruangan-lokasi').value = data.lokasi;
  document.getElementById('ruangan-pengelola').value = data.pengelola;
  document.getElementById('ruangan-keterangan').value = data.keterangan;
  document.getElementById('judul-modal-ruangan').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-cyan-600"></i> Edit Ruangan';
  bukaModal('modal-ruangan');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require '_footer.php'; ?>
