/**
 * KTM-Gate — Live Monitoring JS.
 *
 * - Kamera laptop via getUserMedia (dengan pilihan perangkat).
 * - Pemindaian QR kartu KCA: BarcodeDetector native (Chrome/Edge) bila ada,
 *   fallback ke jsQR (murni JS, offline).
 * - Hasil scan → POST api/web.php aksi=scan → validasi + buka palang (ESP32).
 * - KAMERA = VALIDASI FOTO, bukan metode akses: tiap kartu di-tap (RFID) kamera
 *   langsung memotret pengguna & foto dilampirkan ke riwayat akses.
 * - Polling log akses & status gerbang tiap 3 detik.
 */
(function () {
  'use strict';
  const ktm = window.ktm;
  if (!ktm) return;
  const svg = ktm.svg;
  const esc = ktm.escapeHtml;

  const video       = document.getElementById('videoKamera');
  const kanvas      = document.getElementById('kanvasScan');
  const videoOff    = document.getElementById('videoOff');
  const scanFrame   = document.getElementById('scanFrame');
  const hasilOv     = document.getElementById('hasilOverlay');
  const btnKamera   = document.getElementById('btnKamera');
  const btnStop     = document.getElementById('btnStopKamera');
  const pilihKamera = document.getElementById('pilihKamera');
  const swScan      = document.getElementById('swScan');
  const pilihArah   = document.getElementById('pilihArah');
  const formManual  = document.getElementById('formManual');
  const inputUid    = document.getElementById('inputUid');
  const daftarLog   = document.getElementById('daftarLog');

  let stream = null;
  let loopId = null;
  let detector = null;           // BarcodeDetector bila tersedia
  let pakaiJsQR = false;
  let scanTerakhir = { uid: '', waktu: 0 };   // debounk kartu sama
  let kameraAktif = false;
  let ctx = kanvas ? kanvas.getContext('2d', { willReadFrequently: true }) : null;

  /* ================== KAMERA ================== */

  async function aktifkanKamera(deviceId) {
    try {
      const konst = {
        audio: false,
        video: deviceId
          ? { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }
          : { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } }
      };
      stream = await navigator.mediaDevices.getUserMedia(konst);
      if (video) {
        video.srcObject = stream;
        await video.play().catch(function () {});
      }
      kameraAktif = true;
      videoOff.hidden = true;
      if (btnKamera) btnKamera.hidden = true;
      if (btnStop) btnStop.hidden = false;
      if (scanFrame) scanFrame.hidden = !(swScan && swScan.checked);

      siapkanDetector();
      mulaiLoop();
      daftarPerangkatKamera();
      kirimStatusKamera(true);
    } catch (err) {
      let pesan = 'Kamera tidak dapat diakses: ' + (err && err.name ? err.name : 'galat');
      if (err && (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError')) {
        pesan = 'Izin kamera ditolak. Izinkan akses kamera pada ikon di address bar, lalu coba lagi.';
      } else if (err && err.name === 'NotFoundError') {
        pesan = 'Tidak ada kamera yang terdeteksi pada perangkat ini.';
      } else if (location.protocol !== 'https:' && !/^(localhost|127\.0\.0\.1|\[::1\])$/.test(location.hostname)) {
        pesan += ' — getUserMedia hanya tersedia di HTTPS atau localhost.';
      }
      ktm.toast(pesan, 'error', 6500);
    }
  }

  function matikanKamera() {
    if (loopId) { cancelAnimationFrame(loopId); loopId = null; }
    if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; }
    if (video) video.srcObject = null;
    kameraAktif = false;
    videoOff.hidden = false;
    if (scanFrame) scanFrame.hidden = true;
    if (btnKamera) btnKamera.hidden = false;
    if (btnStop) btnStop.hidden = true;
    kirimStatusKamera(false);
  }

  async function daftarPerangkatKamera() {
    if (!pilihKamera || !navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    try {
      const devs = await navigator.mediaDevices.enumerateDevices();
      const cams = devs.filter(d => d.kind === 'videoinput');
      const kini = pilihKamera.value;
      pilihKamera.innerHTML = '<option value="">Kamera default</option>' +
        cams.map((c, i) => '<option value="' + esc(c.deviceId) + '">' + esc(c.label || ('Kamera ' + (i + 1))) + '</option>').join('');
      if (kini) pilihKamera.value = kini;
    } catch (e) { /* abaikan */ }
  }

  if (btnKamera) btnKamera.addEventListener('click', () => aktifkanKamera(pilihKamera ? pilihKamera.value : ''));
  if (btnStop) btnStop.addEventListener('click', matikanKamera);
  if (pilihKamera) pilihKamera.addEventListener('change', () => {
    if (kameraAktif) aktifkanKamera(pilihKamera.value);
  });
  if (swScan) swScan.addEventListener('change', () => {
    if (scanFrame) scanFrame.hidden = !swScan.checked;
  });

  /* heartbeat status kamera ke server (dashboard "Kamera (CCTV)" ikut hidup) */
  async function kirimStatusKamera(aktif) {
    try { await ktm.apiPost('kamera_status', { aktif: aktif ? 1 : 0 }); } catch (e) {}
  }
  setInterval(() => { if (kameraAktif) kirimStatusKamera(true); }, 10000);
  window.addEventListener('beforeunload', () => { if (stream) stream.getTracks().forEach(t => t.stop()); });

  /* ================== DETEKSI QR ================== */

  function siapkanDetector() {
    detector = null;
    pakaiJsQR = false;
    if ('BarcodeDetector' in window) {
      try {
        const formatDidukung = window.BarcodeDetector.getSupportedFormats
          ? (window.BarcodeDetector.getSupportedFormats() || [])
          : ['qr_code'];
        const fmt = formatDidukung.indexOf('qr_code') >= 0 ? 'qr_code' : (formatDidukung[0] || 'qr_code');
        detector = new window.BarcodeDetector({ formats: [fmt] });
        return;
      } catch (e) { detector = null; }
    }
    pakaiJsQR = typeof window.jsQR === 'function';
  }

  function mulaiLoop() {
    if (loopId) cancelAnimationFrame(loopId);
    const jalankan = async () => {
      loopId = requestAnimationFrame(jalankan);
      if (!kameraAktif || !video || video.readyState < 2) return;
      if (!(swScan && swScan.checked)) return;
      try {
        if (detector) {
          const kode = await detector.detect(video);
          if (kode && kode.length) {
            prosesHasilScan(kode[0].rawValue);
          }
        } else if (pakaiJsQR && ctx) {
          // jsQR: ~15 fps cukup — kurangi beban dengan throttle waktu
          const sekarang = performance.now();
          if (!jalankan.la || sekarang - jalankan.la > 70) {
            jalankan.la = sekarang;
            const w = kanvas.width = Math.min(640, video.videoWidth || 640);
            const h = kanvas.height = Math.round(w * (video.videoHeight || 480) / (video.videoWidth || 640));
            ctx.drawImage(video, 0, 0, w, h);
            const data = ctx.getImageData(0, 0, w, h);
            const kode = window.jsQR(data.data, w, h, { inversionAttempts: 'dontInvert' });
            if (kode && kode.data) prosesHasilScan(kode.data);
          }
        }
      } catch (e) { /* diamkan */ }
    };
    loopId = requestAnimationFrame(jalankan);
  }

  /* ================== PROSES HASIL SCAN ================== */

  function prosesHasilScan(teks) {
    teks = (teks || '').trim();
    if (!teks) return;
    const uid = teks.toUpperCase();
    const kini = Date.now();
    // debounk: kartu yang sama dalam 5 detik diabaikan
    if (uid === scanTerakhir.uid && kini - scanTerakhir.waktu < 5000) return;
    scanTerakhir = { uid: uid, waktu: kini };
    kirimScan(uid);
  }

  async function kirimScan(uid, manual) {
    const arah = pilihArah ? pilihArah.value : 'masuk';
    const foto = tangkapFrame();
    try {
      const r = await ktm.apiPost('scan', { uid: uid, arah: arah, foto: foto, manual: manual ? 1 : 0 });
      if (!r.ok) {
        tampilkanHasil({ status: 'ditolak', nama: uid, alasan: r.pesan || 'Gagal memproses kartu.' });
        ktm.beep(false);
        return;
      }
      tampilkanHasil(r);
      ktm.beep(r.status === 'berhasil');
      if (r.status === 'berhasil' && arah === 'masuk' && r.buka) muatStatusGerbang();
      muatLog();
    } catch (e) {
      ktm.toast('Tidak dapat menghubungi server.', 'error');
    }
  }

  /** Ambil frame video sebagai dataURL (dokumentasi akses). */
  function tangkapFrame() {
    if (!kameraAktif || !video || !ctx || video.videoWidth === 0) return '';
    try {
      const w = 640;
      const h = Math.round(w * video.videoHeight / video.videoWidth);
      kanvas.width = w;
      kanvas.height = h;
      ctx.drawImage(video, 0, 0, w, h);
      return kanvas.toDataURL('image/jpeg', 0.72);
    } catch (e) { return ''; }
  }

  function tampilkanHasil(r) {
    if (!hasilOv) return;
    const berhasil = r.status === 'berhasil';
    hasilOv.classList.toggle('ditolak', !berhasil);
    const ikonEl = document.getElementById('hasilIkon');
    const nama = document.getElementById('hasilNama');
    const det = document.getElementById('hasilDetail');
    if (ikonEl) ikonEl.innerHTML = svg(berhasil ? 'check_circle' : 'cancel');
    if (nama) nama.textContent = (berhasil ? 'Akses Diizinkan — ' : 'Ditolak — ') + (r.nama || 'Tidak dikenal');
    if (det) {
      let t = [];
      if (r.nim_nip) t.push(r.nim_nip);
      if (r.peran) t.push(ucapan(r.peran));
      if (r.nomor_polisi) t.push(r.nomor_polisi);
      if (r.alasan) t.push(r.alasan);
      if (r.arah) t.push('arah: ' + r.arah);
      if (r.durasi_ms) t.push(r.durasi_ms + ' ms');
      det.innerHTML = esc(t.join(' · ')) + (r.nomor_polisi ? '' : '');
      if (r.nomor_polisi) {
        det.innerHTML = esc(t.filter(x => x !== r.nomor_polisi).join(' · ')) +
          ' <span class="pelat">' + esc(r.nomor_polisi) + '</span>';
      }
    }
    hasilOv.hidden = false;
    clearTimeout(tampilkanHasil._t);
    tampilkanHasil._t = setTimeout(() => { hasilOv.hidden = true; }, 6000);
  }

  function ucapan(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : s; }

  /* ---------- form manual ---------- */
  if (formManual) {
    formManual.addEventListener('submit', function (e) {
      e.preventDefault();
      const uid = (inputUid.value || '').trim().toUpperCase();
      if (!uid) { ktm.toast('Masukkan UID kartu terlebih dahulu.', 'warning'); return; }
      inputUid.value = '';
      kirimScan(uid, true);
    });
  }

  /* ================== FOTO OTOMATIS SAAT TAP KARTU (RFID) ================== */

  const fotoDiproses = new Set();
  let sedangFoto = false;

  async function pollFotoTertunda() {
    if (!kameraAktif || sedangFoto) return;
    sedangFoto = true;
    try {
      const r = await ktm.apiGet('foto_tertunda');
      if (!r.ok || !r.ids || !r.ids.length) return;
      for (const id of r.ids) {
        if (fotoDiproses.has(id)) continue;
        fotoDiproses.add(id);
        const foto = tangkapFrame();           // potret pengguna SEKARANG
        if (!foto) continue;
        const u = await ktm.apiPost('lampirkan_foto', { log_id: id, foto: foto });
        if (u.ok) muatLog();
      }
    } catch (e) { /* abaikan, coba lagi di siklus berikutnya */ }
    finally { sedangFoto = false; }
  }
  setInterval(pollFotoTertunda, 800);

  /* ================== LOG AKSES (polling) ================== */

  async function muatLog() {
    if (!daftarLog) return;
    try {
      const r = await ktm.apiGet('log', { limit: 8 });
      if (!r.ok) return;
      const hitung = document.getElementById('hitungLog');
      if (hitung) hitung.textContent = r.log.length + ' akses';
      daftarLog.innerHTML = r.log.map(function (l) {
        const ok = l.status === 'berhasil';
        return '<div style="display:flex;gap:10px;align-items:center;padding:9px 4px;border-bottom:1px solid var(--border-soft)">' +
          '<span class="badge ' + (ok ? 'badge-success' : 'badge-danger') + '">' + svg(ok ? 'check_circle' : 'cancel', 'kecil') + esc(l.status_label) + '</span>' +
          '<div style="min-width:0;flex:1">' +
            '<div style="font-size:0.84rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' + esc(l.nama) + '</div>' +
            '<div style="font-size:0.72rem;color:var(--text-faint)">' + esc(l.waktu) + (l.nomor_polisi ? ' · <span class="pelat">' + esc(l.nomor_polisi) + '</span>' : '') + '</div>' +
          '</div></div>';
      }).join('') || '<div class="empty" style="padding:18px 8px">' + svg('history') + '<span>Belum ada akses hari ini.</span></div>';
    } catch (e) {}
  }

  muatLog();
  setInterval(muatLog, (window.KTMGATE && window.KTMGATE.pollMs) || 3000);

  /* ================== STATUS GERBANG ================== */

  const IKON_GERBANG = {
    buka: '<svg class="icon" viewBox="0 -960 960 960" fill="currentColor"><path d="M640-440H200v-80h440L440-720l56-56 240 240-240 240-56-56 200-200Z"/></svg>',
    tutup: '<svg class="icon" viewBox="0 -960 960 960" fill="currentColor"><path d="M440-240 200-480l240-240 56 56-200 200 200 200-56 56Z"/></svg>'
  };

  async function muatStatusGerbang() {
    try {
      const r = await ktm.apiGet('overview');
      const ind = document.getElementById('indikatorGerbangM');
      const kond = document.getElementById('kondisiGerbangM');
      if (!r.ok || !ind || !kond) return;
      const terbuka = r.gerbang && r.gerbang.status === 'terbuka';
      ind.classList.toggle('terbuka', terbuka);
      ind.innerHTML = IKON_GERBANG[terbuka ? 'buka' : 'tutup'];
      kond.textContent = terbuka ? 'Terbuka' : 'Tertutup';
    } catch (e) {}
  }
  muatStatusGerbang();
  setInterval(muatStatusGerbang, 5000);

  /* kontrol palang di panel kanan */
  const btnBukaM = document.getElementById('btnBukaM');
  const btnTutupM = document.getElementById('btnTutupM');
  async function kirimPalang(cmd) {
    try {
      const r = await ktm.apiPost('gate', { cmd: cmd });
      if (r.ok) { ktm.beep(cmd === 'open'); muatStatusGerbang(); }
      else ktm.toast(r.pesan || 'Gagal.', 'error');
    } catch (e) { ktm.toast('Tidak dapat menghubungi server.', 'error'); }
  }
  if (btnBukaM) btnBukaM.addEventListener('click', () => kirimPalang('open'));
  if (btnTutupM) btnTutupM.addEventListener('click', () => kirimPalang('close'));

})();
