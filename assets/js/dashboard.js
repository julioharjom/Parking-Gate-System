/**
 * KTM-Gate — Dashboard JS: chart aktivitas per jam (canvas murni), polling
 * real-time, kontrol palang manual, pembaruan status perangkat & tabel.
 */
(function () {
  'use strict';
  const ktm = window.ktm;
  if (!ktm) return;
  const svg = ktm.svg;
  const esc = ktm.escapeHtml;

  /* ============ CHART BATANG (canvas, tanpa library) ============ */
  const canvas = document.getElementById('chartAkses');
  let dataChart = [];

  function warnaCss(varNama) {
    return getComputedStyle(document.documentElement).getPropertyValue(varNama).trim();
  }

  function bulatAtas(ctx, x, y, w, h, r) {
    r = Math.min(r, w / 2, h);
    ctx.beginPath();
    ctx.moveTo(x, y + h);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.lineTo(x + w - r, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + r);
    ctx.lineTo(x + w, y + h);
    ctx.closePath();
  }

  function gambarChart() {
    if (!canvas || !dataChart.length) return;
    const dpr = window.devicePixelRatio || 1;
    const w = canvas.clientWidth || 600;
    const h = canvas.clientHeight || 240;
    canvas.width = Math.round(w * dpr);
    canvas.height = Math.round(h * dpr);
    const ctx = canvas.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, w, h);

    const padKiri = 36, padBawah = 24, padAtas = 14, padKanan = 8;
    const lebarPlot = w - padKiri - padKanan;
    const tinggiPlot = h - padAtas - padBawah;

    const nilai = dataChart.map(d => (d.berhasil || 0) + (d.ditolak || 0));
    const maks = Math.max(4, Math.max.apply(null, nilai));
    const langkahMaks = Math.max(1, Math.ceil(maks / 4));
    const batasAtas = langkahMaks * 4;

    const teks = warnaCss('--text-faint');
    const garis = warnaCss('--border-soft');
    const cBer = warnaCss('--success');
    const cTol = warnaCss('--danger');
    const cLabel = warnaCss('--text-soft');

    ctx.font = '10px system-ui, sans-serif';
    ctx.strokeStyle = garis;

    // garis sumbu + label Y
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    for (let i = 0; i <= 4; i++) {
      const y = padAtas + tinggiPlot - (tinggiPlot * i / 4);
      ctx.globalAlpha = i === 0 ? 0.9 : 0.35;
      ctx.beginPath();
      ctx.moveTo(padKiri, Math.round(y) + 0.5);
      ctx.lineTo(w - padKanan, Math.round(y) + 0.5);
      ctx.stroke();
      ctx.globalAlpha = 1;
      ctx.fillStyle = teks;
      ctx.fillText(String(langkahMaks * i), padKiri - 6, y);
    }

    // batang bertumpuk
    const n = dataChart.length;
    const slot = lebarPlot / n;
    const lebarBatang = Math.min(24, slot * 0.55);
    const yDasar = padAtas + tinggiPlot;

    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    dataChart.forEach(function (d, i) {
      const cx = padKiri + slot * i + slot / 2;
      const b = (d.berhasil || 0) * tinggiPlot / batasAtas;
      const t = (d.ditolak || 0) * tinggiPlot / batasAtas;
      const x = cx - lebarBatang / 2;

      if (d.berhasil > 0) {
        ctx.fillStyle = cBer;
        bulatAtas(ctx, x, yDasar - b, lebarBatang, b, 4);
        ctx.fill();
      }
      if (d.ditolak > 0) {
        ctx.fillStyle = cTol;
        bulatAtas(ctx, x, yDasar - b - t, lebarBatang, t, 4);
        ctx.fill();
      }
      if (i % 2 === 0 || n <= 8) {
        ctx.fillStyle = teks;
        ctx.fillText(d.jam, cx, yDasar + 6);
      }
    });

    // nilai total di atas batang
    ctx.fillStyle = cLabel;
    ctx.textBaseline = 'bottom';
    dataChart.forEach(function (d, i) {
      const total = (d.berhasil || 0) + (d.ditolak || 0);
      if (total <= 0) return;
      const cx = padKiri + slot * i + slot / 2;
      const yTop = yDasar - total * tinggiPlot / batasAtas;
      ctx.fillText(String(total), cx, yTop - 2);
    });
  }

  document.addEventListener('ktm:tema', gambarChart);
  window.addEventListener('resize', function () {
    clearTimeout(window.__rszChart);
    window.__rszChart = setTimeout(gambarChart, 150);
  });

  /* ============ RENDER STATISTIK ============ */
  function formatAngka(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }

  function kartuHtml(label, nilai, ikon, warna, tren, sub) {
    const naik = tren > 0, turun = tren < 0;
    const cls = naik ? 'naik' : (turun ? 'turun' : 'datar');
    const icn = naik ? 'trending_up' : (turun ? 'trending_down' : 'trending_flat');
    const labelSub = sub || ((naik || turun) ? Math.abs(tren).toFixed(1).replace('.', ',') + '% dari kemarin' : 'stabil vs kemarin');
    return '<div class="card stat-card">' +
      '<div class="stat-top"><span class="stat-ic ' + warna + '">' + svg(ikon) + '</span>' +
      '<span class="stat-label">' + esc(label) + '</span></div>' +
      '<div class="stat-val">' + formatAngka(nilai) + '</div>' +
      '<div class="stat-sub"><span class="tren ' + cls + '">' + svg(icn) +
      (tren === 0 ? '' : (naik ? '+' : '') + Math.abs(tren).toFixed(1).replace('.', ',') + '%') +
      '</span><span class="persen-chip">' + esc(labelSub) + '</span></div></div>';
  }

  function perbaruiStat(s) {
    const wadah = document.getElementById('statistik');
    if (!wadah || !s) return;
    wadah.innerHTML =
      kartuHtml('Total Akses Hari Ini', s.hari_ini.total, 'swap_vert', 'biru', s.persentase.total, '') +
      kartuHtml('Akses Berhasil', s.hari_ini.berhasil, 'check_circle', 'hijau', s.persentase.berhasil, formatAngka(s.hari_ini.berhasil) + ' akses diizinkan') +
      kartuHtml('Akses Ditolak', s.hari_ini.ditolak, 'cancel', 'merah', s.persentase.ditolak, formatAngka(s.hari_ini.ditolak) + ' akses ditolak') +
      kartuHtml('Kendaraan Terdeteksi', s.hari_ini.kendaraan, 'directions_car', 'oranye', s.persentase.kendaraan, 'unit unik hari ini');
  }

  /* ============ RENDER PERANGKAT / GERBANG / TABEL ============ */
  function perbaruiPerangkat(daftar) {
    const wadah = document.getElementById('statusPerangkat');
    if (!wadah || !daftar) return;
    const ikonDev = { rfid_reader: 'contactless', servo_palang: 'bolt', kamera: 'photo_camera', database: 'storage' };
    const labelMap = {
      online: 'Online', offline: 'Offline',
      terbuka: 'Terbuka', tertutup: 'Tertutup', siaga: 'Siaga', error: 'Error', nonaktif: 'Nonaktif'
    };
    wadah.innerHTML = daftar.map(function (d) {
      const baik = ['online', 'terbuka', 'siaga'].indexOf(d.status) >= 0;
      let label = labelMap[d.status] || d.status;
      if (d.status === 'online' && d.last_seen) label += ' · ' + d.last_seen;
      return '<div class="status-item" data-dev="' + esc(d.id) + '">' +
        '<span class="st-ic ' + (baik ? 'hijau' : 'merah') + '">' + svg(ikonDev[d.id] || 'memory') + '</span>' +
        '<span class="st-meta"><strong>' + esc(d.nama) + '</strong><small class="st-status">' + esc(label) + '</small></span></div>';
    }).join('');
  }

  const IKON_GERBANG = {
    buka: '<svg class="icon" viewBox="0 -960 960 960" fill="currentColor"><path d="M640-440H200v-80h440L440-720l56-56 240 240-240 240-56-56 200-200Z"/></svg>',
    tutup: '<svg class="icon" viewBox="0 -960 960 960" fill="currentColor"><path d="M440-240 200-480l240-240 56 56-200 200 200 200-56 56Z"/></svg>'
  };

  function perbaruiGerbang(g) {
    if (!g) return;
    const ind = document.getElementById('indikatorGerbang');
    const kond = document.getElementById('kondisiGerbang');
    if (!ind || !kond) return;
    const terbuka = g.status === 'terbuka';
    ind.classList.toggle('terbuka', terbuka);
    ind.innerHTML = IKON_GERBANG[terbuka ? 'buka' : 'tutup'];
    kond.textContent = terbuka ? 'Terbuka' : 'Tertutup';
    const mode = document.getElementById('modeValidasiBadge');
    if (mode) mode.textContent = g.mode === 'otomatis' ? 'Otomatis' : 'Manual';
  }

  function perbaruiTabel(daftar) {
    const tbody = document.getElementById('tbodyAktivitas');
    if (!tbody || !daftar) return;
    if (!daftar.length) {
      tbody.innerHTML = '<tr><td colspan="7"><div class="empty">' + svg('history') + '<strong>Belum ada aktivitas</strong><span>Aktivitas akses gerbang akan tampil di sini.</span></div></td></tr>';
      return;
    }
    tbody.innerHTML = daftar.map(function (l, i) {
      const metode = { kca_rfid: 'KCA (RFID)', kamera_qr: 'KCA (RFID)', manual: 'Manual' }[l.metode] || l.metode;
      const stCls = l.status === 'berhasil' ? 'badge-success' : 'badge-danger';
      const stIcn = l.status === 'berhasil' ? 'check_circle' : 'cancel';
      const mtdCls = l.metode === 'manual' ? 'badge-netral' : 'badge-rfid';
      const mtdIcn = l.metode === 'manual' ? 'person' : 'contactless';
      const dok = '<button type="button" class="btn-lampiran" data-detail="' + Number(l.id) + '" title="Tampilkan detail" aria-label="Tampilkan detail">' + svg('more_vert') + '</button>';
      return '<tr><td class="no">' + (i + 1) + '</td>' +
        '<td class="cell-waktu"><strong>' + esc(l.waktu_jam) + '</strong><br><small class="text-soft">' + esc(l.waktu_tgl) + '</small></td>' +
        '<td><span class="cell-utama"><strong>' + esc(l.nama) + '</strong></span></td>' +
        '<td>' + (l.nomor_polisi
          ? '<span class="cell-utama"><span class="pelat">' + esc(l.nomor_polisi) + '</span><small>' + esc(l.jenis_kendaraan || '—') + '</small></span>'
          : '<span class="text-soft">—</span>') + '</td>' +
        '<td><span class="badge ' + mtdCls + '">' + svg(mtdIcn) + esc(metode) + '</span></td>' +
        '<td><span class="badge ' + stCls + '">' + svg(stIcn) + esc(l.status_label) + '</span></td>' +
        '<td style="text-align:center">' + dok + '</td></tr>';
    }).join('');
  }

  function perbaruiLogPerangkat(daftar) {
    const wadah = document.getElementById('logPerangkat');
    if (!wadah || !daftar) return;
    wadah.innerHTML = daftar.map(function (g) {
      const cls = g.status === 'warning' ? 'badge-amber' : (g.status === 'error' ? 'badge-danger' : 'badge-success');
      return '<div style="display:flex;gap:10px;align-items:flex-start">' +
        '<span class="badge ' + cls + '">' + esc(g.waktu) + '</span>' +
        '<div><div>' + esc(g.aksi) + '</div><small class="text-soft" style="font-size:0.72rem">' + esc(g.aktor || '') + '</small></div></div>';
    }).join('') || '<span class="text-soft">Belum ada log.</span>';
  }

  /* ============ POLLING OVERVIEW ============ */
  let dataTerverakhir = '';

  async function segarkan() {
    try {
      const data = await ktm.apiGet('overview');
      if (!data.ok) return;
      /* render ULANG hanya bila data berubah — tanpa ini seluruh daftar
       * (pengguna/kendaraan/aktivitas) berkedip tiap 3 dtk walau tak ada
       * perubahan, sehingga terlihat seperti "looping". */
      const dataStr = JSON.stringify(data);
      if (dataStr === dataTerverakhir) return;
      dataTerverakhir = dataStr;
      perbaruiStat(data.stat);
      dataChart = data.chart || [];
      gambarChart();
      perbaruiPerangkat(data.perangkat);
      perbaruiGerbang(data.gerbang);
      perbaruiTabel(data.aktivitas);
      perbaruiLogPerangkat(data.gate_logs);
      const sys = document.getElementById('sysBadge');
      if (sys) {
        const semuanya = (data.perangkat || []).every(p => p.status !== 'offline');
        sys.textContent = semuanya ? 'Online' : 'Sebagian Offline';
        sys.className = 'badge ' + (semuanya ? 'badge-success' : 'badge-amber');
      }
    } catch (e) { /* koneksi sementara putus */ }
  }

  segarkan();
  setInterval(segarkan, (window.KTMGATE && window.KTMGATE.pollMs) || 3000);

  /* ============ KONTROL PALANG ============ */
  const btnBuka = document.getElementById('btnBukaPalang');
  const btnTutup = document.getElementById('btnTutupPalang');

  async function kirimPalang(cmd) {
    const btn = cmd === 'open' ? btnBuka : btnTutup;
    if (btn) btn.disabled = true;
    try {
      const r = await ktm.apiPost('gate', { cmd: cmd });
      if (r.ok) {
        const espOffline = r.esp32 && r.esp32 !== 'online';
        if (espOffline) {
          // jangan buat operator mengira servo sudah bergerak padahal modul mati
          ktm.toast('Perintah tersimpan, tapi ESP32 offline — servo belum bergerak.', 'warning', 4500);
        } else {
          ktm.toast(r.pesan, cmd === 'open' ? 'sukses' : 'info');
        }
        ktm.beep(cmd === 'open');
        segarkan();
      } else {
        ktm.toast(r.pesan || 'Perintah gagal dikirim.', 'error');
      }
    } catch (e) {
      ktm.toast('Tidak dapat menghubungi server.', 'error');
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  if (btnBuka) btnBuka.addEventListener('click', function () { kirimPalang('open'); });
  if (btnTutup) btnTutup.addEventListener('click', function () { kirimPalang('close'); });
})();
