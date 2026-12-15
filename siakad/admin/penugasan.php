<?php
/* ============================================================
 * SIAKAD - admin/penugasan.php
 * ------------------------------------------------------------
 * BEBAN MENGAJAR (siakad_penugasan):
 *   - CRUD penugasan guru-mapel-kelas + JP per minggu (per TA)
 *   - Ringkasan total JP per guru dan per kelas (dibandingkan
 *     dengan kapasitas slot Pelajaran aktif mingguan)
 *   - Blokir waktu guru (siakad_blokir): guru tidak bisa
 *     mengajar pada hari/slot tertentu - dihormati generator.
 * Hanya admin & Waka Kurikulum.
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin', 'kurikulum'))) {
    flash_err('Hanya Waka Kurikulum dan Administrator yang boleh mengatur beban mengajar guru.');
    header('Location: dashboard.php');
    exit;
}

function warna_aman_tugas($hex) {
    return preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $hex) ? $hex : '#6366F1';
}

/* ============================================================
 * DATA DASAR
 * ============================================================ */
$daftar_ta = array();
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester, aktif FROM tahun_ajaran ORDER BY nama DESC, semester ASC");
if ($rTA) { while ($row = mysqli_fetch_assoc($rTA)) { $daftar_ta[] = $row; } }

$taId = (int) (isset($_GET['ta']) ? $_GET['ta'] : 0);
if ($taId <= 0) {
    $rA = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
    $taId = ($rA && ($bA = mysqli_fetch_assoc($rA))) ? (int) $bA['id'] : 0;
}

$daftar_guru = array();
$rG = mysqli_query($koneksi, "SELECT id, nama, role FROM admins WHERE role IN ('guru','kurikulum','admin') ORDER BY nama ASC");
if ($rG) { while ($row = mysqli_fetch_assoc($rG)) { $daftar_guru[] = $row; } }

$daftar_mapel = array();
$rM = mysqli_query($koneksi, "SELECT id, kode, nama, warna, jp_mingguan FROM siakad_mapel ORDER BY nama ASC");
if ($rM) { while ($row = mysqli_fetch_assoc($rM)) { $daftar_mapel[] = $row; } }

$daftar_kelas = array();
if ($taId > 0) {
    $qK = mysqli_prepare($koneksi, "SELECT id, nama, tingkat FROM kelas WHERE tahun_ajaran_id = ? ORDER BY nama ASC");
    mysqli_stmt_bind_param($qK, 'i', $taId);
    mysqli_stmt_execute($qK);
    $rK = mysqli_stmt_get_result($qK);
    while ($row = mysqli_fetch_assoc($rK)) { $daftar_kelas[] = $row; }
}

/* ============================================================
 * AKSI POST (PRG + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $taForm = (int) (isset($_POST['ta']) ? $_POST['ta'] : $taId);
    if ($taForm <= 0) { $taForm = $taId; }

    if ($aksi === 'tambah' || $aksi === 'edit') {
        $id     = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $guruId = (int) (isset($_POST['guru_id']) ? $_POST['guru_id'] : 0);
        $mapelId= (int) (isset($_POST['mapel_id']) ? $_POST['mapel_id'] : 0);
        $kelasId= (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);
        $jp     = (int) (isset($_POST['jp_per_minggu']) ? $_POST['jp_per_minggu'] : 0);
        if ($jp < 1) { $jp = 1; }
        if ($jp > 30) { $jp = 30; }

        $valid = true;
        if ($guruId <= 0 || $mapelId <= 0 || $kelasId <= 0) { flash_err('Guru, mapel, dan kelas wajib dipilih.'); $valid = false; }

        if ($valid) {
            /* kelas harus milik TA terpilih */
            $qC = mysqli_prepare($koneksi, "SELECT id FROM kelas WHERE id = ? AND tahun_ajaran_id = ? LIMIT 1");
            mysqli_stmt_bind_param($qC, 'ii', $kelasId, $taForm);
            mysqli_stmt_execute($qC);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($qC))) {
                flash_err('Kelas tidak ditemukan pada tahun ajaran terpilih.');
                $valid = false;
            }
        }

        if ($valid) {
            /* cegah penugasan ganda guru+mapel+kelas pada TA sama */
            $cekSql = "SELECT id FROM siakad_penugasan WHERE guru_id = ? AND mapel_id = ? AND kelas_id = ? AND tahun_ajaran_id = ?";
            if ($aksi === 'edit') { $cekSql .= " AND id != " . $id; }
            $cekSql .= " LIMIT 1";
            $cek = mysqli_prepare($koneksi, $cekSql);
            mysqli_stmt_bind_param($cek, 'iiii', $guruId, $mapelId, $kelasId, $taForm);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Penugasan guru-mapel-kelas tersebut sudah ada pada tahun ajaran ini.');
            } else {
                if ($aksi === 'tambah') {
                    $ins = mysqli_prepare($koneksi,
                        "INSERT INTO siakad_penugasan (tahun_ajaran_id, guru_id, mapel_id, kelas_id, jp_per_minggu) VALUES (?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($ins, 'iiiii', $taForm, $guruId, $mapelId, $kelasId, $jp);
                    $ok = mysqli_stmt_execute($ins);
                    $pesan = 'Penugasan mengajar berhasil ditambahkan (' . $jp . ' JP/minggu).';
                } else {
                    $upd = mysqli_prepare($koneksi,
                        "UPDATE siakad_penugasan SET guru_id = ?, mapel_id = ?, kelas_id = ?, jp_per_minggu = ? WHERE id = ?");
                    mysqli_stmt_bind_param($upd, 'iiiii', $guruId, $mapelId, $kelasId, $jp, $id);
                    $ok = mysqli_stmt_execute($upd);
                    $pesan = 'Penugasan mengajar berhasil diperbarui.';
                }
                if ($ok) { flash_ok($pesan); } else { flash_err('Gagal menyimpan penugasan.'); }
            }
        }
        header('Location: penugasan.php?ta=' . $taForm);
        exit;
    }

    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $del = mysqli_prepare($koneksi, "DELETE FROM siakad_penugasan WHERE id = ?");
        mysqli_stmt_bind_param($del, 'i', $id);
        if (mysqli_stmt_execute($del) && mysqli_stmt_affected_rows($del) > 0) {
            flash_ok('Penugasan mengajar berhasil dihapus. Jadwal lama tidak ikut terhapus - hapus manual di menu Lihat Jadwal bila perlu.');
        } else {
            flash_err('Penugasan tidak ditemukan.');
        }
        header('Location: penugasan.php?ta=' . $taForm);
        exit;
    }

    /* ---------- Blokir waktu guru ---------- */
    if ($aksi === 'tambah_blokir') {
        $guruId = (int) (isset($_POST['guru_id']) ? $_POST['guru_id'] : 0);
        $hariB  = (int) (isset($_POST['hari']) ? $_POST['hari'] : 0);
        $urutanB= (int) (isset($_POST['urutan']) ? $_POST['urutan'] : 0);
        if ($guruId <= 0 || $hariB < 1 || $hariB > 6 || $urutanB <= 0) {
            flash_err('Data blokir tidak lengkap (guru, hari, slot).');
        } else {
            $ins = mysqli_prepare($koneksi, "INSERT IGNORE INTO siakad_blokir (guru_id, hari, urutan) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($ins, 'iii', $guruId, $hariB, $urutanB);
            if (mysqli_stmt_execute($ins)) {
                if (mysqli_stmt_affected_rows($ins) > 0) {
                    flash_ok('Blokir waktu guru berhasil ditambahkan (' . e(nama_hari($hariB)) . ' slot ' . $urutanB . ').');
                } else {
                    flash_err('Blokir tersebut sudah ada sebelumnya.');
                }
            } else {
                flash_err('Gagal menyimpan blokir waktu.');
            }
        }
        header('Location: penugasan.php?ta=' . $taForm);
        exit;
    }

    if ($aksi === 'hapus_blokir') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $del = mysqli_prepare($koneksi, "DELETE FROM siakad_blokir WHERE id = ?");
        mysqli_stmt_bind_param($del, 'i', $id);
        if (mysqli_stmt_execute($del)) {
            flash_ok('Blokir waktu berhasil dihapus.');
        } else {
            flash_err('Gagal menghapus blokir.');
        }
        header('Location: penugasan.php?ta=' . $taForm);
        exit;
    }

    header('Location: penugasan.php?ta=' . $taForm);
    exit;
}

/* ============================================================
 * DATA PENUGASAN + RINGKASAN
 * ============================================================ */
$daftar_tugas = array();
if ($taId > 0) {
    $qT = mysqli_prepare($koneksi,
        "SELECT p.id, p.guru_id, p.mapel_id, p.kelas_id, p.jp_per_minggu,
                a.nama AS guru, m.nama AS mapel, m.kode AS mapel_kode, m.warna, m.jp_mingguan AS mapel_jp, k.nama AS kelas
         FROM siakad_penugasan p
         JOIN admins a ON a.id = p.guru_id
         JOIN siakad_mapel m ON m.id = p.mapel_id
         JOIN kelas k ON k.id = p.kelas_id
         WHERE p.tahun_ajaran_id = ?
         ORDER BY a.nama ASC, k.nama ASC, m.nama ASC");
    mysqli_stmt_bind_param($qT, 'i', $taId);
    mysqli_stmt_execute($qT);
    $rT = mysqli_stmt_get_result($qT);
    while ($row = mysqli_fetch_assoc($rT)) { $daftar_tugas[] = $row; }
}

/* total JP per guru */
$perGuru = array();
if ($taId > 0) {
    $qPG = mysqli_prepare($koneksi,
        "SELECT a.nama, SUM(p.jp_per_minggu) AS total, COUNT(*) AS baris
         FROM siakad_penugasan p JOIN admins a ON a.id = p.guru_id
         WHERE p.tahun_ajaran_id = ?
         GROUP BY p.guru_id, a.nama ORDER BY total DESC");
    mysqli_stmt_bind_param($qPG, 'i', $taId);
    mysqli_stmt_execute($qPG);
    $rPG = mysqli_stmt_get_result($qPG);
    while ($row = mysqli_fetch_assoc($rPG)) { $perGuru[] = $row; }
}

/* kapasitas slot pelajaran aktif mingguan (semua hari) */
$kapasitasMingguan = 0;
$rKap = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM siakad_slot WHERE tipe = 'Pelajaran' AND aktif = 1");
if ($rKap) { $kapasitasMingguan = (int) mysqli_fetch_assoc($rKap)['c']; }

/* total JP per kelas vs kapasitas */
$perKelas = array();
if ($taId > 0) {
    $qPK = mysqli_prepare($koneksi,
        "SELECT k.nama, SUM(p.jp_per_minggu) AS total
         FROM siakad_penugasan p JOIN kelas k ON k.id = p.kelas_id
         WHERE p.tahun_ajaran_id = ?
         GROUP BY p.kelas_id, k.nama ORDER BY k.nama ASC");
    mysqli_stmt_bind_param($qPK, 'i', $taId);
    mysqli_stmt_execute($qPK);
    $rPK = mysqli_stmt_get_result($qPK);
    while ($row = mysqli_fetch_assoc($rPK)) { $perKelas[] = $row; }
}

/* daftar blokir aktif */
$daftar_blokir = array();
$rB = mysqli_query($koneksi,
    "SELECT b.id, b.guru_id, b.hari, b.urutan, a.nama AS guru,
            s.label, s.jam_mulai, s.jam_selesai
     FROM siakad_blokir b
     JOIN admins a ON a.id = b.guru_id
     LEFT JOIN siakad_slot s ON s.hari = b.hari AND s.urutan = b.urutan
     ORDER BY a.nama ASC, b.hari ASC, b.urutan ASC");
if ($rB) { while ($row = mysqli_fetch_assoc($rB)) { $daftar_blokir[] = $row; } }

/* slot pelajaran per hari utk dropdown blokir (JS) */
$slotPerHariJs = array();
$rS = mysqli_query($koneksi,
    "SELECT hari, urutan, label, jam_mulai, jam_selesai FROM siakad_slot WHERE tipe = 'Pelajaran' AND aktif = 1 ORDER BY hari, urutan");
if ($rS) {
    while ($row = mysqli_fetch_assoc($rS)) {
        $slotPerHariJs[(int) $row['hari']][] = array(
            'urutan' => (int) $row['urutan'],
            'label'  => $row['label'] . ' (' . substr($row['jam_mulai'], 0, 5) . '-' . substr($row['jam_selesai'], 0, 5) . ')',
        );
    }
}

$aktif    = 'penugasan';
$judul    = 'Beban Mengajar';
$subjudul = 'Penugasan guru-mapel-kelas per tahun ajaran, ringkasan JP, dan blokir waktu guru';
require_once '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- Form penugasan -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="briefcase" class="w-5 h-5 text-indigo-600"></i> Tambah Penugasan
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Satu baris = satu guru mengajar satu mapel di satu kelas.</p>
    <form method="POST" action="penugasan.php" class="space-y-3" autocomplete="off">
      <input type="hidden" name="aksi" value="tambah">
      <input type="hidden" name="ta" value="<?php echo $taId; ?>">
      <div>
        <label class="lbl">Tahun Ajaran</label>
        <select name="ta_select" disabled class="inp !bg-slate-100">
          <?php foreach ($daftar_ta as $t): ?>
          <?php if ((int) $t['id'] === $taId): ?>
          <option selected><?php echo e($t['nama'] . ' - ' . $t['semester'] . ($t['aktif'] == 1 ? ' (aktif)' : '')); ?></option>
          <?php endif; ?>
          <?php endforeach; ?>
        </select>
        <p class="text-[10px] text-slate-400 font-semibold mt-1">Ganti TA lewat dropdown ringkasan di bawah.</p>
      </div>
      <div>
        <label class="lbl">Guru</label>
        <select name="guru_id" required class="inp">
          <option value="">Pilih guru</option>
          <?php foreach ($daftar_guru as $g): ?>
          <option value="<?php echo (int) $g['id']; ?>"><?php echo e($g['nama'] . ' (' . label_peran($g['role']) . ')'); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">Mata Pelajaran</label>
        <select name="mapel_id" id="tugas-mapel" required class="inp" onchange="isiJpDariMapel('tugas-mapel','tugas-jp')">
          <option value="">Pilih mapel</option>
          <?php foreach ($daftar_mapel as $m): ?>
          <option value="<?php echo (int) $m['id']; ?>" data-jp="<?php echo (int) $m['jp_mingguan']; ?>"><?php echo e($m['kode'] . ' - ' . $m['nama'] . ' (' . (int) $m['jp_mingguan'] . ' JP/minggu)'); ?></option>
          <?php endforeach; ?>
        </select>
        <p class="text-[10px] text-slate-400 font-semibold mt-1">JP otomatis terisi dari <b>JP per minggu mapel</b> (diatur di menu Mata Pelajaran) - boleh diubah bila kelas ini butuh beban berbeda.</p>
      </div>
      <div>
        <label class="lbl">Kelas</label>
        <select name="kelas_id" required class="inp">
          <option value="">Pilih kelas</option>
          <?php foreach ($daftar_kelas as $k): ?>
          <option value="<?php echo (int) $k['id']; ?>"><?php echo e($k['nama']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">JP per Minggu</label>
        <input type="number" name="jp_per_minggu" id="tugas-jp" value="2" min="1" max="30" required class="inp" />
      </div>
      <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="save" class="w-4 h-4"></i> Simpan Penugasan
      </button>
    </form>

    <!-- Blokir waktu guru -->
    <div class="mt-5 pt-5 border-t border-slate-200">
      <button type="button" onclick="bukaModal('modal-blokir')" class="w-full h-11 rounded-xl glass glass-hover flex items-center justify-center gap-2 text-xs font-bold text-slate-700">
        <i data-lucide="calendar-off" class="w-4 h-4 text-rose-500"></i> Blokir Waktu Guru
      </button>
      <p class="text-[10px] text-slate-400 font-semibold mt-2 text-center">
        <?php echo count($daftar_blokir); ?> blokir waktu terdaftar - generator akan menghormatinya.
      </p>
    </div>
  </div>

  <!-- Tabel penugasan -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="list-checks" class="w-5 h-5 text-indigo-600"></i> Daftar Penugasan
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_tugas); ?> baris</span>
      </h2>
      <div class="flex items-center gap-2 flex-wrap">
        <form method="GET" action="penugasan.php" class="flex items-center gap-2">
          <select name="ta" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700">
            <?php foreach ($daftar_ta as $t): ?>
            <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === $taId ? 'selected' : ''; ?>>
              TA <?php echo e($t['nama'] . ' (' . $t['semester'] . ')' . ($t['aktif'] == 1 ? ' - aktif' : '')); ?>
            </option>
            <?php endforeach; ?>
          </select>
          <noscript><button type="submit" class="h-10 px-3 rounded-xl glass text-xs font-bold">Ganti</button></noscript>
        </form>
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input id="cari-tugas" type="text" placeholder="Cari guru / mapel / kelas..."
                 class="w-40 sm:w-52 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-indigo-400/60 transition-all" />
        </div>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table id="tabel-tugas" class="w-full text-sm min-w-[760px]">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Guru</th>
            <th class="px-3 py-3 font-extrabold">Mapel</th>
            <th class="px-3 py-3 font-extrabold">Kelas</th>
            <th class="px-3 py-3 font-extrabold">JP/Minggu</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftar_tugas) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Belum ada penugasan pada tahun ajaran ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar_tugas as $tg): $wr = warna_aman_tugas($tg['warna']); ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3 font-bold text-slate-800"><?php echo e($tg['guru']); ?></td>
            <td class="px-3 py-3">
              <span class="badge" style="background:<?php echo e($wr); ?>1A; color:<?php echo e($wr); ?>; border-color:<?php echo e($wr); ?>55">
                <?php echo e($tg['mapel_kode']); ?> &middot; <?php echo e($tg['mapel']); ?>
              </span>
            </td>
            <td class="px-3 py-3 font-semibold text-slate-600"><?php echo e($tg['kelas']); ?></td>
            <td class="px-3 py-3" data-nilai="<?php echo (int) $tg['jp_per_minggu']; ?>">
              <span class="badge border-indigo-300 text-indigo-600 bg-indigo-50"><?php echo (int) $tg['jp_per_minggu']; ?> JP</span>
              <?php if (isset($tg['mapel_jp']) && (int) $tg['mapel_jp'] > 0 && (int) $tg['mapel_jp'] !== (int) $tg['jp_per_minggu']): ?>
              <p class="text-[9.5px] text-slate-400 font-semibold mt-0.5">bawaan mapel: <?php echo (int) $tg['mapel_jp']; ?> JP</p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-3">
              <div class="flex items-center justify-end gap-2">
                <button type="button" title="Edit penugasan"
                        onclick='bukaEditTugas(<?php echo json_encode(array(
                            "id" => (int) $tg["id"], "guru_id" => (int) $tg["guru_id"], "mapel_id" => (int) $tg["mapel_id"],
                            "kelas_id" => (int) $tg["kelas_id"], "jp" => (int) $tg["jp_per_minggu"]
                        ), JSON_HEX_APOS | JSON_HEX_QUOT); ?>);'
                        class="w-8 h-8 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 flex items-center justify-center hover:bg-indigo-500/25 transition">
                  <i data-lucide="pencil" class="w-4 h-4"></i>
                </button>
                <form method="POST" action="penugasan.php" onsubmit="return confirm('Yakin hapus penugasan ini?');">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="ta" value="<?php echo $taId; ?>">
                  <input type="hidden" name="id" value="<?php echo (int) $tg['id']; ?>">
                  <button type="submit" title="Hapus penugasan" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

    <!-- Ringkasan JP per guru & per kelas -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mt-6">
      <div class="rounded-2xl border border-slate-200 bg-white/70 p-4">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-3 flex items-center gap-1.5">
          <i data-lucide="user-round-check" class="w-3.5 h-3.5 text-indigo-500"></i> Total JP per Guru
        </p>
        <?php if (count($perGuru) === 0): ?>
        <p class="text-xs text-slate-400 font-semibold">Belum ada data.</p>
        <?php else: ?>
        <div class="space-y-2">
          <?php foreach ($perGuru as $pg): $maksG = 30; $persenG = min(100, round(((int) $pg['total']) / $maksG * 100)); ?>
          <div>
            <div class="flex items-center justify-between text-xs font-bold text-slate-600">
              <span class="truncate"><?php echo e($pg['guru']); ?></span>
              <span class="text-indigo-600 whitespace-nowrap"><?php echo (int) $pg['total']; ?> JP</span>
            </div>
            <div class="h-2 rounded-full bg-slate-100 mt-1 overflow-hidden">
              <div class="h-full rounded-full bg-gradient-to-r from-indigo-400 to-violet-500" style="width: <?php echo $persenG; ?>%"></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <div class="rounded-2xl border border-slate-200 bg-white/70 p-4">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1 flex items-center gap-1.5">
          <i data-lucide="school" class="w-3.5 h-3.5 text-emerald-500"></i> Total JP per Kelas vs Kapasitas
        </p>
        <p class="text-[10px] text-slate-400 font-semibold mb-3">Kapasitas slot Pelajaran aktif mingguan: <b class="text-slate-600"><?php echo $kapasitasMingguan; ?> JP</b></p>
        <?php if (count($perKelas) === 0): ?>
        <p class="text-xs text-slate-400 font-semibold">Belum ada data.</p>
        <?php else: ?>
        <div class="space-y-2">
          <?php foreach ($perKelas as $pk): $jp = (int) $pk['total']; $muat = ($kapasitasMingguan > 0 && $jp <= $kapasitasMingguan); ?>
          <div class="flex items-center justify-between rounded-xl px-3 py-2 <?php echo $muat ? 'bg-emerald-500/10 border border-emerald-300' : 'bg-amber-500/10 border border-amber-300'; ?>">
            <span class="text-xs font-extrabold <?php echo $muat ? 'text-emerald-700' : 'text-amber-700'; ?>">
              <i data-lucide="<?php echo $muat ? 'circle-check' : 'triangle-alert'; ?>" class="w-3.5 h-3.5 inline"></i>
              <?php echo e($pk['nama']); ?>
            </span>
            <span class="text-xs font-extrabold <?php echo $muat ? 'text-emerald-600' : 'text-amber-600'; ?>">
              <?php echo $jp; ?> / <?php echo $kapasitasMingguan; ?> JP <?php echo $muat ? 'muat' : 'MELEBIHI'; ?>
            </span>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Daftar blokir aktif (tabel kecil) -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <h2 class="font-extrabold flex items-center gap-2 mb-3 text-sm sm:text-base">
    <i data-lucide="calendar-off" class="w-5 h-5 text-rose-500"></i> Daftar Blokir Waktu Guru
    <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_blokir); ?> blokir</span>
  </h2>
  <?php if (count($daftar_blokir) === 0): ?>
  <p class="text-xs text-slate-400 font-semibold">Belum ada blokir. Tambahkan lewat tombol Blokir Waktu Guru di panel kiri.</p>
  <?php else: ?>
  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[560px]">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-2.5 font-extrabold">Guru</th>
          <th class="px-3 py-2.5 font-extrabold">Hari</th>
          <th class="px-3 py-2.5 font-extrabold">Slot</th>
          <th class="px-3 py-2.5 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($daftar_blokir as $bl): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-2.5 font-bold text-slate-800"><?php echo e($bl['guru']); ?></td>
          <td class="px-3 py-2.5"><?php echo badge_pill(nama_hari($bl['hari']), 'amber'); ?></td>
          <td class="px-3 py-2.5 text-slate-600 font-semibold">
            <?php echo e($bl['label'] !== null ? ('Slot ' . (int) $bl['urutan'] . ' - ' . $bl['label'] . ' (' . substr($bl['jam_mulai'], 0, 5) . '-' . substr($bl['jam_selesai'], 0, 5) . ')') : ('Slot ' . (int) $bl['urutan'] . ' (slot tidak dikenal)')); ?>
          </td>
          <td class="px-3 py-2.5">
            <form method="POST" action="penugasan.php" class="flex justify-end" onsubmit="return confirm('Yakin hapus blokir ini?');">
              <input type="hidden" name="aksi" value="hapus_blokir">
              <input type="hidden" name="ta" value="<?php echo $taId; ?>">
              <input type="hidden" name="id" value="<?php echo (int) $bl['id']; ?>">
              <button type="submit" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                <i data-lucide="trash-2" class="w-4 h-4"></i>
              </button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- ================= MODAL BLOKIR WAKTU ================= -->
<div id="modal-blokir" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-blokir')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="calendar-off" class="w-4 h-4 text-rose-500"></i> Blokir Waktu Guru
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-blokir')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="penugasan.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tambah_blokir">
        <input type="hidden" name="ta" value="<?php echo $taId; ?>">
        <p class="text-[11px] text-slate-500 font-semibold leading-relaxed">
          Guru yang diblokir pada suatu slot <b>tidak akan dijadwalkan</b> di slot itu oleh generator jadwal otomatis.
          Cocok untuk jaga sekolah, rapat rutin, atau izin mengajar.
        </p>
        <div>
          <label class="lbl">Guru</label>
          <select name="guru_id" id="blokir-guru" required class="inp">
            <option value="">Pilih guru</option>
            <?php foreach ($daftar_guru as $g): ?>
            <option value="<?php echo (int) $g['id']; ?>"><?php echo e($g['nama']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="lbl">Hari</label>
          <select name="hari" id="blokir-hari" required class="inp" onchange="isiSlotBlokir()">
            <option value="">Pilih hari</option>
            <?php foreach (array(1, 2, 3, 4, 5, 6) as $h): ?>
            <option value="<?php echo $h; ?>"><?php echo e(nama_hari($h)); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="lbl">Slot Pelajaran</label>
          <select name="urutan" id="blokir-urutan" required class="inp">
            <option value="">Pilih hari dulu</option>
          </select>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-blokir')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Blokir
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL EDIT PENUGASAN ================= -->
<div id="modal-edit-tugas" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-edit-tugas')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i> Edit Penugasan
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-edit-tugas')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="penugasan.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="edit">
        <input type="hidden" name="ta" value="<?php echo $taId; ?>">
        <input type="hidden" name="id" id="edit-tugas-id">
        <div>
          <label class="lbl">Guru</label>
          <select name="guru_id" id="edit-tugas-guru" required class="inp">
            <?php foreach ($daftar_guru as $g): ?>
            <option value="<?php echo (int) $g['id']; ?>"><?php echo e($g['nama']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="lbl">Mata Pelajaran</label>
          <select name="mapel_id" id="edit-tugas-mapel" required class="inp" onchange="isiJpDariMapel('edit-tugas-mapel','edit-tugas-jp')">
            <?php foreach ($daftar_mapel as $m): ?>
            <option value="<?php echo (int) $m['id']; ?>" data-jp="<?php echo (int) $m['jp_mingguan']; ?>"><?php echo e($m['kode'] . ' - ' . $m['nama'] . ' (' . (int) $m['jp_mingguan'] . ' JP/minggu)'); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="lbl">Kelas</label>
          <select name="kelas_id" id="edit-tugas-kelas" required class="inp">
            <?php foreach ($daftar_kelas as $k): ?>
            <option value="<?php echo (int) $k['id']; ?>"><?php echo e($k['nama']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="lbl">JP per Minggu</label>
          <input type="number" name="jp_per_minggu" id="edit-tugas-jp" min="1" max="30" required class="inp" />
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-edit-tugas')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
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
initTabel({ tabel: '#tabel-tugas', cari: '#cari-tugas', kolomNoSort: [4], awal: 10 });

/* ---------- Isi JP otomatis dari JP bawaan mapel terpilih ---------- */
function isiJpDariMapel(idSelect, idInput) {
  var sel = document.getElementById(idSelect);
  var inp = document.getElementById(idInput);
  if (!sel || !inp || sel.value === '') { return; }
  var opt = sel.options[sel.selectedIndex];
  var jp = opt ? opt.getAttribute('data-jp') : null;
  if (jp) { inp.value = String(parseInt(jp, 10) || 2); }
}

/* ---------- Data slot pelajaran per hari utk blokir ---------- */
var slotBlokir = <?php echo json_encode($slotPerHariJs, JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

function isiSlotBlokir() {
  var hari = document.getElementById('blokir-hari').value;
  var sel = document.getElementById('blokir-urutan');
  sel.innerHTML = '';
  var daftar = slotBlokir[hari] || [];
  if (daftar.length === 0) {
    var o0 = document.createElement('option');
    o0.value = '';
    o0.textContent = 'Tidak ada slot pelajaran aktif di hari itu';
    sel.appendChild(o0);
    return;
  }
  var o1 = document.createElement('option');
  o1.value = '';
  o1.textContent = 'Pilih slot';
  sel.appendChild(o1);
  daftar.forEach(function (s) {
    var o = document.createElement('option');
    o.value = String(s.urutan);
    o.textContent = 'Slot ' + s.urutan + ' - ' + s.label;
    sel.appendChild(o);
  });
}

/* ---------- Isi modal edit penugasan ---------- */
function bukaEditTugas(d) {
  document.getElementById('edit-tugas-id').value    = d.id;
  document.getElementById('edit-tugas-guru').value  = String(d.guru_id);
  document.getElementById('edit-tugas-mapel').value = String(d.mapel_id);
  document.getElementById('edit-tugas-kelas').value = String(d.kelas_id);
  document.getElementById('edit-tugas-jp').value    = String(d.jp);
  bukaModal('modal-edit-tugas');
}
</script>

<?php require_once '_footer.php'; ?>
