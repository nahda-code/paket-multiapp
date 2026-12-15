<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/uks_scan.php
 * SCAN KARTU PERINGATAN MEDIS (target < 300 ms) + LOG KUNJUNGAN.
 *   1. Tembak kartu (alat scan USB PANDA) / ketik kode -> kartu
 *      medis besar muncul: foto, golongan darah, penyakit, alergi,
 *      kontak darurat (telepon & WhatsApp) + riwayat kunjungan.
 *   2. Form log kunjungan: keluhan, suhu, tensi, tindakan, obat
 *      (stok otomatis berkurang), status akhir.
 *   3. Bila status akhir Dipulangkan / Dirujuk:
 *      - presensi_log hari ini otomatis diubah jadi status S (UKS)
 *      - WA pemberitahuan dikirim ke orang tua / kontak darurat.
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran: khusus petugas UKS ---------- */
if (!boleh(array('admin', 'uks'))) {
    flash_err('Khusus petugas UKS.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * PROSES POST: SIMPAN LOG KUNJUNGAN (POST-Redirect-GET)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'log_kunjungan') {

    $user_id      = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
    $keluhan      = isset($_POST['keluhan']) ? trim((string) $_POST['keluhan']) : '';
    $suhu_raw     = isset($_POST['suhu']) ? trim((string) $_POST['suhu']) : '';
    $tensi        = isset($_POST['tensi']) ? trim((string) $_POST['tensi']) : '';
    $tindakan     = isset($_POST['tindakan']) ? trim((string) $_POST['tindakan']) : '';
    $obat_id      = isset($_POST['obat_id']) ? (int) $_POST['obat_id'] : 0;
    $jumlah       = isset($_POST['jumlah']) ? (float) $_POST['jumlah'] : 0;
    $status_akhir = isset($_POST['status_akhir']) ? trim((string) $_POST['status_akhir']) : 'Kembali ke Kelas';

    $daftar_status = array('Kembali ke Kelas', 'Istirahat di UKS', 'Dipulangkan', 'Dirujuk');
    if (!in_array($status_akhir, $daftar_status, true)) { $status_akhir = 'Kembali ke Kelas'; }

    $suhu = null;
    if ($suhu_raw !== '') { $suhu = (float) $suhu_raw; }

    /* Validasi warga sekolah + ambil kode kartu untuk kembali ke kartu medis */
    $stmt = mysqli_prepare($koneksi, "SELECT nama, kode_kartu FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $warga = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$warga) {
        flash_err('Data warga sekolah tidak ditemukan. Scan ulang kartu.');
        header('Location: uks_scan.php');
        exit;
    }

    /* ---------- Obat: cek stok lalu potong ---------- */
    $obat_tersimpan = '';
    if ($obat_id > 0 && $jumlah > 0) {
        $stmtO = mysqli_prepare($koneksi, "SELECT nama, satuan, stok FROM bkuks_obat WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtO, 'i', $obat_id);
        mysqli_stmt_execute($stmtO);
        $obat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtO));

        if ($obat) {
            if ((float) $obat['stok'] >= $jumlah) {
                $upd = mysqli_prepare($koneksi, "UPDATE bkuks_obat SET stok = stok - ? WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'di', $jumlah, $obat_id);
                mysqli_stmt_execute($upd);
                $obat_tersimpan = $obat['nama'];
            } else {
                flash_err('Stok obat <b>' . htmlspecialchars($obat['nama']) . '</b> tidak cukup (tersisa ' .
                    rtrim(rtrim(number_format((float) $obat['stok'], 1, ',', '.'), '0'), ',') . ' ' . htmlspecialchars($obat['satuan']) .
                    '). Kunjungan tetap dicatat tanpa obat.');
                $obat_id = 0;
                $jumlah  = 0;
            }
        } else {
            $obat_id = 0;
            $jumlah  = 0;
        }
    } else {
        $obat_id = 0;
        $jumlah  = 0;
    }

    /* ---------- Simpan kunjungan ---------- */
    $obatSimpan = ($obat_id > 0) ? $obat_id : null;
    $ins = mysqli_prepare($koneksi,
        "INSERT INTO bkuks_uks (user_id, tanggal, jam, keluhan, suhu, tensi, tindakan, obat_id, jumlah_obat, status_akhir, admin_id)
         VALUES (?, CURDATE(), CURTIME(), ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($ins, 'isdssidsi', $user_id, $keluhan, $suhu, $tensi, $tindakan, $obatSimpan, $jumlah, $status_akhir, $admin_id);
    $suksesSimpan = mysqli_stmt_execute($ins);

    if ($suksesSimpan) {
        $pesan = 'Kunjungan UKS untuk <b>' . htmlspecialchars($warga['nama']) . '</b> tersimpan.';
        if ($obat_tersimpan !== '') {
            $pesan .= ' Stok obat <b>' . htmlspecialchars($obat_tersimpan) . '</b> otomatis berkurang.';
        }

        /* ---------- SINKRON ABSENSI + WA bila Dipulangkan / Dirujuk ---------- */
        if ($status_akhir === 'Dipulangkan' || $status_akhir === 'Dirujuk') {

            /* Upsert presensi hari ini: status_harian = S (sakit), sumber UKS */
            $up = mysqli_prepare($koneksi,
                "INSERT INTO presensi_log (user_id, tanggal, jam_pulang, status_harian, sumber)
                 VALUES (?, CURDATE(), NOW(), 'S', 'UKS')
                 ON DUPLICATE KEY UPDATE status_harian = 'S', sumber = 'UKS', jam_pulang = NOW()");
            mysqli_stmt_bind_param($up, 'i', $user_id);
            mysqli_stmt_execute($up);

            /* WA pemberitahuan ke orang tua (fallback kontak darurat) */
            $stmtN = mysqli_prepare($koneksi,
                "SELECT u.nama, u.no_wa, u.darurat_no, k.nama AS kelas_nama
                 FROM users u
                 LEFT JOIN kelas k ON k.id = u.kelas_id
                 WHERE u.id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtN, 'i', $user_id);
            mysqli_stmt_execute($stmtN);
            $dataN = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtN));

            if ($dataN) {
                $kelasNama = ($dataN['kelas_nama'] !== null && $dataN['kelas_nama'] !== '') ? $dataN['kelas_nama'] : '-';
                $tujuan    = ($dataN['no_wa'] !== null && $dataN['no_wa'] !== '') ? $dataN['no_wa'] : $dataN['darurat_no'];
                $ketStatus = ($status_akhir === 'Dipulangkan') ? 'dipulangkan karena sakit' : 'dirujuk ke fasilitas kesehatan';
                $pesanWa   = "*PEMBERITAHUAN UKS*\n" . get_setting('nama_sekolah', 'Sekolah Nusantara') . "\n\n"
                           . 'Ananda ' . $dataN['nama'] . ' (' . $kelasNama . ') tercatat ' . $ketStatus . ' dari ruang UKS pada ' . date('H:i') . ".\n"
                           . 'Keluhan: ' . ($keluhan !== '' ? $keluhan : '-') . ".\n"
                           . 'Mohon pendampingan. Terima kasih.';
                $gagalWa = '';
                $terkirim = kirim_wa_gateway($tujuan, $pesanWa, $gagalWa);
                if ($terkirim) {
                    $pesan .= ' Pemberitahuan WhatsApp dikirim ke orang tua.';
                } else {
                    $pesan .= '<br><span class="text-amber-600 font-bold">WA orang tua belum terkirim: ' . htmlspecialchars($gagalWa) . '</span>';
                }
            }
        }

        flash_ok($pesan);
    } else {
        flash_err('Gagal menyimpan kunjungan UKS. Coba lagi.');
    }

    header('Location: uks_scan.php?kode=' . urlencode($warga['kode_kartu']));
    exit;
}

/* ---------- Data obat untuk pilihan form ---------- */
$daftar_obat = array();
$res = mysqli_query($koneksi, "SELECT id, nama, satuan, stok FROM bkuks_obat ORDER BY nama ASC");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $daftar_obat[] = $row; } }

/* ---------- Kode awal (setelah simpan / tautan dengan ?kode=) ---------- */
$kode_awal = isset($_GET['kode']) ? trim((string) $_GET['kode']) : '';

$aktif    = 'uksscan';
$judul    = 'Scan Kartu Medis';
$subjudul = 'Kartu peringatan medis + log kunjungan UKS (alat scan PANDA / manual)';
require '_header.php';
?>

<div class="max-w-4xl mx-auto space-y-5">

  <!-- ================= PANEL SCAN ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 space-y-4">
    <div class="flex items-center gap-2">
      <i data-lucide="scan-line" class="w-5 h-5 text-rose-500"></i>
      <h2 class="font-extrabold text-sm sm:text-base">Scan Kartu Peringatan Medis</h2>
      <span id="status-scanner" class="badge border-emerald-400/40 bg-emerald-400/10 text-emerald-600 ml-auto">
        <span class="w-1.5 h-1.5 rounded-full animate-pulse" style="background:currentColor"></span> PANDA Siap
      </span>
    </div>
    <p class="text-xs text-slate-500 font-medium -mt-2 leading-relaxed">
      Tembak kartu siswa/guru/staf dengan alat scan <b>PANDA</b> (kode masuk &amp; Enter otomatis),
      atau ketik kode kartu (contoh: SIS-0001) lalu tekan Enter. Kartu medis muncul dalam waktu kurang dari 300 ms.
    </p>
    <div class="relative">
      <i data-lucide="scan-barcode" class="w-6 h-6 absolute left-4 top-1/2 -translate-y-1/2 text-rose-500"></i>
      <input id="input-scan" type="text" autocomplete="off" spellcheck="false" placeholder="Tembak PANDA ke sini / ketik kode kartu lalu Enter"
             class="w-full h-16 pl-14 pr-32 rounded-xl bg-slate-50 border border-slate-200 text-lg font-bold tracking-wide placeholder-slate-400 placeholder:font-normal placeholder:tracking-normal placeholder:text-base focus:border-rose-400/60 focus:bg-white focus:ring-4 focus:ring-rose-500/15 transition-all" />
      <button id="btn-cari" type="button"
              class="absolute right-3 top-1/2 -translate-y-1/2 h-11 px-4 rounded-lg btn-glossy text-xs font-extrabold flex items-center gap-1.5">
        <i data-lucide="search" class="w-4 h-4 text-white"></i> Cari
      </button>
    </div>
    <p class="text-[10px] text-slate-400 flex items-center gap-1.5">
      <i data-lucide="zap" class="w-3 h-3"></i>
      Alat scan PANDA bekerja seperti keyboard: mengetik kode lalu menekan Enter sendiri - cukup arahkan &amp; tembak.
    </p>
  </div>

  <!-- ================= HASIL: KARTU MEDIS (dirender JS) ================= -->
  <div id="kartu-medis"></div>

  <!-- ================= FORM LOG KUNJUNGAN (muncul setelah kartu ditemukan) ================= -->
  <div id="kartu-form" class="hidden glass rounded-2xl p-5 sm:p-6">
    <div class="flex items-center gap-2 mb-1">
      <i data-lucide="clipboard-plus" class="w-5 h-5 text-rose-500"></i>
      <h2 class="font-extrabold text-sm sm:text-base">Form Log Kunjungan UKS</h2>
    </div>
    <p class="text-xs text-slate-500 font-medium mb-4">Isi hasil pemeriksaan awal untuk <b id="form-nama">-</b>. Kolom bertanda * wajib diisi.</p>

    <form method="POST" action="uks_scan.php" class="grid grid-cols-1 sm:grid-cols-2 gap-4" autocomplete="off">
      <input type="hidden" name="aksi" value="log_kunjungan">
      <input type="hidden" name="user_id" id="f-user-id" value="">

      <div class="sm:col-span-2">
        <label class="lbl">Keluhan *</label>
        <textarea name="keluhan" id="f-keluhan" rows="2" required placeholder="mis. Pusing, mual, sakit perut sejak jam pelajaran ke-2"
                  class="inp resize-y"></textarea>
      </div>

      <div>
        <label class="lbl">Suhu Tubuh (&deg;C)</label>
        <input type="number" name="suhu" id="f-suhu" step="0.1" min="30" max="45" placeholder="36.5" class="inp" />
      </div>

      <div>
        <label class="lbl">Tensi (Tekanan Darah)</label>
        <input type="text" name="tensi" id="f-tensi" placeholder="120/80" class="inp" />
      </div>

      <div class="sm:col-span-2">
        <label class="lbl">Tindakan Pertolongan</label>
        <input type="text" name="tindakan" id="f-tindakan" placeholder="mis. Duduk, minum air hangat, kompres dahi" class="inp" />
      </div>

      <div>
        <label class="lbl">Obat dari Stok (opsional)</label>
        <select name="obat_id" id="f-obat" class="inp">
          <option value="0">- Tanpa obat -</option>
          <?php foreach ($daftar_obat as $o): ?>
          <option value="<?php echo (int) $o['id']; ?>"><?php echo e($o['nama']); ?> (stok <?php echo e(rtrim(rtrim(number_format((float) $o['stok'], 1, ',', '.'), '0'), ',')); ?> <?php echo e($o['satuan']); ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="lbl">Jumlah Obat</label>
        <input type="number" name="jumlah" id="f-jumlah" step="0.1" min="0" placeholder="1" value="" class="inp" />
        <p class="text-[10px] text-slate-400 mt-1">Stok otomatis berkurang bila diisi.</p>
      </div>

      <div class="sm:col-span-2">
        <label class="lbl">Status Akhir *</label>
        <select name="status_akhir" id="f-status" class="inp" required>
          <option value="Kembali ke Kelas">Kembali ke Kelas</option>
          <option value="Istirahat di UKS">Istirahat di UKS</option>
          <option value="Dipulangkan">Dipulangkan</option>
          <option value="Dirujuk">Dirujuk</option>
        </select>
        <p class="text-[10px] text-amber-600 font-bold mt-1 flex items-center gap-1.5">
          <i data-lucide="info" class="w-3 h-3"></i>
          Bila <b>Dipulangkan</b> / <b>Dirujuk</b>: presensi hari ini otomatis menjadi status S dan WA pemberitahuan dikirim ke orang tua.
        </p>
      </div>

      <div class="sm:col-span-2 flex gap-2 pt-1">
        <button type="button" onclick="resetHalaman()" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-2">
          <i data-lucide="rotate-ccw" class="w-4 h-4"></i> Scan Ulang
        </button>
        <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
          <i data-lucide="save" class="w-4 h-4 text-white"></i> Simpan Log Kunjungan
        </button>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
/* ================= RENDER KARTU MEDIS (JS) ================= */
function esc(s) {
  return String(s == null ? '' : s)
    .split('&').join('&amp;')
    .split('<').join('&lt;')
    .split('>').join('&gt;')
    .split('"').join('&quot;')
    .split("'").join('&#39;');
}

function badgeStatusAkhir(t) {
  if (t === 'Kembali ke Kelas') return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Kembali ke Kelas</span>';
  if (t === 'Istirahat di UKS') return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Istirahat di UKS</span>';
  if (t === 'Dipulangkan')      return '<span class="badge border-sky-400/40 text-sky-600 bg-sky-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Dipulangkan</span>';
  if (t === 'Dirujuk')          return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Dirujuk</span>';
  return '<span class="badge border-slate-300 text-slate-600 bg-slate-50"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>' + esc(t) + '</span>';
}

function tglPendek(t) {
  if (!t) return '-';
  var b = String(t).split('-');
  if (b.length !== 3) return t;
  return b[2] + '-' + b[1] + '-' + b[0];
}

function fotoAtauInisial(foto, nama) {
  if (foto) {
    return '<img src="../' + esc(foto) + '" alt="Foto" class="w-20 h-20 rounded-2xl object-cover border-2 border-white shadow-lg" onerror="this.style.display=\'none\';var ini=document.getElementById(\'inisial-user\');if(ini){ini.style.display=\'flex\';}">';
  }
  var inisial = '';
  var potongan = String(nama || '?').trim().split(/\s+/);
  inisial = (potongan.length > 1 ? potongan[0].charAt(0) + potongan[potongan.length - 1].charAt(0) : String(nama || '?').charAt(0)).toUpperCase();
  return '<div id="inisial-user" class="w-20 h-20 rounded-2xl btn-glossy flex items-center justify-center text-2xl font-extrabold text-white">' + esc(inisial) + '</div>';
}

function renderKartu(data) {
  var u = data.user;
  var html = '';
  html += '<div class="fade-in glass rounded-2xl p-5 sm:p-7 border-2" style="border-color: rgba(244,63,94,.50)">';

  /* Baris utama: foto + identitas + golongan darah besar */
  html += '<div class="flex items-start gap-4">';
  html += '<div class="relative shrink-0">' + fotoAtauInisial(u.foto, u.nama) + '</div>';
  html += '<div class="flex-1 min-w-0">';
  html += '<p class="text-[10px] font-extrabold uppercase tracking-wider text-rose-500 flex items-center gap-1.5"><i data-lucide="heart-pulse" class="w-3.5 h-3.5"></i> KARTU PERINGATAN MEDIS</p>';
  html += '<h2 class="text-xl sm:text-2xl font-extrabold text-slate-800 leading-tight mt-1 truncate">' + esc(u.nama) + '</h2>';
  html += '<p class="text-xs font-bold text-slate-500 mt-0.5">' + esc(u.jenis) + ' &bull; ' + esc(u.sub) + ' &bull; <span class="font-mono">' + esc(u.kode_kartu) + '</span></p>';
  html += '</div>';
  var gd = (u.gol_darah && String(u.gol_darah) !== '') ? String(u.gol_darah) : '';
  if (gd !== '') {
    html += '<div class="shrink-0 text-center">';
    html += '<div class="w-16 h-16 rounded-2xl bg-rose-500/10 border-2 border-rose-400/60 flex flex-col items-center justify-center shadow-inner">';
    html += '<span class="text-2xl font-extrabold text-rose-600 leading-none">' + esc(gd) + '</span>';
    html += '<span class="text-[8px] font-extrabold uppercase tracking-wider text-rose-400 mt-0.5">Gol Darah</span>';
    html += '</div></div>';
  } else {
    html += '<div class="shrink-0 text-center">';
    html += '<div class="w-16 h-16 rounded-2xl bg-slate-100 border-2 border-slate-300 flex flex-col items-center justify-center">';
    html += '<span class="text-2xl font-extrabold text-slate-400 leading-none">-</span>';
    html += '<span class="text-[8px] font-extrabold uppercase tracking-wider text-slate-400 mt-0.5">Gol Darah</span>';
    html += '</div></div>';
  }
  html += '</div>';

  /* Riwayat penyakit & alergi */
  html += '<div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-5">';
  if (u.penyakit && String(u.penyakit) !== '') {
    html += '<div class="rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-3">';
    html += '<p class="text-[10px] font-extrabold uppercase tracking-wider text-rose-500 mb-1 flex items-center gap-1"><i data-lucide="activity" class="w-3 h-3"></i> Riwayat Penyakit</p>';
    html += '<p class="text-xs font-bold text-rose-700 leading-relaxed">' + esc(u.penyakit) + '</p></div>';
  } else {
    html += '<div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3">';
    html += '<p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1 flex items-center gap-1"><i data-lucide="activity" class="w-3 h-3"></i> Riwayat Penyakit</p>';
    html += '<p class="text-xs font-bold text-slate-500">Tidak ada catatan penyakit bawaan.</p></div>';
  }
  if (u.alergi && String(u.alergi) !== '') {
    html += '<div class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-3">';
    html += '<p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-500 mb-1 flex items-center gap-1"><i data-lucide="triangle-alert" class="w-3 h-3"></i> Alergi Obat</p>';
    html += '<p class="text-xs font-bold text-amber-700 leading-relaxed">' + esc(u.alergi) + '</p></div>';
  } else {
    html += '<div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3">';
    html += '<p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1 flex items-center gap-1"><i data-lucide="triangle-alert" class="w-3 h-3"></i> Alergi Obat</p>';
    html += '<p class="text-xs font-bold text-slate-500">Tidak ada catatan alergi.</p></div>';
  }
  html += '</div>';

  /* Kontak darurat */
  html += '<div class="rounded-xl border border-slate-200 bg-white/80 px-3.5 py-3.5 mt-3">';
  html += '<p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-2 flex items-center gap-1"><i data-lucide="phone-call" class="w-3 h-3"></i> Kontak Darurat (Orang Tua / Wali)</p>';
  html += '<div class="flex flex-wrap items-center gap-2.5">';
  html += '<span class="text-sm font-extrabold text-slate-800">' + esc(u.darurat_nama && String(u.darurat_nama) !== '' ? u.darurat_nama : 'Belum diisi') + '</span>';
  if (u.kontak_tel && String(u.kontak_tel) !== '') {
    html += '<a href="tel:' + esc(u.kontak_tel) + '" class="h-9 px-3.5 rounded-xl bg-sky-500/10 border border-sky-400/40 text-sky-600 text-xs font-extrabold flex items-center gap-1.5 hover:bg-sky-500/20 transition"><i data-lucide="phone" class="w-3.5 h-3.5"></i> Telepon</a>';
    if (u.kontak_wa && String(u.kontak_wa) !== '') {
      html += '<a href="https://wa.me/' + esc(u.kontak_wa) + '" target="_blank" rel="noopener" class="h-9 px-3.5 rounded-xl bg-emerald-500/10 border border-emerald-400/40 text-emerald-600 text-xs font-extrabold flex items-center gap-1.5 hover:bg-emerald-500/20 transition"><i data-lucide="message-circle" class="w-3.5 h-3.5"></i> WhatsApp</a>';
    }
  } else {
    html += '<span class="badge border-slate-300 text-slate-500 bg-slate-100">Nomor belum tersedia</span>';
  }
  html += '</div></div>';

  /* Riwayat 5 kunjungan terakhir */
  html += '<div class="mt-4">';
  html += '<p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-2 flex items-center gap-1"><i data-lucide="history" class="w-3 h-3"></i> Riwayat Kunjungan UKS Terakhir</p>';
  if (data.riwayat && data.riwayat.length > 0) {
    html += '<div class="space-y-2">';
    for (var i = 0; i < data.riwayat.length; i++) {
      var r = data.riwayat[i];
      html += '<div class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2">';
      html += '<span class="text-[11px] font-extrabold text-slate-600 whitespace-nowrap">' + tglPendek(r.tanggal) + '</span>';
      html += '<span class="text-[11px] font-semibold text-slate-600 flex-1 min-w-[120px] truncate">' + esc(r.keluhan && r.keluhan !== '' ? r.keluhan : '-') + '</span>';
      html += '<span class="text-[11px] text-slate-500 hidden sm:inline truncate max-w-[180px]">' + esc(r.tindakan && r.tindakan !== '' ? r.tindakan : '-') + '</span>';
      html += badgeStatusAkhir(r.status_akhir);
      html += '</div>';
    }
    html += '</div>';
  } else {
    html += '<p class="text-xs text-slate-400 font-semibold">Belum pernah berkunjung ke UKS.</p>';
  }
  html += '</div>';

  html += '</div>';

  document.getElementById('kartu-medis').innerHTML = html;
  document.getElementById('f-user-id').value = u.id;
  document.getElementById('form-nama').textContent = u.nama;
  document.getElementById('kartu-form').classList.remove('hidden');
  document.getElementById('f-keluhan').focus();
  if (window.lucide) { lucide.createIcons(); }
}

function renderKartuGagal(pesan) {
  var html = '';
  html += '<div class="fade-in glass rounded-2xl p-7 border-2 border-rose-400/60 bg-rose-50/60 text-center">';
  html += '<i data-lucide="scan-x" class="w-10 h-10 text-rose-500 mx-auto"></i>';
  html += '<p class="text-base font-extrabold text-rose-700 mt-3">Kartu Tidak Dikenali</p>';
  html += '<p class="text-xs font-semibold text-rose-600 mt-1">' + esc(pesan) + '</p>';
  html += '<p class="text-[11px] text-slate-500 font-semibold mt-2">Periksa kode kartu, lalu tembak / ketik ulang.</p>';
  html += '</div>';
  document.getElementById('kartu-medis').innerHTML = html;
  document.getElementById('kartu-form').classList.add('hidden');
  if (window.lucide) { lucide.createIcons(); }
}

/* ================= SCAN: fetch API ================= */
var sedangCari = false;
function cariKode(kode) {
  kode = String(kode || '').trim();
  if (kode === '' || sedangCari) { return; }
  sedangCari = true;
  var input = document.getElementById('input-scan');
  input.value = kode;

  var mulai = Date.now();
  fetch('../api/uks_scan.php?kode=' + encodeURIComponent(kode), { headers: { 'X-Requested-With': 'fetch' } })
    .then(function (res) { return res.json(); })
    .then(function (data) {
      if (data.ok) {
        renderKartu(data);
        if (window.beep) { window.beep('ok'); }
      } else {
        renderKartuGagal(data.pesan || 'Kartu tidak dikenali');
        if (window.beep) { window.beep('salah'); }
      }
    })
    .catch(function () {
      renderKartuGagal('Gagal menghubungi server. Periksa koneksi.');
      if (window.beep) { window.beep('salah'); }
    })
    .finally(function () {
      var sisa = 250 - (Date.now() - mulai);
      setTimeout(function () { sedangCari = false; }, sisa > 0 ? sisa : 0);
      document.getElementById('input-scan').focus();
    });
}

function resetHalaman() {
  document.getElementById('kartu-medis').innerHTML = '';
  document.getElementById('kartu-form').classList.add('hidden');
  document.getElementById('input-scan').value = '';
  document.getElementById('input-scan').focus();
}

/* ---------- Pasang alat scan PANDA + input manual ---------- */
(function () {
  var input = document.getElementById('input-scan');
  if (window.hidScanner) {
    window.hidScanner(function (kode) { cariKode(kode); });
  }
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      cariKode(input.value);
    }
  });
  document.getElementById('btn-cari').addEventListener('click', function () {
    cariKode(input.value);
  });
  input.focus();

  /* Kode awal dari URL (?kode=...) setelah menyimpan kunjungan */
  var kodeAwal = '<?php echo e($kode_awal); ?>';
  if (kodeAwal !== '') { cariKode(kodeAwal); }
})();
</script>

<?php require '_footer.php'; ?>
