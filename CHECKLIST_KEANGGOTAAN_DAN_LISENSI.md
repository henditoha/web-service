# Checklist Keanggotaan dan Lisensi Aplikasi

Status ini dirangkum dari implementasi web yang ada per 30 November 2026. Centang berarti fitur sudah diimplementasikan pada sisi web, bukan berarti seluruh alur sudah diuji end-to-end.

## Keanggotaan web

- [x] Registrasi anggota dengan kategori pribadi atau institusi.
- [x] Alur pengajuan premium dan pembayaran manual, dengan aktivasi oleh admin.
- [x] Masa aktif keanggotaan menggunakan tanggal kedaluwarsa yang dikelola admin.
- [x] Unduhan aplikasi dan konten premium dibatasi untuk anggota aktif.
- [x] Pengelolaan keanggotaan dan daftar anggota tersedia dalam dashboard admin.
- [x] Reset password melalui tautan email dan validasi kekuatan password.

## Dashboard anggota

- [x] Sidebar menu dapat diciutkan di desktop dan dibuka sebagai drawer pada layar kecil.
- [x] Header menampilkan identitas akun dan status keanggotaan.
- [x] Menu Ringkasan, Biodata, Unduhan & Lisensi, dan Tagihan & Masa Aktif.
- [x] Biodata pribadi memuat jenis kelamin, pekerjaan/profesi, dan alamat.
- [x] Biodata institusi memuat jenis institusi, penanggung jawab, jabatan, dan alamat.
- [x] Alamat bertingkat memakai `tbl_regions`; kode pos opsional.
- [x] Menu unduhan terintegrasi dengan pembuatan key aktivasi.
- [x] Menu tagihan menampilkan masa aktif/riwayat dan menerima bukti pembayaran.

## Pembuatan lisensi dari web

- [x] Akses pembuatan key tersedia dari dashboard anggota aktif.
- [x] Anggota memilih aplikasi dan memasukkan Machine ID dari aplikasi.
- [x] Server memeriksa status keanggotaan dan ketersediaan aplikasi.
- [x] Tanggal pada key diambil otomatis dari masa berlaku keanggotaan, bukan diinput anggota.
- [x] Halaman menampilkan key aktivasi dan tanggal kedaluwarsanya.
- [x] Lisensi terkait dengan anggota, aplikasi, dan Machine ID; Machine ID disimpan dalam bentuk hash.
- [x] Pembuatan ulang untuk kombinasi anggota/aplikasi/Machine ID yang sama memperbarui lisensi yang tersimpan.
- [x] Format key web saat ini tetap `YYYYMMDD-PREM-SHA256` agar tidak mengubah format generator yang sudah ada.

## Verifikasi yang masih diperlukan

- [x] Jalankan migration `database/membership_profile_address.sql` satu kali pada database lokal `web-service`.
- [ ] Pastikan `tbl_regions` memiliki semua tingkat wilayah yang akan dipilih anggota.
- [ ] Jalankan `php -l` pada file PHP dashboard yang baru diubah.
- [ ] Jalankan kembali `php tests/run.php` setelah perubahan dashboard ini.
- [x] Jalankan `php -l` pada file PHP yang berubah.
- [x] Jalankan `php tests/run.php` — seluruh 28 pemeriksaan yang ditampilkan lulus.
- [ ] Uji pembuatan key dengan sesi anggota aktif, termasuk setelah perpanjangan keanggotaan.
- [ ] Uji penolakan untuk anggota kedaluwarsa, Machine ID tidak valid, dan aplikasi yang tidak tersedia.
- [ ] Cocokkan format Machine ID dan key terhadap verifier setiap aplikasi desktop.
- [ ] Seragamkan verifier desktop agar memeriksa key dan tanggal kedaluwarsa yang sama.
- [ ] Uji perilaku aplikasi desktop saat lisensi kedaluwarsa; lisensi offline tidak dapat dicabut seketika oleh server.
- [ ] Pastikan `MEMBERSHIP_LICENSE_SALT` dikonfigurasi dengan aman dan sama dengan verifier desktop di lingkungan produksi.

## Catatan validasi terakhir

- Browser lokal membuka endpoint lisensi dan mengarahkan pengguna yang belum login ke halaman masuk.
- Error dashboard dilacak ke kolom `gender` yang belum ada di database lokal; migration biodata berhasil dijalankan melalui phpMyAdmin.
- Pembuatan key end-to-end belum diuji dengan akun anggota aktif.
- Tes `php tests/run.php` sebelumnya lulus pada 28 pemeriksaan; perlu dijalankan lagi untuk perubahan dashboard terbaru.
- Lint PHP untuk perubahan dashboard terbaru belum dijalankan pada sesi ini.
- Endpoint dashboard mengarahkan pengguna yang belum login ke halaman masuk; render dan alur anggota aktif belum diuji.
