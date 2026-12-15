<?php
/* ============================================================
 * SIAKAD - admin/jadwal_generate.php
 * ------------------------------------------------------------
 * MESIN GENERATOR JADWAL OTOMATIS ANTI-BENTROK:
 *   - Input: kelas target (checkbox), hari aktif (checkbox),
 *     aturan: hormati blokir guru, block period mapel praktik
 *     (JP berurutan 2-4), mapel berat (hindari 2 JP terakhir),
 *     anti-bentrok ruang khusus (selalu aktif).
 *   - Mesin: percobaan maks 40 attempt. Tiap attempt menyusun
 *     papan kosong (papanKelas / papanGuru / papanRuang) lalu
 *     menempatkan penugasan (JP terbesar dulu) ke slot Pelajaran
 *     aktif yang lolos semua syarat. Kandidat diacak lalu dipilih
 *     hari yang paling sedikit terpakai (sebaran merata).
 *   - Attempt terbaik (sisa JP paling sedikit) disimpan ke
 *     siakad_jadwal (menimpa jadwal lama kelas target).
 *   - Ringkasan hasil: per kelas terpasang/sisa + daftar penugasan
 *     yang belum terpasang.
 * Hanya admin & Waka Kurikulum.
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin', 'kurikulum'))) {
    flash_err('Hanya Waka Kurikulum dan Administrator yang boleh menjalankan generator jadwal.');
    header('Location: dashboard.php');
    exit;
}

/* ---------- Tahun ajaran aktif ---------- */
$taAktif = array('id' => 0, 'nama' => 'Belum diatur', 'semester' => 'Ganjil');
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($rTA && ($rowTA = mysqli_fetch_assoc($rTA))) { $taAktif = $rowTA; }
$taId = (int) $taAktif['id'];

/* ============================================================
 * MESIN GENERATOR (fungsi murni-array, tanpa rekursi)
 * Kembalian: array(
 *   'baris'   => list [kelas_id, hari, urutan, mapel_id, guru_id, ruangan_id|null],
 *   'attempt' => nomor attempt terbaik,
 *   'sisa'    => total JP yang gagal ditempatkan,
 *   'status'  => list per penugasan: kelas,mapel,guru,jp,terpasang,sisa
 * )
 * ============================================================ */
function mesin_jadwal($koneksi, $taId, $kelasIds, $hariAktif, $hormatiBlokir, $blokMapelId, $blokMin, $mapelBerat) {

    /* ---------- 1. Slot Pelajaran aktif per hari (list urutan) ---------- */
    $slotPel = array();
    $inHari = implode(',', $hariAktif);
    $rS = mysqli_query($koneksi,
        "SELECT hari, urutan FROM siakad_slot
         WHERE tipe = 'Pelajaran' AND aktif = 1 AND hari IN (" . $inHari . ")
         ORDER BY hari ASC, urutan ASC");
    if ($rS) {
        while ($row = mysqli_fetch_assoc($rS)) {
            $slotPel[(int) $row['hari']][] = (int) $row['urutan'];
        }
    }

    /* ---------- 2. Penugasan tiap kelas (sisa JP = jp_per_minggu, sort JP DESC) ----------
       JP efektif = JP penugasan bila diisi (bukan 0), selain itu JP bawaan mapel
       (siakad_mapel.jp_mingguan) - sesuai kebijakan "jadwal mengikuti JP mapel". */
    $tugasSemua = array();
    $inKelas = implode(',', $kelasIds);
    $rP = mysqli_query($koneksi,
        "SELECT p.kelas_id, p.guru_id, p.mapel_id,
                COALESCE(NULLIF(p.jp_per_minggu, 0), m.jp_mingguan, 2) AS jp_efektif,
                m.nama AS mapel_nama, m.warna, m.butuh_ruang, m.ruangan_id,
                a.nama AS guru_nama, k.nama AS kelas_nama
         FROM siakad_penugasan p
         JOIN siakad_mapel m ON m.id = p.mapel_id
         JOIN admins a       ON a.id = p.guru_id
         JOIN kelas k        ON k.id = p.kelas_id
         WHERE p.tahun_ajaran_id = " . $taId . " AND p.kelas_id IN (" . $inKelas . ")");
    if ($rP) {
        while ($row = mysqli_fetch_assoc($rP)) {
            $jpEf = max(1, (int) $row['jp_efektif']);
            $tugasSemua[] = array(
                'kelas_id'   => (int) $row['kelas_id'],
                'guru_id'    => (int) $row['guru_id'],
                'mapel_id'   => (int) $row['mapel_id'],
                'jp'         => $jpEf,
                'sisa'       => $jpEf,
                'mapel_nama' => $row['mapel_nama'],
                'guru_nama'  => $row['guru_nama'],
                'kelas_nama' => $row['kelas_nama'],
                'butuh'      => (int) $row['butuh_ruang'],
                'ruangan'    => ($row['ruangan_id'] === null ? 0 : (int) $row['ruangan_id']),
            );
        }
    }
    usort($tugasSemua, function ($a, $b) {
        if ($a['jp'] === $b['jp']) { return $a['kelas_id'] <=> $b['kelas_id']; }
        return $b['jp'] <=> $a['jp']; /* JP terbesar dulu */
    });

    /* ---------- 3. Daftar blokir guru: [guru_id]["hari-urutan"] ---------- */
    $blokir = array();
    $rB = mysqli_query($koneksi, "SELECT guru_id, hari, urutan FROM siakad_blokir");
    if ($rB) {
        while ($row = mysqli_fetch_assoc($rB)) {
            $blokir[(int) $row['guru_id']][(int) $row['hari'] . '-' . (int) $row['urutan']] = true;
        }
    }

    /* ---------- 4. Percobaan maksimum 40 attempt ---------- */
    $MAKS_ATTEMPT = 40;
    $terbaik = null;
    $statusTerkbaik = array();

    for ($att = 1; $att <= $MAKS_ATTEMPT; $att++) {

        /* Papan bersih untuk attempt ini (array PHP biasa) */
        $papanKelas = array(); /* [kelas][hari][urutan] */
        $papanGuru  = array(); /* [guru][hari][urutan]  */
        $papanRuang = array(); /* [ruangan][hari][urutan] */
        $barisHasil = array();

        /* Salin daftar penugasan dgn sisa JP mulai dari jp penuh */
        $tugasKerja = array();
        foreach ($tugasSemua as $t) {
            $t['sisa'] = $t['jp'];
            $t['terpasang'] = 0;
            $tugasKerja[] = $t;
        }

        /* Tempatkan tiap penugasan (urutan JP DESC tetap) */
        for ($i = 0; $i < count($tugasKerja); $i++) {
            $t = &$tugasKerja[$i];
            $kelasId  = $t['kelas_id'];
            $guruId   = $t['guru_id'];
            $mapelId  = $t['mapel_id'];
            $butuh    = $t['butuh'] === 1 && $t['ruangan'] > 0;
            $ruangId  = $t['ruangan'];
            $berat    = isset($mapelBerat[$mapelId]);
            $isBlok   = ($blokMapelId > 0 && $mapelId === $blokMapelId);
            $guard    = 0;

            while ($t['sisa'] > 0 && $guard < 60) {
                $guard++;

                /* Mode blok: wajib ambil blokMin slot Pelajaran berurutan
                   (berurutan pada daftar slot Pelajaran hari itu) */
                $modeBlok = ($isBlok && $t['sisa'] >= $blokMin);

                /* ---------- Kumpulkan kandidat valid ---------- */
                $kandidat = array();
                foreach ($hariAktif as $h) {
                    if (!isset($slotPel[$h]) || count($slotPel[$h]) === 0) { continue; }
                    $slotHari = $slotPel[$h];
                    $nSlot = count($slotHari);

                    /* Dua slot pelajaran terakhir hari itu (utk mapel berat) */
                    $duaTerakhir = array();
                    if ($berat) {
                        $mulaiDua = ($nSlot > 2) ? $nSlot - 2 : 0;
                        for ($d = $mulaiDua; $d < $nSlot; $d++) { $duaTerakhir[$slotHari[$d]] = true; }
                    }

                    $perlu = $modeBlok ? $blokMin : 1;
                    for ($idx = 0; $idx < $nSlot; $idx++) {
                        if ($modeBlok && $idx + $perlu > $nSlot) { continue; }

                        $bebas = true;
                        for ($j = 0; $j < $perlu; $j++) {
                            $uj = $slotHari[$idx + $j];
                            if (isset($papanKelas[$kelasId][$h][$uj])) { $bebas = false; break; }
                            if (isset($papanGuru[$guruId][$h][$uj]))   { $bebas = false; break; }
                            if ($hormatiBlokir && isset($blokir[$guruId][$h . '-' . $uj])) { $bebas = false; break; }
                            if ($butuh && isset($papanRuang[$ruangId][$h][$uj]))           { $bebas = false; break; }
                            if ($berat && isset($duaTerakhir[$uj]))                        { $bebas = false; break; }
                        }
                        if ($bebas) { $kandidat[] = array('h' => $h, 'idx' => $idx, 'n' => $perlu); }
                    }
                }

                if (count($kandidat) === 0) { break; } /* macet utk penugasan ini */

                /* Sebaran merata: acak kandidat lalu pilih hari yang
                   paling SEDIKIT terpakai oleh kelas ini */
                $pakaiHari = array();
                foreach ($hariAktif as $h) {
                    $pakaiHari[$h] = isset($papanKelas[$kelasId][$h]) ? count($papanKelas[$kelasId][$h]) : 0;
                }
                shuffle($kandidat);
                usort($kandidat, function ($a, $b) use ($pakaiHari) {
                    if ($pakaiHari[$a['h']] === $pakaiHari[$b['h']]) { return $a['h'] <=> $b['h']; }
                    return $pakaiHari[$a['h']] <=> $pakaiHari[$b['h']];
                });
                $pilih = $kandidat[0];

                /* ---------- Tempatkan ke 3 papan + catat baris ---------- */
                $ruangTulis = $butuh ? $ruangId : null;
                for ($j = 0; $j < $pilih['n']; $j++) {
                    $uj = $slotPel[$pilih['h']][$pilih['idx'] + $j];
                    $papanKelas[$kelasId][$pilih['h']][$uj] = true;
                    $papanGuru[$guruId][$pilih['h']][$uj]   = true;
                    if ($butuh) { $papanRuang[$ruangId][$pilih['h']][$uj] = true; }
                    $barisHasil[] = array($kelasId, $pilih['h'], $uj, $mapelId, $guruId, $ruangTulis);
                }
                $t['sisa']       -= $pilih['n'];
                $t['terpasang']  += $pilih['n'];
            }
            unset($t); /* lepas reference sebelum iterasi berikut */
        }

        /* ---------- Nilai attempt: total sisa JP ---------- */
        $sisaTotal = 0;
        $statusAttempt = array();
        foreach ($tugasKerja as $t) {
            $sisaTotal += $t['sisa'];
            $statusAttempt[] = array(
                'kelas'     => $t['kelas_nama'],
                'mapel'     => $t['mapel_nama'],
                'guru'      => $t['guru_nama'],
                'jp'        => $t['jp'],
                'terpasang' => $t['terpasang'],
                'sisa'      => $t['sisa'],
            );
        }

        if ($terbaik === null || $sisaTotal < $terbaik['sisa']) {
            $terbaik = array('baris' => $barisHasil, 'sisa' => $sisaTotal, 'attempt' => $att);
            $statusTerkbaik = $statusAttempt;
        }
        if ($sisaTotal === 0) { break; } /* sempurna - berhenti lebih awal */
    }

    return array(
        'baris'   => ($terbaik === null ? array() : $terbaik['baris']),
        'attempt' => ($terbaik === null ? $MAKS_ATTEMPT : $terbaik['attempt']),
        'sisa'    => ($terbaik === null ? -1 : $terbaik['sisa']),
        'status'  => $statusTerkbaik,
    );
}

/* ============================================================
 * AKSI POST -> JALANKAN MESIN -> SIMPAN -> PRG
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'generate' && $taId > 0) {

    /* Kelas target */
    $kelasIds = array();
    if (isset($_POST['kelas']) && is_array($_POST['kelas'])) {
        foreach ($_POST['kelas'] as $v) { $iv = (int) $v; if ($iv > 0) { $kelasIds[] = $iv; } }
    }

    /* Hari aktif (1-6) */
    $hariAktif = array();
    if (isset($_POST['hari']) && is_array($_POST['hari'])) {
        foreach ($_POST['hari'] as $v) { $iv = (int) $v; if ($iv >= 1 && $iv <= 6) { $hariAktif[] = $iv; } }
    }
    $hariAktif = array_values(array_unique($hariAktif));
    sort($hariAktif);

    $hormatiBlokir = isset($_POST['hormati_blokir']);
    $blokMapelId   = (int) (isset($_POST['blok_mapel']) ? $_POST['blok_mapel'] : 0);
    $blokMin       = (int) (isset($_POST['blok_min']) ? $_POST['blok_min'] : 2);
    if ($blokMin < 2) { $blokMin = 2; }
    if ($blokMin > 4) { $blokMin = 4; }
    $mapelBerat = array();
    if (isset($_POST['mapel_berat']) && is_array($_POST['mapel_berat'])) {
        foreach ($_POST['mapel_berat'] as $v) { $iv = (int) $v; if ($iv > 0) { $mapelBerat[$iv] = true; } }
    }

    if (count($kelasIds) === 0) {
        flash_err('Pilih minimal satu kelas target terlebih dahulu.');
        header('Location: jadwal_generate.php');
        exit;
    }
    if (count($hariAktif) === 0) {
        flash_err('Pilih minimal satu hari aktif (Senin-Sabtu).');
        header('Location: jadwal_generate.php');
        exit;
    }

    /* Pastikan kelas benar milik TA aktif */
    $kelasSah = array();
    $rK = mysqli_query($koneksi, "SELECT id, nama FROM kelas WHERE tahun_ajaran_id = " . $taId . " AND id IN (" . implode(',', $kelasIds) . ")");
    if ($rK) { while ($row = mysqli_fetch_assoc($rK)) { $kelasSah[(int) $row['id']] = $row['nama']; } }
    if (count($kelasSah) === 0) {
        flash_err('Kelas target tidak ditemukan pada tahun ajaran aktif.');
        header('Location: jadwal_generate.php');
        exit;
    }

    /* ---------- Jalankan mesin ---------- */
    $hasil = mesin_jadwal($koneksi, $taId, array_keys($kelasSah), $hariAktif, $hormatiBlokir, $blokMapelId, $blokMin, $mapelBerat);

    /* ---------- Simpan hasil terbaik (menimpa jadwal lama kelas target) ---------- */
    $terpasangKelas = array();
    foreach ($kelasSah as $kid => $knama) { $terpasangKelas[$kid] = 0; }
    $berhasilSimpan = false;

    mysqli_begin_transaction($koneksi);
    $inKelas = implode(',', array_keys($kelasSah));
    $okDel = mysqli_query($koneksi, "DELETE FROM siakad_jadwal WHERE tahun_ajaran_id = " . $taId . " AND kelas_id IN (" . $inKelas . ")");
    if ($okDel) {
        $ins = mysqli_prepare($koneksi,
            "INSERT INTO siakad_jadwal (tahun_ajaran_id, kelas_id, hari, urutan, mapel_id, guru_id, ruangan_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)");
        $gagalInsert = 0;
        foreach ($hasil['baris'] as $b) {
            $taI = $taId; $kid = $b[0]; $hariI = $b[1]; $urt = $b[2]; $mid = $b[3]; $gid = $b[4]; $rid = $b[5];
            mysqli_stmt_bind_param($ins, 'iiiiiii', $taI, $kid, $hariI, $urt, $mid, $gid, $rid);
            if (mysqli_stmt_execute($ins)) {
                $terpasangKelas[$kid] = isset($terpasangKelas[$kid]) ? $terpasangKelas[$kid] + 1 : 1;
            } else {
                $gagalInsert++;
            }
        }
        if ($gagalInsert === 0) {
            mysqli_commit($koneksi);
            $berhasilSimpan = true;
        } else {
            mysqli_rollback($koneksi);
        }
    } else {
        mysqli_rollback($koneksi);
    }

    /* ---------- Ringkasan utk ditampilkan setelah redirect ---------- */
    $totalJpKelas = array();
    $rT = mysqli_query($koneksi,
        "SELECT t.kelas_id, SUM(COALESCE(NULLIF(t.jp_per_minggu, 0), m.jp_mingguan, 2)) AS total
         FROM siakad_penugasan t
         LEFT JOIN siakad_mapel m ON m.id = t.mapel_id
         WHERE t.tahun_ajaran_id = " . $taId . " AND t.kelas_id IN (" . $inKelas . ") GROUP BY t.kelas_id");
    if ($rT) {
        while ($row = mysqli_fetch_assoc($rT)) { $totalJpKelas[(int) $row['kelas_id']] = (int) $row['total']; }
    }

    $perKelas = array();
    foreach ($kelasSah as $kid => $knama) {
        $perKelas[] = array(
            'nama'      => $knama,
            'terpasang' => $terpasangKelas[$kid],
            'total'     => (isset($totalJpKelas[$kid]) ? $totalJpKelas[$kid] : 0),
        );
    }

    $sisaTugas = array();
    foreach ($hasil['status'] as $st) {
        if ($st['sisa'] > 0) { $sisaTugas[] = $st; }
    }

    $_SESSION['gen_hasil'] = array(
        'ok'      => ($berhasilSimpan && $hasil['sisa'] === 0),
        'simpan'  => $berhasilSimpan,
        'attempt' => $hasil['attempt'],
        'sisa'    => ($berhasilSimpan ? $hasil['sisa'] : -1),
        'per_kelas'   => $perKelas,
        'sisa_tugas'  => $sisaTugas,
        'jml_baris'   => count($hasil['baris']),
        'hari'        => $hariAktif,
    );

    header('Location: jadwal_generate.php');
    exit;
}

/* ============================================================
 * DATA UNTUK FORM (GET)
 * ============================================================ */
$daftar_kelas = array();
$totalJpKelas = array();
$adaPenugasan = array();
if ($taId > 0) {
    $rK = mysqli_query($koneksi, "SELECT id, nama, tingkat FROM kelas WHERE tahun_ajaran_id = " . $taId . " ORDER BY nama ASC");
    if ($rK) { while ($row = mysqli_fetch_assoc($rK)) { $daftar_kelas[] = $row; } }

    $rT = mysqli_query($koneksi,
        "SELECT t.kelas_id, SUM(COALESCE(NULLIF(t.jp_per_minggu, 0), m.jp_mingguan, 2)) AS total, COUNT(*) AS baris
         FROM siakad_penugasan t
         LEFT JOIN siakad_mapel m ON m.id = t.mapel_id
         WHERE t.tahun_ajaran_id = " . $taId . " GROUP BY t.kelas_id");
    if ($rT) {
        while ($row = mysqli_fetch_assoc($rT)) {
            $totalJpKelas[(int) $row['kelas_id']] = (int) $row['total'];
            $adaPenugasan[(int) $row['kelas_id']] = (int) $row['baris'];
        }
    }
}

$daftar_mapel = array();
$daftar_praktik = array();
$rM = mysqli_query($koneksi, "SELECT id, kode, nama, warna, butuh_ruang FROM siakad_mapel ORDER BY nama ASC");
if ($rM) {
    while ($row = mysqli_fetch_assoc($rM)) {
        $daftar_mapel[] = $row;
        if ((int) $row['butuh_ruang'] === 1) { $daftar_praktik[] = $row; }
    }
}

$kapasitasHari = array();
$rKap = mysqli_query($koneksi, "SELECT hari, COUNT(*) AS total FROM siakad_slot WHERE tipe = 'Pelajaran' AND aktif = 1 AND hari BETWEEN 1 AND 6 GROUP BY hari");
if ($rKap) {
    while ($row = mysqli_fetch_assoc($rKap)) { $kapasitasHari[(int) $row['hari']] = (int) $row['total']; }
}

$jmlBlokir = 0;
$rB = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM siakad_blokir");
if ($rB) { $jmlBlokir = (int) mysqli_fetch_assoc($rB)['c']; }

/* Hasil generate sebelumnya (PRG) */
$hasilGen = isset($_SESSION['gen_hasil']) ? $_SESSION['gen_hasil'] : null;
unset($_SESSION['gen_hasil']);

$aktif    = 'jadwalgenerate';
$judul    = 'Generate Jadwal Otomatis';
$subjudul = 'Mesin penyebar JP anti-bentrok: guru, kelas, slot, blokir waktu, dan ruang khusus';
require_once '_header.php';
?>

<?php if ($hasilGen !== null): ?>
<!-- ================= HASIL GENERATOR ================= -->
<div class="fade-in mb-5 glass rounded-2xl p-5 sm:p-6" id="kartu-hasil">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
      <?php if ($hasilGen['ok']): ?>
      <i data-lucide="party-popper" class="w-5 h-5 text-emerald-600"></i> Jadwal berhasil dibuat sempurna!
      <?php elseif ($hasilGen['simpan']): ?>
      <i data-lucide="alert-triangle" class="w-5 h-5 text-amber-500"></i> Jadwal tersimpan dengan catatan
      <?php else: ?>
      <i data-lucide="x-circle" class="w-5 h-5 text-rose-600"></i> Gagal menyimpan jadwal
      <?php endif; ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50">attempt ke-<?php echo (int) $hasilGen['attempt']; ?>/40</span>
    </h2>
    <div class="flex items-center gap-2 no-print">
      <a href="jadwal_view.php?view=kelas" class="h-10 px-4 rounded-xl btn-glossy flex items-center gap-1.5 text-xs font-extrabold">
        <i data-lucide="eye" class="w-4 h-4"></i> Lihat Jadwal
      </a>
      <button type="button" onclick="document.getElementById('kartu-hasil').remove()" class="h-10 px-3 rounded-xl glass glass-hover text-xs font-bold text-slate-600">Tutup</button>
    </div>
  </div>

  <?php if ($hasilGen['simpan'] && $hasilGen['jml_baris'] > 0): ?>
  <p class="text-xs text-slate-500 font-semibold mb-4">
    <b><?php echo (int) $hasilGen['jml_baris']; ?></b> baris jadwal tersimpan untuk TA aktif (jadwal lama kelas target otomatis ditimpa).
    Hari aktif: <b><?php echo e(implode(', ', array_map('nama_hari', $hasilGen['hari']))); ?></b>.
  </p>

  <!-- Tabel per kelas -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mb-5">
    <?php foreach ($hasilGen['per_kelas'] as $pk): $persen = $pk['total'] > 0 ? round($pk['terpasang'] / $pk['total'] * 100) : 0; ?>
    <div class="rounded-xl border p-4 <?php echo $pk['terpasang'] === $pk['total'] && $pk['total'] > 0 ? 'border-emerald-300 bg-emerald-50/60' : ($pk['terpasang'] > 0 ? 'border-amber-300 bg-amber-50/60' : 'border-rose-300 bg-rose-50/60'); ?>">
      <p class="text-xs font-extrabold text-slate-700 mb-2"><?php echo e($pk['nama']); ?></p>
      <div class="h-2 rounded-full bg-white/80 overflow-hidden mb-2">
        <div class="h-full rounded-full <?php echo $persen === 100 ? 'bg-emerald-500' : 'bg-amber-500'; ?>" style="width: <?php echo $persen; ?>%"></div>
      </div>
      <p class="text-[11px] font-bold text-slate-600">
        Terpasang <b><?php echo (int) $pk['terpasang']; ?></b> dari <b><?php echo (int) $pk['total']; ?></b> JP
        <?php if ($pk['total'] - $pk['terpasang'] > 0): ?>
        &bull; sisa <b class="text-rose-600"><?php echo (int) ($pk['total'] - $pk['terpasang']); ?> JP</b>
        <?php else: ?>
        &bull; <span class="text-emerald-600">lengkap</span>
        <?php endif; ?>
      </p>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Penugasan belum terpasang -->
  <?php if (count($hasilGen['sisa_tugas']) > 0): ?>
  <div class="rounded-xl border border-amber-300 bg-amber-50/60 p-4">
    <p class="text-xs font-extrabold text-amber-700 flex items-center gap-1.5 mb-2">
      <i data-lucide="alert-triangle" class="w-4 h-4"></i> Penugasan belum/belum sepenuhnya terpasang (<?php echo count($hasilGen['sisa_tugas']); ?>)
    </p>
    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[520px]">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-amber-700/80">
            <th class="px-3 py-2 font-extrabold">Kelas</th>
            <th class="px-3 py-2 font-extrabold">Mapel</th>
            <th class="px-3 py-2 font-extrabold">Guru</th>
            <th class="px-3 py-2 font-extrabold text-right">Sisa JP</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($hasilGen['sisa_tugas'] as $st): ?>
          <tr class="border-t border-amber-200">
            <td class="px-3 py-2 font-bold text-slate-700"><?php echo e($st['kelas']); ?></td>
            <td class="px-3 py-2 font-bold text-slate-700"><?php echo e($st['mapel']); ?></td>
            <td class="px-3 py-2 text-slate-600"><?php echo e($st['guru']); ?></td>
            <td class="px-3 py-2 text-right"><span class="badge border-rose-300 text-rose-600 bg-rose-50"><?php echo (int) $st['sisa']; ?> JP</span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="text-[11px] text-slate-500 font-semibold mt-2.5">
      Saran: kurangi JP per minggu, tambah hari aktif/slot, longgarkan blokir waktu, atau atur ulang block period &amp; mapel berat, lalu generate lagi.
    </p>
  </div>
  <?php endif; ?>
  <?php elseif ($hasilGen['simpan']): ?>
  <p class="text-sm text-slate-500 font-semibold">Tidak ada penugasan pada kelas target, jadi jadwal lama dihapus dan tidak ada baris baru.</p>
  <?php else: ?>
  <p class="text-sm text-rose-600 font-semibold">Terjadi kegagalan database saat menyimpan. Coba jalankan generator sekali lagi.</p>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= FORM GENERATOR ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="wand-sparkles" class="w-5 h-5 text-violet-600"></i> Konfigurasi Generator
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">
      TA aktif: <b class="text-slate-700"><?php echo e($taAktif['nama'] . ' - ' . $taAktif['semester']); ?></b>.
      Hasil menimpa jadwal lama kelas yang dipilih.
    </p>

    <?php if ($taId <= 0 || count($daftar_kelas) === 0): ?>
    <div class="rounded-xl border border-rose-300 bg-rose-50 p-4 text-xs font-bold text-rose-700">
      Tahun ajaran aktif / kelas belum tersedia. Atur data master terlebih dahulu.
    </div>
    <?php else: ?>

    <form method="POST" action="jadwal_generate.php" autocomplete="off" class="space-y-4">
      <input type="hidden" name="aksi" value="generate">

      <!-- (a) Kelas target -->
      <div>
        <label class="lbl">Kelas Target (wajib pilih)</label>
        <div class="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-white/70 p-3">
          <?php foreach ($daftar_kelas as $k): ?>
          <label class="flex items-center gap-2 cursor-pointer rounded-lg px-2 py-1.5 hover:bg-violet-50 transition">
            <input type="checkbox" name="kelas[]" value="<?php echo (int) $k['id']; ?>" class="w-4 h-4 rounded accent-violet-600 cek-kelas">
            <span class="text-xs font-bold text-slate-700 truncate"><?php echo e($k['nama']); ?></span>
            <span class="ml-auto text-[10px] font-extrabold text-slate-400"><?php echo isset($totalJpKelas[$k['id']]) ? (int) $totalJpKelas[$k['id']] : 0; ?> JP</span>
          </label>
          <?php endforeach; ?>
        </div>
        <div class="flex items-center gap-3 mt-2">
          <button type="button" id="btn-pilih-semua" class="text-[11px] font-extrabold text-violet-600 hover:underline">Pilih semua</button>
          <button type="button" id="btn-kosongkan" class="text-[11px] font-extrabold text-slate-500 hover:underline">Kosongkan</button>
        </div>
      </div>

      <!-- (b) Hari aktif -->
      <div>
        <label class="lbl">Hari Aktif (default Senin-Jumat)</label>
        <div class="flex flex-wrap gap-2 rounded-xl border border-slate-200 bg-white/70 p-3">
          <?php for ($h = 1; $h <= 6; $h++): ?>
          <label class="flex items-center gap-1.5 cursor-pointer rounded-lg px-2.5 py-1.5 hover:bg-sky-50 transition border border-transparent has-[:checked]:border-sky-300 has-[:checked]:bg-sky-50">
            <input type="checkbox" name="hari[]" value="<?php echo $h; ?>" class="w-4 h-4 rounded accent-sky-600" <?php echo $h <= 5 ? 'checked' : ''; ?>>
            <span class="text-xs font-bold text-slate-700"><?php echo e(nama_hari($h)); ?></span>
            <span class="text-[10px] font-extrabold text-slate-400"><?php echo isset($kapasitasHari[$h]) ? $kapasitasHari[$h] : 0; ?></span>
          </label>
          <?php endfor; ?>
        </div>
        <p class="text-[10px] text-slate-400 font-semibold mt-1">Angka kecil = jumlah slot Pelajaran aktif hari itu.</p>
      </div>

      <!-- (c) Aturan -->
      <div class="rounded-xl border border-slate-200 bg-white/70 p-3.5 space-y-3.5">
        <p class="text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
          <i data-lucide="settings-2" class="w-4 h-4 text-violet-500"></i> Aturan Penjadwalan
        </p>

        <label class="flex items-start gap-2.5 cursor-pointer">
          <input type="checkbox" name="hormati_blokir" checked class="mt-0.5 w-4 h-4 rounded accent-violet-600">
          <span class="text-xs font-bold text-slate-700 leading-snug">
            Hormati blokir waktu guru
            <span class="block text-[10px] text-slate-400 font-semibold">(<?php echo $jmlBlokir; ?> blokir terdaftar di menu Beban Mengajar)</span>
          </span>
        </label>

        <!-- Block period -->
        <div class="rounded-lg border border-violet-200 bg-violet-50/50 p-3 space-y-2">
          <p class="text-[11px] font-extrabold text-violet-700 flex items-center gap-1.5">
            <i data-lucide="blocks" class="w-3.5 h-3.5"></i> Block Period (JP praktik berurutan)
          </p>
          <div class="grid grid-cols-3 gap-2">
            <select name="blok_mapel" class="inp !h-10 !text-xs col-span-2">
              <option value="0">Tanpa block period</option>
              <?php foreach ($daftar_praktik as $mp): ?>
              <option value="<?php echo (int) $mp['id']; ?>"><?php echo e($mp['nama']); ?></option>
              <?php endforeach; ?>
            </select>
            <input type="number" name="blok_min" value="2" min="2" max="4" class="inp !h-10 !text-xs text-center" title="Minimal JP berurutan" />
          </div>
          <p class="text-[10px] text-slate-500 font-semibold leading-snug">
            Bila dipilih: mapel tersebut wajib mengambil <b>2-4 JP berurutan</b> dalam satu hari (khas mapel praktik di lab/bengkel).
          </p>
        </div>

        <!-- Mapel berat -->
        <div>
          <label class="lbl !mb-1.5">Mapel Berat (hindari 2 JP terakhir tiap hari)</label>
          <div class="grid grid-cols-2 gap-1.5 max-h-40 overflow-y-auto rounded-lg border border-slate-200 p-2.5 bg-white">
            <?php foreach ($daftar_mapel as $mp): ?>
            <label class="flex items-center gap-2 cursor-pointer rounded-md px-1.5 py-1 hover:bg-amber-50 transition">
              <input type="checkbox" name="mapel_berat[]" value="<?php echo (int) $mp['id']; ?>" class="w-3.5 h-3.5 rounded accent-amber-600">
              <span class="text-[11px] font-bold text-slate-600 truncate"><?php echo e($mp['nama']); ?></span>
            </label>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Anti-bentrok ruang khusus (selalu aktif) -->
        <label class="flex items-start gap-2.5 cursor-not-allowed opacity-90">
          <input type="checkbox" checked disabled class="mt-0.5 w-4 h-4 rounded accent-emerald-600">
          <span class="text-xs font-bold text-slate-700 leading-snug">
            Anti-bentrok ruang khusus
            <span class="block text-[10px] text-emerald-600 font-extrabold">Selalu aktif - dua kelas tidak akan dipertemukan di Lab/Bengkel yang sama pada slot yang sama.</span>
          </span>
        </label>
      </div>

      <button type="submit" class="w-full h-12 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="wand-sparkles" class="w-4 h-4"></i> Jalankan Generator Jadwal
      </button>
      <p class="text-[10px] text-slate-400 font-semibold text-center">
        Mesin mencoba maksimal 40 pola penyebaran dan menyimpan yang terbaik (dijamin bebas bentrok guru/slot/ruang).
      </p>
    </form>
    <?php endif; ?>
  </div>

  <!-- ================= INFO & RINGKASAN ================= -->
  <div class="xl:col-span-2 space-y-5">

    <!-- Ringkasan kapasitas -->
    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-3 text-sm sm:text-base">
        <i data-lucide="gauge" class="w-5 h-5 text-emerald-600"></i> Kapasitas &amp; Beban
      </h2>
      <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <?php $totKap = 0; for ($h = 1; $h <= 6; $h++): $totKap += isset($kapasitasHari[$h]) ? $kapasitasHari[$h] : 0; ?>
        <div class="rounded-xl border border-slate-200 bg-white/70 p-3 text-center">
          <p class="text-[10px] font-extrabold uppercase text-slate-400"><?php echo e(nama_hari($h)); ?></p>
          <p class="text-lg font-extrabold text-slate-800"><?php echo isset($kapasitasHari[$h]) ? $kapasitasHari[$h] : 0; ?></p>
          <p class="text-[9px] font-bold text-slate-400 uppercase">slot JP</p>
        </div>
        <?php endfor; ?>
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-3">
        <div class="rounded-xl border border-violet-200 bg-violet-50/60 p-3 text-center">
          <p class="text-[10px] font-extrabold uppercase text-violet-500">Total kapasitas</p>
          <p class="text-lg font-extrabold text-violet-700"><?php echo $totKap; ?> JP</p>
        </div>
        <div class="rounded-xl border border-sky-200 bg-sky-50/60 p-3 text-center">
          <p class="text-[10px] font-extrabold uppercase text-sky-600">Kelas TA aktif</p>
          <p class="text-lg font-extrabold text-sky-700"><?php echo count($daftar_kelas); ?></p>
        </div>
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 text-center">
          <p class="text-[10px] font-extrabold uppercase text-emerald-600">Mapel</p>
          <p class="text-lg font-extrabold text-emerald-700"><?php echo count($daftar_mapel); ?></p>
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-3 text-center">
          <p class="text-[10px] font-extrabold uppercase text-amber-600">Mapel praktik</p>
          <p class="text-lg font-extrabold text-amber-700"><?php echo count($daftar_praktik); ?></p>
        </div>
      </div>
      <p class="text-[11px] text-slate-400 font-semibold mt-3 flex items-center gap-1.5">
        <i data-lucide="lightbulb" class="w-3.5 h-3.5"></i>
        Total JP penugasan satu kelas tidak boleh melebihi jumlah slot Pelajaran aktif mingguan, kalau tidak generator akan menyisakan JP.
      </p>
    </div>

    <!-- Panduan urutan kerja -->
    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-3 text-sm sm:text-base">
        <i data-lucide="list-ordered" class="w-5 h-5 text-sky-600"></i> Alur Kerja yang Disarankan
      </h2>
      <ol class="space-y-2.5">
        <li class="flex items-start gap-3">
          <span class="w-6 h-6 rounded-lg btn-glossy flex items-center justify-center text-[11px] font-extrabold shrink-0">1</span>
          <p class="text-xs font-semibold text-slate-600 leading-snug">Atur <b>Slot Waktu JP</b> per hari (tipe Pelajaran vs Non-Pelajaran, aktif).</p>
        </li>
        <li class="flex items-start gap-3">
          <span class="w-6 h-6 rounded-lg btn-glossy flex items-center justify-center text-[11px] font-extrabold shrink-0">2</span>
          <p class="text-xs font-semibold text-slate-600 leading-snug">Atur <b>Beban Mengajar</b> (penugasan guru-mapel-kelas + JP) dan <b>blokir waktu</b> guru bila ada.</p>
        </li>
        <li class="flex items-start gap-3">
          <span class="w-6 h-6 rounded-lg btn-glossy flex items-center justify-center text-[11px] font-extrabold shrink-0">3</span>
          <p class="text-xs font-semibold text-slate-600 leading-snug">Jalankan generator di halaman ini dengan aturan block period / mapel berat bila perlu.</p>
        </li>
        <li class="flex items-start gap-3">
          <span class="w-6 h-6 rounded-lg btn-glossy flex items-center justify-center text-[11px] font-extrabold shrink-0">4</span>
          <p class="text-xs font-semibold text-slate-600 leading-snug">Rapikan detail manual di <b>Lihat Jadwal</b> (drag &amp; drop kartu) - sistem tetap menjaga anti-bentrok.</p>
        </li>
      </ol>
    </div>
  </div>
</div>

<script>
document.getElementById('btn-pilih-semua').addEventListener('click', function () {
  document.querySelectorAll('.cek-kelas').forEach(function (c) { c.checked = true; });
});
document.getElementById('btn-kosongkan').addEventListener('click', function () {
  document.querySelectorAll('.cek-kelas').forEach(function (c) { c.checked = false; });
});
</script>

<?php require_once '_footer.php'; ?>
