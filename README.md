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

2. Isi `APP_URL` sesuai alamat aplikasi. Untuk demo gunakan `APP_ENV=local`. Seeder juga berjalan dengan SMTP aktif. Gunakan `MAIL_MAILER=log` jika ingin menyimpan email di log lokal. Konfigurasi awal memakai SQLite. Buat file database jika belum ada.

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

## Login dan pembuatan akun

- **Forgot password** sudah dihapus. Tautan reset lama mengembalikan 404. Untuk mengganti kata sandi, masuk ke **Profile**, isi kata sandi saat ini, lalu konfirmasi kata sandi baru.
- Di **User management** → **Add user**, isi dan konfirmasi kata sandi awal sepanjang 12–72 karakter untuk akun baru. Saat menambahkan akses perusahaan ke akun yang sudah ada, kosongkan kedua kolom kata sandi.
- Saat membuat akun baru lewat `php artisan simobi:staff`, terminal meminta kata sandi awal dengan input tersembunyi. Untuk login Microsoft, isi `MICROSOFT_TENANT_ID`, `MICROSOFT_CLIENT_ID`, dan `MICROSOFT_CLIENT_SECRET` di `.env`, lalu gunakan opsi `--object-id` dengan ID objek pengguna di tenant tersebut. Akun baru yang dibuat dengan opsi ini langsung memakai login Microsoft.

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

Seeder membuat kata sandi acak 24 karakter untuk setiap akun demo. Cari email akun di file yang tercetak di terminal dan salin kata sandi di sebelahnya. File pertama bernama `storage/app/private/simobi-demo-login.txt`. Jika file itu sudah ada, seeder membuat file baru dengan akhiran acak. Simpan file ini secara privat.

Jika login gagal setelah seeding ulang, cek nama file terbaru lewat PowerShell dan gunakan file dari proses yang membuat akun di database aktif.

```powershell
Get-ChildItem storage/app/private -Filter 'simobi-demo-login*.txt' |
    Sort-Object LastWriteTime -Descending |
    Select-Object -First 1 Name, LastWriteTime
```

Seeder melewati database yang sudah berisi akun atau keanggotaan. Untuk mengulang demo dari awal, arahkan konfigurasi ke database khusus demo. **Perintah di bawah menghapus semua tabel pada database tujuan.**

```powershell
php artisan migrate:fresh --seed
```

## Mencoba alur persetujuan

1. Masuk sebagai **Approver** dan buka **Approvals**. Pilih STPD atau FPD untuk MLP dan tekan **Approve**.
2. Masuk sebagai **Administrator**. Di **Travel records**, buka dokumen EMAS yang masih menunggu. Administrator dengan akses ke perusahaan dan cabang tersebut bisa menyelesaikan persetujuan meski berada di luar urutan peninjau. Isi alasan wajib di **Administrator approval**, lalu tekan **Approve and finish**. Riwayat keputusan menampilkan alasan dan tahap yang dilewati. Pengajuan sendiri harus disetujui oleh akun lain.
3. Buka ikon lonceng sebagai **Creator** dan **Administrator**. Hasil akhir tersedia di kedua akun. Membuka notifikasi menandainya sebagai sudah dibaca untuk akun tersebut.
4. Untuk mencoba pemesanan pesawat, buat pengajuan PerDin melalui **Requests**. Pilih karyawan, tambahkan **Flight**, lengkapi rute, waktu, harga, dan bukti perjalanan, lalu konfirmasi. Setelah persetujuan selesai, termasuk lewat **Approve and finish**, tiket masuk ke **Tasks** milik **Operations** dengan status `awaiting_ticket`. Petugas dapat memesan tiket dan mengunggah e-ticket.

## Pengaturan akses dan notifikasi

- **User management**, **Employees**, dan **Activity log & restore** memakai tabel gabungan. Gunakan filter **Company** untuk mempersempit hasil.
- Di **User management**, pilih perusahaan dan tekan **Role matrix**. Perubahan izin berlaku untuk semua anggota dengan role tersebut di perusahaan terpilih. Administrator memiliki akses penuh.
- Di **Travel rules**, atur tanggal berlaku, tarif, urutan persetujuan, dan pengecualian. Simpan draf untuk memeriksa contoh jalur sebelum menerbitkan versi.
- Saat persetujuan dokumen selesai, SiMobi membuat notifikasi untuk pembuat pengajuan dan Administrator aktif yang memiliki akses ke perusahaan dan cabang tersebut. Jika pembuat pengajuan juga Administrator, akun itu menerima satu notifikasi.
- SiMobi menggunakan alamat email akun untuk mengirim notifikasi. Saat memakai SMTP, akun demo dengan alamat `@simobi.example.invalid` hanya menerima notifikasi di aplikasi.
- Jalankan `php artisan simobi:notices` untuk memproses antrean sekali atau `php artisan schedule:work` untuk menjalankannya setiap menit.

## Cek pengiriman email

Untuk mencoba pengiriman ke kotak masuk, atur `MAIL_MAILER=smtp` di `.env`. Sesuaikan `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, dan `MAIL_FROM_NAME` dengan layanan email. Jika konfigurasi lokal masih memakai nilai lama, jalankan `php artisan config:clear`.

Jalankan perintah berikut dari direktori proyek. Saat terminal menampilkan **Masukkan alamat email tujuan**, ketik satu alamat email yang bisa kamu akses dan tekan Enter.

```powershell
php artisan simobi:test-email
```

Perintah ini memvalidasi alamat dan langsung mengirim satu pesan dengan subjek **SiMobi - Tes email** memakai mailer yang sama dengan notifikasi. Tes berjalan tanpa scheduler dan tanpa membuat notifikasi di aplikasi. Baca nama mailer yang tampil di terminal untuk menafsirkan hasilnya.

| Mailer | Hasil tes |
| --- | --- |
| `smtp` | Status sukses berarti server menerima pesan. Cek kotak masuk dan folder spam untuk memastikan pesan tiba. |
| `log` | Pesan dicatat di log aplikasi. Cari subjeknya di `storage/logs/laravel.log` pada konfigurasi bawaan. |
| `array` | Pesan hanya tersimpan di memori selama proses berjalan. |

Jika alamat kosong atau formatnya salah, perintah berhenti sebelum mengirim. Jika pengiriman gagal, periksa konfigurasi mailer dan koneksi ke server email.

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

Uji khusus seeder, notifikasi, dan command tes email tersedia di `tests/Feature/TravelDemoTest.php`, `tests/Feature/TravelNoticesTest.php`, dan `tests/Feature/TestEmailCommandTest.php`. Mailer bawaan untuk pengujian adalah `array`.
