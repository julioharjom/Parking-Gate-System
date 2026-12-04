/**
 * KTM-Gate — JS inti: tema light/dark, jam, sidebar, toast, notifikasi, fetch.
 * Dimuat di semua halaman setelah layout.
 */
(function () {
  'use strict';

  const K = window.KTMGATE || { csrf: '', api: 'api/web.php', pollMs: 3000, user: {} };

  /* ============ TEMA (light / dark) ============ */
  const html = document.documentElement;

  function terapkanTema(t) {
    html.setAttribute('data-theme', t);
    localStorage.setItem('ktm-theme', t);
  }

  const btnTheme = document.getElementById('btnTheme');
  if (btnTheme) {
    btnTheme.addEventListener('click', function () {
      const sekarang = html.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
      terapkanTema(sekarang === 'light' ? 'dark' : 'light');
      document.dispatchEvent(new CustomEvent('ktm:tema', { detail: html.getAttribute('data-theme') }));
    });
  }

  /* ============ JAM ============ */
  const HARI = ['Minggu', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
  const BULAN = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

  function tik() {
    const d = new Date();
    const elT = document.getElementById('clockTime');
    const elD = document.getElementById('clockDate');
    if (elT) elT.textContent = d.toTimeString().slice(0, 8);
    if (elD) {
      elD.textContent = HARI[d.getDay()] + ', ' + d.getDate() + ' ' + BULAN[d.getMonth() + 1] + ' ' + d.getFullYear();
    }
    const st = document.getElementById('videoTimestamp');
    if (st) {
      st.textContent = pad2(d.getDate()) + '-' + pad2(d.getMonth() + 1) + '-' + d.getFullYear() + ' ' + d.toTimeString().slice(0, 8);
    }
  }
  function pad2(n) { return String(n).padStart(2, '0'); }
  tik();
  setInterval(tik, 1000);

  /* ============ SIDEBAR (mobile) ============ */
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const btnSidebar = document.getElementById('btnSidebar');

  function tutupSidebar() {
    sidebar && sidebar.classList.remove('terbuka');
    backdrop && backdrop.classList.remove('tampil');
  }
  if (btnSidebar && sidebar && backdrop) {
    btnSidebar.addEventListener('click', function () {
      sidebar.classList.toggle('terbuka');
      backdrop.classList.toggle('tampil');
    });
    backdrop.addEventListener('click', tutupSidebar);
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') tutupSidebar();
  });

  /* ============ IKON + TOAST ============ */
  const toastWrap = document.getElementById('toastWrap');

  function toast(pesan, tipe, ms) {
    if (!toastWrap) return;
    tipe = tipe || 'info';
    /* anti-spam: pesan sama tidak ditumpuk, maksimal 2 toast tampil */
    const ada = Array.prototype.slice.call(toastWrap.children);
    if (ada.some(function (t) { return t.dataset.pesan === pesan; })) return;
    while (ada.length >= 2) { ada.shift().remove(); }
    const ikon = { sukses: 'check_circle', error: 'cancel', warning: 'warning', info: 'info' }[tipe] || 'info';
    const el = document.createElement('div');
    el.className = 'toast toast-' + tipe;
    el.dataset.pesan = pesan;
    el.innerHTML = svg(ikon) + '<span>' + escapeHtml(pesan) + '</span>';
    toastWrap.appendChild(el);
    setTimeout(function () {
      el.classList.add('menghilang');
      setTimeout(function () { el.remove(); }, 300);
    }, ms || 3200);
  }

  /* escape + ikon util */
  function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* ikon SVG inline — peta dari assets/js/ikon.js (konsisten dgn server) */
  function svg(nama, cls) {
    const d = (window.KTM_IKON || {})[nama] || (window.KTM_IKON || {}).info;
    return '<svg class="icon ' + (cls || '') + '" viewBox="0 -960 960 960" fill="currentColor" aria-hidden="true"><path d="' + d + '"/></svg>';
  }

  /* ============ BEEP (WebAudio) ============ */
  let audioCtx = null;
  function beep(boleh) {
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      if (audioCtx.state === 'suspended') audioCtx.resume();
      const t = audioCtx.currentTime;
      const o = audioCtx.createOscillator();
      const g = audioCtx.createGain();
      o.connect(g); g.connect(audioCtx.destination);
      if (boleh) {
        o.frequency.setValueAtTime(880, t);
        o.frequency.setValueAtTime(1320, t + 0.12);
        g.gain.setValueAtTime(0.18, t);
        g.gain.exponentialRampToValueAtTime(0.001, t + 0.35);
        o.start(t); o.stop(t + 0.36);
      } else {
        o.type = 'square';
        o.frequency.setValueAtTime(220, t);
        g.gain.setValueAtTime(0.14, t);
        g.gain.setValueAtTime(0.0, t + 0.09);
        g.gain.setValueAtTime(0.14, t + 0.14);
        g.gain.setValueAtTime(0.0, t + 0.23);
        g.gain.setValueAtTime(0.14, t + 0.28);
        g.gain.setValueAtTime(0.0, t + 0.37);
        o.start(t); o.stop(t + 0.4);
      }
    } catch (e) { /* autoplay policy */ }
  }

  /* ============ FETCH HELPER ============ */
  async function apiPost(aksi, data) {
    const body = new URLSearchParams(data || {});
    body.set('aksi', aksi);
    body.set('csrf', K.csrf);
    const r = await fetch(K.api, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': K.csrf },
      body: body.toString(),
      credentials: 'same-origin'
    });
    if (!r.ok) throw new Error('HTTP ' + r.status);
    return r.json();
  }

  async function apiGet(aksi, params) {
    const u = new URL(K.api, location.href);
    u.searchParams.set('aksi', aksi);
    if (params) Object.entries(params).forEach(function (kv) { u.searchParams.set(kv[0], kv[1]); });
    const r = await fetch(u, { credentials: 'same-origin' });
    if (!r.ok) throw new Error('HTTP ' + r.status);
    return r.json();
  }

  /* ============ PANEL NOTIFIKASI + POLLING ============ */
  const btnNotif = document.getElementById('btnNotif');
  const notifPanel = document.getElementById('notifPanel');
  const notifDot = document.getElementById('notifDot');
  const notifBody = document.getElementById('notifBody');
  let notifTerakhir = null;

  if (btnNotif && notifPanel) {
    btnNotif.addEventListener('click', function (e) {
      e.stopPropagation();
      notifPanel.hidden = !notifPanel.hidden;
      if (!notifPanel.hidden) { notifDot.hidden = true; }
    });
    document.addEventListener('click', function (e) {
      if (!notifPanel.hidden && !notifPanel.contains(e.target) && e.target !== btnNotif) {
        notifPanel.hidden = true;
      }
    });
    const btnTutup = document.getElementById('btnNotifClose');
    btnTutup && btnTutup.addEventListener('click', function () { notifPanel.hidden = true; });
  }

  function renderNotif(daftar) {
    if (!notifBody) return;
    if (!daftar || !daftar.length) {
      notifBody.innerHTML = '<div class="notif-empty">' + svg('notifications', 'besar') +
        '<span>Belum ada notifikasi baru</span></div>';
      return;
    }
    notifBody.innerHTML = daftar.map(function (n) {
      const nama = n.tipe === 'ditolak' ? 'cancel' : (n.tipe === 'gangguan' ? 'warning' : 'check_circle');
      return '<div class="notif-item ' + escapeHtml(n.tipe) + '">' + svg(nama) +
        '<div><span>' + escapeHtml(n.pesan) + '</span><small>' + escapeHtml(n.waktu || '') + '</small></div></div>';
    }).join('');
  }

  let esp32Dipantau = document.getElementById('esp32MiniDot');
  let esp32Text = document.getElementById('esp32MiniText');

  async function pollNotifikasi() {
    try {
      const data = await apiGet('notifikasi', notifTerakhir !== null ? { setelah: notifTerakhir } : {});
      if (data && data.ok) {
        notifTerakhir = typeof data.terakhir === 'number' ? data.terakhir : notifTerakhir;
        renderNotif(data.daftar);
        const baru = data.daftar_baru || 0;
        if (baru > 0 && notifDot) {
          notifDot.hidden = false;
          /* tanpa pop-up: info akses baru cukup di titik merah & panel lonceng */
        }
        if (esp32Dipantau && data.esp32) {
          const on = data.esp32 === 'online';
          esp32Dipantau.classList.toggle('on', on);
          esp32Dipantau.classList.toggle('off', !on);
          if (esp32Text) esp32Text.textContent = 'ESP32 ' + (on ? 'Online' : 'Offline');
        }
      }
    } catch (e) { /* diam: koneksi terputus sementara */ }
  }

  pollNotifikasi();
  setInterval(pollNotifikasi, K.pollMs);


  /* ============ MODAL DETAIL AKSES (kolom Lampiran ⋮) ============ */
  const mdWrap = document.getElementById('modalDetail');
  const mdBody = document.getElementById('mdBody');

  function mdItem(ikon, label, nilaiHtml) {
    return '<div class="detail-item"><small>' + svg(ikon) + ' ' + label + '</small><div class="nilai">' + nilaiHtml + '</div></div>';
  }

  function tutupDetail() { if (mdWrap) mdWrap.hidden = true; }

  async function bukaDetail(id) {
    if (!mdWrap || !mdBody) return;
    mdBody.innerHTML = '<div class="notif-empty"><span>Memuat detail…</span></div>';
    document.getElementById('mdStatus').innerHTML = '';
    mdWrap.hidden = false;
    try {
      const r = await apiGet('detail', { id: id });
      if (!r.ok) { mdBody.innerHTML = '<div class="notif-empty"><span>' + escapeHtml(r.pesan || 'Gagal memuat.') + '</span></div>'; return; }
      const d = r.detail;
      const ok = d.status === 'berhasil';
      document.getElementById('mdJudul').textContent = 'Detail Akses · ' + d.nomor;
      document.getElementById('mdStatus').innerHTML =
        '<span class="badge ' + (ok ? 'badge-success' : 'badge-danger') + '">' + svg(ok ? 'check_circle' : 'cancel') + escapeHtml(d.status_label) + '</span>';
      document.getElementById('mdLengkap').href = 'riwayat.php?detail=' + d.id;
      document.getElementById('mdBukti').href = 'bukti.php?log=' + d.id;

      const foto = d.foto_url
        ? '<a href="' + escapeHtml(d.foto_url) + '" target="_blank" title="Buka foto ukuran penuh"><img class="detail-foto" src="' + escapeHtml(d.foto_url) + '" alt="Foto validasi"></a>'
        : '<div class="detail-foto kosong">' + svg('image') + '<strong>Tanpa foto validasi</strong><span>Kamera tidak aktif saat kartu di-tap.</span></div>';
      const pelat = d.nomor_polisi ? '<span class="pelat">' + escapeHtml(d.nomor_polisi) + '</span>' : '—';

      mdBody.innerHTML =
        '<div class="detail-foto-wrap">' + foto + '</div>' +
        '<div class="detail-grid">' +
          mdItem('person', 'Nama', escapeHtml(d.nama)) +
          mdItem('badge', 'NIM / NIP', escapeHtml(d.nim_nip)) +
          mdItem('group', 'Peran', escapeHtml(d.peran)) +
          mdItem('contactless', 'UID Kartu', '<span class="mono">' + escapeHtml(d.uid_kartu) + '</span>') +
          mdItem('credit_card', 'Status Kartu', escapeHtml(d.status_kartu)) +
          mdItem('schedule', 'Waktu Akses', escapeHtml(d.waktu)) +
          mdItem('directions_car', 'Nomor Polisi', pelat) +
          mdItem('tune', 'Jenis Kendaraan', escapeHtml(d.jenis)) +
          mdItem('contactless', 'Metode Akses', escapeHtml(d.metode)) +
          mdItem('swap_vert', 'Arah', escapeHtml(d.arah)) +
          mdItem('timer', 'Durasi Validasi', escapeHtml(d.durasi)) +
          mdItem('bolt', 'Sumber', escapeHtml(d.sumber)) +
          mdItem('info', 'Alasan / Keterangan', escapeHtml(d.alasan)) +
        '</div>';
    } catch (e) {
      mdBody.innerHTML = '<div class="notif-empty"><span>Tidak dapat menghubungi server.</span></div>';
    }
  }

  document.addEventListener('click', function (e) {
    const tombol = e.target.closest && e.target.closest('[data-detail]');
    if (tombol) { e.preventDefault(); bukaDetail(tombol.getAttribute('data-detail')); return; }
    if (mdWrap && !mdWrap.hidden && (e.target === mdWrap || (e.target.closest && e.target.closest('#mdTutup')))) tutupDetail();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutupDetail(); });

  /* ============ EKSPOR KE GLOBAL ============ */
  window.ktm = {
    toast: toast,
    beep: beep,
    apiPost: apiPost,
    apiGet: apiGet,
    escapeHtml: escapeHtml,
    svg: svg
  };
})();
