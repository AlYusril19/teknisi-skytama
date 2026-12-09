'use strict';


document.addEventListener('DOMContentLoaded', function () {
  // Elemen-elemen penting
  const accountUserImage = document.getElementById('uploadedAvatar');
  const fileInput = document.querySelector('.account-file-input');
  const resetFileInput = document.querySelector('.account-image-reset');
  const cropContainer = document.getElementById('cropContainer');
  const cropModal = document.getElementById('cropModal');
  const cropSaveBtn = document.getElementById('cropSaveBtn');
  const cropCancelBtn = document.getElementById('cropCancelBtn');

  // hanya halaman profil yang punya elemen ini; halaman lain dilewati (dulu memunculkan error JS di setiap halaman)
  if (!accountUserImage || !fileInput) return;

  let croppieInstance = null;
  const resetImage = accountUserImage.src;

  // Fungsi untuk membuka modal crop dan initialize Croppie
  function openCropper(imageUrl) {
    if (croppieInstance) {
      croppieInstance.destroy();
    }

    cropModal.style.display = 'block'; // Tampilkan modal crop

    croppieInstance = new Croppie(cropContainer, {
      viewport: { width: 200, height: 200, type: 'circle' }, // Crop lingkaran 1:1
      boundary: { width: 300, height: 300 },
      showZoomer: true,
      enableOrientation: true,
      enforceBoundary: true,
      url: imageUrl
    });
  }

  // Event saat file dipilih
  fileInput.onchange = () => {
    if (fileInput.files[0]) {
      const file = fileInput.files[0];
      const tempImageUrl = window.URL.createObjectURL(file);
      openCropper(tempImageUrl);
    }
  };

  // Tombol simpan crop dan upload: dikirim ke server web ini (bukan langsung ke API Gudang),
  // server mengompres ulang ke JPEG < 2 MB lalu meneruskannya ke Gudang.
  cropSaveBtn.onclick = () => {
    if (!croppieInstance) return;
    cropSaveBtn.disabled = true;

    croppieInstance.result({
      type: 'blob',
      size: { width: 600, height: 600 },
      format: 'jpeg',
      quality: 0.85,
      circle: false // hasil persegi; tampilan bulat diatur CSS
    }).then(blob => {
      accountUserImage.src = URL.createObjectURL(blob);
      cropModal.style.display = 'none';

      const formData = new FormData();
      formData.append('photo', blob, 'profil.jpg');
      const token = document.querySelector('#formUploadPhoto input[name="_token"]');

      return fetch(fileInput.dataset.url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.value : '' },
        body: formData,
        credentials: 'same-origin'
      }).then(async res => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
          const err = data.errors ? Object.values(data.errors).flat().join(' ') : '';
          throw new Error(err || data.message || ('Kode ' + res.status));
        }
        alert(data.message || 'Foto profil berhasil diperbarui!');
        setTimeout(() => { location.reload(); }, 300);
      });
    }).catch(e => {
      alert('Gagal mengunggah foto: ' + e.message);
      accountUserImage.src = resetImage; // foto lama tetap ditampilkan
      fileInput.value = '';
    }).finally(() => { cropSaveBtn.disabled = false; });
  };

  // Tombol batal crop
  cropCancelBtn.onclick = () => {
  cropModal.style.display = 'none';
  fileInput.value = '';
  };

  // Reset file input dan gambar asli
  if (resetFileInput) resetFileInput.onclick = () => {
  fileInput.value = '';
  accountUserImage.src = resetImage;
  };
});
