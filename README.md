# SiMobi — System for Integrated Mobility

SiMobi mengelola perjalanan dinas, persetujuan, pemesanan tiket, realisasi biaya, roster, dan laporan RAB untuk beberapa perusahaan. Data demo mencakup MLP dan EMAS.

**Made with ❤️ HR, GS & IT Dept**

## Menjalankan aplikasi secara lokal

Gunakan PHP 8.3, Composer 2, Node.js 22.12 atau lebih baru, npm, serta SQLite atau MySQL. Aktifkan ekstensi PHP `mbstring`, `xml`, `zip`, `gd`, `intl`, dan driver PDO untuk database yang dipilih. Pengujian Pest memakai SQLite dalam memori.

1. Instal dependensi dan buat konfigurasi lokal. Jalankan perintah berikut dari direktori proyek dengan PowerShell.

   ```powershell
   composer install
   npm ci
   if (!(Test-Path .env)) { Copy-Item .env.example .env }
   ```

2. Isi `APP_URL` sesuai alamat aplikasi. Untuk demo gunakan `APP_ENV=local` dan `MAIL_MAILER=log`. Konfigurasi awal memakai SQLite. Buat file database jika belum ada.

   ```powershell
   if (!(Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite }
   ```

   Untuk MySQL, buat database kosong lalu atur `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` di `.env`.

3. Buat kunci hanya saat `APP_KEY` masih kosong. Simpan kunci lama saat memperbarui instalasi karena SiMobi memakainya untuk membaca audit, bukti perubahan, dan notifikasi terenkripsi.

   ```powershell
   php artisan key:generate
   ```

4. Jalankan migrasi, muat data demo, dan bangun aset frontend.

   ```powershell
   php artisan migrate
   php artisan db:seed
   npm run build
   php artisan serve
   ```

5. Buka [halaman login](http://localhost:8000/login). Untuk pengembangan frontend, jalankan `npm run dev` di terminal lain. Jalankan `php artisan schedule:work` agar pengingat dan antrean email diproses setiap menit.

## Akun demo

`php artisan db:seed` menjalankan `DashboardDemoSeeder` pada lingkungan `local` atau `testing`. Seeder menyiapkan dua perusahaan aktif, lima akun, 26 karyawan, serta data perjalanan, RAB, hotel, dan roster untuk 12 bulan. Setiap perusahaan memiliki contoh STPD dan FPD yang menunggu persetujuan.

Untuk demo tanpa riwayat dashboard, gunakan `php artisan db:seed --class=SiMobiDemoSeeder` pada database kosong. Jika migrasi sudah selesai dan seeding gagal, jalankan kembali `php artisan db:seed`.

| Role | Email | NIK | Tugas utama |
| --- | --- | --- | --- |
| Administrator | `admin@simobi.example.invalid` | DEMO0001 | Mengatur akses, aturan perjalanan, pemulihan, dan persetujuan final |
| User | `requester@simobi.example.invalid` | DEMO0002 | Membuat dan memantau pengajuan sendiri |
| Approver | `reviewer@simobi.example.invalid` | DEMO0003 | Memeriksa dokumen sesuai urutan persetujuan |
| Operations | `operations@simobi.example.invalid` | DEMO0004 | Memesan tiket, mengunggah e-ticket, dan mencatat realisasi |
| Creator | `creator@simobi.example.invalid` | DEMO0005 | Membuat pengajuan, mengelola karyawan, dan melihat laporan |

Password acak tersimpan di `storage/app/private/simobi-demo-login.txt`. Jika file itu sudah ada, seeder membuat file baru dengan akhiran acak dan mencetak lokasinya di terminal. Gunakan file dari proses terakhir dan simpan secara privat.

Seeder melewati database yang sudah berisi akun atau keanggotaan. Untuk mengulang demo dari awal, arahkan konfigurasi ke database khusus demo. **Perintah di bawah menghapus semua tabel pada database tujuan.**

```powershell
php artisan migrate:fresh --seed
```

## Mencoba alur persetujuan

1. Masuk sebagai **Approver** dan buka **Approvals**. Pilih STPD atau FPD untuk MLP dan tekan **Approve**.
2. Masuk sebagai **Administrator**. Di **Travel records**, buka dokumen EMAS yang masih menunggu. Masukkan alasan di **Administrator approval**, lalu tekan **Approve and finish**. Riwayat keputusan menampilkan alasan dan tahap yang dilewati. Pemohon harus disetujui oleh akun lain.
3. Buka ikon lonceng sebagai **Creator** dan **Administrator**. Hasil akhir tersedia di kedua akun. Membuka notifikasi menandainya sebagai sudah dibaca untuk akun tersebut.
4. Untuk mencoba pemesanan pesawat, buat pengajuan PerDin melalui **Requests**. Pilih karyawan, tambahkan **Flight**, lengkapi rute, waktu, harga, dan bukti perjalanan, lalu konfirmasi. Setelah tiket disetujui, **Operations** dapat membuka **Tasks** dan mengunggah e-ticket.

## Pengaturan akses dan notifikasi

- **User management**, **Employees**, dan **Activity log & restore** memakai tabel gabungan. Gunakan filter **Company** untuk mempersempit hasil.
- Di **User management**, pilih perusahaan dan tekan **Role matrix**. Perubahan izin berlaku untuk semua anggota dengan role tersebut di perusahaan terpilih. Administrator memiliki akses penuh.
- Di **Travel rules**, atur tanggal berlaku, tarif, urutan persetujuan, dan pengecualian. Simpan draf untuk memeriksa contoh jalur sebelum menerbitkan versi.
- Saat persetujuan dokumen selesai, SiMobi membuat notifikasi untuk pembuat pengajuan dan Administrator aktif yang memiliki akses ke perusahaan dan cabang tersebut. Jika pembuat pengajuan juga Administrator, akun itu menerima satu notifikasi.
- Alamat email diambil dari akun pengguna. Untuk pengiriman ke alamat asli, atur `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, dan `MAIL_FROM_ADDRESS` sesuai layanan email. Akun demo memakai alamat khusus pengujian.
- Jalankan `php artisan simobi:notices` untuk memproses antrean sekali. Dengan `MAIL_MAILER=log`, periksa `storage/logs/laravel.log`. Dengan `array`, pesan hanya tersedia di memori proses. Saat memakai SMTP, notifikasi untuk alamat `@simobi.example.invalid` tersedia di aplikasi saja.

## Pengujian

```powershell
php vendor/bin/pest --compact
php vendor/bin/pint --dirty --format agent
npm run build
```

Jika PHP di Laragon belum memuat SQLite secara default, jalankan Pest dengan ekstensi yang diaktifkan untuk proses tersebut.

```powershell
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/pest --compact
```

Uji khusus seeder dan notifikasi tersedia di `tests/Feature/TravelDemoTest.php` dan `tests/Feature/TravelNoticesTest.php`.
