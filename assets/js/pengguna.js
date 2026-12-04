/**
 * KTM-Gate — Data Pengguna JS: modal tambah/edit, hapus, dan kartu QR.
 * QR digenerate lokal (assets/js/lib/qrcode.js) — offline.
 */
(function () {
  'use strict';

  const modalForm   = document.getElementById('modalForm');
  const modalQr     = document.getElementById('modalQr');
  const modalHapus  = document.getElementById('modalHapus');
  const btnTambah   = document.getElementById('btnTambah');

  function buka(modal) { if (modal) modal.hidden = false; }
  function tutup(modal) { if (modal) modal.hidden = true; }

  /* ============ FORM TAMBAH / EDIT ============ */
  function isiForm(d) {
    document.getElementById('fId').value         = d.id || 0;
    document.getElementById('fKendaraanId').value = d.kendaraanId || 0;
    document.getElementById('fNama').value       = d.nama || '';
    document.getElementById('fNim').value        = d.nim || '';
    document.getElementById('fPeran').value      = d.peran || 'mahasiswa';
    document.getElementById('fStatus').value     = d.status || 'aktif';
    document.getElementById('fUid').value        = d.uid || '';
    document.getElementById('fTelp').value       = d.telp || '';
    document.getElementById('fPelat').value      = d.pelat || '';
    document.getElementById('fJenis').value      = d.jenis || 'mobil';
    document.getElementById('judulModal').textContent = d.id ? 'Edit Pengguna & Kendaraan' : 'Tambah Pengguna & Kendaraan';
  }

  if (btnTambah) {
    btnTambah.addEventListener('click', function () {
      isiForm({});
      buka(modalForm);
      document.getElementById('fNama').focus();
    });
  }

  document.querySelectorAll('tbody tr[data-id]').forEach(function (tr) {
    const d = {
      id: parseInt(tr.dataset.id, 10) || 0,
      nama: tr.dataset.nama || '', nim: tr.dataset.nim || '',
      peran: tr.dataset.peran || 'mahasiswa', uid: tr.dataset.uid || '',
      status: tr.dataset.status || 'aktif', pelat: tr.dataset.pelat || '',
      jenis: tr.dataset.jenis || 'mobil', telp: tr.dataset.telp || '',
      kendaraanId: parseInt(tr.dataset.kendaraanId, 10) || 0,
    };

    const editBtn = tr.querySelector('.btn-edit');
    if (editBtn) editBtn.addEventListener('click', function () {
      isiForm(d);
      buka(modalForm);
    });

    const hapusBtn = tr.querySelector('.btn-hapus');
    if (hapusBtn) hapusBtn.addEventListener('click', function () {
      document.getElementById('hId').value = d.id;
      document.getElementById('hNama').textContent = d.nama + ' (' + (d.nim || '-') + ')';
      buka(modalHapus);
    });

    const qrBtn = tr.querySelector('.btn-qr');
    if (qrBtn) qrBtn.addEventListener('click', function () {
      buatQr(d.uid, d.nama, d.nim);
      buka(modalQr);
    });
  });

  /* tutup modal */
  const tutupForm  = document.getElementById('tutupForm');
  const batalForm  = document.getElementById('batalForm');
  const tutupQrB   = document.getElementById('tutupQr');
  const tutupQr2   = document.getElementById('tutupQr2');
  const batalHapus = document.getElementById('batalHapus');

  if (tutupForm) tutupForm.addEventListener('click', () => tutup(modalForm));
  if (batalForm) batalForm.addEventListener('click', () => tutup(modalForm));
  if (tutupQrB) tutupQrB.addEventListener('click', () => tutup(modalQr));
  if (tutupQr2) tutupQr2.addEventListener('click', () => tutup(modalQr));
  if (batalHapus) batalHapus.addEventListener('click', () => tutup(modalHapus));

  document.querySelectorAll('.modal-backdrop').forEach(function (mb) {
    mb.addEventListener('click', function (e) {
      if (e.target === mb) mb.hidden = true;
    });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') [modalForm, modalQr, modalHapus].forEach(m => tutup(m));
  });

  /* ============ AMBIL UID TERAKHIR DARI READER ============ */
  const btnAmbilUid = document.getElementById('btnAmbilUid');
  if (btnAmbilUid) {
    btnAmbilUid.addEventListener('click', async function () {
      const info = document.getElementById('infoAmbilUid');
      try {
        const r = await window.ktm.apiGet('last_uid');
        if (r.ok && r.uid) {
          document.getElementById('fUid').value = r.uid;
          if (info) info.textContent = 'Diambil: ' + r.uid + ' (' + (r.waktu || 'baru saja') + ')';
        } else {
          if (info) info.textContent = 'Belum ada kartu yang di-tap.';
        }
      } catch (e) {
        if (info) info.textContent = 'Gagal mengambil data reader.';
      }
    });
  }

  /* ============ QR KARTU ============ */
  function buatQr(uid, nama, nim) {
    const wadah = document.getElementById('qrKanvas');
    const elUid = document.getElementById('qrUid');
    const elNama = document.getElementById('qrNama');
    if (!wadah || !uid) return;
    wadah.innerHTML = '';
    try {
      const qr = qrcode(0, 'M');
      qr.addData(uid);
      qr.make();
      wadah.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 0, scalable: true });
      const svgEl = wadah.querySelector('svg');
      if (svgEl) { svgEl.style.width = '210px'; svgEl.style.height = '210px'; }
    } catch (e) {
      wadah.textContent = 'QR gagal dibuat: ' + e.message;
    }
    if (elUid) elUid.textContent = uid;
    if (elNama) elNama.textContent = nama + (nim ? ' · ' + nim : '');
  }
})();
