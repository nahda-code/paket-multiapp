<?php
/* ============================================================
 * PORTAL SEKOLAH - config/laporan.php
 * MESIN LAPORAN SERAGAM (PDF / WORD / EXCEL)
 * ------------------------------------------------------------
 * File ini IDENTIK di semua aplikasi (Presensi, SIAKAD,
 * Perpustakaan, Sarpras, BK-UKS). Dipanggil dari halaman admin/
 * laporan*.php setelah koneksi.php pusat (folder induk), memberi fasilitas
 * pencetakan laporan dengan KOP SEKOLAH, tabel data, ringkasan,
 * catatan, dan blok tanda tangan yang FORMATNYA SAMA di ketiga
 * jenis keluaran:
 *
 *   'pdf'   -> PDF asli (FPDF, pustaka bebas di config/fpdf/)
 *              siap diunduh & dicetak.
 *   'word'  -> file .doc (HTML berformat, dibuka Microsoft
 *              Word / WPS / LibreOffice).
 *   'excel' -> file .xls (HTML tabel, dibuka Excel / WPS /
 *              LibreOffice Calc).
 *
 * KOP diambil otomatis dari Identitas Sekolah (menu Identitas
 * Sekolah di aplikasi mana pun): logo, nama, alamat, telp,
 * email, website, NPSN. Tanda tangan: pencetak laporan di kiri,
 * Kepala Sekolah di kanan (dari pengaturan sekolah_kepala).
 *
 * Pemakaian:
 *   require_once '../config/laporan.php';
 *   laporan_kirim(array(
 *       'format'    => 'pdf',              // pdf | word | excel
 *       'judul'     => 'Laporan Rekap Presensi Siswa',
 *       'subjudul'  => 'Kelas X RPL 1 - Semester Ganjil',
 *       'periode'   => 'Periode: 01 Juli 2025 s.d. 31 Desember 2025',
 *       'kolom'     => array(
 *                          array('judul' => 'No',   'lebar' => 6,  'align' => 'C'),
 *                          array('judul' => 'Nama', 'lebar' => 30, 'align' => 'L'),
 *                      ),
 *       'baris'     => array( array('1', 'Budi Santoso'), ... ),
 *       'ringkasan' => array( array('Total Siswa', '30'), ... ),   // opsional
 *       'catatan'   => 'Keterangan di bawah tabel (opsional)',
 *       'ttd'       => array(                                       // opsional
 *                          array('peran' => 'Wali Kelas', 'nama' => 'Budi Santoso, S.Pd.', 'nip' => 'NIP. ...'),
 *                          array('peran' => 'Kepala Sekolah', 'nama' => '...', 'nip' => 'NIP. ...'),
 *                      ),
 *       'orientasi' => 'P',                // P (potret) | L (mendatar)
 *       'aplikasi'  => 'SIAKAD',           // tampil di footer halaman
 *       'pencetak'  => 'Budi Santoso (Wali Kelas)',
 *       'nama_file' => 'laporan_presensi_siswa',
 *   ));
 *   // laporan_kirim() otomatis mengirim file lalu EXIT.
 * ============================================================ */

if (!defined('LAPORAN_MESIN')) {
    define('LAPORAN_MESIN', 1);

    require_once dirname(__FILE__) . '/fpdf/fpdf.php';

    /* ============================================================
     * Helper teks & tanggal
     * ============================================================ */

    /* Konversi UTF-8 -> CP1252 untuk font inti FPDF (teks Indonesia
       murni Latin, simbol khusus diganti karakter terdekat). */
    function laporan_txt($teks) {
        $teks = (string) $teks;
        if ($teks === '') { return ''; }
        if (function_exists('iconv')) {
            $hasil = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $teks);
            if ($hasil !== false) { return $hasil; }
        }
        if (function_exists('mb_convert_encoding')) {
            $hasil = @mb_convert_encoding($teks, 'Windows-1252', 'UTF-8');
            if ($hasil !== false) { return $hasil; }
        }
        /* fallback tanpa iconv/mb: buang karakter di luar Latin-1 */
        return preg_replace('/[\x{0080}-\x{FFFF}]/u', '?', $teks);
    }

    /* Nama file rapi: huruf kecil, tanpa spasi */
    function laporan_slug($teks) {
        $teks = strtolower(trim((string) $teks));
        $teks = preg_replace('/[^a-z0-9]+/', '_', $teks);
        $teks = trim($teks, '_');
        return ($teks === '') ? 'laporan' : $teks;
    }

    /* Decode logo sekolah (data-URL base64) menjadi file sementara
       agar bisa dipasang FPDF. Kembali path file atau NULL. */
    function laporan_logo_sementara() {
        $logo = '';
        if (function_exists('identitas_sekolah')) {
            $ident = identitas_sekolah();
            $logo  = isset($ident['sekolah_logo']) ? $ident['sekolah_logo'] : '';
        }
        if ($logo === '' || !preg_match('/^data:image\/(png|jpeg|jpg);base64,(.+)$/is', $logo, $m)) { return null; }
        $bin = base64_decode($m[2], true);
        if ($bin === false || strlen($bin) < 100) { return null; }
        $ext  = (strtolower($m[1]) === 'png') ? 'png' : 'jpg';
        $path = sys_get_temp_dir() . '/logo_laporan_' . md5($bin) . '.' . $ext;
        if (!file_exists($path)) {
            if (@file_put_contents($path, $bin) === false) { return null; }
        }
        return $path;
    }

    /* Tanggal panjang Indonesia (fallback bila fungsi koneksi tidak ada) */
    if (!function_exists('tgl_id')) {
        function tgl_id($tanggal, $dengan_hari = true) {
            $bulan = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                           'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
            $hari  = array('Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu');
            $ts = strtotime((string) $tanggal);
            if ($ts === false) { return (string) $tanggal; }
            $teks = (int) date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
            if ($dengan_hari) { $teks = $hari[(int) date('w', $ts)] . ', ' . $teks; }
            return $teks;
        }
    }

    /* ============================================================
     * Kelas PDF: KOP sekolah + judul + footer halaman
     * ============================================================ */
    class LaporanPDF extends FPDF
    {
        public $lpNama     = 'Sekolah';
        public $lpAlamat   = '';
        public $lpKontak   = '';
        public $lpLogo     = null;      // path file sementara atau NULL
        public $lpJudul    = '';
        public $lpSub      = '';
        public $lpPeriode  = '';
        public $lpAplikasi = '';
        public $lpPencetak = '';

        /* ---------- KOP lengkap di halaman 1, ringkas di halaman lanjut ---------- */
        function Header()
        {
            $lebar = $this->w - $this->lMargin - $this->rMargin;
            if ($this->PageNo() === 1) {
                $xTeks = $this->lMargin;
                if ($this->lpLogo !== null) {
                    $this->Image($this->lpLogo, $this->lMargin, 7, 0, 18);
                    $xTeks = $this->lMargin + 24;
                }
                $wTeks = $this->w - $this->rMargin - $xTeks;
                $this->SetXY($xTeks, 8);
                $this->SetFont('Helvetica', 'B', 13.5);
                $this->SetTextColor(15, 23, 42);
                $this->Cell($wTeks, 6.5, laporan_txt($this->lpNama), 0, 2, 'C');
                $this->SetFont('Helvetica', '', 8);
                $this->SetTextColor(71, 85, 105);
                if ($this->lpAlamat !== '') {
                    $this->Cell($wTeks, 3.8, laporan_txt($this->lpAlamat), 0, 2, 'C');
                }
                if ($this->lpKontak !== '') {
                    $this->Cell($wTeks, 3.8, laporan_txt($this->lpKontak), 0, 2, 'C');
                }
                /* garis ganda khas kop surat */
                $yGaris = max($this->GetY() + 2.2, 28);
                $this->SetDrawColor(30, 41, 59);
                $this->SetLineWidth(0.55);
                $this->Line($this->lMargin, $yGaris, $this->w - $this->rMargin, $yGaris);
                $this->SetLineWidth(0.18);
                $this->Line($this->lMargin, $yGaris + 1.3, $this->w - $this->rMargin, $yGaris + 1.3);
            } else {
                /* header lanjutan ringkas */
                $this->SetXY($this->lMargin, 10);
                $this->SetFont('Helvetica', 'B', 9.5);
                $this->SetTextColor(15, 23, 42);
                $this->Cell($lebar, 5, laporan_txt($this->lpNama . '  -  ' . $this->lpJudul), 0, 2, 'C');
                $this->SetDrawColor(148, 163, 184);
                $this->SetLineWidth(0.18);
                $this->Line($this->lMargin, $this->GetY() + 0.6, $this->w - $this->rMargin, $this->GetY() + 0.6);
            }

            /* ---------- Blok judul laporan ---------- */
            $this->SetY($this->GetY() + 5);
            $this->SetFont('Helvetica', 'B', 12);
            $this->SetTextColor(15, 23, 42);
            $this->Cell($lebar, 6, laporan_txt(strtoupper($this->lpJudul)), 0, 2, 'C');
            if ($this->lpSub !== '') {
                $this->SetFont('Helvetica', '', 10);
                $this->SetTextColor(51, 65, 85);
                $this->Cell($lebar, 5, laporan_txt($this->lpSub), 0, 2, 'C');
            }
            if ($this->lpPeriode !== '') {
                $this->SetFont('Helvetica', 'I', 9);
                $this->SetTextColor(100, 116, 139);
                $this->Cell($lebar, 5, laporan_txt($this->lpPeriode), 0, 2, 'C');
            }
            $this->Ln(2.5);
        }

        /* ---------- Lebar area cetak (antara margin) ---------- */
        function lebarBerguna()
        {
            return $this->w - $this->lMargin - $this->rMargin;
        }

        /* ---------- Posisi margin kiri ---------- */
        function xKiri()
        {
            return $this->lMargin;
        }

        /* Estimasi jumlah baris teks dalam sel MultiCell (pola FPDF tutorial 3) */
        function nbBaris($teks, $lebar) {
            $teks = laporan_txt($teks);
            $cw =& $this->CurrentFont['cw'];
            if ($lebar == 0) { $lebar = 1; }
            $wmax = ($lebar - 2 * $this->cMargin) * 1000 / $this->FontSize;
            $s = str_replace("\r", '', $teks);
            $nb = strlen($s);
            if ($nb > 0 && $s[$nb - 1] == "\n") { $nb--; }
            $sep = -1; $i = 0; $j = 0; $l = 0; $nl = 1;
            while ($i < $nb) {
                $c = $s[$i];
                if ($c == "\n") { $i++; $sep = -1; $j = $i; $l = 0; $nl++; continue; }
                if ($c == ' ') { $sep = $i; }
                $l += isset($cw[$c]) ? $cw[$c] : 500;
                if ($l > $wmax) {
                    if ($sep == -1) { if ($i == $j) { $i++; } } else { $i = $sep + 1; }
                    $sep = -1; $j = $i; $l = 0; $nl++;
                } else { $i++; }
            }
            return $nl;
        }

        /* ============================================================
         * Tabel data PDF (kop kolom otomatis berulang tiap halaman)
         * ============================================================ */
        function tabel($kolom, $baris)
        {
            $nKol = count($kolom);
            if ($nKol === 0) { return; }
            $usable = $this->lebarBerguna();

            /* lebar kolom dari persentase (atau merata bila kosong) */
            $totalP = 0;
            foreach ($kolom as $k) { $totalP += max(3, (float) (isset($k['lebar']) ? $k['lebar'] : 0)); }
            $w = array();
            foreach ($kolom as $k) {
                $p = ($totalP > 0) ? max(3, (float) (isset($k['lebar']) ? $k['lebar'] : 0)) : 100 / $nKol;
                $w[] = $usable * $p / $totalP;
            }

            $self = $this;
            $gambarHeader = function () use ($self, $kolom, $w, $nKol) {
                $self->SetFont('Helvetica', 'B', 8.3);
                $self->SetFillColor(226, 232, 240);
                $self->SetTextColor(30, 41, 59);
                $self->SetDrawColor(100, 116, 139);
                $self->SetLineWidth(0.2);
                for ($i = 0; $i < $nKol; $i++) {
                    $align = isset($kolom[$i]['align']) ? strtoupper($kolom[$i]['align']) : 'C';
                    $self->Cell($w[$i], 6.4, laporan_txt($kolom[$i]['judul']), 1, 0, $align === 'L' ? 'L' : ($align === 'R' ? 'R' : 'C'), true);
                }
                $self->Ln();
                $self->SetFont('Helvetica', '', 8.3);
                $self->SetTextColor(15, 23, 42);
            };

            $gambarHeader();

            $no = 0;
            foreach ($baris as $r) {
                $no++;
                /* hitung tinggi baris dari baris teks terpanjang */
                $nb = 1;
                for ($i = 0; $i < $nKol; $i++) {
                    $teks = isset($r[$i]) ? (string) $r[$i] : '';
                    $nb = max($nb, $this->nbBaris($teks, $w[$i] - 2.6));
                }
                $h = $nb * 4.4 + 1.2;

                /* pindah halaman bila kurang ruang (header tabel digambar ulang) */
                if ($this->GetY() + $h > $this->h - $this->bMargin - 6) {
                    $this->AddPage($this->CurOrientation);
                    $gambarHeader();
                }

                $y = $this->GetY();
                $x = $this->lMargin;
                /* garis tembra baris genap */
                if ($no % 2 === 0) {
                    $this->SetFillColor(246, 248, 251);
                    $this->Rect($x, $y, $usable, $h, 'F');
                }
                $this->SetDrawColor(100, 116, 139);
                $this->SetLineWidth(0.2);
                for ($i = 0; $i < $nKol; $i++) {
                    $teks  = isset($r[$i]) ? (string) $r[$i] : '';
                    $align = isset($kolom[$i]['align']) ? strtoupper($kolom[$i]['align']) : 'L';
                    $a     = ($align === 'R') ? 'R' : ($align === 'C' ? 'C' : 'L');
                    $this->SetXY($x, $y);
                    $this->MultiCell($w[$i], 4.4, laporan_txt($teks), 1, $a);
                    $x += $w[$i];
                }
                $this->SetXY($this->lMargin, $y + $h);
            }
            $this->SetFont('Helvetica', '', 9);
        }

        /* ---------- Footer setiap halaman ---------- */
        function Footer()
        {
            $y = $this->h - 13;
            $this->SetDrawColor(148, 163, 184);
            $this->SetLineWidth(0.18);
            $this->Line($this->lMargin, $y, $this->w - $this->rMargin, $y);
            $this->SetY($y + 1.2);
            $this->SetFont('Helvetica', '', 7.3);
            $this->SetTextColor(100, 116, 139);
            $teksKiri = 'Dicetak dari ' . $this->lpAplikasi . ' oleh ' . $this->lpPencetak
                      . '  |  ' . date('d-m-Y H:i');
            $this->Cell(0, 4, laporan_txt($teksKiri), 0, 0, 'L');
            $this->SetX($this->lMargin);
            $this->Cell(0, 4, 'Halaman ' . $this->PageNo() . '/{nb}', 0, 0, 'R');
        }
    }

    /* (tabel & penghitung baris pindah ke metode class LaporanPDF) */

    /* ============================================================
     * Kirim laporan sesuai format (pdf / word / excel) lalu EXIT
     * ============================================================ */
    function laporan_kirim($opsi)
    {
        $format    = isset($opsi['format'])    ? strtolower(trim($opsi['format']))    : 'pdf';
        if (!in_array($format, array('pdf', 'word', 'excel'), true)) { $format = 'pdf'; }
        $judul     = isset($opsi['judul'])     ? trim($opsi['judul'])     : 'Laporan';
        $subjudul  = isset($opsi['subjudul'])  ? trim($opsi['subjudul'])  : '';
        $periode   = isset($opsi['periode'])   ? trim($opsi['periode'])   : '';
        $kolom     = isset($opsi['kolom'])     && is_array($opsi['kolom'])     ? $opsi['kolom']     : array();
        $baris     = isset($opsi['baris'])     && is_array($opsi['baris'])     ? $opsi['baris']     : array();
        $ringkasan = isset($opsi['ringkasan']) && is_array($opsi['ringkasan']) ? $opsi['ringkasan'] : array();
        $catatan   = isset($opsi['catatan'])   ? trim($opsi['catatan'])   : '';
        $ttd       = isset($opsi['ttd'])       && is_array($opsi['ttd'])       ? $opsi['ttd']       : array();
        $orientasi = isset($opsi['orientasi']) ? strtoupper($opsi['orientasi']) : 'P';
        if ($orientasi !== 'L' && $orientasi !== 'P') { $orientasi = 'P'; }
        $aplikasi  = isset($opsi['aplikasi'])  ? trim($opsi['aplikasi'])  : 'Portal Sekolah';
        $pencetak  = isset($opsi['pencetak'])  ? trim($opsi['pencetak'])  : 'Administrator';
        $namaFile  = laporan_slug(isset($opsi['nama_file']) ? $opsi['nama_file'] : $judul) . '_' . date('Y-m-d');

        /* ---------- Identitas sekolah (kop) ---------- */
        $ident = function_exists('identitas_sekolah') ? identitas_sekolah() : array();
        $namaSekolah = isset($ident['nama_sekolah']) && $ident['nama_sekolah'] !== '' ? $ident['nama_sekolah'] : 'Sekolah';
        $alamat      = isset($ident['sekolah_alamat']) ? $ident['sekolah_alamat'] : '';
        $kontak      = array();
        if (!empty($ident['sekolah_npsn']))   { $kontak[] = 'NPSN: ' . $ident['sekolah_npsn']; }
        if (!empty($ident['sekolah_telepon'])){ $kontak[] = 'Telp. ' . $ident['sekolah_telepon']; }
        if (!empty($ident['sekolah_email']))  { $kontak[] = 'Email: ' . $ident['sekolah_email']; }
        if (!empty($ident['sekolah_website'])){ $kontak[] = $ident['sekolah_website']; }
        $kontakTeks = implode('  |  ', $kontak);

        /* ---------- Tanda tangan: pencetak (kiri) + Kepala Sekolah (kanan) ---------- */
        $kota = '';
        if (function_exists('get_setting')) {
            $kota = trim((string) get_setting('sekolah_kota', ''));
            if ($kota === '' && $alamat !== '') {
                /* tebak kota dari segmen terakhir alamat (buang kode pos) */
                $potong = explode(',', $alamat);
                $kandidat = trim(end($potong));
                $kandidat = preg_replace('/\s*\d{4,6}\s*$/', '', $kandidat);
                if (preg_match('/^[A-Za-z\s\.]+$/', $kandidat) && stripos($kandidat, 'jl') !== 0 && stripos($kandidat, 'jalan') !== 0) {
                    $kota = $kandidat;
                }
            }
        }
        $tanggalKini = tgl_id(date('Y-m-d'), false);
        if (count($ttd) === 0) {
            $ttd = array(
                array('peran' => 'Pencetak Laporan', 'nama' => $pencetak, 'nip' => ''),
            );
            $ttd[] = array(
                'peran' => 'Kepala Sekolah',
                'nama'  => isset($ident['sekolah_kepala']) ? $ident['sekolah_kepala'] : '__________________',
                'nip'   => isset($ident['sekolah_kepala_nip']) && $ident['sekolah_kepala_nip'] !== '' ? 'NIP. ' . $ident['sekolah_kepala_nip'] : '',
            );
        }

        /* ============================================================
         * PDF
         * ============================================================ */
        if ($format === 'pdf') {
            $pdf = new LaporanPDF($orientasi, 'mm', 'A4');
            $pdf->SetMargins(12, 14, 12);
            $pdf->SetAutoPageBreak(true, 16);
            $pdf->AliasNbPages();
            $pdf->lpNama     = $namaSekolah;
            $pdf->lpAlamat   = $alamat;
            $pdf->lpKontak   = $kontakTeks;
            $pdf->lpLogo     = laporan_logo_sementara();
            $pdf->lpJudul    = $judul;
            $pdf->lpSub      = $subjudul;
            $pdf->lpPeriode  = $periode;
            $pdf->lpAplikasi = $aplikasi;
            $pdf->lpPencetak = $pencetak;
            $pdf->AddPage($orientasi);

            $pdf->tabel($kolom, $baris);

            /* ---------- Ringkasan ---------- */
            if (count($ringkasan) > 0) {
                $pdf->Ln(2);
                $pdf->SetFont('Helvetica', 'B', 9);
                $pdf->SetTextColor(30, 41, 59);
                $pdf->Cell(0, 5.5, 'Ringkasan', 0, 2, 'L');
                $pdf->SetFont('Helvetica', '', 8.8);
                $usable = $pdf->lebarBerguna();
                $wLabel = 62; $wIsi = $usable - $wLabel;
                foreach ($ringkasan as $rg) {
                    $label = isset($rg[0]) ? $rg[0] : '';
                    $isi   = isset($rg[1]) ? $rg[1] : '';
                    $pdf->SetDrawColor(148, 163, 184);
                    $pdf->SetLineWidth(0.2);
                    $pdf->Cell($wLabel, 5.4, laporan_txt($label), 1, 0, 'L');
                    $pdf->SetFont('Helvetica', 'B', 8.8);
                    $pdf->Cell($wIsi, 5.4, laporan_txt($isi), 1, 1, 'L');
                    $pdf->SetFont('Helvetica', '', 8.8);
                }
            }

            /* ---------- Catatan ---------- */
            if ($catatan !== '') {
                $pdf->Ln(2);
                $pdf->SetFont('Helvetica', 'I', 8.6);
                $pdf->SetTextColor(71, 85, 105);
                $pdf->MultiCell(0, 4.6, laporan_txt('Catatan: ' . $catatan), 0, 'L');
                $pdf->SetTextColor(15, 23, 42);
            }

            /* ---------- Blok tanda tangan ---------- */
            $pdf->Ln(9);
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->SetTextColor(15, 23, 42);
            $duaSisi = (count($ttd) >= 2);
            if ($duaSisi) {
                $wTtd = $pdf->lebarBerguna() / 2;
                $pdf->Cell($wTtd, 5, '', 0, 0, 'C');
                $pdf->Cell($wTtd, 5, laporan_txt(($kota !== '' ? $kota . ', ' : '') . $tanggalKini), 0, 1, 'C');
            } else {
                $pdf->Cell(0, 5, laporan_txt(($kota !== '' ? $kota . ', ' : '') . $tanggalKini), 0, 1, 'C');
            }
            $pdf->Ln(2);
            $posisi = ($duaSisi ? array('L', 'R') : array('C'));
            for ($i = 0; $i < count($ttd); $i++) {
                $p = $ttd[$i];
                $align = $posisi[min($i, count($posisi) - 1)];
                if ($duaSisi) {
                    $pdf->SetX($pdf->xKiri() + ($i === 0 ? 0 : $wTtd));
                    $pdf->Cell($wTtd, 5, laporan_txt($p['peran']), 0, $i === count($ttd) - 1 ? 1 : 0, $align);
                } else {
                    $pdf->Cell(0, 5, laporan_txt($p['peran']), 0, 1, $align);
                }
            }
            $pdf->Ln(15); /* ruang tanda tangan */
            for ($i = 0; $i < count($ttd); $i++) {
                $p = $ttd[$i];
                $align = $posisi[min($i, count($posisi) - 1)];
                $namaTeks = $p['nama'] !== '' ? $p['nama'] : '__________________';
                if ($duaSisi) {
                    $pdf->SetX($pdf->xKiri() + ($i === 0 ? 0 : $wTtd));
                    $pdf->SetFont('Helvetica', 'BU', 9.5);
                    $pdf->Cell($wTtd, 5, laporan_txt($namaTeks), 0, $i === count($ttd) - 1 ? 1 : 0, $align);
                    $pdf->SetX($pdf->xKiri() + ($i === 0 ? 0 : $wTtd));
                    $pdf->SetFont('Helvetica', '', 8.5);
                    $pdf->SetTextColor(71, 85, 105);
                    $pdf->Cell($wTtd, 4.5, laporan_txt(isset($p['nip']) ? $p['nip'] : ''), 0, $i === count($ttd) - 1 ? 1 : 0, $align);
                    $pdf->SetTextColor(15, 23, 42);
                } else {
                    $pdf->SetFont('Helvetica', 'BU', 9.5);
                    $pdf->Cell(0, 5, laporan_txt($namaTeks), 0, 1, $align);
                    $pdf->SetFont('Helvetica', '', 8.5);
                    $pdf->SetTextColor(71, 85, 105);
                    $pdf->Cell(0, 4.5, laporan_txt(isset($p['nip']) ? $p['nip'] : ''), 0, 1, $align);
                    $pdf->SetTextColor(15, 23, 42);
                }
            }

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $namaFile . '.pdf"');
            header('Cache-Control: private, max-age=0, must-revalidate');
            $pdf->Output('D', $namaFile . '.pdf');
            exit;
        }

        /* ============================================================
         * WORD (.doc) & EXCEL (.xls) - HTML berformat
         * ============================================================ */
        $logoHtml = '';
        $logo = '';
        if (function_exists('identitas_sekolah')) {
            $ident2 = identitas_sekolah();
            $logo   = isset($ident2['sekolah_logo']) ? $ident2['sekolah_logo'] : '';
        }
        if ($logo !== '' && preg_match('/^data:image\//', $logo)) {
            $logoHtml = '<img src="' . $logo . '" style="height:64px;margin-right:10px;">';
        }

        $kolomHtml = '';
        foreach ($kolom as $k) {
            $lebar = isset($k['lebar']) ? (float) $k['lebar'] : 0;
            $sty   = $lebar > 0 ? ' width:' . $lebar . '%;' : '';
            $kolomHtml .= '<th style="' . $sty . '">' . htmlspecialchars((string) $k['judul'], ENT_QUOTES, 'UTF-8') . '</th>';
        }

        $barisHtml = '';
        $noBaris = 0;
        foreach ($baris as $r) {
            $noBaris++;
            $cls = ($noBaris % 2 === 0) ? ' style="background:#f4f6fb;"' : '';
            $barisHtml .= '<tr' . $cls . '>';
            foreach ($r as $isi) {
                $barisHtml .= '<td>' . htmlspecialchars((string) $isi, ENT_QUOTES, 'UTF-8') . '</td>';
            }
            $barisHtml .= '</tr>';
        }

        $ringkasanHtml = '';
        if (count($ringkasan) > 0) {
            $ringkasanHtml = '<p class="rjudul">Ringkasan</p><table class="ringkasan">';
            foreach ($ringkasan as $rg) {
                $ringkasanHtml .= '<tr><td class="rl">' . htmlspecialchars((string) $rg[0], ENT_QUOTES, 'UTF-8') . '</td><td class="ri"><b>'
                                . htmlspecialchars((string) (isset($rg[1]) ? $rg[1] : ''), ENT_QUOTES, 'UTF-8') . '</b></td></tr>';
            }
            $ringkasanHtml .= '</table>';
        }

        $ttdHtml = '';
        $tanggalTtd = ($kota !== '' ? $kota . ', ' : '') . $tanggalKini;
        if (count($ttd) >= 2) {
            $sel = '';
            foreach ($ttd as $p) {
                $sel .= '<td class="ttd"><p class="tgl">&nbsp;</p><p class="peran">' . htmlspecialchars((string) $p['peran'], ENT_QUOTES, 'UTF-8') . '</p>'
                      . '<p class="spasi"></p><p class="nama">' . htmlspecialchars((string) ($p['nama'] !== '' ? $p['nama'] : '__________________'), ENT_QUOTES, 'UTF-8') . '</p>'
                      . '<p class="nip">' . htmlspecialchars((string) (isset($p['nip']) ? $p['nip'] : ''), ENT_QUOTES, 'UTF-8') . '</p></td>';
            }
            $ttdHtml = '<table class="blok-ttd"><tr><td class="ttd tglkiri"><p class="tgl">&nbsp;</p></td><td class="ttd"><p class="tgl">' . htmlspecialchars($tanggalTtd, ENT_QUOTES, 'UTF-8') . '</p></td></tr><tr>' . $sel . '</tr></table>';
        } elseif (count($ttd) === 1) {
            $p = $ttd[0];
            $ttdHtml = '<table class="blok-ttd"><tr><td class="ttd"><p class="tgl">' . htmlspecialchars($tanggalTtd, ENT_QUOTES, 'UTF-8') . '</p>'
                     . '<p class="peran">' . htmlspecialchars((string) $p['peran'], ENT_QUOTES, 'UTF-8') . '</p><p class="spasi"></p>'
                     . '<p class="nama">' . htmlspecialchars((string) ($p['nama'] !== '' ? $p['nama'] : '__________________'), ENT_QUOTES, 'UTF-8') . '</p>'
                     . '<p class="nip">' . htmlspecialchars((string) (isset($p['nip']) ? $p['nip'] : ''), ENT_QUOTES, 'UTF-8') . '</p></td></tr></table>';
        }

        $css = '
            body{font-family:"Times New Roman",serif;font-size:11pt;color:#000;margin:14px;}
            .kop{width:100%;border-collapse:collapse;margin-bottom:4px;}
            .kop td{border:none;vertical-align:middle;}
            .kop .nm{font-size:15pt;font-weight:bold;text-align:center;}
            .kop .al{font-size:9.5pt;text-align:center;}
            .kop .kn{font-size:8.5pt;text-align:center;color:#333;}
            .garis2{border:none;border-top:2.2pt solid #1e293b;border-bottom:0.7pt solid #1e293b;height:3px;margin-bottom:10px;}
            .judul{text-align:center;font-size:12.5pt;font-weight:bold;text-transform:uppercase;margin:6px 0 2px;}
            .sub{text-align:center;font-size:11pt;margin:0;}
            .periode{text-align:center;font-size:9.5pt;font-style:italic;color:#444;margin:2px 0 10px;}
            table.data{border-collapse:collapse;width:100%;margin-top:6px;}
            table.data th{border:1px solid #64748b;background:#e2e8f0;padding:3px 5px;font-size:9.5pt;text-align:center;}
            table.data td{border:1px solid #64748b;padding:3px 5px;font-size:9.5pt;}
            .rjudul{font-weight:bold;font-size:10.5pt;margin:12px 0 3px;}
            table.ringkasan{border-collapse:collapse;width:60%;}
            table.ringkasan td{border:1px solid #94a3b8;padding:3px 5px;font-size:9.5pt;}
            table.ringkasan td.rl{width:45%;}
            .catatan{font-style:italic;font-size:9.5pt;color:#444;margin-top:8px;}
            table.blok-ttd{width:100%;border-collapse:collapse;margin-top:26px;}
            table.blok-ttd td{border:none;width:50%;text-align:center;vertical-align:top;}
            table.blok-ttd p{margin:0;}
            .tgl{font-size:10.5pt;}
            .tglkiri{visibility:hidden;}
            .peran{font-size:10.5pt;margin-top:2px;}
            .spasi{height:46px;}
            .nama{font-size:10.5pt;font-weight:bold;text-decoration:underline;}
            .nip{font-size:9pt;color:#333;margin-top:2px;}
            .kaki{margin-top:22px;font-size:8.5pt;color:#555;border-top:1px solid #999;padding-top:4px;}
        ';
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . htmlspecialchars($judul, ENT_QUOTES, 'UTF-8') . '</title>'
              . '<style>' . $css . '</style></head><body>'
              . '<table class="kop"><tr>'
              . ($logoHtml !== '' ? '<td style="width:70px;">' . $logoHtml . '</td>' : '')
              . '<td><p class="nm">' . htmlspecialchars($namaSekolah, ENT_QUOTES, 'UTF-8') . '</p>'
              . ($alamat !== '' ? '<p class="al">' . htmlspecialchars($alamat, ENT_QUOTES, 'UTF-8') . '</p>' : '')
              . ($kontakTeks !== '' ? '<p class="kn">' . htmlspecialchars($kontakTeks, ENT_QUOTES, 'UTF-8') . '</p>' : '')
              . '</td></tr></table>'
              . '<hr class="garis2">'
              . '<p class="judul">' . htmlspecialchars($judul, ENT_QUOTES, 'UTF-8') . '</p>'
              . ($subjudul !== '' ? '<p class="sub">' . htmlspecialchars($subjudul, ENT_QUOTES, 'UTF-8') . '</p>' : '')
              . ($periode !== '' ? '<p class="periode">' . htmlspecialchars($periode, ENT_QUOTES, 'UTF-8') . '</p>' : '')
              . '<table class="data"><thead><tr>' . $kolomHtml . '</tr></thead><tbody>' . $barisHtml . '</tbody></table>'
              . $ringkasanHtml
              . ($catatan !== '' ? '<p class="catatan">Catatan: ' . htmlspecialchars($catatan, ENT_QUOTES, 'UTF-8') . '</p>' : '')
              . $ttdHtml
              . '<p class="kaki">Dicetak dari ' . htmlspecialchars($aplikasi, ENT_QUOTES, 'UTF-8') . ' oleh '
              . htmlspecialchars($pencetak, ENT_QUOTES, 'UTF-8') . ' | ' . date('d-m-Y H:i') . '</p>'
              . '</body></html>';

        if ($format === 'word') {
            header('Content-Type: application/vnd.ms-word; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $namaFile . '.doc"');
            header('Cache-Control: private, max-age=0, must-revalidate');
            echo $html;
            exit;
        }

        /* excel */
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $namaFile . '.xls"');
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo "\xEF\xBB\xBF" . $html;
        exit;
    }

    /* ============================================================
     * Tombol pilih format (dipasang di halaman laporan admin)
     * $urlDasar = URL halaman ini dengan parameter jenis & filter
     * ============================================================ */
    function tombol_laporan_format($urlDasar, $label = 'Cetak Laporan') {
        $glue = (strpos((string) $urlDasar, '?') === false) ? '?' : '&amp;';
        $x = htmlspecialchars((string) $urlDasar, ENT_QUOTES, 'UTF-8');
        $btn = 'h-9 px-3 rounded-xl text-[11px] font-extrabold inline-flex items-center gap-1.5 transition border';
        $html  = '<div class="flex flex-wrap items-center gap-2">';
        $html .= '<span class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold">' . e($label) . ':</span>';
        $html .= '<a href="' . $x . $glue . 'format=pdf" class="' . $btn . ' bg-rose-500/10 border-rose-400/30 text-rose-700 hover:bg-rose-500/25"><i data-lucide="file-down" class="w-3.5 h-3.5"></i> PDF</a>';
        $html .= '<a href="' . $x . $glue . 'format=word" class="' . $btn . ' bg-sky-500/10 border-sky-400/30 text-sky-700 hover:bg-sky-500/25"><i data-lucide="file-text" class="w-3.5 h-3.5"></i> Word</a>';
        $html .= '<a href="' . $x . $glue . 'format=excel" class="' . $btn . ' bg-emerald-500/10 border-emerald-400/30 text-emerald-700 hover:bg-emerald-500/25"><i data-lucide="table" class="w-3.5 h-3.5"></i> Excel</a>';
        $html .= '</div>';
        echo $html;
    }
}
