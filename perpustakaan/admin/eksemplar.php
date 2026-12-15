<?php
/* ============================================================
 * E-Perpustakaan - admin/eksemplar.php
 * KELOLA EKSEMPLAR PER BUKU (kode BK-0001, BK-0002, dst):
 *   - Pilih buku (GET buku=) lalu kelola eksemplarnya
 *   - Tambah eksemplar massal 1-50 sekaligus, kode dibuat
 *     otomatis oleh sistem (kode_buku_otomatis dipanggil ulang
 *     pada setiap insert agar selalu naik satu)
 *   - Edit status (Tersedia/Dipinjam/Rusak/Hilang) & kondisi
 *   - Hapus: diblokir bila eksemplar sedang dipinjam
 * ============================================================ */
require_once '_init.php';

function badge_status_eksemplar($status) {
    if ($status === 'Tersedia') { return badge_pill('Tersedia', 'emerald'); }
    if ($status === 'Dipinjam') { return badge_pill('Dipinjam', 'amber'); }
    if ($status === 'Rusak')    { return badge_pill('Rusak', 'rose'); }
    if ($status === 'Hilang')   { return badge_pill('Hilang', 'slate'); }
    return badge_pill((string) $status, 'slate');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $bukuId = isset($_POST['buku_id']) ? (int) $_POST['buku_id'] : 0;

    /* ---------- Tambah eksemplar massal ---------- */
    if ($aksi === 'tambah_massal') {
        $jumlah = isset($_POST['jumlah']) ? (int) $_POST['jumlah'] : 0;

        $q = mysqli_prepare($koneksi, "SELECT judul FROM perpus_buku WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $bukuId);
        mysqli_stmt_execute($q);
        $buku = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$buku) {
            flash_err('Buku tidak ditemukan.');
        } elseif ($jumlah < 1 || $jumlah > 50) {
            flash_err('Jumlah eksemplar harus di antara 1 sampai 50.');
        } else {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO perpus_eksemplar (buku_id, kode, status, kondisi) VALUES (?, ?, 'Tersedia', 'Baik')");
            mysqli_stmt_bind_param($ins, 'is', $bukuId, $kode);
            $sukses = 0;
            for ($i = 0; $i < $jumlah; $i++) {
                $kode = kode_buku_otomatis(); /* dipanggil ulang tiap insert agar nomor naik */
                if (mysqli_stmt_execute($ins)) { $sukses++; }
            }
            if ($sukses > 0) {
                flash_ok('<b>' . $sukses . ' eksemplar dibuat</b> untuk buku <b>' . htmlspecialchars($buku['judul']) . '</b> dengan kode otomatis ' . e($kode) . ' dst. Cetak stikernya di menu <b>Stiker Label Barcode</b>.');
            } else {
                flash_err('Gagal membuat eksemplar. Coba lagi.');
            }
        }
        header('Location: eksemplar.php?buku=' . $bukuId); exit;
    }

    /* ---------- Edit eksemplar ---------- */
    if ($aksi === 'edit_eksemplar') {
        $id      = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $status  = isset($_POST['status']) ? $_POST['status'] : '';
        $kondisi = isset($_POST['kondisi']) ? $_POST['kondisi'] : '';
        if (!in_array($status, array('Tersedia', 'Dipinjam', 'Rusak', 'Hilang'), true)) { $status = 'Tersedia'; }
        if (!in_array($kondisi, daftar_kondisi(), true)) { $kondisi = 'Baik'; }

        if ($id <= 0) {
            flash_err('Eksemplar tidak valid.');
        } else {
            $upd = mysqli_prepare($koneksi, "UPDATE perpus_eksemplar SET status = ?, kondisi = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'ssi', $status, $kondisi, $id);
            if (mysqli_stmt_execute($upd)) {
                flash_ok('Eksemplar berhasil diperbarui (status ' . $status . ', kondisi ' . $kondisi . ').');
            } else {
                flash_err('Gagal memperbarui eksemplar.');
            }
        }
        header('Location: eksemplar.php?buku=' . $bukuId); exit;
    }

    /* ---------- Hapus eksemplar ---------- */
    if ($aksi === 'hapus_eksemplar') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

        $q = mysqli_prepare($koneksi, "SELECT kode, status FROM perpus_eksemplar WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $id);
        mysqli_stmt_execute($q);
        $eks = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$eks) {
            flash_err('Eksemplar tidak ditemukan.');
        } elseif ($eks['status'] === 'Dipinjam') {
            flash_err('Eksemplar <b>' . e($eks['kode']) . '</b> sedang dipinjam. Terima pengembaliannya dulu sebelum menghapus.');
        } else {
            /* Jaring pengaman: cek juga pinjaman aktif di tabel sirkulasi */
            $c = mysqli_prepare($koneksi, "SELECT COUNT(*) AS c FROM perpus_pinjam WHERE eksemplar_id = ? AND status = 'Dipinjam'");
            mysqli_stmt_bind_param($c, 'i', $id);
            mysqli_stmt_execute($c);
            $aktif = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($c))['c'];

            if ($aktif > 0) {
                flash_err('Eksemplar <b>' . e($eks['kode']) . '</b> masih tercatat dipinjam di sirkulasi. Selesaikan pengembaliannya dulu.');
            } else {
                $del = mysqli_prepare($koneksi, "DELETE FROM perpus_eksemplar WHERE id = ?");
                mysqli_stmt_bind_param($del, 'i', $id);
                if (mysqli_stmt_execute($del)) {
                    flash_ok('Eksemplar <b>' . e($eks['kode']) . '</b> berhasil dihapus.');
                } else {
                    flash_err('Gagal menghapus eksemplar.');
                }
            }
        }
        header('Location: eksemplar.php?buku=' . $bukuId); exit;
    }

    header('Location: eksemplar.php?buku=' . $bukuId); exit;
}

/* ---------- Daftar semua buku (dropdown) ---------- */
$semua_buku = array();
$resBuku = mysqli_query($koneksi, "SELECT id, judul FROM perpus_buku ORDER BY judul ASC");
if ($resBuku) { while ($r = mysqli_fetch_assoc($resBuku)) { $semua_buku[] = $r; } }

/* ---------- Buku terpilih (GET buku=) ---------- */
$bukuPilih = isset($_GET['buku']) ? (int) $_GET['buku'] : 0;
$bukuAktif = null;
if ($bukuPilih > 0) {
    $q = mysqli_prepare($koneksi, "SELECT id, judul, penulis, kategori, rak FROM perpus_buku WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($q, 'i', $bukuPilih);
    mysqli_stmt_execute($q);
    $bukuAktif = mysqli_fetch_assoc(mysqli_stmt_get_result($q));
}
if (!$bukuAktif && count($semua_buku) > 0) {
    /* Belum memilih -> otomatis pilih buku pertama agar halaman langsung siap pakai */
    $bukuAktif = $semua_buku[0];
}

/* ---------- Data eksemplar buku terpilih ---------- */
$daftar_eks = array();
$ringkas = array('total' => 0, 'tersedia' => 0, 'dipinjam' => 0, 'rusak' => 0);
if ($bukuAktif) {
    $res = mysqli_query($koneksi,
        "SELECT id, kode, status, kondisi FROM perpus_eksemplar WHERE buku_id = " . (int) $bukuAktif['id'] . " ORDER BY kode ASC");
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $daftar_eks[] = $r;
            $ringkas['total']++;
            if ($r['status'] === 'Tersedia') { $ringkas['tersedia']++; }
            elseif ($r['status'] === 'Dipinjam') { $ringkas['dipinjam']++; }
            elseif ($r['status'] === 'Rusak') { $ringkas['rusak']++; }
        }
    }
}

$aktif    = 'eksemplar';
$judul    = 'Eksemplar Buku';
$subjudul = 'Satu judul bisa punya banyak eksemplar dengan kode unik BK-0001, BK-0002, dan seterusnya';
require '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= TABEL EKSEMPLAR ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2 order-2 xl:order-1">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <div class="min-w-0">
        <h2 class="font-extrabold flex items-center gap-2">
          <i data-lucide="copy" class="w-5 h-5 text-violet-600"></i>
          <?php echo $bukuAktif ? e($bukuAktif['judul']) : 'Pilih Buku Dulu'; ?>
        </h2>
        <?php if ($bukuAktif): ?>
        <p class="text-[11px] text-slate-500 font-semibold mt-0.5 truncate">
          <?php echo e($bukuAktif['penulis'] !== '' ? $bukuAktif['penulis'] : 'tanpa penulis'); ?>
          <?php if ($bukuAktif['kategori'] !== null && $bukuAktif['kategori'] !== ''): ?>
            &bull; kategori <?php echo e($bukuAktif['kategori']); ?>
          <?php endif; ?>
          <?php if ($bukuAktif['rak'] !== null && $bukuAktif['rak'] !== ''): ?>
            &bull; rak <?php echo e($bukuAktif['rak']); ?>
          <?php endif; ?>
        </p>
        <?php endif; ?>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo (int) $ringkas['total']; ?> eksemplar</span>
        <span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><?php echo (int) $ringkas['tersedia']; ?> tersedia</span>
        <span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><?php echo (int) $ringkas['dipinjam']; ?> dipinjam</span>
        <?php if ($ringkas['rusak'] > 0): ?>
        <span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><?php echo (int) $ringkas['rusak']; ?> rusak</span>
        <?php endif; ?>
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input id="cari-eks" type="text" placeholder="Cari kode..."
                 class="w-36 sm:w-44 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-violet-400/60 transition-all" />
        </div>
      </div>
    </div>

    <?php if (!$bukuAktif): ?>
    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-10 text-center">
      <i data-lucide="book-open" class="w-8 h-8 text-slate-300 mx-auto"></i>
      <p class="text-sm font-bold text-slate-500 mt-2">Belum ada buku di katalog.</p>
      <p class="text-xs text-slate-400 font-medium mt-1">Tambahkan buku dulu di menu <b>Master Buku &amp; E-Book</b>.</p>
    </div>
    <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[600px]" id="tabel-eks">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Kode Eksemplar</th>
            <th class="px-3 py-3 font-extrabold">Status</th>
            <th class="px-3 py-3 font-extrabold">Kondisi</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftar_eks) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-8 text-center text-slate-400">Belum ada eksemplar untuk buku ini. Gunakan tombol Tambah Eksemplar Massal.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar_eks as $eks): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3 font-bold text-violet-700 whitespace-nowrap" data-nilai="<?php echo e($eks['kode']); ?>"><?php echo e($eks['kode']); ?></td>
            <td class="px-3 py-3" data-nilai="<?php echo e($eks['status']); ?>"><?php echo badge_status_eksemplar($eks['status']); ?></td>
            <td class="px-3 py-3" data-nilai="<?php echo e($eks['kondisi']); ?>"><?php echo badge_kondisi($eks['kondisi']); ?></td>
            <td class="px-3 py-3">
              <div class="flex items-center justify-end gap-2">
                <button type="button" title="Edit eksemplar"
                        onclick='bukaEditEks(<?php echo json_encode(array(
                            'id' => (int) $eks['id'], 'kode' => $eks['kode'],
                            'status' => $eks['status'], 'kondisi' => ($eks['kondisi'] !== '' ? $eks['kondisi'] : 'Baik'),
                        ), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                        class="w-8 h-8 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 flex items-center justify-center hover:bg-sky-500/25 transition">
                  <i data-lucide="pencil" class="w-4 h-4"></i>
                </button>
                <form method="POST" action="eksemplar.php?buku=<?php echo (int) $bukuAktif['id']; ?>" onsubmit="return confirm('Yakin hapus eksemplar <?php echo e($eks['kode']); ?>?');">
                  <input type="hidden" name="aksi" value="hapus_eksemplar">
                  <input type="hidden" name="buku_id" value="<?php echo (int) $bukuAktif['id']; ?>">
                  <input type="hidden" name="id" value="<?php echo (int) $eks['id']; ?>">
                  <button type="submit" title="Hapus eksemplar"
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
    <?php endif; ?>
  </div>

  <!-- ================= PANEL PILIH BUKU + TAMBAH MASSAL ================= -->
  <div class="space-y-5 order-1 xl:order-2">
    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-1">
        <i data-lucide="book-marked" class="w-5 h-5 text-sky-600"></i> Pilih Buku
      </h2>
      <p class="text-xs text-slate-500 font-medium mb-4">Eksemplar dikelola per judul buku.</p>
      <select onchange="window.location='eksemplar.php?buku=' + this.value" class="inp">
        <?php foreach ($semua_buku as $sb): ?>
        <option value="<?php echo (int) $sb['id']; ?>" <?php echo ($bukuAktif && (int) $bukuAktif['id'] === (int) $sb['id']) ? 'selected' : ''; ?>>
          <?php echo e($sb['judul']); ?>
        </option>
        <?php endforeach; ?>
        <?php if (count($semua_buku) === 0): ?>
        <option value="0">Belum ada buku di katalog</option>
        <?php endif; ?>
      </select>
      <a href="buku.php" class="mt-3 inline-flex items-center gap-1.5 text-[11px] font-extrabold text-sky-600 hover:text-sky-700">
        <i data-lucide="plus" class="w-3.5 h-3.5"></i> Tambah judul baru di Master Buku
      </a>
    </div>

    <?php if ($bukuAktif): ?>
    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-1">
        <i data-lucide="package-plus" class="w-5 h-5 text-emerald-600"></i> Tambah Eksemplar Massal
      </h2>
      <p class="text-xs text-slate-500 font-medium mb-4 leading-relaxed">
        Kode dibuat <b class="text-emerald-600">otomatis oleh sistem</b> (contoh berikutnya:
        <b class="text-violet-700"><?php echo e(kode_buku_otomatis()); ?></b>). Semua eksemplar baru
        berstatus <b>Tersedia</b> dan kondisi <b>Baik</b>.
      </p>
      <form method="POST" action="eksemplar.php?buku=<?php echo (int) $bukuAktif['id']; ?>" class="space-y-3" autocomplete="off">
        <input type="hidden" name="aksi" value="tambah_massal">
        <input type="hidden" name="buku_id" value="<?php echo (int) $bukuAktif['id']; ?>">
        <div>
          <label class="lbl">Jumlah Eksemplar (1 - 50)</label>
          <input type="number" name="jumlah" min="1" max="50" value="1" required
                 class="inp text-center text-lg font-extrabold" />
        </div>
        <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
          <i data-lucide="layers" class="w-4 h-4"></i> Buat Eksemplar Sekarang
        </button>
      </form>
      <a href="cetak_stiker.php?buku=<?php echo (int) $bukuAktif['id']; ?>"
         class="mt-3 w-full h-11 rounded-xl glass glass-hover flex items-center justify-center gap-2 text-xs font-bold text-slate-700">
        <i data-lucide="printer" class="w-4 h-4 text-cyan-600"></i> Cetak Stiker Buku Ini
      </a>
    </div>

    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-3">
        <i data-lucide="info" class="w-5 h-5 text-amber-500"></i> Keterangan Status
      </h2>
      <div class="space-y-2 text-[11px] font-semibold text-slate-600">
        <p class="flex items-center gap-2"><?php echo badge_status_eksemplar('Tersedia'); ?> bisa dipinjam lewat Sirkulasi.</p>
        <p class="flex items-center gap-2"><?php echo badge_status_eksemplar('Dipinjam'); ?> sedang dipinjam member, tidak bisa dihapus.</p>
        <p class="flex items-center gap-2"><?php echo badge_status_eksemplar('Rusak'); ?> rusak, tidak ikut dihitung tersedia.</p>
        <p class="flex items-center gap-2"><?php echo badge_status_eksemplar('Hilang'); ?> hilang / ganti rugi.</p>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ================= MODAL EDIT EKSEMPLAR ================= -->
<div id="modal-eks" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-eks')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="pencil" class="w-4 h-4 text-sky-600"></i> Edit Eksemplar
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-eks')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="eksemplar.php?buku=<?php echo $bukuAktif ? (int) $bukuAktif['id'] : 0; ?>">
      <div class="modal-isi space-y-3.5">
        <input type="hidden" name="aksi" value="edit_eksemplar">
        <input type="hidden" name="buku_id" value="<?php echo $bukuAktif ? (int) $bukuAktif['id'] : 0; ?>">
        <input type="hidden" name="id" id="eks-id">
        <div>
          <label class="lbl">Kode Eksemplar (tetap)</label>
          <div id="eks-kode" class="w-full h-11 px-4 rounded-xl bg-slate-50 border border-slate-200 text-sm font-bold text-slate-500 flex items-center gap-2">
            <i data-lucide="lock" class="w-3.5 h-3.5"></i> -
          </div>
          <p class="text-[10px] text-slate-400 mt-1">Kode tidak dapat diubah agar barcode stiker tetap cocok dengan database.</p>
        </div>
        <div>
          <label class="lbl">Status</label>
          <select name="status" id="eks-status" class="inp">
            <option value="Tersedia">Tersedia</option>
            <option value="Dipinjam">Dipinjam</option>
            <option value="Rusak">Rusak</option>
            <option value="Hilang">Hilang</option>
          </select>
        </div>
        <div>
          <label class="lbl">Kondisi Fisik</label>
          <select name="kondisi" id="eks-kondisi" class="inp">
            <?php foreach (daftar_kondisi() as $kd): ?>
            <option value="<?php echo e($kd); ?>"><?php echo e($kd); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-eks')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Perubahan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-eks',
  cari: '#cari-eks',
  kolomNoSort: [3],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 25
});

function bukaEditEks(d) {
  document.getElementById('eks-id').value = d.id;
  document.getElementById('eks-status').value = d.status;
  document.getElementById('eks-kondisi').value = d.kondisi;
  var kodeEl = document.getElementById('eks-kode');
  kodeEl.innerHTML = '<i data-lucide="lock" class="w-3.5 h-3.5"></i> ' + d.kode;
  bukaModal('modal-eks');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require '_footer.php'; ?>
