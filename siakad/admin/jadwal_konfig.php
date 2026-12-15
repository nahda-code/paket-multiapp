<?php
/* ============================================================
 * SIAKAD - admin/jadwal_konfig.php
 * ------------------------------------------------------------
 * SLOT WAKTU JP per hari (siakad_slot):
 *   - Tab hari Senin - Sabtu (GET hari=1..6)
 *   - Semua baris editable inline dalam SATU form:
 *     urutan, label, jam mulai, jam selesai, tipe, aktif.
 *   - Simpan  : DELETE slot hari itu lalu INSERT ulang semua.
 *   - Tambah slot baru (JS menambah baris).
 *   - Salin dari hari lain (POST copy).
 * Slot tipe Non-Pelajaran (Upacara / Istirahat / Literasi /
 * Sholat) TIDAK akan diisi pelajaran oleh generator jadwal.
 * Hanya admin & Waka Kurikulum.
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin', 'kurikulum'))) {
    flash_err('Hanya Waka Kurikulum dan Administrator yang boleh mengatur slot waktu JP.');
    header('Location: dashboard.php');
    exit;
}

$HARI_SAH = array(1, 2, 3, 4, 5, 6);

/* ---------- Normalisasi jam dari input type=time ---------- */
function normal_jam_konfig($nilai) {
    $nilai = trim((string) $nilai);
    if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $nilai)) { return $nilai . ':00'; }
    if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d:[0-5]\d$/', $nilai)) { return $nilai; }
    return '';
}

$hari = (int) (isset($_GET['hari']) ? $_GET['hari'] : 1);
if (!in_array($hari, $HARI_SAH, true)) { $hari = 1; }

/* ============================================================
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $hariForm = (int) (isset($_POST['hari']) ? $_POST['hari'] : 0);
    if (!in_array($hariForm, $HARI_SAH, true)) { $hariForm = 1; }

    /* ---------- Simpan semua slot hari ini ---------- */
    if ($aksi === 'simpan') {
        $slotPost = isset($_POST['slot']) && is_array($_POST['slot']) ? $_POST['slot'] : array();
        $aktifPost = isset($_POST['aktif']) && is_array($_POST['aktif']) ? $_POST['aktif'] : array();

        $terpakai = array();
        $barisSiap = array();
        $tipeSah = array('Pelajaran', 'Non-Pelajaran');
        $dilewati = 0;

        foreach ($slotPost as $i => $s) {
            $urutan = (int) (isset($s['urutan']) ? $s['urutan'] : 0);
            $label  = trim(isset($s['label']) ? $s['label'] : '');
            $mulai  = normal_jam_konfig(isset($s['jam_mulai']) ? $s['jam_mulai'] : '');
            $selesai= normal_jam_konfig(isset($s['jam_selesai']) ? $s['jam_selesai'] : '');
            $tipe   = isset($s['tipe']) && in_array($s['tipe'], $tipeSah, true) ? $s['tipe'] : 'Pelajaran';
            $aktif  = isset($aktifPost[$i]) ? 1 : 0;

            if ($label === '' || $urutan <= 0 || $mulai === '' || $selesai === '') { $dilewati++; continue; }
            if ($selesai <= $mulai) { $dilewati++; continue; }
            if (isset($terpakai[$urutan])) { $dilewati++; continue; } /* urutan dobel di satu hari */
            $terpakai[$urutan] = true;
            $barisSiap[] = array($urutan, $label, $mulai, $selesai, $tipe, $aktif);
        }

        if (count($barisSiap) === 0) {
            flash_err('Tidak ada baris slot valid untuk disimpan (cek label, urutan &amp; jam).');
        } else {
            usort($barisSiap, function ($a, $b) { return $a[0] - $b[0]; });
            mysqli_begin_transaction($koneksi);
            $del = mysqli_prepare($koneksi, "DELETE FROM siakad_slot WHERE hari = ?");
            mysqli_stmt_bind_param($del, 'i', $hariForm);
            mysqli_stmt_execute($del);

            $ins = mysqli_prepare($koneksi,
                "INSERT INTO siakad_slot (hari, urutan, label, jam_mulai, jam_selesai, tipe, aktif) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $gagal = 0;
            foreach ($barisSiap as $b) {
                mysqli_stmt_bind_param($ins, 'iissssi', $hariForm, $b[0], $b[1], $b[2], $b[3], $b[4], $b[5]);
                if (!mysqli_stmt_execute($ins)) { $gagal++; }
            }
            if ($gagal === 0) {
                mysqli_commit($koneksi);
                flash_ok('Slot waktu hari <b>' . e(nama_hari($hariForm)) . '</b> tersimpan: <b>' . count($barisSiap) . '</b> slot' . ($dilewati > 0 ? ' (' . $dilewati . ' baris dilewati karena tidak valid/dobel urutan)' : '') . '.');
            } else {
                mysqli_rollback($koneksi);
                flash_err('Gagal menyimpan slot (' . $gagal . ' baris gagal). Semua perubahan dibatalkan.');
            }
        }
        header('Location: jadwal_konfig.php?hari=' . $hariForm);
        exit;
    }

    /* ---------- Salin dari hari lain ---------- */
    if ($aksi === 'copy') {
        $dariHari = (int) (isset($_POST['dari_hari']) ? $_POST['dari_hari'] : 0);
        if (!in_array($dariHari, $HARI_SAH, true) || $dariHari === $hariForm) {
            flash_err('Pilih hari sumber yang berbeda dari hari tujuan.');
        } else {
            mysqli_begin_transaction($koneksi);
            $del = mysqli_prepare($koneksi, "DELETE FROM siakad_slot WHERE hari = ?");
            mysqli_stmt_bind_param($del, 'i', $hariForm);
            mysqli_stmt_execute($del);

            $q = mysqli_prepare($koneksi,
                "SELECT urutan, label, jam_mulai, jam_selesai, tipe, aktif FROM siakad_slot WHERE hari = ? ORDER BY urutan ASC");
            mysqli_stmt_bind_param($q, 'i', $dariHari);
            mysqli_stmt_execute($q);
            $r = mysqli_stmt_get_result($q);

            $ins = mysqli_prepare($koneksi,
                "INSERT INTO siakad_slot (hari, urutan, label, jam_mulai, jam_selesai, tipe, aktif) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $jumlah = 0;
            while ($s = mysqli_fetch_assoc($r)) {
                mysqli_stmt_bind_param($ins, 'iissssi', $hariForm, $s['urutan'], $s['label'], $s['jam_mulai'], $s['jam_selesai'], $s['tipe'], $s['aktif']);
                if (mysqli_stmt_execute($ins)) { $jumlah++; }
            }
            mysqli_commit($koneksi);
            if ($jumlah > 0) {
                flash_ok('Berhasil menyalin <b>' . $jumlah . '</b> slot dari hari <b>' . e(nama_hari($dariHari)) . '</b> ke <b>' . e(nama_hari($hariForm)) . '</b>.');
            } else {
                flash_err('Hari sumber belum memiliki slot apapun.');
            }
        }
        header('Location: jadwal_konfig.php?hari=' . $hariForm);
        exit;
    }

    header('Location: jadwal_konfig.php?hari=' . $hariForm);
    exit;
}

/* ============================================================
 * DATA SLOT HARI TERPILIH
 * ============================================================ */
$slotHari = array();
$q = mysqli_prepare($koneksi,
    "SELECT id, urutan, label, jam_mulai, jam_selesai, tipe, aktif FROM siakad_slot WHERE hari = ? ORDER BY urutan ASC");
mysqli_stmt_bind_param($q, 'i', $hari);
mysqli_stmt_execute($q);
$r = mysqli_stmt_get_result($q);
while ($row = mysqli_fetch_assoc($r)) { $slotHari[] = $row; }

/* jumlah slot pelajaran aktif per hari (info kartu) */
$kapasitasHari = array();
$rK = mysqli_query($koneksi,
    "SELECT hari, COUNT(*) AS total FROM siakad_slot WHERE tipe = 'Pelajaran' AND aktif = 1 GROUP BY hari");
if ($rK) {
    while ($row = mysqli_fetch_assoc($rK)) { $kapasitasHari[(int) $row['hari']] = (int) $row['total']; }
}

$aktif    = 'jadwalkonfig';
$judul    = 'Slot Waktu JP';
$subjudul = 'Konfigurasi jam pelajaran per hari - dasar bagi generator jadwal otomatis';
require_once '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-4 gap-5">

  <!-- Tab hari + info -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1 text-sm sm:text-base">
      <i data-lucide="clock" class="w-5 h-5 text-amber-500"></i> Pilih Hari
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Slot tersimpan per hari dan dipakai semua kelas.</p>
    <div class="space-y-2">
      <?php foreach ($HARI_SAH as $h): ?>
      <a href="jadwal_konfig.php?hari=<?php echo $h; ?>"
         class="flex items-center justify-between rounded-xl border px-4 py-3 glass-hover <?php echo $h === $hari ? 'border-amber-400 bg-amber-500/10' : 'border-slate-200 bg-white/70'; ?>">
        <span class="text-xs font-extrabold <?php echo $h === $hari ? 'text-amber-700' : 'text-slate-600'; ?>">
          <?php echo e(nama_hari($h)); ?><?php echo (int) date('N') === $h ? ' (hari ini)' : ''; ?>
        </span>
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo isset($kapasitasHari[$h]) ? $kapasitasHari[$h] : 0; ?> JP</span>
      </a>
      <?php endforeach; ?>
    </div>

    <!-- Kartu penjelasan Non-Pelajaran -->
    <div class="mt-5 rounded-xl border border-slate-300 bg-slate-50 p-4">
      <p class="text-[11px] font-extrabold text-slate-600 flex items-center gap-1.5 mb-1.5">
        <i data-lucide="info" class="w-4 h-4 text-slate-500"></i> Slot Non-Pelajaran
      </p>
      <p class="text-[11px] text-slate-500 font-semibold leading-relaxed">
        Slot bertipe <b>Non-Pelajaran</b> (Upacara, Istirahat, Literasi, Sholat Dzuhur, Sholat Jumat)
        hanya sebagai penanda waktu. Generator jadwal <b>tidak akan mengisi pelajaran</b> pada slot
        tersebut, dan slot <b>tidak aktif</b> ikut diabaikan.
      </p>
    </div>

    <!-- Salin dari hari lain -->
    <form method="POST" action="jadwal_konfig.php" class="mt-4 rounded-xl border border-sky-200 bg-sky-500/5 p-4 space-y-2.5">
      <input type="hidden" name="aksi" value="copy">
      <input type="hidden" name="hari" value="<?php echo $hari; ?>">
      <p class="text-[11px] font-extrabold text-sky-700 flex items-center gap-1.5">
        <i data-lucide="copy" class="w-3.5 h-3.5"></i> Salin dari Hari Lain
      </p>
      <select name="dari_hari" class="inp !h-10 text-xs" required>
        <option value="">Pilih hari sumber</option>
        <?php foreach ($HARI_SAH as $h): ?>
        <?php if ($h === $hari) { continue; } ?>
        <option value="<?php echo $h; ?>"><?php echo e(nama_hari($h)); ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="w-full h-10 rounded-xl bg-sky-500/10 border border-sky-400/40 text-sky-700 text-xs font-extrabold glass-hover">
        Salin ke <?php echo e(nama_hari($hari)); ?> (menimpa slot lama)
      </button>
    </form>
  </div>

  <!-- Editor slot -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-3">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
        <i data-lucide="list-ordered" class="w-5 h-5 text-amber-500"></i>
        Slot Waktu <?php echo e(nama_hari($hari)); ?>
        <span class="badge border-slate-300 text-slate-600 bg-slate-50" id="jumlah-slot"><?php echo count($slotHari); ?> slot</span>
      </h2>
      <button type="button" onclick="tambahSlot()" class="h-10 px-4 rounded-xl glass glass-hover flex items-center gap-2 text-xs font-extrabold text-slate-700">
        <i data-lucide="plus" class="w-4 h-4 text-amber-600"></i> Tambah Slot Baru
      </button>
    </div>

    <form method="POST" action="jadwal_konfig.php" id="form-slot">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="hari" value="<?php echo $hari; ?>">

      <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[820px]" id="tabel-slot">
          <thead>
            <tr class="text-[10px] uppercase tracking-wider text-slate-500">
              <th class="px-2 py-3 font-extrabold w-20">Urutan</th>
              <th class="px-2 py-3 font-extrabold">Label Slot</th>
              <th class="px-2 py-3 font-extrabold w-36">Jam Mulai</th>
              <th class="px-2 py-3 font-extrabold w-36">Jam Selesai</th>
              <th class="px-2 py-3 font-extrabold w-44">Tipe</th>
              <th class="px-2 py-3 font-extrabold w-20">Aktif</th>
              <th class="px-2 py-3 font-extrabold w-12"></th>
            </tr>
          </thead>
          <tbody id="badan-slot">
            <?php foreach ($slotHari as $i => $sl): ?>
            <tr class="border-t border-slate-200 baris-slot" data-urutan="<?php echo (int) $sl['urutan']; ?>">
              <td class="px-2 py-2">
                <input type="number" name="slot[<?php echo $i; ?>][urutan]" value="<?php echo (int) $sl['urutan']; ?>"
                       min="1" class="w-20 inp !h-9 !text-xs text-center" />
              </td>
              <td class="px-2 py-2">
                <input type="text" name="slot[<?php echo $i; ?>][label]" value="<?php echo e($sl['label']); ?>"
                       maxlength="60" class="inp !h-9 !text-xs" />
              </td>
              <td class="px-2 py-2">
                <input type="time" name="slot[<?php echo $i; ?>][jam_mulai]" value="<?php echo e(substr($sl['jam_mulai'], 0, 5)); ?>"
                       class="inp !h-9 !text-xs" />
              </td>
              <td class="px-2 py-2">
                <input type="time" name="slot[<?php echo $i; ?>][jam_selesai]" value="<?php echo e(substr($sl['jam_selesai'], 0, 5)); ?>"
                       class="inp !h-9 !text-xs" />
              </td>
              <td class="px-2 py-2">
                <select name="slot[<?php echo $i; ?>][tipe]" class="inp !h-9 !text-xs
                        <?php echo $sl['tipe'] === 'Non-Pelajaran' ? '!border-slate-300 !bg-slate-100 text-slate-500' : '!border-emerald-300 !bg-emerald-50 text-emerald-700'; ?>">
                  <option value="Pelajaran" <?php echo $sl['tipe'] === 'Pelajaran' ? 'selected' : ''; ?>>Pelajaran</option>
                  <option value="Non-Pelajaran" <?php echo $sl['tipe'] === 'Non-Pelajaran' ? 'selected' : ''; ?>>Non-Pelajaran</option>
                </select>
              </td>
              <td class="px-2 py-2 text-center">
                <input type="checkbox" name="aktif[<?php echo $i; ?>]" value="1" <?php echo (int) $sl['aktif'] === 1 ? 'checked' : ''; ?>
                       class="w-4 h-4 rounded accent-amber-600" />
              </td>
              <td class="px-2 py-2 text-center">
                <button type="button" onclick="hapusBaris(this)" title="Buang baris ini (tersimpan saat tombol Simpan ditekan)"
                        class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition mx-auto">
                  <i data-lucide="x" class="w-4 h-4"></i>
                </button>
              </td>
            </tr>
            <?php endforeach; ?>

            <?php if (count($slotHari) === 0): ?>
            <tr class="baris-slot" data-urutan="1">
              <td class="px-2 py-2"><input type="number" name="slot[0][urutan]" value="1" min="1" class="w-20 inp !h-9 !text-xs text-center" /></td>
              <td class="px-2 py-2"><input type="text" name="slot[0][label]" value="" maxlength="60" placeholder="mis. JP 1" class="inp !h-9 !text-xs" /></td>
              <td class="px-2 py-2"><input type="time" name="slot[0][jam_mulai]" value="07:00" class="inp !h-9 !text-xs" /></td>
              <td class="px-2 py-2"><input type="time" name="slot[0][jam_selesai]" value="07:45" class="inp !h-9 !text-xs" /></td>
              <td class="px-2 py-2">
                <select name="slot[0][tipe]" class="inp !h-9 !text-xs !border-emerald-300 !bg-emerald-50 text-emerald-700">
                  <option value="Pelajaran" selected>Pelajaran</option>
                  <option value="Non-Pelajaran">Non-Pelajaran</option>
                </select>
              </td>
              <td class="px-2 py-2 text-center"><input type="checkbox" name="aktif[0]" value="1" checked class="w-4 h-4 rounded accent-amber-600" /></td>
              <td class="px-2 py-2">
                <button type="button" onclick="hapusBaris(this)" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition mx-auto">
                  <i data-lucide="x" class="w-4 h-4"></i>
                </button>
              </td>
            </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="flex flex-wrap items-center gap-3 mt-4">
        <button type="submit" class="h-11 px-6 btn-glossy rounded-xl text-sm font-extrabold flex items-center gap-2">
          <i data-lucide="save" class="w-4 h-4"></i> Simpan Semua Slot <?php echo e(nama_hari($hari)); ?>
        </button>
        <p class="text-[11px] text-slate-400 font-semibold">
          Menyimpan akan <b>menimpa seluruh slot</b> hari ini sesuai isi tabel (urutan sesuai kolom Urutan).
        </p>
      </div>
    </form>
  </div>
</div>

<script>
/* ---------- Indeks berikutnya untuk baris baru ---------- */
var indeksBaru = <?php echo count($slotHari) > 0 ? (count($slotHari)) : 1; ?>;

function hapusBaris(btn) {
  var tr = btn.closest('tr');
  if (tr) { tr.remove(); perbaruiJumlah(); }
}

function perbaruiJumlah() {
  var jumlah = document.querySelectorAll('#badan-slot .baris-slot').length;
  var el = document.getElementById('jumlah-slot');
  if (el) { el.textContent = jumlah + ' slot'; }
}

/* ---------- Tambah baris slot kosong ---------- */
function tambahSlot() {
  var tbody = document.getElementById('badan-slot');
  var i = indeksBaru;
  var html =
    '<tr class="border-t border-slate-200 baris-slot" data-urutan="">' +
    '<td class="px-2 py-2"><input type="number" name="slot[' + i + '][urutan]" value="" min="1" class="w-20 inp !h-9 !text-xs text-center" /></td>' +
    '<td class="px-2 py-2"><input type="text" name="slot[' + i + '][label]" value="" maxlength="60" placeholder="mis. JP 1" class="inp !h-9 !text-xs" /></td>' +
    '<td class="px-2 py-2"><input type="time" name="slot[' + i + '][jam_mulai]" value="07:00" class="inp !h-9 !text-xs" /></td>' +
    '<td class="px-2 py-2"><input type="time" name="slot[' + i + '][jam_selesai]" value="07:45" class="inp !h-9 !text-xs" /></td>' +
    '<td class="px-2 py-2"><select name="slot[' + i + '][tipe]" class="inp !h-9 !text-xs !border-emerald-300 !bg-emerald-50 text-emerald-700">' +
      '<option value="Pelajaran" selected>Pelajaran</option>' +
      '<option value="Non-Pelajaran">Non-Pelajaran</option>' +
    '</select></td>' +
    '<td class="px-2 py-2 text-center"><input type="checkbox" name="aktif[' + i + ']" value="1" checked class="w-4 h-4 rounded accent-amber-600" /></td>' +
    '<td class="px-2 py-2"><button type="button" onclick="hapusBaris(this)" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition mx-auto">' +
      '<i data-lucide="x" class="w-4 h-4"></i></button></td>' +
    '</tr>';
  tbody.insertAdjacentHTML('beforeend', html);
  indeksBaru++;
  perbaruiJumlah();
  if (window.lucide) { lucide.createIcons(); }
  var trBaru = tbody.lastElementChild;
  if (trBaru) {
    var inputPertama = trBaru.querySelector('input[name$="[urutan]"]');
    if (inputPertama) { inputPertama.value = String(nextUrutan()); inputPertama.focus(); }
  }
}

/* Saran urutan berikutnya = urutan terbesar + 1 */
function nextUrutan() {
  var maks = 0;
  document.querySelectorAll('#badan-slot .baris-slot').forEach(function (tr) {
    var inp = tr.querySelector('input[name$="[urutan]"]');
    var v = inp ? parseInt(inp.value, 10) : 0;
    if (!isNaN(v) && v > maks) { maks = v; }
  });
  return maks + 1;
}

/* ---------- Validasi ringan sebelum simpan ---------- */
document.getElementById('form-slot').addEventListener('submit', function (e) {
  var terlihat = {};
  var dobel = 0;
  document.querySelectorAll('#badan-slot .baris-slot').forEach(function (tr) {
    var inp = tr.querySelector('input[name$="[urutan]"]');
    if (!inp) { return; }
    var v = parseInt(inp.value, 10);
    if (isNaN(v) || v <= 0) { return; }
    if (terlihat[v]) { dobel++; }
    terlihat[v] = true;
  });
  if (dobel > 0) {
    if (!confirm('Ada ' + dobel + ' urutan dobel pada hari ini. Baris dengan urutan dobel akan DILEWATI saat menyimpan. Lanjutkan?')) {
      e.preventDefault();
    }
  }
});
</script>

<?php require_once '_footer.php'; ?>
