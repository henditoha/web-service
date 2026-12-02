# Implementasi PHP Custom

Dokumen ini merangkum fondasi aplikasi tanpa framework.

## Struktur Baru

```text
app/
  bootstrap.php
  config.php
  Env.php
  Session.php
  Csrf.php
  Validator.php
  Upload.php
  repositories/
    UserRepository.php
    MembershipAccountRepository.php
    MembershipAppRepository.php
    MembershipCatalogRepository.php
    MembershipDirectoryRepository.php
    MembershipLicenseRepository.php
    MembershipPaymentRepository.php
    MembershipPasswordResetRepository.php
    EventRepository.php
    PublicSiteRepository.php
    ContentRepository.php
    ProductRepository.php
    DemoRequestRepository.php
    AffiliateRepository.php
    ParticipantRepository.php
    CommissionRepository.php
    StaffDashboardRepository.php
    KeygenRepository.php
  services/
    AuthService.php
  Formatters.php
  router.php
public/
  index.php
tests/
  run.php
```

## Konfigurasi

Salin `.env.example` menjadi `.env`, lalu isi seluruh nilai database, API, enkripsi, dan SMTP.

Jangan commit file `.env`.
Gunakan nilai kredensial yang sudah dirotasi. Pertahankan nilai kunci enkripsi lama selama migrasi jika tautan lama perlu tetap bisa didekripsi; menggantinya akan membatalkan tautan ID yang sudah dibuat.

## Menjalankan Pengujian

```bash
php tests/run.php
```

## Cleanup Bukti Transfer

Pembersihan bukti transfer yang sudah berumur lebih dari 14 hari dijalankan melalui CLI, bukan saat pengunjung membuka halaman status. Jadwalkan perintah berikut untuk berjalan harian melalui Windows Task Scheduler atau cron:

```bash
php scripts\cleanup_expired_proofs.php
```

Di Windows Task Scheduler, gunakan `php.exe` dari instalasi XAMPP sebagai program dan `D:\xampp\htdocs\web-service\scripts\cleanup_expired_proofs.php` sebagai argumen. Atur folder mulai ke direktori aplikasi.

## Keanggotaan Berbayar

Untuk instalasi baru, impor `database/membership.sql` ke database aplikasi. Pada instalasi yang sudah memakai modul anggota, jalankan satu kali migration tambahan `database/membership_profile_address.sql` agar kolom biodata dan alamat wilayah tersedia. Untuk fitur lupa password, impor juga `database/membership_password_resets.sql`. Setelah itu admin membuka `membership_admin.php` untuk menetapkan tarif, aturan kedaluwarsa (durasi atau tanggal tetap), instruksi transfer, dan mengaktifkan paket Pribadi/Institusi. Admin juga dapat mengatur tanggal kedaluwarsa individual. Paket tanpa pengaturan lengkap tetap nonaktif.

Alur pengguna: buat akun di `membership_register.php`, login di `membership_login.php`, lalu gunakan sidebar pada `membership_dashboard.php` untuk mengelola biodata, unduhan/lisensi, dan tagihan/masa aktif. Profil pribadi memuat jenis kelamin dan pekerjaan; profil institusi memuat jenis institusi, penanggung jawab, dan jabatannya. Alamat menyimpan detail, wilayah akhir dari `tbl_regions`, dan kode pos opsional. Tabel `tbl_regions` harus berisi seluruh tingkatan wilayah untuk pilihan bertingkat. Pembayaran dikonfirmasi dengan mengunggah bukti di menu Tagihan; admin meninjau pengajuan di `membership_admin.php` dan persetujuan admin mengaktifkan atau memperpanjang Premium. Satu pengajuan pembayaran yang masih menunggu verifikasi mencegah pengiriman duplikat. File bukti dan aplikasi berada di `storage/membership/`, yang diblokir dari akses web langsung. Admin dapat mengelola banyak file aplikasi; unduhan diperiksa terhadap masa aktif pada setiap permintaan.

Konten ditandai premium dari formulir admin konten dan isi artikel hanya dapat dibaca oleh anggota aktif. Anggota aktif dapat membuat key aktivasi dari Machine ID melalui dashboard. Key mengikuti format Python keygen saat ini (tanggal `YYYYMMDD`, tipe `PREM`, SHA-256 uppercase); tanggalnya diambil otomatis dari masa berlaku keanggotaan dan Machine ID disimpan dalam bentuk hash. Atur `MEMBERSHIP_LICENSE_SALT` di `.env` dengan secret yang sama dengan checker aplikasi. Format ini perlu diseragamkan dengan verifier aplikasi desktop sebelum dianggap kompatibel untuk semua aplikasi. Secret keygen yang pernah dibagikan harus dianggap terekspos dan dirotasi pada aplikasi serta server.

Anggota dapat meminta reset password dari halaman login. Sistem mengirim tautan bertoken acak, menyimpan hash token saja, membatasi pengiriman ulang, dan token hanya berlaku 30 menit serta sekali pakai. Pengiriman menggunakan nilai SMTP yang sudah diwajibkan di `.env` (`SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM`, `SMTP_NAME`). Atur `APP_BASE_URL` ke URL publik HTTPS aplikasi di `.env` sebelum mengaktifkan reset password pada server publik. Tanpa pengaturan itu sistem hanya mengizinkan URL lokal `localhost`.

Password baru saat registrasi dan reset minimal 8 karakter serta harus memiliki huruf besar, huruf kecil, dan karakter khusus. Konfirmasi password harus cocok; tombol tampil/sembunyikan tersedia pada form password.

Daftar anggota admin tersedia sebagai menu **Daftar Anggota** dan pada tombol di halaman `membership_admin.php`. Halaman ini menampilkan alamat lengkap, pencarian nama/email/institusi/WhatsApp, filter provinsi, kota/kabupaten, jenis keanggotaan dan status, serta pagination. Dashboard admin merangkum pengguna aktif, konten aktif, anggota Free/Premium pribadi/Premium institusi, dan jumlah anggota per provinsi.

Aplikasi anggota dikelola sebagai tautan HTTP/HTTPS, bukan unggahan berkas, agar penyimpanan paket besar tidak memenuhi batas ukuran POST PHP. Untuk database yang sudah ada, jalankan `database/membership_apps_url.sql` satu kali untuk menambahkan kolom tautan. Aplikasi lama yang tersimpan sebagai berkas tetap dapat diunduh.

## Health Check

File `public/index.php` menyediakan route `GET /health` yang mengembalikan status aplikasi dalam JSON. Rule di `.htaccess` menghubungkan URL halaman lama ke front controller, lalu router memuat implementasinya dari `app/views/routes/` atau `app/views/admin/`. Komponen navigasi berada di `app/views/partials/`; folder `app/` tetap diblokir dari akses HTTP langsung.

Jangan menambahkan implementasi halaman langsung di root. Untuk route baru, tambahkan URL ke allowlist `public/index.php` dan rule `.htaccess`, lalu simpan implementasinya di folder view yang sesuai.

Header admin bersama berada di `app/views/partials/admin_header.php`. `AppFormatters` memusatkan format tanggal Indonesia dan nomor WhatsApp yang digunakan oleh beberapa route. `MembershipRepository` tetap menjadi facade kompatibilitas untuk pemanggil lama dan meneruskan operasi ke repository akun, direktori/wilayah, paket/pengaturan, aplikasi, lisensi, pembayaran, dan reset password.

## Yang Sudah Diimplementasikan

- Konfigurasi environment terpusat
- Koneksi PDO MySQL terpusat
- Fungsi enkripsi/dekripsi terpusat
- Session yang aman
- Helper CSRF
- CSRF pada form portal dan form publik pendaftaran/unggah bukti pembayaran
- Pembatasan role admin/staff
- Repository dan service autentikasi pengguna
- Repository event untuk daftar acara publik dan pendaftaran peserta
- CRUD acara memakai EventRepository dengan validasi tanggal, harga, status, dan waktu
- Repository halaman publik untuk beranda, artikel, konten terkait, produk, dan identitas organisasi
- Repository konten untuk CRUD admin dan lookup tautan demo
- Repository produk untuk CRUD admin
- Repository khusus pendaftaran demo, afiliator, peserta, pembayaran, komisi, dasbor staff, dan keygen
- Query halaman verifikasi, laporan/pencairan komisi, dasbor staff-afiliator, status peserta, perubahan NIK, identitas, dan tracker referral memakai repository
- Pencairan komisi memakai transaksi database, mengunci dan memvalidasi semua peserta yang dipilih, serta menghapus file bukti jika transaksi gagal
- Validator NIK, email, WhatsApp, text, dan integer
- Upload dengan batas ukuran, ekstensi, MIME, dan nama acak
- Upload bukti pendaftaran, unggah ulang status peserta, konten, identitas, dan pencairan memakai helper bersama
- API peserta memakai PDO terpusat, validasi JSON/ID, dan error response generik
- Router custom untuk health check dan allowlist halaman PHP yang masih didukung
- Pengujian PHP dasar

## Status Migrasi

Lapisan akses data modul utama sudah dipindahkan ke repository. Implementasi route sudah dipindahkan dari root ke `app/views/`, sedangkan URL publik dipertahankan melalui front controller. Beberapa view masih menggabungkan pemrosesan request dan HTML; pemisahan lebih lanjut dilakukan bertahap dengan validasi setiap alur.
