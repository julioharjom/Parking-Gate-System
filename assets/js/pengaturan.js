/**
 * KTM-Gate — Pengaturan JS: tab switching, uji koneksi ESP32, toggle mata password.
 */
(function () {
  'use strict';
  const ktm = window.ktm;
  if (!ktm) return;

  /* ============ TABS ============ */
  document.querySelectorAll('.tab[data-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const nama = btn.dataset.tab;
      document.querySelectorAll('.tab').forEach(t => t.classList.toggle('active', t === btn));
      document.querySelectorAll('.tab-panel').forEach(p => { p.hidden = p.dataset.panel !== nama; });
      history.replaceState(null, '', 'pengaturan.php?tab=' + nama);
    });
  });

  /* ============ UJI KONEKSI ESP32 ============ */
  const btnUji = document.getElementById('btnUjiEsp32');
  if (btnUji) {
    btnUji.addEventListener('click', async function () {
      btnUji.disabled = true;
      const asli = btnUji.innerHTML;
      btnUji.innerHTML = ktm.svg('sync') + ' Menguji…';
      try {
        const r = await ktm.apiPost('uji_esp32', {});
        ktm.toast(r.pesan || 'Selesai.', r.ping === true ? 'sukses' : 'warning', 6000);
        if (r.heartbeat) {
          const hb = document.getElementById('hbTerakhir');
          if (hb) hb.textContent = r.heartbeat;
        }
      } catch (e) {
        ktm.toast('Uji koneksi gagal dijalankan.', 'error');
      } finally {
        btnUji.disabled = false;
        btnUji.innerHTML = asli;
      }
    });
  }

  /* ============ MATA PASSWORD ============ */
  document.querySelectorAll('.btn-mata').forEach(function (b) {
    b.addEventListener('click', function () {
      const input = document.getElementById(b.dataset.target);
      if (!input) return;
      const tampil = input.type === 'password';
      input.type = tampil ? 'text' : 'password';
      b.innerHTML = ktm.svg(tampil ? 'visibility_off' : 'visibility');
    });
  });
})();
