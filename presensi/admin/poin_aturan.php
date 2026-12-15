<?php
/* ============================================================
 * E-PRESENSI - admin/poin_aturan.php
 * KATALOG ATURAN POIN (presensi_aturan):
 *   - Pelanggaran -> poin negatif, Prestasi -> poin positif
 *   - CRUD modal (jenis, nama, poin, aktif)
 *   - Kartu info ambang EARLY WARNING BK (settings ew_sp1/ew_sp2)
 *     dipakai poin_log.php saat mencatat pelanggaran
 * ============================================================ */
require_once '_init.php';

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'tambah' || $aksi === 'edit') {
        $id    = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $jenis = isset($_POST['jenis']) ? trim($_POST['jenis']) : 'Pelanggaran';
        if (!in_array($jenis, array('Pelanggaran', 'Prestasi'), true)) { $jenis = 'Pelanggaran'; }
        $nama  = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $poin  = (int) (isset($_POST['poin']) ? $_POST['poin'] : 0);
        $aktif = isset($_POST['aktif']) ? 1 : 0;

        /* Pelanggaran wajib minus, prestasi wajib plus */
        if ($jenis === 'Pelanggaran' && $poin > 0) { $poin = -$poin; }
        if ($jenis === 'Prestasi' && $poin < 0)    { $poin = abs($poin); }
        if ($poin === 0) { $poin = ($jenis === 'Pelanggaran') ? -5 : 5; }

        if ($nama === '') {
            flash_err('Nama aturan wajib diisi.');
        } elseif ($aksi === 'tambah') {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO presensi_aturan (jenis, nama, poin, aktif) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($ins, 'ssii', $jenis, $nama, $poin, $aktif);
            if (mysqli_stmt_execute($ins)) {
                flash_ok('Aturan <b>' . e($nama) . '</b> (' . $jenis . ', poin ' . $poin . ') berhasil ditambahkan.');
            } else {
                flash_err('Gagal menyimpan aturan: ' . e(mysqli_stmt_error($ins)));
            }
        } else {
            if ($id <= 0) {
                flash_err('Data edit tidak lengkap.');
            } else {
                $upd = mysqli_prepare($koneksi,
                    "UPDATE presensi_aturan SET jenis = ?, nama = ?, poin = ?, aktif = ? WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'ssiii', $jenis, $nama, $poin, $aktif, $id);
                if (mysqli_stmt_execute($upd)) {
                    flash_ok('Aturan <b>' . e($nama) . '</b> berhasil diperbarui.');
                } else {
                    flash_err('Gagal memperbarui aturan: ' . e(mysqli_stmt_error($upd)));
                }
            }
        }
        header('Location: poin_aturan.php'); exit;
    }

    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $stmt = mysqli_prepare($koneksi, "SELECT nama FROM presensi_aturan WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $aturan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$aturan) {
            flash_err('Aturan tidak ditemukan.');
        } else {
            /* Riwayat poin lama tetap menyimpan salinan poin & nama via JOIN,
               jadi aturan boleh dihapus; riwayat yang merujuk dihapus bersama */
            mysqli_query($koneksi, "DELETE FROM presensi_poin WHERE aturan_id = " . $id);
            $del = mysqli_prepare($koneksi, "DELETE FROM presensi_aturan WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Aturan <b>' . e($aturan['nama']) . '</b> beserta riwayat pencatatannya berhasil dihapus. Akumulasi poin warga tidak berubah.');
            } else {
                flash_err('Gagal menghapus aturan.');
            }
        }
        header('Location: poin_aturan.php'); exit;
    }

    header('Location: poin_aturan.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$daftar_aturan = array();
$res = mysqli_query($koneksi,
    "SELECT a.*,
            (SELECT COUNT(*) FROM presensi_poin p WHERE p.aturan_id = a.id) AS jml_dipakai
     FROM presensi_aturan a
     ORDER BY FIELD(a.jenis, 'Pelanggaran', 'Prestasi'), a.poin ASC, a.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_aturan[] = $r; }

$ew_sp1 = get_setting('ew_sp1', '-25');
$ew_sp2 = get_setting('ew_sp2', '-50');

$aktif    = 'aturan';
$judul    = 'Aturan Poin';
$subjudul = 'Katalog pelanggaran (poin minus) & prestasi (poin plus) untuk pencatatan kedisiplinan';
require_once '_header.php';
?>

<!-- ---------- INFO AMBANG EARLY WARNING ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5 flex flex-wrap items-center gap-4">
  <div class="flex items-center gap-3 flex-1 min-w-[240px]">
    <span class="w-10 h-10 rounded-xl bg-rose-500/10 border border-rose-500/25 flex items-center justify-center shrink-0">
      <i data-lucide="heart-handshake" class="w-5 h-5 text-rose-600"></i>
    </span>
    <div>
      <p class="text-xs font-extrabold text-slate-800">Ambang Early Warning (BK)</p>
      <p class="text-[11px] text-slate-500 font-semibold">Nilai dapat diubah di tabel <b>settings</b> (ew_sp1 &amp; ew_sp2).</p>
    </div>
  </div>
  <div class="flex items-center gap-2">
    <span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10">SP1 &le; <?php echo e($ew_sp1); ?> poin</span>
    <span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10">SP2 &le; <?php echo e($ew_sp2); ?> poin</span>
  </div>
  <p class="text-[11px] text-slate-500 font-semibold w-full sm:w-auto sm:max-w-[380px]">
    Saat total poin pelanggaran siswa mencapai ambang, siswa otomatis masuk antrean pendampingan BK (counseling_flag = 1).
  </p>
</div>

<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="scale" class="w-5 h-5 text-rose-600"></i> Daftar Aturan Poin
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_aturan); ?> aturan</span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-aturan" type="text" placeholder="Cari nama aturan..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-rose-400/60 transition-all" />
      </div>
      <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="plus" class="w-4 h-4"></i> Tambah Aturan
      </button>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[680px]" id="tabel-aturan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Jenis</th>
          <th class="px-3 py-3 font-extrabold">Nama Aturan</th>
          <th class="px-3 py-3 font-extrabold">Poin</th>
          <th class="px-3 py-3 font-extrabold">Dipakai</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_aturan) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada aturan poin. Klik "Tambah Aturan".</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_aturan as $a): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-id="<?php echo (int) $a['id']; ?>"
            data-jenis="<?php echo e($a['jenis']); ?>"
            data-nama="<?php echo e($a['nama']); ?>"
            data-poin="<?php echo (int) $a['poin']; ?>"
            data-aktif="<?php echo (int) $a['aktif']; ?>">
          <td class="px-3 py-3" data-nilai="<?php echo e($a['jenis']); ?>"><?php
            echo ($a['jenis'] === 'Pelanggaran') ? badge_pill('Pelanggaran', 'rose') : badge_pill('Prestasi', 'emerald');
          ?></td>
          <td class="px-3 py-3 font-bold text-slate-800"><?php echo e($a['nama']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $a['poin']; ?>">
            <?php if ((int) $a['poin'] < 0): ?>
            <span class="text-sm font-extrabold text-rose-600"><?php echo (int) $a['poin']; ?></span>
            <?php else: ?>
            <span class="text-sm font-extrabold text-emerald-600">+<?php echo (int) $a['poin']; ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-500" data-nilai="<?php echo (int) $a['jml_dipakai']; ?>"><?php echo (int) $a['jml_dipakai']; ?>x</td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $a['aktif']; ?>"><?php
            echo ((int) $a['aktif'] === 1) ? badge_pill('Aktif', 'emerald') : badge_pill('Nonaktif', 'slate');
          ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Edit aturan" onclick="bukaFormEdit(this.closest('tr'))"
                      class="w-8 h-8 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 flex items-center justify-center hover:bg-indigo-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="poin_aturan.php" onsubmit="return confirm('Yakin hapus aturan ini? Riwayat pencatatan poin aturan ini juga terhapus.');">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
                <button type="submit" title="Hapus aturan" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

<!-- ================= MODAL FORM ATURAN (tambah/edit) ================= -->
<div id="modal-aturan" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-aturan')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 id="modal-aturan-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="scale" class="w-4 h-4 text-rose-600"></i> Tambah Aturan Poin
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-aturan')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="poin_aturan.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="aturan-aksi" value="tambah">
        <input type="hidden" name="id" id="aturan-id" value="0">

        <div>
          <label class="lbl">Jenis *</label>
          <select name="jenis" id="aturan-jenis" class="inp" onchange="samakanTandaPoin()">
            <option value="Pelanggaran">Pelanggaran (poin negatif)</option>
            <option value="Prestasi">Prestasi (poin positif)</option>
          </select>
        </div>
        <div>
          <label class="lbl">Nama Aturan *</label>
          <input type="text" name="nama" id="aturan-nama" required class="inp" placeholder="mis. Merokok di lingkungan sekolah">
        </div>
        <div>
          <label class="lbl" id="lbl-poin">Poin *</label>
          <input type="number" name="poin" id="aturan-poin" required class="inp" placeholder="-10">
          <p class="text-[10px] text-slate-400 mt-1">Pelanggaran otomatis bernilai negatif, prestasi otomatis positif.</p>
        </div>
        <label class="flex items-center gap-2.5 rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-3 cursor-pointer">
          <input type="checkbox" name="aktif" id="aturan-aktif" class="w-4 h-4 accent-emerald-600" checked>
          <span class="text-xs font-bold text-emerald-800">Aktif (muncul di pilihan pencatatan poin)</span>
        </label>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-aturan')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Aturan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-aturan',
  cari: '#cari-aturan',
  kolomNoSort: [5],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Samakan tanda poin dengan jenis ---------- */
function samakanTandaPoin() {
  var jenis = document.getElementById('aturan-jenis').value;
  var poin  = parseInt(document.getElementById('aturan-poin').value, 10);
  if (isNaN(poin)) { return; }
  if (jenis === 'Pelanggaran' && poin > 0) { poin = -poin; }
  if (jenis === 'Prestasi' && poin < 0)    { poin = Math.abs(poin); }
  document.getElementById('aturan-poin').value = poin;
}
document.getElementById('aturan-poin').addEventListener('change', samakanTandaPoin);

/* ---------- Modal tambah ---------- */
function bukaFormTambah() {
  document.getElementById('aturan-aksi').value = 'tambah';
  document.getElementById('aturan-id').value = '0';
  document.getElementById('modal-aturan-judul').innerHTML = '<i data-lucide="scale" class="w-4 h-4 text-rose-600"></i> Tambah Aturan Poin';
  document.getElementById('aturan-jenis').value = 'Pelanggaran';
  document.getElementById('aturan-nama').value = '';
  document.getElementById('aturan-poin').value = '-5';
  document.getElementById('aturan-aktif').checked = true;
  bukaModal('modal-aturan');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Modal edit (ambil data dari atribut baris) ---------- */
function bukaFormEdit(tr) {
  if (!tr) { return; }
  document.getElementById('aturan-aksi').value = 'edit';
  document.getElementById('aturan-id').value = tr.dataset.id;
  document.getElementById('modal-aturan-judul').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i> Edit Aturan Poin';
  document.getElementById('aturan-jenis').value = tr.dataset.jenis;
  document.getElementById('aturan-nama').value = tr.dataset.nama;
  document.getElementById('aturan-poin').value = tr.dataset.poin;
  document.getElementById('aturan-aktif').checked = (tr.dataset.aktif === '1');
  bukaModal('modal-aturan');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
