/* ============================================================
 * E-SARPRAS v3 - assets/tabel.js
 * Mesin "DataTables" ringan (vanilla JS, tanpa jQuery) untuk
 * SEMUA tabel data di panel admin:
 *   - Pencarian instan (semua kolom)
 *   - Sorting per kolom (klik judul kolom: naik / turun / netral)
 *   - PAGINATION dengan tampilan menarik (kaca glossy)
 *   - FILTER JUMLAH DATA PER HALAMAN (10 / 25 / 50 / 100 / Semua)
 *   - Info "Menampilkan 1-10 dari 87 data"
 *
 * Pemakaian (setelah tabel ter-render):
 *   initTabel({ tabel: '#tabel-barang', cari: '#cari-barang',
 *               kolomNoSort: [4] });
 *
 *   tabel      : selector <table> (wajib)
 *   cari       : selector input pencarian (opsional; dibuat
 *                otomatis di footer bila tidak diberikan)
 *   kolomNoSort: indeks kolom yang tidak bisa disort (opsional)
 *   perHalaman : pilihan jumlah baris per halaman (opsional)
 *   awal       : nilai awal per halaman (opsional, default 10)
 *   kosong     : teks saat tidak ada data cocok (opsional)
 * ============================================================ */
(function () {
  'use strict';

  /* ---------- CSS pagination & footer (ditempel sekali) ---------- */
  var CSS =
    '.ta-footer{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;' +
      'margin-top:14px;padding:10px 14px;border-radius:14px;border:1px solid rgba(226,232,240,.9);' +
      'background:rgba(255,255,255,.72);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px)}' +
    '.ta-kiri{display:flex;flex-wrap:wrap;align-items:center;gap:10px;min-width:0}' +
    '.ta-info{font-size:11px;font-weight:600;color:#64748b;white-space:nowrap}' +
    '.ta-label{font-size:10px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#94a3b8}' +
    '.ta-select{height:34px;padding:0 26px 0 12px;border-radius:10px;border:1px solid #cbd5e1;' +
      'background:rgba(255,255,255,.92) url("data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'10\' height=\'6\' viewBox=\'0 0 10 6\'><path d=\'M1 1l4 4 4-4\' stroke=\'%2364748b\' stroke-opacity=\'.9\' stroke-width=\'1.6\' fill=\'none\' stroke-linecap=\'round\'/></svg>") no-repeat right 10px center;' +
      'color:#1e293b;font-size:12px;font-weight:700;appearance:none;-webkit-appearance:none;cursor:pointer}' +
    '.ta-select:focus{outline:none;border-color:rgba(129,140,248,.8)}' +
    '.ta-select option{color:#1e293b;background:#fff}' +
    '.ta-cari{height:34px;width:150px;padding:0 12px;border-radius:10px;border:1px solid #cbd5e1;' +
      'background:rgba(255,255,255,.92);color:#1e293b;font-size:12px}' +
    '.ta-cari::placeholder{color:#94a3b8}' +
    '.ta-pagination{display:flex;align-items:center;gap:6px;flex-wrap:wrap}' +
    '.ta-btn{min-width:34px;height:34px;padding:0 8px;border-radius:10px;border:1px solid #e2e8f0;' +
      'background:rgba(255,255,255,.85);color:#475569;font-size:12px;font-weight:800;' +
      'cursor:pointer;transition:all .18s ease;display:inline-flex;align-items:center;justify-content:center}' +
    '.ta-btn:hover:not(:disabled):not(.ta-nonaktif){color:#1e293b;background:#f1f5f9;transform:translateY(-1px)}' +
    '.ta-btn.aktif{color:#fff;border-color:rgba(255,255,255,.35);' +
      'background:linear-gradient(180deg,rgba(255,255,255,.30) 0%,rgba(255,255,255,0) 45%),linear-gradient(180deg,#8b7cf8,#6355ee);' +
      'box-shadow:inset 0 1px 0 rgba(255,255,255,.45),0 8px 22px -6px rgba(99,102,241,.45)}' +
    '.ta-btn:disabled,.ta-btn.ta-nonaktif{opacity:.35;cursor:not-allowed}' +
    '.ta-ellipsis{min-width:24px;text-align:center;color:#94a3b8;font-weight:800;font-size:12px}' +
    'th.ta-sort{cursor:pointer;user-select:none;white-space:nowrap}' +
    'th.ta-sort:hover{color:#0f172a !important}' +
    '.ta-arrow{display:inline-block;margin-left:5px;font-size:9px;opacity:.45;transition:opacity .15s ease}' +
    'th.ta-sort:hover .ta-arrow{opacity:.9}' +
    'th.ta-asc .ta-arrow,th.ta-desc .ta-arrow{opacity:1;color:#6355ee}' +
    '.ta-zebra{background:rgba(148,163,184,.07)}';

  var CSS_TERPASANG = false;
  function pasangCss() {
    if (CSS_TERPASANG) return;
    var style = document.createElement('style');
    style.textContent = CSS;
    document.head.appendChild(style);
    CSS_TERPASANG = true;
  }

  /* ---------- Util ---------- */
  function debounce(fn, tunggu) {
    var t = null;
    return function () {
      var args = arguments, ctx = this;
      clearTimeout(t);
      t = setTimeout(function () { fn.apply(ctx, args); }, tunggu);
    };
  }

  /* Nilai sortir: data-nilai pada <td> bila ada, selain itu teks sel */
  function nilaiSel(td) {
    if (td.dataset && td.dataset.nilai !== undefined && td.dataset.nilai !== '') { return td.dataset.nilai; }
    return (td.textContent || '').trim();
  }

  var RE_TANGGAL = /^\d{1,2}-\d{1,2}-\d{4}( \d{1,2}:\d{2}(:\d{2})?)?$/;
  function nilaiSortir(teks) {
    var s = (teks || '').trim();
    if (s === '' || s === '-') return { t: 'kosong', v: 0 };
    if (RE_TANGGAL.test(s)) {
      var bagian = s.split(' ');
      var d = bagian[0].split('-');
      var jam = (bagian[1] || '00:00:00').split(':');
      var ms = new Date(+d[2], +d[1] - 1, +d[0], +(jam[0] || 0), +(jam[1] || 0), +(jam[2] || 0)).getTime();
      return { t: 'angka', v: ms };
    }
    var angka = s.replace(/\s/g, '').replace(/\./g, '').replace(',', '.');
    if (/^-?\d+(\.\d+)?$/.test(angka)) return { t: 'angka', v: parseFloat(angka) };
    return { t: 'teks', v: s.toLowerCase() };
  }

  function bandingkan(a, b, naik) {
    var va = nilaiSortir(a), vb = nilaiSortir(b);
    if (va.t === 'kosong' && vb.t === 'kosong') return 0;
    if (va.t === 'kosong') return 1;            // kosong selalu paling bawah
    if (vb.t === 'kosong') return -1;
    if (va.t === 'angka' && vb.t === 'angka') return naik ? va.v - vb.v : vb.v - va.v;
    var hasil = String(va.v).localeCompare(String(vb.v), 'id', { numeric: true });
    return naik ? hasil : -hasil;
  }

  /* Nomor halaman yang ditampilkan: 1, di sekitar aktif, dan terakhir */
  function daftarHalaman(aktif, total) {
    var hasil = [];
    if (total <= 7) {
      for (var i = 1; i <= total; i++) hasil.push(i);
      return hasil;
    }
    hasil.push(1);
    var awal = Math.max(2, aktif - 1), akhir = Math.min(total - 1, aktif + 1);
    if (awal > 2) hasil.push('...');
    for (var j = awal; j <= akhir; j++) hasil.push(j);
    if (akhir < total - 1) hasil.push('...');
    hasil.push(total);
    return hasil;
  }

  /* ============================================================
   * initTabel - pasang fitur pada satu tabel
   * ============================================================ */
  function initTabel(opt) {
    var tabel = typeof opt.tabel === 'string' ? document.querySelector(opt.tabel) : opt.tabel;
    if (!tabel || !tabel.tBodies.length) return null;

    pasangCss();

    var tbody     = tabel.tBodies[0];
    var kolomNoSort = opt.kolomNoSort || [];
    var pilihan     = opt.perHalaman || [10, 25, 50, 100, 0];
    var perHalaman  = opt.awal || pilihan[0];
    var teksKosong  = opt.kosong || 'Tidak ada data yang cocok.';

    var semuaBaris = Array.prototype.slice.call(tbody.rows);
    var barisKosong = tbody.querySelector('.ta-baris-kosong'); // baris "belum ada data" dari PHP (opsional)

    var state = { cari: '', halaman: 1, sortKolom: -1, sortNaik: true };

    /* ---------- Footer: info + pilih per halaman + pagination ---------- */
    var footer = document.createElement('div');
    footer.className = 'ta-footer';
    footer.innerHTML =
      '<div class="ta-kiri">' +
        (opt.cari ? '' : '<input type="text" class="ta-cari" placeholder="Cari..." />') +
        '<span class="ta-label">Tampilkan</span>' +
        '<select class="ta-select" title="Jumlah data per halaman">' +
          pilihan.map(function (n) {
            var label = (n === 0) ? 'Semua' : n;
            var terpilih = (n === perHalaman) ? ' selected' : '';
            return '<option value="' + n + '"' + terpilih + '>' + label + '</option>';
          }).join('') +
        '</select>' +
        '<span class="ta-info">-</span>' +
      '</div>' +
      '<div class="ta-pagination"></div>';
    tabel.parentNode.insertBefore(footer, tabel.nextSibling);

    var elInfo       = footer.querySelector('.ta-info');
    var elPilih      = footer.querySelector('.ta-select');
    var elPagination = footer.querySelector('.ta-pagination');
    var elCariBuat   = footer.querySelector('.ta-cari');

    /* ---------- Input pencarian ---------- */
    var inputCari = opt.cari ? document.querySelector(opt.cari) : elCariBuat;
    if (inputCari) {
      inputCari.addEventListener('input', debounce(function () {
        state.cari = inputCari.value.trim().toLowerCase();
        state.halaman = 1;
        render();
      }, 160));
    }

    elPilih.addEventListener('change', function () {
      perHalaman = parseInt(this.value, 10); // 0 = semua
      state.halaman = 1;
      render();
    });

    /* ---------- Ikon sort pada header ---------- */
    var ths = Array.prototype.slice.call(tabel.querySelectorAll('thead th'));
    ths.forEach(function (th, idx) {
      if (kolomNoSort.indexOf(idx) !== -1) return;
      th.classList.add('ta-sort');
      var panah = document.createElement('span');
      panah.className = 'ta-arrow';
      panah.textContent = '⇅';
      th.appendChild(panah);
      th.addEventListener('click', function () {
        if (state.sortKolom === idx) {
          if (state.sortNaik) { state.sortNaik = false; }
          else { state.sortKolom = -1; } // klik ketiga: netral (urutan asli)
        } else {
          state.sortKolom = idx;
          state.sortNaik = true;
        }
        render();
      });
    });

    /* ---------- Render ---------- */
    function cocokCari(tr) {
      if (state.cari === '') return true;
      return tr.textContent.toLowerCase().indexOf(state.cari) !== -1;
    }

    function render() {
      var terfilter = semuaBaris.filter(cocokCari);

      /* Sorting */
      if (state.sortKolom >= 0) {
        terfilter.sort(function (a, b) {
          var tda = a.cells[state.sortKolom], tdb = b.cells[state.sortKolom];
          if (!tda || !tdb) return 0;
          return bandingkan(nilaiSel(tda), nilaiSel(tdb), state.sortNaik);
        });
      }

      /* Baris kosong "belum ada data" */
      if (barisKosong) {
        if (semuaBaris.length === 0) {
          barisKosong.style.display = '';
          perbaruiInfo(0, 0, 0);
          elPagination.innerHTML = '';
          return;
        }
        barisKosong.style.display = 'none';
      }

      /* Baris "tidak ada yang cocok" saat pencarian gagal */
      var kosongCari = tbody.querySelector('.ta-baris-cari-kosong');
      if (terfilter.length === 0 && semuaBaris.length > 0) {
        if (!kosongCari) {
          kosongCari = document.createElement('tr');
          kosongCari.className = 'ta-baris-cari-kosong';
          var td = document.createElement('td');
          td.colSpan = tabel.rows[0] ? tabel.rows[0].cells.length : 5;
          td.style.cssText = 'text-align:center;padding:28px 10px;color:#64748b;font-size:13px;';
          td.textContent = teksKosong;
          kosongCari.appendChild(td);
          tbody.appendChild(kosongCari);
        }
        kosongCari.style.display = '';
      } else if (kosongCari) {
        kosongCari.style.display = 'none';
      }

      /* Pagination */
      var total   = terfilter.length;
      var jumlahHlm = perHalaman === 0 ? 1 : Math.max(1, Math.ceil(total / perHalaman));
      if (state.halaman > jumlahHlm) state.halaman = jumlahHlm;
      if (state.halaman < 1) state.halaman = 1;
      var mulai = perHalaman === 0 ? 0 : (state.halaman - 1) * perHalaman;
      var akhir = perHalaman === 0 ? total : Math.min(mulai + perHalaman, total);

      /* Tempel ulang sesuai urutan ter-sort (menjaga listener/form di dalam baris) */
      terfilter.forEach(function (tr) { tbody.appendChild(tr); });

      /* Sembunyikan semua lalu tampilkan sesuai halaman */
      semuaBaris.forEach(function (tr) { tr.style.display = 'none'; });
      var tampil = terfilter.slice(mulai, akhir);

      tampil.forEach(function (tr, i) {
        tr.style.display = '';
        tr.classList.toggle('ta-zebra', i % 2 === 1);
      });

      perbaruiInfo(mulai, akhir, total);
      perbaruiSortHeader();
      gambarPagination(jumlahHlm);
    }

    function perbaruiInfo(mulai, akhir, total) {
      var totalSemua = semuaBaris.length;
      if (total === 0) {
        elInfo.textContent = 'Menampilkan 0 dari ' + totalSemua + ' data';
        return;
      }
      var teks = 'Menampilkan ' + (mulai + 1) + '\u2013' + akhir + ' dari ' + total + ' data';
      if (state.cari !== '' && total !== totalSemua) {
        teks += ' (difilter dari ' + totalSemua + ')';
      }
      elInfo.textContent = teks;
    }

    function perbaruiSortHeader() {
      ths.forEach(function (th, idx) {
        th.classList.remove('ta-asc', 'ta-desc');
        var panah = th.querySelector('.ta-arrow');
        if (!panah) return;
        if (idx === state.sortKolom) {
          panah.textContent = state.sortNaik ? '▲' : '▼';
          th.classList.add(state.sortNaik ? 'ta-asc' : 'ta-desc');
        } else {
          panah.textContent = '⇅';
        }
      });
    }

    function gambarPagination(jumlahHlm) {
      elPagination.innerHTML = '';
      if (jumlahHlm <= 1) { return; }

      function tombol(label, hal, klasTambahan, mati) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'ta-btn' + (klasTambahan ? ' ' + klasTambahan : '');
        b.innerHTML = label;
        if (mati) { b.disabled = true; }
        else {
          b.addEventListener('click', function () {
            state.halaman = hal;
            render();
            var kotak = tabel.closest('.glass') || tabel;
            kotak.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          });
        }
        elPagination.appendChild(b);
      }

      tombol('«', 1, '', state.halaman === 1);
      tombol('‹', state.halaman - 1, '', state.halaman === 1);

      daftarHalaman(state.halaman, jumlahHlm).forEach(function (n) {
        if (n === '...') {
          var sp = document.createElement('span');
          sp.className = 'ta-ellipsis';
          sp.textContent = '...';
          elPagination.appendChild(sp);
        } else {
          tombol(String(n), n, n === state.halaman ? 'aktif' : '', false);
        }
      });

      tombol('›', state.halaman + 1, '', state.halaman === jumlahHlm);
      tombol('»', jumlahHlm, '', state.halaman === jumlahHlm);
    }

    render();

    /* Kembalikan kontrol (mis. untuk refresh setelah data berubah) */
    return {
      segarkan: function () {
        semuaBaris = Array.prototype.slice.call(tbody.rows);
        barisKosong = tbody.querySelector('.ta-baris-kosong');
        state.halaman = 1;
        render();
      }
    };
  }

  window.initTabel = initTabel;
})();
