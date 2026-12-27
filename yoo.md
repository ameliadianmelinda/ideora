# LAPORAN PENGEMBANGAN SISTEM

## PLATFORM "Ideora" - AI-POWERED PRD & ROADMAP GENERATOR

---

### 1. PENDAHULUAN

Dalam era transformasi digital yang serba cepat, memulai sebuah proyek pengembangan perangkat lunak (software) sering kali terkendala oleh tahap perencanaan awal. Proses merancang spesifikasi sistem, memilih teknologi yang tepat (tech stack), memetakan struktur database, memperkirakan biaya infrastruktur, hingga menyusun panduan belajar (roadmap) bagi tim membutuhkan waktu berhari-hari bahkan berminggu-minggu.

**Ideora** hadir sebagai platform SaaS (Software as a Service) inovatif berbasis kecerdasan buatan (Artificial Intelligence) yang dirancang untuk memecahkan hambatan tersebut. Hanya dengan memasukkan ide kasar aplikasi dalam satu kalimat, platform ini mampu merumuskan seluruh kebutuhan teknis proyek secara instan dalam hitungan detik. Platform ini ditujukan untuk membantu developer pemula, mahasiswa, product manager, hingga agensi perangkat lunak dalam mempercepat fase perencanaan teknis mereka.

---

### 2. RUMUSAN MASALAH

Pengembangan aplikasi sering kali mengalami kegagalan di tahap awal atau mengalami pembengkakan biaya akibat masalah-masalah berikut:

1. **Kurangnya Panduan Belajar yang Terstruktur**: Banyak developer pemula kebingungan menentukan langkah demi langkah pemrograman konkret (apa yang harus di-setup pertama kali, file apa yang harus dibuat, dan migrasi database apa yang harus dijalankan).
2. **Ketidaksesuaian Arsitektur Data**: Perancangan database schema yang tidak sinkron dengan fitur bisnis aplikasi menyebabkan seringnya perbaikan struktur data di tengah proses coding.
3. **Kesulitan Memperkirakan Biaya**: Minimnya pemahaman mengenai estimasi biaya rill infrastruktur server, basis data, dan layanan pihak ketiga (seperti domain, email, payment gateway) di pasar Indonesia.
4. **Hambatan Kolaborasi Tim**: Sulitnya berbagi dokumen kebutuhan produk (PRD) yang dinamis kepada rekan tim atau klien secara cepat tanpa proses ekspor manual yang rumit.

---

### 3. TEKNOLOGI YANG DIGUNAKAN (TECH STACK)

Platform Ideora dibangun menggunakan arsitektur modern berkinerja tinggi yang menjamin keamanan, responsivitas, dan skalabilitas sistem:

- **Laravel 12 (Backend Core)**: Digunakan sebagai fondasi utama aplikasi untuk mengelola sistem routing, query database yang aman, manajemen sesi, middleware keamanan (proteksi CSRF & XSS), serta integrasi pustaka eksternal.
- **Livewire v3 (Reactivity Engine)**: Memungkinkan pembuatan antarmuka pengguna (UI) yang dinamis, interaktif, dan reaktif layaknya Single Page Application (SPA) tanpa perlu menulis kode Javascript yang rumit di sisi klien.
- **Alpine.js (State Management)**: Mengelola state interaktif di sisi browser seperti membuka/menutup modal dialog secara instan, efek transisi animasi, dan logika timer hitung mundur.
- **Tailwind CSS (Visual Design)**: Framework CSS untuk merancang tampilan antarmuka gelap (_premium dark theme_) yang estetis, modern, dan sepenuhnya responsif di semua ukuran layar (ponsel, tablet, desktop).
- **Vite (Asset Bundler)**: Mengompilasi dan mengoptimalkan aset-aset CSS dan Javascript agar waktu pemuatan halaman di browser menjadi sangat cepat.
- **Laravel Socialite (Authentication)**: Mengintegrasikan sistem masuk satu klik (_Single Sign-On_) menggunakan akun Google dan GitHub.
- **Laravel HTTP Client (API Connector)**: Digunakan untuk berkomunikasi secara asinkron dengan API AI (Google Gemini API & 9router API) dengan konfigurasi penanganan error dan batas waktu (_timeout_) 120 detik.

---

### 4. PENJELASAN FITUR-FITUR SISTEM

Sistem Ideora memiliki 9 modul fitur utama yang saling terintegrasi secara dinamis:

#### A. Autentikasi Pintar dengan Socialite (OAuth)

- **Deskripsi**: Pengguna dapat masuk ke sistem dengan mudah menggunakan akun Google atau GitHub mereka tanpa perlu menghafal kata sandi baru.
- **Kelebihan**: Di dalam menu pengaturan profil, sistem secara otomatis mendeteksi jika akun pengguna belum terhubung ke salah satu media sosial tersebut dan menyajikan tombol interaktif untuk menghubungkannya secara instan.

#### B. Sistem Manajemen Multi-Workspace & Kolaborasi Tim

- **Deskripsi**: Pengguna dapat membuat beberapa ruang kerja (_Workspace_) terpisah untuk memisahkan proyek-proyek pribadi maupun tim.
- **Detail Operasional**:
    - **Workspace Switcher**: Menu drop-down pada sidebar untuk berpindah ruang kerja secara dinamis tanpa memicu muat ulang (_reload_) halaman.
    - **Kolaborasi Tim**: Pemilik workspace dapat mengundang kolaborator baru melalui email. Kolaborator yang diundang akan menerima notifikasi di Inbox mereka untuk menerima/menolak undangan tersebut.
    - **Keamanan Kolaborasi**: Dilengkapi tombol **"Batalkan Undangan"** dan **"Keluarkan Anggota"** dengan modal konfirmasi kustom bertema gelap untuk melindungi integritas workspace.

#### C. AI Project Architect (PRD & Roadmap Generator)

- **Deskripsi**: Fitur inti yang menerjemahkan deskripsi ide aplikasi menjadi cetak biru teknis lengkap.
- **Output yang Dihasilkan**:
    1. **Dokumen PRD**: Berisi ringkasan eksekutif, tabel masalah vs solusi, analisis peran pengguna (_user persona_), detail fitur per modul, dan non-functional requirements.
    2. **Database Schema**: Perancangan tabel data relasional lengkap dengan nama kolom, tipe data SQL, relasi kunci (_Foreign Key_), timestamps, dan kolom soft-delete.
    3. **Roadmap Belajar/Kerja**: Checklist langkah konkret pemrograman terstruktur (misal: _"Jalankan migration X, buat Controller Y"_) lengkap dengan estimasi waktu pengerjaan realistis.
    4. **Tech Stack & Estimasi Biaya**: Pemilihan teknologi yang cocok beserta perhitungan biaya infrastruktur (sekali bayar & bulanan) yang disesuaikan dengan pasar Indonesia.

#### D. Modifikasi Proyek Berbasis Kecerdasan Buatan (AI)

- **Deskripsi**: Spesifikasi proyek yang sudah di-generate tidak bersifat kaku. Pengguna dapat menuliskan instruksi perubahan (misal: _"Ubah database dari MySQL ke PostgreSQL"_ atau _"Ganti framework frontend ke Vue.js"_).
- **Cara Kerja**: Sistem akan mengirimkan instruksi revisi ke model AI, memproses ulang data secara dinamis di backend, dan memperbarui seluruh skema database, roadmap, serta biaya dalam waktu 2 menit dengan indikator countdown timer yang interaktif.

#### E. Modul Konfirmasi Penghapusan Proyek (Delete Project)

- **Deskripsi**: Pengguna dapat menghapus proyek yang sudah tidak digunakan lagi melalui tombol "Hapus Project" di halaman detail.
- **Keamanan**: Untuk menghindari klik yang tidak disengaja, fitur ini dilengkapi dengan **Modal Konfirmasi Bahaya** bertema gelap dan border merah. Ketika dihapus, sistem akan menghapus seluruh data relasional terkait proyek tersebut secara berantai (_cascade_) di database.

#### F. Sistem Token SaaS & Pembayaran QRIS (Midtrans Sandbox)

- **Deskripsi**: Aktivitas berbasis AI memotong saldo token workspace: 10 token untuk membuat proyek baru dan 10 token untuk setiap perubahan lewat chat.
- **Pembayaran QRIS**:
    - Ketika token habis, pengguna dapat melakukan isi ulang melalui halaman _Token & harga_.
    - Kode QRIS dibuat oleh Midtrans dalam mode uji coba (_sandbox_), sehingga tidak ada uang sungguhan yang berpindah. Pembayaran dilakukan melalui simulator resmi Midtrans.
    - Halaman pembayaran menampilkan ringkasan pesanan, kode QRIS, dan hitung mundur 15 menit. Jika waktunya habis, pengguna dapat membuat kode QR baru.
    - **Efek Lunas**: Status pembayaran diperiksa otomatis ke Midtrans. Begitu lunas, token langsung masuk ke workspace, halaman berubah menjadi bukti pembayaran, dan pengguna menerima pesan di Inbox.
- **Panel Admin**: Menu _Pembayaran_ menampilkan status setiap transaksi (Berhasil, Menunggu, atau Gagal) beserta detailnya, sedangkan menu _Kelola token_ menampilkan saldo token dan riwayat transaksinya.

#### G. Halaman Analytics & Radar Teknologi

- **Deskripsi**: Menyediakan visualisasi data proyek yang berada di dalam workspace aktif saat ini.
- **Komponen**:
    - **Grafik Radar Teknologi**: Menampilkan persentase sebaran pemakaian teknologi. Menggunakan algoritma pintar untuk memecah teknologi komposit (seperti _"React & Tailwind"_ dihitung sebagai dua teknologi terpisah) dan menyamakan sinonim kata kunci (_keyword mapping_).
    - **Scrollable Timeline Log**: Log riwayat transaksi token dan aktivitas AI yang disajikan dalam bentuk linimasa bergaya futuristik yang dapat digulir (_scrollable_) secara mandiri agar layout halaman tetap rapi.

#### H. Tautan Berbagi Publik & Ekspor Konteks AI (Markdown)

- **Deskripsi**: Proyek yang dibuat dapat dibagikan kepada pihak eksternal (seperti klien atau investor) tanpa mengharuskan mereka untuk mendaftar akun atau login.
- **Fitur Tambahan**:
    - **Halaman Publik Khusus**: Menampilkan seluruh data proyek dengan layout minimalis dan responsif.
    - **Tombol Salin & Unduh**: Memudahkan pengunjung menyalin isi dokumen PRD atau mengunduhnya langsung sebagai file `.md` (Markdown) ke perangkat lokal mereka.
    - **Raw AI Context (`?format=raw`)**: Menyediakan endpoint teks mentah (Markdown murni) yang dirancang khusus agar dapat langsung disalin dan dibaca oleh AI coding agent lainnya (seperti Claude, Cursor, Copilot) untuk langsung menghasilkan baris kode aplikasi secara instan.

#### I. Halaman Error Kustom Bertema Gelap (403, 404, 500)

- **Deskripsi**: Apabila terjadi kesalahan rute, ketidaktersediaan halaman, atau error server, platform menyajikan halaman error kustom yang mewah.
- **Aset Desain**: Desain minimalis dengan latar belakang hitam pekat dipadukan efek pendaran cahaya neon yang lembut (_glowing neon shadows_) sesuai jenis errornya (Hijau untuk 404, Kuning untuk 403, dan Merah untuk 500) dilengkapi tombol navigasi kembali ke beranda.

---

### 5. PENJELASAN ALUR & TAMPILAN HALAMAN (PAGES)

Untuk memberikan gambaran operasional sistem, berikut adalah penjelasan alur dan visualisasi dari tiap halaman yang ada pada platform Ideora:

#### A. Halaman Landing Page (Beranda Utama)

- **Fungsi**: Halaman perkenalan publik untuk menarik pengguna baru dan mengenalkan proposisi nilai platform.
- **Tampilan**: Desain modern minimalis bertema gelap (_dark mode_) dengan tipografi elegan dari Google Fonts, visualisasi alur kerja AI, serta tombol navigasi interaktif untuk masuk ke sistem (_Call-to-Action_).

#### B. Halaman Login Page (Masuk Akun)

- **Fungsi**: Gerbang masuk pengguna ke dalam dashboard aplikasi secara aman.
- **Tampilan**: Dibagi menjadi dua sisi yang seimbang:
    - **Sisi Kiri**: Menyajikan ilustrasi grafis latar belakang abstrak premium dan teks penjelas sistem.
    - **Sisi Kanan**: Menyajikan kotak login minimalis yang menyediakan opsi masuk cepat _Single Sign-On_ berupa tombol integrasi Google dan GitHub.

#### C. Halaman Dashboard Home (Beranda Dashboard)

- **Fungsi**: Pusat navigasi utama pengguna setelah berhasil masuk akun untuk memantau workspace aktif dan daftar proyek.
- **Tampilan**: Menyajikan grid kartu (_cards_) responsif dari proyek-proyek yang telah di-generate, panel pintasan workspace di sisi kiri, serta space kosong (_spacing_) proporsional di bagian bawah grid agar visual bersih dan nyaman dilihat.

#### D. Halaman Buat Project Baru (Create Project Wizard)

- **Fungsi**: Formulir interaktif berbasis langkah-langkah (_wizard form_) untuk menampung ide dan parameter proyek dari pengguna.
- **Tampilan**:
    - **Formulir Input**: Area teks deskripsi dilengkapi dengan scrollbar kustom tipis yang serasi dengan tema gelap serta handles resize dinonaktifkan (`resize-none`) agar layout textarea tetap rapi.
    - **Layar Loading AI**: Animasi putaran spinner, indikator countdown estimasi waktu 120 detik, dan teks langkah perancangan AI (analisis ide, penentuan fitur PRD, perancangan arsitektur, setup roadmap belajar) yang menyala secara bertahap saat proses generate berjalan.

#### E. Halaman Detail Project (Project Show)

- **Fungsi**: Halaman rincian spesifikasi teknis lengkap dari hasil rancangan AI untuk proyek terpilih.
- **Tampilan**: Tab horizontal responsif untuk berpindah cepat antar-detail:
    - **Tech Stack**: Menampilkan kartu icon dan penjelasan setiap teknologi.
    - **Roadmap**: Daftar checklist langkah pemrograman konkret (file apa yang dibuat, migrasi apa yang dijalankan).
    - **Skema Database**: Rincian struktur tabel relasional dan kolom.
    - **Biaya**: Tabel estimasi biaya rill infrastruktur server & domain.
    - **Export Context**: Panel untuk mengunduh spesifikasi sebagai berkas `.md` lokal atau menyalin tautan raw Markdown.
    - **Header Aksi**: Tombol **"Hapus Project"** (mengaktifkan modal konfirmasi bahaya `⚠️`), **"Ubah Project"** (mengaktifkan modal prompt perubahan AI), dan **"Lihat PRD"** (modal pop-up dokumen PRD penuh).

#### F. Halaman Pengaturan / Kelola Workspace (Manage Workspace Modal)

- **Fungsi**: Modal dialog multi-fungsi untuk mengonfigurasi workspace aktif.
- **Tampilan**: Panel vertikal rapi di sisi kiri dengan navigasi ikon SVG premium (tanpa emoji kasar) untuk mengatur Token, Anggota Kolaborasi, Ganti Nama Workspace, Hapus Workspace, dan Keluar Workspace.
    - **Konfirmasi Keluar**: Dilengkapi modal dialog konfirmasi bahaya kustom berwarna merah gelap untuk menggantikan alert `confirm()` bawaan browser yang kaku.

#### G. Halaman Pembelian & Pricing (Pricing Page)

- **Fungsi**: Halaman pembelian token koin untuk menambah kuota kuota pembuatan proyek AI.
- **Tampilan**: Grid pilihan paket token dengan tombol beli interaktif. Setelah paket dipilih, pengguna diarahkan ke halaman pembayaran QRIS (Midtrans Sandbox) yang mendeteksi status lunas secara otomatis.

#### H. Halaman Inbox & Notifikasi (Inbox Page)

- **Fungsi**: Mengelola pesan masuk, pengumuman, dan undangan kolaborasi tim.
- **Tampilan**: Daftar pesan bergaya email client modern dengan indikator status pesan belum dibaca, tombol tandai telah dibaca, serta tombol aksi terima/tolak undangan kolaborasi langsung.

#### I. Halaman Berbagi Publik (Public Shared Project Page)

- **Fungsi**: Halaman khusus publik tanpa perlu login agar pengguna bisa membagikan hasil rancangan proyek ke pihak luar.
- **Tampilan**: Tampilan bersih dokumen proyek lengkap dengan tombol copy teks ke clipboard, download file README.md lokal, dan raw text format query.
