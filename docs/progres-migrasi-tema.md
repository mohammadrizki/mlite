# Progres migrasi tema mLITE

## Tahap 1 · Tema admin

- Login dan verifikasi WhatsApp OTP, navigasi desktop dan seluler, menu akun, serta dashboard sudah memakai Tailwind CSS. Sidebar seluler dan menu akun menggunakan Preline UI.
- Sidebar memakai sumber menu dan pemeriksaan hak akses admin yang sudah ada. Akses cepat dan pencarian modul tetap tersedia. Tampilan dashboard menempatkan identitas instansi dan akses daftar modul di bagian atas, sementara gambar latar instansi dipakai pada login.
- CSS dan JavaScript dihasilkan ke `themes/admin/dist/` dan dilayani secara lokal. Tailwind memakai prefiks `tw:` dan tidak memuat Preflight. Bootstrap dan jQuery masih melayani interaksi modul lama, termasuk modal AJAX dan modal presensi.
- Build dan pemeriksaan HTTP di `mlite.test` berhasil untuk login, dashboard, daftar modul, Pasien, Kepegawaian, Laboratorium, Kelola Pemeriksaan, dan Pengaturan Cetak. Pengujian dengan data sementara juga berhasil menyimpan dan memfinalkan hasil lab serta menghasilkan PDF elektronik.
- Pengujian DOM memverifikasi sidebar seluler dapat dibuka dan ditutup dengan Escape, serta menu akun dapat dibuka dan ditutup.
- Pemeriksaan visual dan interaksi melalui browser desktop dan seluler masih perlu dilakukan. Akses browser pada sesi pengujian ini gagal tersambung.

### Build aset

Jalankan dari akar repositori setelah mengubah sumber tema atau template yang memakai utilitas Tailwind.

```sh
npm ci
npm run build:theme
```

Sertakan hasil build pada perubahan tema agar instalasi PHP dapat langsung melayani asetnya tanpa Node.js di server.

## Tahap 2 · Pasien, Kepegawaian, dan Laboratorium

- Daftar pasien, daftar dan formulir pegawai, daftar dan rincian pemeriksaan, rekap rujukan, serta Kelola Pemeriksaan memakai gaya bersama untuk tabel, formulir, tombol, dan modal. Kontrol periode dan tombol cetak dapat difokuskan dengan papan ketik.
- Halaman masuk Kepegawaian memakai kartu Tailwind. Kelola Pemeriksaan memakai Preline untuk tab Parameter & Laporan dan Tarif. Modal, kalender, dan DataTables masih memakai integrasi Bootstrap dan jQuery yang sama.
- Uji HTTP pada server lokal mencakup daftar dan formulir, rawat jalan dan rawat inap laboratorium, serta rekap rujukan. Uji DOM memeriksa perpindahan tab dan pembaruan `aria-selected`. Uji data sementara mencakup sinkronisasi identitas pegawai, persiapan pasien, pemetaan LOINC, tarif, rujukan eksternal, finalisasi hasil, dan PDF elektronik.
- Pemeriksaan visual desktop dan seluler serta pengujian dengan akun terbatas masih tertunda.

## Pola tab bersama · Attached Boxed Tabs

- Navigasi tab di tema admin dan tema publik bawaan memakai tab aktif yang menyatu dengan panel, dengan gulir horizontal dan gradasi di sisi yang masih bisa digulir. Tab yang muncul lewat AJAX ikut memakai gaya yang sama.
- Tab dalam halaman mendukung panah kiri dan kanan, Home, serta End. Tautan antarlaman tetap menavigasi lewat URL. Kontrol langkah pendaftaran Anjungan memakai komponen wizard tersendiri.
- Perpindahan panel dan fokus telah diuji pada tab Bootstrap yang dimuat lewat AJAX serta tab Preline di Kelola Pemeriksaan. Pengujian DOM juga memeriksa indikator gulir kiri dan kanan.

## Kelola Pemeriksaan · Tunggal dan panel

- Editor memakai satu tabel **Kelola Pemeriksaan**. Nama tindakan dan tipe dapat disunting di baris utama. Tipe Tunggal membuat parameter dengan nama yang sama secara otomatis atau menggunakan kembali satu parameter yang tersedia. Pada panel, nama parameter dan detailnya diisi lewat baris anak. Tarif dan pengerjaan tersedia di tabel yang sama.
- Tombol tambah membuat tindakan baru. Urutan induk dan anak dapat disunting atau diseret secara terpisah. Posisi tindakan dan parameter dipertahankan pada hasil yang sudah difinalkan.
- Tipe pemeriksaan tersimpan di master. Pengerjaan dapat berbeda antarparameter dan dapat mengikuti default tindakan. Pemesanan per parameter, tarif transaksi berdasarkan pilihan parameter, dan rujukan aktual per parameter masih menjadi pekerjaan lanjutan.

## Tampilan ruang kerja Kelola Pemeriksaan

- Filter Kategori Layanan dan Kelas, Tambah Tindakan, serta tabel berada dalam satu area kerja. Tindakan dibuka dari barisnya. Laporan baru mengikuti nomor urut di tabel. Tabel memakai pemisah horizontal, kepala kolom yang melekat saat digulir, inden anak, dan sorotan saat menyunting.
- Uji HTTP dan DOM mencakup pembukaan editor, pembuatan baris tindakan, dan perpindahan induk serta anak. Server akses browser belum tersedia untuk pemeriksaan visual.

## Tahap berikutnya

1. Verifikasi tampilan Pasien, Kepegawaian, dan Laboratorium di browser, lalu migrasikan interaksi modal, kalender, dan tabel dinamis per alur.
2. Migrasikan modul lainnya dan tema publik. Lepas dependensi Bootstrap per layar setelah interaksinya diverifikasi.
3. Periksa cetak fisik dan PDF elektronik pada dokumen yang memakai pengaturan kop, serta perilaku papan ketik dan layar sempit.
