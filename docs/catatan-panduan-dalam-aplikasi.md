# Catatan panduan dalam aplikasi mLITE

Bahan untuk menyusun bantuan kontekstual pada formulir pasien, pegawai, Laboratorium, dan pengaturan cetak.

## Tambah pasien

- **Lokasi bantuan** di formulir pasien, dekat Nomor RM dan tombol **Simpan**.
- Nomor RM dibuat otomatis. Aktifkan pilihan pengisian manual hanya jika perlu memasukkan nomor tertentu. Jika nomor sudah dipakai, pilih nomor lain atau gunakan penomoran otomatis.
- Isi nama pasien, tanggal lahir, tanggal daftar, jenis kelamin, dan penjamin. Pada bidang Nama Ibu, tanda `-` dapat dipakai jika namanya belum diketahui. Gunakan format `YYYY-MM-DD` untuk tanggal.
- Jika alamat wilayah mulai diisi, lengkapi pilihan dari Provinsi sampai Desa/Kelurahan. Pilihan tersedia mengikuti wilayah yang dipilih pada kolom sebelumnya.
- Jika simpan gagal, gunakan ringkasan dan penanda kolom untuk memperbaiki isian. Formulir mempertahankan data yang sudah dimasukkan.

## Tambah pegawai

- **Lokasi bantuan** di **Kepegawaian → Tambah Baru**, dekat Kode Pegawai (NIP), tanggal, dan pilihan data master.
- Isi Kode Pegawai (NIP) yang unik, nama, tanggal lahir, dan tanggal mulai kerja. Gunakan format `YYYY-MM-DD`. Jika pilihan seperti Departemen atau Status Kerja kosong, minta admin melengkapi data master terkait.
- Isi Golongan Darah, Agama, dan Status Nikah di Kepegawaian saat informasinya tersedia. Petugas memakai nilai dari profil pegawai.
- Saat simpan gagal, gunakan tautan pada ringkasan untuk menuju kolom yang perlu diperbaiki. Isian teks dan pilihan dipertahankan. Jika sebelumnya memilih foto, pilih kembali file foto.

## Daftarkan pegawai sebagai petugas

- **Lokasi bantuan** di **Master Data → Petugas**, dekat pilihan **Pegawai**.
- Pilih pegawai berdasarkan NIP atau nama. Nama, jenis kelamin, tempat dan tanggal lahir, alamat, golongan darah, agama, serta status nikah diisi dari **Kepegawaian**.
- Pilih jabatan dan status Petugas. Lengkapi informasi tambahan yang tersedia, lalu simpan. Jika pegawai sudah terdaftar sebagai petugas, buka entri yang ada dari daftar untuk mengubahnya.

## Pendaftaran dan pemeriksaan laboratorium

- **Lokasi bantuan** di formulir pendaftaran dan dekat **Masukkan Rincian**.
- Untuk mendaftarkan kunjungan, cari pasien menurut nama atau Nomor RM dan pilih dari hasil pencarian. Pilih dokter dan penjamin, isi tanggal dan jam, serta klik kolom **No. Rawat** dan **No. Reg** untuk mengambil nomor. Jika pengecekan tagihan aktif dan pasien masih memiliki tagihan, arahkan pengguna ke kasir.
- Untuk menambah pemeriksaan, buka kunjungan pasien, cari dan pilih tindakan dari daftar, pilih dokter perujuk dari hasil pencarian, lalu isi tanggal, jam, dan jumlah tindakan. Jika pemeriksaan yang sama sudah tercatat pada tanggal dan jam tersebut, periksa daftar sebelum menambahkannya lagi.
- Jika pesan menyebut akun belum terdaftar sebagai **Petugas**, gunakan akun petugas laboratorium atau minta admin memeriksa tiga hal. Username akun, NIP pada data **Kepegawaian**, dan NIP di **Master → Petugas** harus sama. Peran **Laboratorium** dan izin menambah data saja belum memenuhi syarat pencatatan petugas pemeriksaan.
- Jika pesan menyebut poliklinik atau penanggung jawab belum tersedia, arahkan admin ke **Pengaturan → Umum** untuk memeriksa **Laboratorium** dan **Penanggung Jawab Laboratorium**.
- Contoh lokal untuk pengujian panduan. `LAB01` adalah username dengan peran Laboratorium dan NIP pegawai aktif. Saat diperiksa, belum ada entri Petugas untuk NIP tersebut. `LAB001` adalah kode tindakan Pemeriksaan Darah.

## Kelola tarif pemetaan dan rujukan eksternal

- Di **Laboratorium → Pengaturan Laboratorium**, pilih **Kelola Pemeriksaan**. Laman pengaturan yang sama juga dapat dibuka dari **Master Data → Pengaturan Laboratorium**. Pada tabel **Kelola Pemeriksaan**, klik **Sunting** pada baris utama untuk mengubah **Nama Tindakan**, **Kategori Layanan**, atau **Kelas**, serta memilih tipe **Tunggal**, **Panel Tarif Tunggal**, atau **Panel Tarif per Parameter**. Pada Tunggal, nama tindakan otomatis dipakai sebagai nama parameter. Lengkapi detail hasil pada baris yang sama. Pada panel, gunakan ikon **+** pada baris utama, lalu lengkapi minimal dua baris anak.
- Tombol **+** di kanan atas menambahkan tindakan. Isi nama, kode, tipe, kategori, penjamin, kelas, dan urutan laporan. Gunakan filter **Kategori Layanan** dan **Kelas** untuk membatasi daftar. Klik **Buka** pada baris tindakan untuk menampilkan detailnya. Jika tindakan dipindah ke luar filter aktif, gunakan tautan pada pesan konfirmasi untuk melihatnya di lokasi baru. Seret pegangan di kolom **Urutan** untuk memindahkan induk beserta kelompoknya atau untuk mengatur anak di panel yang terbuka. Nomor anak tetap saat induk berpindah. Nomor dapat disunting langsung.
- Klik nominal pada kolom **Tarif** untuk menyunting komponennya. Tarif tindakan tampil sekali pada Tunggal dan Panel Tarif Tunggal. Pada Panel Tarif per Parameter, tabel menampilkan nominal per baris dan total jika semua parameter dipilih. Tagihan kunjungan saat ini mengikuti tarif tindakan.
- Gunakan **Sunting** di baris parameter untuk mengatur metode, nilai normal, LOINC, dan **Pengerjaan**. Pilih **Rujuk Eksternal** untuk menentukan mitra aktif. Pilihan pengerjaan per parameter tersimpan di master. Alur permintaan dan rekap kunjungan saat ini mencatat pengerjaan per tindakan.
- Saat menyunting nama tindakan, nama parameter, atau satuan, pilih kolom itu untuk membuka ribbon di atas tabel. Sorot angka atau tanda yang ingin diubah, lalu klik **x²** untuk superskrip atau **x₂** untuk subskrip. Gunakan **B** atau **I** untuk menebalkan atau memiringkan teks yang disorot. Pratinjau format muncul di bawah isian. Gunakan ikon **Ω** untuk membuka daftar melayang dan menyisipkan karakter seperti **µL**, **×10³/µL**, **×10⁶/µL**, **α**, **β**, **δ**, dan **γ** pada posisi kursor. Ribbon ditutup setelah isian berhasil disimpan atau suntingan dibatalkan.
- SATUSEHAT dan BPJS EMR punya pemetaan terpisah. Pemetaan SATUSEHAT juga memerlukan identitas spesimen. Jika metode LOINC berbeda dari isian pengguna, periksa kecocokan kodenya.
- Saat menambah rincian atau memvalidasi permintaan, petugas dapat memilih **Dikerjakan Sendiri** atau mitra **Rujuk Eksternal** untuk tiap tindakan. Pilihan aktual tercatat bersama pemeriksaan.
- Di **Laboratorium → Rekap Rujukan Eksternal**, gunakan periode, tindakan, dan laboratorium tujuan untuk menelusuri rujukan yang sudah dicatat.

## Panel laboratorium dengan tarif tunggal

- Satu tindakan laboratorium dapat berupa panel yang mencakup beberapa parameter. Tarif ditetapkan satu kali pada tingkat tindakan, dan parameter yang termasuk dalam panel tidak memiliki tarif tersendiri.
- Setiap parameter hasil tetap memiliki pemetaan ke satu kode LOINC sesuai parameter tersebut. Pemetaan per parameter berlaku meskipun tarif dikenakan untuk panel secara keseluruhan.
- Contoh **Darah Lengkap Otomatis** dengan hematology analyzer. Satu tarif mencakup hemoglobin, eritrosit, hematokrit, leukosit, trombosit, hitung jenis, dan parameter lainnya dalam panel.
- Saat rancangan tarif diterapkan, tagihan panel harus tercatat satu kali per tindakan agar jumlah parameter tidak menggandakan tarif.

## Susun laporan laboratorium

- Di **Pengaturan Laboratorium → Kategori Layanan**, buat kategori menggunakan kode unik. Kategori yang sudah dipakai dapat dinonaktifkan.
- Di **Pengaturan Laboratorium → Kelola Pemeriksaan**, pilih tindakan, lalu gunakan ikon **Sunting** pada baris parameter. Atur urutan, jenis hasil, dan nilai normal. Masukkan pilihan kualitatif satu per baris. Gunakan ikon **Pratinjau** untuk memeriksa baris, lalu **Simpan**. Ikon **Hapus** menghapus parameter jika belum digunakan dalam permintaan atau hasil, dan jumlah parameter tetap memenuhi tipe pemeriksaan.
- Masukkan batas bawah dan batas atas umur pada tiap aturan rujukan. Batas atas tidak termasuk dalam aturan tersebut. Kosongkan batas atas untuk rentang tanpa batas. Aturan khusus jenis kelamin diutamakan; aturan yang berpotensi tumpang tindih dalam kelompok yang sama perlu diperbaiki.
- Urutan induk menentukan posisi tindakan di laporan. Urutan anak menentukan posisi parameter di dalam tindakan, termasuk saat hasil deskriptif muncul di antara hasil lain.
- Di **Rincian Pemeriksaan**, isi setiap hasil dan tunggu konfirmasi simpan. Pilih **Finalisasi** setelah selesai memeriksa isian. Hasil yang difinalkan memakai susunan, rujukan, dan metode yang tersimpan saat itu.

## Kop dan penyimpanan PDF

- **Lokasi bantuan** di **Pengaturan → Cetak** dan dekat tombol cetak serta simpan PDF.
- Admin menyimpan jenis kertas untuk tiap dokumen. **Kertas kosong** memakai kop dari profil instansi. **Kertas berkop** memakai jarak atas dalam milimeter dan memberi ruang bagi kop yang sudah tercetak pada kertas.
- Pengaturan berlaku otomatis pada cetak fisik. Dokumen PDF yang dibuat mLITE untuk disimpan, dikirim, atau ditandatangani secara elektronik memakai kop instansi.
- Gunakan **Simpan PDF** atau **Export PDF** di mLITE untuk salinan digital jika tindakan itu tersedia. **Save as PDF** pada dialog cetak browser menyalin tata letak cetak fisik.
