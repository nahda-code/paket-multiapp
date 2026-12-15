<?php
/* ============================================================
 * SIAKAD - admin/mapel.php
 * ------------------------------------------------------------
 * CRUD Mata Pelajaran (siakad_mapel):
 *   - kode, nama, kelompok (Umum/Kejuruan/Mulok/P5)
 *   - jp_mingguan: JUMLAH JP (jam pelajaran) PER MINGGU mapel ini -
 *     dipakai generator jadwal otomatis sebagai beban bawaan mapel
 *     (penugasan per kelas boleh menimpanya bila perlu)
 *   - warna badge jadwal (color picker + preset swatch)
 *   - butuh_ruang (anti-bentrok lab) + pilih ruangan Lab/Bengkel
 * Hanya admin & Waka Kurikulum.
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin', 'kurikulum'))) {
    flash_err('Hanya Waka Kurikulum dan Administrator yang boleh mengelola data master mata pelajaran.');
    header('Location: dashboard.php');
    exit;
}

/* ---------- Sanitasi warna hex ---------- */
function warna_aman_mapel($hex) {
    return preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $hex) ? strtoupper($hex) : '#6366F1';
}

/* ---------- Daftar ruangan Lab / Bengkel ---------- */
$daftar_ruangan = array();
$rR = mysqli_query($koneksi, "SELECT id, kode, nama, tipe FROM ruangan WHERE tipe IN ('Lab','Bengkel') ORDER BY nama ASC");
if ($rR) { while ($row = mysqli_fetch_assoc($rR)) { $daftar_ruangan[] = $row; } }

$KELompokSah = array('Umum', 'Kejuruan', 'Mulok', 'P5');

/* ============================================================
 * AKSI POST (PRG + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Tambah mapel ---------- */
    if ($aksi === 'tambah_mapel') {
        $kode      = strtoupper(trim(isset($_POST['kode']) ? $_POST['kode'] : ''));
        $nama      = trim(isset($_POST['nama']) ? $_POST['nama'] : '');
        $kelompok  = isset($_POST['kelompok']) && in_array($_POST['kelompok'], $KELompokSah, true) ? $_POST['kelompok'] : 'Umum';
        $warna     = warna_aman_mapel(isset($_POST['warna']) ? $_POST['warna'] : '');
        $jp        = max(1, min(30, (int) (isset($_POST['jp_mingguan']) ? $_POST['jp_mingguan'] : 2)));
        $butuh     = isset($_POST['butuh_ruang']) ? 1 : 0;
        $ruanganId = $butuh === 1 ? (int) (isset($_POST['ruangan_id']) ? $_POST['ruangan_id'] : 0) : 0;

        if ($kode === '' || $nama === '') {
            flash_err('Kode dan nama mata pelajaran wajib diisi.');
        } else {
            /* kode unik */
            $cek = mysqli_prepare($koneksi, "SELECT id FROM siakad_mapel WHERE kode = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 's', $kode);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Kode mapel <b>' . e($kode) . '</b> sudah dipakai mapel lain.');
            } else {
                if ($ruanganId > 0) {
                    $ins = mysqli_prepare($koneksi,
                        "INSERT INTO siakad_mapel (kode, nama, kelompok, warna, jp_mingguan, butuh_ruang, ruangan_id) VALUES (?, ?, ?, ?, ?, 1, ?)");
                    mysqli_stmt_bind_param($ins, 'ssssiii', $kode, $nama, $kelompok, $warna, $jp, $ruanganId);
                } else {
                    $ins = mysqli_prepare($koneksi,
                        "INSERT INTO siakad_mapel (kode, nama, kelompok, warna, jp_mingguan, butuh_ruang, ruangan_id) VALUES (?, ?, ?, ?, ?, 0, NULL)");
                    mysqli_stmt_bind_param($ins, 'ssssii', $kode, $nama, $kelompok, $warna, $jp);
                }
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Mata pelajaran <b>' . e($nama) . '</b> (' . e($kode) . ') berhasil ditambahkan.');
                } else {
                    flash_err('Gagal menyimpan mata pelajaran.');
                }
            }
        }
        header('Location: mapel.php');
        exit;
    }

    /* ---------- Edit mapel ---------- */
    if ($aksi === 'edit_mapel') {
        $id        = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $kode      = strtoupper(trim(isset($_POST['kode']) ? $_POST['kode'] : ''));
        $nama      = trim(isset($_POST['nama']) ? $_POST['nama'] : '');
        $kelompok  = isset($_POST['kelompok']) && in_array($_POST['kelompok'], $KELompokSah, true) ? $_POST['kelompok'] : 'Umum';
        $warna     = warna_aman_mapel(isset($_POST['warna']) ? $_POST['warna'] : '');
        $jp        = max(1, min(30, (int) (isset($_POST['jp_mingguan']) ? $_POST['jp_mingguan'] : 2)));
        $butuh     = isset($_POST['butuh_ruang']) ? 1 : 0;
        $ruanganId = $butuh === 1 ? (int) (isset($_POST['ruangan_id']) ? $_POST['ruangan_id'] : 0) : 0;

        if ($id <= 0 || $kode === '' || $nama === '') {
            flash_err('Data edit tidak lengkap (kode &amp; nama wajib diisi).');
        } else {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM siakad_mapel WHERE kode = ? AND id != ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'si', $kode, $id);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Kode mapel <b>' . e($kode) . '</b> sudah dipakai mapel lain.');
            } else {
                $ruangFinal = ($butuh === 1 && $ruanganId > 0) ? $ruanganId : null;
                $upd = mysqli_prepare($koneksi,
                    "UPDATE siakad_mapel SET kode = ?, nama = ?, kelompok = ?, warna = ?, jp_mingguan = ?, butuh_ruang = ?, ruangan_id = ? WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'ssssiiii', $kode, $nama, $kelompok, $warna, $jp, $butuh, $ruangFinal, $id);
                if (mysqli_stmt_execute($upd)) {
                    flash_ok('Mata pelajaran <b>' . e($nama) . '</b> berhasil diperbarui.');
                } else {
                    flash_err('Gagal memperbarui mata pelajaran.');
                }
            }
        }
        header('Location: mapel.php');
        exit;
    }

    /* ---------- Hapus mapel ---------- */
    if ($aksi === 'hapus_mapel') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $row = null;
        $q = mysqli_prepare($koneksi, "SELECT kode, nama FROM siakad_mapel WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $id);
        mysqli_stmt_execute($q);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$row) {
            flash_err('Mata pelajaran tidak ditemukan.');
        } else {
            $dipakai = 0;
            $rU = mysqli_query($koneksi,
                "SELECT (SELECT COUNT(*) FROM siakad_penugasan WHERE mapel_id = " . $id . ")
                       + (SELECT COUNT(*) FROM siakad_jadwal    WHERE mapel_id = " . $id . ")
                       + (SELECT COUNT(*) FROM siakad_cp        WHERE mapel_id = " . $id . ")
                       + (SELECT COUNT(*) FROM siakad_deskripsi WHERE mapel_id = " . $id . ")
                       + (SELECT COUNT(*) FROM siakad_portofolio WHERE mapel_id = " . $id . ") AS total");
            if ($rU) { $dipakai = (int) mysqli_fetch_assoc($rU)['total']; }

            if ($dipakai > 0) {
                flash_err('Mapel <b>' . e($row['nama']) . '</b> masih dipakai pada ' . $dipakai . ' data (penugasan/jadwal/CP/deskripsi/portofolio). Hapus atau pindahkan data terkait dulu.');
            } else {
                $del = mysqli_prepare($koneksi, "DELETE FROM siakad_mapel WHERE id = ?");
                mysqli_stmt_bind_param($del, 'i', $id);
                if (mysqli_stmt_execute($del)) {
                    flash_ok('Mata pelajaran <b>' . e($row['nama']) . '</b> berhasil dihapus.');
                } else {
                    flash_err('Gagal menghapus mata pelajaran.');
                }
            }
        }
        header('Location: mapel.php');
        exit;
    }

    header('Location: mapel.php');
    exit;
}

/* ============================================================
 * DATA MAPEL
 * ============================================================ */
$daftar_mapel = array();
$rM = mysqli_query($koneksi,
    "SELECT m.*, r.kode AS ruang_kode, r.nama AS ruang_nama
     FROM siakad_mapel m
     LEFT JOIN ruangan r ON r.id = m.ruangan_id
     ORDER BY m.kelompok ASC, m.nama ASC");
if ($rM) { while ($row = mysqli_fetch_assoc($rM)) { $daftar_mapel[] = $row; } }

$PRESET_WARNA = array('#6366F1', '#8B5CF6', '#EC4899', '#F43F5E', '#F59E0B', '#10B981', '#0EA5E9', '#14B8A6', '#A855F7', '#64748B');

$aktif    = 'mapel';
$judul    = 'Mata Pelajaran';
$subjudul = 'Data master mapel: kelompok, warna badge jadwal, dan ruang khusus anti-bentrok';
require_once '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- Form tambah -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="book-plus" class="w-5 h-5 text-cyan-600"></i> Tambah Mata Pelajaran
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">
      Warna dipakai sebagai badge pada jadwal &amp; jurnal. Mapel praktik (butuh lab/bengkel) akan
      dijauhkan dari bentrok ruang oleh generator jadwal.
    </p>
    <form method="POST" action="mapel.php" class="space-y-3" autocomplete="off">
      <input type="hidden" name="aksi" value="tambah_mapel">
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="lbl">Kode</label>
          <input type="text" name="kode" required maxlength="20" placeholder="mis. MAT"
                 class="inp uppercase" />
        </div>
        <div>
          <label class="lbl">Kelompok</label>
          <select name="kelompok" class="inp">
            <?php foreach ($KELompokSah as $kel): ?>
            <option value="<?php echo e($kel); ?>"><?php echo e($kel); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div>
        <label class="lbl">Nama Mata Pelajaran</label>
        <input type="text" name="nama" required maxlength="120" placeholder="mis. Matematika" class="inp" />
      </div>
      <div>
        <label class="lbl">JP per Minggu <span class="text-rose-500">*</span></label>
        <input type="number" name="jp_mingguan" min="1" max="30" value="2" required class="inp" />
        <p class="text-[10px] text-slate-400 mt-1">Jumlah jam pelajaran per minggu mapel ini. Generator jadwal otomatis menyusun <b>sebanyak JP ini</b> (bisa ditimpa per kelas di menu Beban Mengajar).</p>
      </div>
      <div>
        <label class="lbl">Warna Badge</label>
        <div class="flex items-center gap-2 flex-wrap">
          <input type="color" name="warna" id="warna-tambah" value="#6366F1"
                 class="w-12 h-10 rounded-xl border border-slate-200 bg-white cursor-pointer p-1" />
          <div class="flex items-center gap-1.5 flex-wrap" id="swatch-tambah">
            <?php foreach ($PRESET_WARNA as $pw): ?>
            <button type="button" data-warna="<?php echo e($pw); ?>"
                    class="w-7 h-7 rounded-lg border-2 border-white shadow-md hover:scale-110 transition"
                    style="background: <?php echo e($pw); ?>" title="<?php echo e($pw); ?>"></button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="rounded-xl border border-slate-200 bg-white/60 p-3.5">
        <label class="flex items-center gap-2.5 cursor-pointer">
          <input type="checkbox" name="butuh_ruang" id="butuh-tambah" class="w-4 h-4 rounded accent-cyan-600">
          <span class="text-xs font-extrabold text-slate-700">Butuh ruang khusus (Lab / Bengkel)</span>
        </label>
        <div id="ruang-tambah-wrap" class="hidden mt-3">
          <label class="lbl">Ruangan Khusus</label>
          <select name="ruangan_id" id="ruang-tambah" class="inp">
            <option value="0">Pilih ruangan</option>
            <?php foreach ($daftar_ruangan as $rg): ?>
            <option value="<?php echo (int) $rg['id']; ?>"><?php echo e($rg['nama'] . ' (' . $rg['kode'] . ' - ' . $rg['tipe'] . ')'); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="save" class="w-4 h-4"></i> Simpan Mapel
      </button>
    </form>
  </div>

  <!-- Tabel mapel -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="book-marked" class="w-5 h-5 text-cyan-600"></i> Daftar Mata Pelajaran
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_mapel); ?> mapel</span>
      </h2>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-mapel" type="text" placeholder="Cari kode / nama / kelompok..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
      </div>
    </div>

    <div class="overflow-x-auto">
      <table id="tabel-mapel" class="w-full text-sm min-w-[720px]">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Mapel</th>
            <th class="px-3 py-3 font-extrabold">Kode</th>
            <th class="px-3 py-3 font-extrabold">Kelompok</th>
            <th class="px-3 py-3 font-extrabold">JP/Minggu</th>
            <th class="px-3 py-3 font-extrabold">Ruang Khusus</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftar_mapel) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada mata pelajaran.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar_mapel as $mp): $wr = warna_aman_mapel($mp['warna']); ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3">
              <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center text-white text-[11px] font-extrabold shrink-0"
                      style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 50%), <?php echo e($wr); ?>">
                  <?php echo e(strtoupper(substr($mp['nama'], 0, 2))); ?>
                </span>
                <span class="font-bold text-slate-800"><?php echo e($mp['nama']); ?></span>
              </div>
            </td>
            <td class="px-3 py-3 font-extrabold text-cyan-700 whitespace-nowrap" data-nilai="<?php echo e($mp['kode']); ?>"><?php echo e($mp['kode']); ?></td>
            <td class="px-3 py-3">
              <?php
              if ($mp['kelompok'] === 'Umum')    { echo badge_pill('Umum', 'sky'); }
              elseif ($mp['kelompok'] === 'Kejuruan') { echo badge_pill('Kejuruan', 'violet'); }
              elseif ($mp['kelompok'] === 'Mulok')    { echo badge_pill('Mulok', 'emerald'); }
              else { echo badge_pill('P5', 'amber'); }
              ?>
            </td>
            <td class="px-3 py-3" data-nilai="<?php echo (int) $mp['jp_mingguan']; ?>">
              <span class="badge border-cyan-300 text-cyan-700 bg-cyan-50"><?php echo (int) $mp['jp_mingguan']; ?> JP</span>
            </td>
            <td class="px-3 py-3" data-nilai="<?php echo (int) $mp['butuh_ruang']; ?>">
              <?php if ((int) $mp['butuh_ruang'] === 1): ?>
              <span class="badge border-fuchsia-300 text-fuchsia-600 bg-fuchsia-50">
                <i data-lucide="flask-conical" class="w-3 h-3"></i> <?php echo e($mp['ruang_nama'] !== null ? $mp['ruang_nama'] : 'Belum ditentukan'); ?>
              </span>
              <?php else: ?>
              <span class="text-xs text-slate-400 font-semibold">Umum (kelas biasa)</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-3">
              <div class="flex items-center justify-end gap-2">
                <button type="button" title="Edit mapel"
                        onclick='bukaEditMapel(<?php echo json_encode(array(
                            "id" => (int) $mp["id"], "kode" => $mp["kode"], "nama" => $mp["nama"],
                            "kelompok" => $mp["kelompok"], "warna" => $wr, "jp" => (int) $mp["jp_mingguan"],
                            "butuh" => (int) $mp["butuh_ruang"], "ruangan_id" => (int) $mp["ruangan_id"]
                        ), JSON_HEX_APOS | JSON_HEX_QUOT); ?>);'
                        class="w-8 h-8 rounded-lg bg-cyan-500/10 border border-cyan-400/30 text-cyan-600 flex items-center justify-center hover:bg-cyan-500/25 transition">
                  <i data-lucide="pencil" class="w-4 h-4"></i>
                </button>
                <form method="POST" action="mapel.php" onsubmit="return confirm('Yakin hapus mata pelajaran ini?');">
                  <input type="hidden" name="aksi" value="hapus_mapel">
                  <input type="hidden" name="id" value="<?php echo (int) $mp['id']; ?>">
                  <button type="submit" title="Hapus mapel" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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
</div>

<!-- ================= MODAL EDIT MAPEL ================= -->
<div id="modal-edit-mapel" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-edit-mapel')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="pencil" class="w-4 h-4 text-cyan-600"></i> Edit Mata Pelajaran
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-edit-mapel')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="mapel.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="edit_mapel">
        <input type="hidden" name="id" id="edit-mapel-id">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Kode</label>
            <input type="text" name="kode" id="edit-mapel-kode" required maxlength="20" class="inp uppercase" />
          </div>
          <div>
            <label class="lbl">Kelompok</label>
            <select name="kelompok" id="edit-mapel-kelompok" class="inp">
              <?php foreach ($KELompokSah as $kel): ?>
              <option value="<?php echo e($kel); ?>"><?php echo e($kel); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div>
          <label class="lbl">Nama Mata Pelajaran</label>
          <input type="text" name="nama" id="edit-mapel-nama" required maxlength="120" class="inp" />
        </div>
        <div>
          <label class="lbl">Warna Badge</label>
          <input type="color" name="warna" id="edit-mapel-warna" class="w-20 h-10 rounded-xl border border-slate-200 bg-white cursor-pointer p-1" />
        </div>
        <div class="rounded-xl border border-slate-200 bg-white/60 p-3.5">
          <label class="flex items-center gap-2.5 cursor-pointer">
            <input type="checkbox" name="butuh_ruang" id="edit-mapel-butuh" class="w-4 h-4 rounded accent-cyan-600" onchange="toggleRuangEdit()">
            <span class="text-xs font-extrabold text-slate-700">Butuh ruang khusus (Lab / Bengkel)</span>
          </label>
          <div id="edit-mapel-ruang-wrap" class="hidden mt-3">
            <label class="lbl">Ruangan Khusus</label>
            <select name="ruangan_id" id="edit-mapel-ruang" class="inp">
              <option value="0">Pilih ruangan</option>
              <?php foreach ($daftar_ruangan as $rg): ?>
              <option value="<?php echo (int) $rg['id']; ?>"><?php echo e($rg['nama'] . ' (' . $rg['kode'] . ' - ' . $rg['tipe'] . ')'); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-edit-mapel')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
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
initTabel({ tabel: '#tabel-mapel', cari: '#cari-mapel', kolomNoSort: [4], awal: 10 });

/* ---------- Swatch preset warna ---------- */
document.querySelectorAll('#swatch-tambah button').forEach(function (btn) {
  btn.addEventListener('click', function () {
    document.getElementById('warna-tambah').value = btn.getAttribute('data-warna');
  });
});

/* ---------- Toggle ruang khusus (form tambah) ---------- */
document.getElementById('butuh-tambah').addEventListener('change', function () {
  document.getElementById('ruang-tambah-wrap').classList.toggle('hidden', !this.checked);
});
function toggleRuangEdit() {
  var cb = document.getElementById('edit-mapel-butuh');
  document.getElementById('edit-mapel-ruang-wrap').classList.toggle('hidden', !cb.checked);
}

/* ---------- Isi modal edit ---------- */
function bukaEditMapel(d) {
  document.getElementById('edit-mapel-id').value       = d.id;
  document.getElementById('edit-mapel-kode').value     = d.kode;
  document.getElementById('edit-mapel-nama').value     = d.nama;
  document.getElementById('edit-mapel-kelompok').value = d.kelompok;
  document.getElementById('edit-mapel-warna').value    = d.warna;
  document.getElementById('edit-mapel-butuh').checked  = d.butuh === 1;
  document.getElementById('edit-mapel-ruang').value    = String(d.ruangan_id);
  toggleRuangEdit();
  bukaModal('modal-edit-mapel');
}
</script>

<?php require_once '_footer.php'; ?>
