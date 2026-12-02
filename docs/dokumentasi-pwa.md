# Dokumentasi PWA (Progressive Web App) Soho Coffee

Dokumentasi teknis ini menjelaskan implementasi dan cara kerja fitur **Progressive Web App (PWA)** pada aplikasi **Soho Coffee - Digital Loyalty & POS**.

---

## 1. Ikhtisar Implementasi

Implementasi PWA pada aplikasi ini dirancang dengan tiga tujuan utama:
1. **Akses cepat dari layar utama (*Home Screen*)**: Pelanggan dan staf kasir dapat memasang aplikasi web di Android, iOS, maupun desktop sehingga terbuka dalam jendela penuh (`standalone`) tanpa bilah alamat browser.
2. **Pintasan sesuai peran (*App Shortcuts*)**: Mendukung pintasan langsung ke **Kartu Member** (`/app`) dan **Layar Kasir (POS)** (`/pos`) dari ikon aplikasi.
3. **Caching aset statis yang aman untuk aplikasi transaksional**: Aset statis seperti bundle Vite, ikon, dan manifest di-cache oleh Service Worker, sedangkan seluruh halaman HTML dan permintaan mutasi data sengaja tidak di-cache agar sesi autentikasi Laravel, token CSRF, saldo poin, dan transaksi kasir selalu mutakhir.

---

## 2. Peta Berkas Implementasi

| Berkas | Peran dalam Implementasi PWA |
| :--- | :--- |
| `public/manifest.json` | Definisi identitas aplikasi, `start_url`, mode tampilan `standalone`, ikon aplikasi, dan pintasan (*shortcuts*). |
| `public/sw.js` | Service Worker untuk precache aset statis, pembersihan cache versi lama, dan strategi *cache-first* khusus aset lokal. |
| `public/icons/*` | Kumpulan aset ikon PWA (`Logo.png`, `icon-192x192.png`, `icon-512x512.png`, `apple-touch-icon.png`, `icon.svg`, `logo-black.png`). |
| `resources/views/components/head.blade.php` | Menautkan `/manifest.json`, meta tag tema, ikon Apple Touch, dan meta tag mode web app untuk Android dan iOS. |
| `resources/js/app.js` | Mendaftarkan Service Worker `/sw.js` dan mendefinisikan `Alpine.store('pwa')` untuk deteksi platform, prompt instalasi, dan status dismiss banner. |
| `resources/views/components/pwa-modals.blade.php` | Komponen modal panduan pemasangan manual untuk **iOS Safari** dan **Android fallback** (dipakai oleh layout `customer`, `admin`, dan `guest`). |
| `resources/views/components/layouts/customer.blade.php` | Menyediakan tombol **Pasang App** di header, banner promosi instalasi yang bisa ditutup selama 24 jam, dan `<x-pwa-modals />`. |
| `resources/views/components/layouts/admin.blade.php` | Menyediakan tombol **Install App** di header back office dan `<x-pwa-modals />`. |
| `resources/views/components/layouts/guest.blade.php` | Memuat `<x-pwa-modals />` untuk halaman login staf dan layar kasir POS. |
| `resources/views/pos/index.blade.php` | Menyediakan tombol **Install POS** pada header layar kasir. |
| `resources/views/auth/login.blade.php` | Menyediakan tombol **Install Soho Coffee** pada halaman login staf. |
| `resources/views/home.blade.php` & `resources/views/landing.blade.php` | Menyediakan bagian **Simpan di Layar Utama HP** beserta modal panduan pemasangan inline yang terhubung ke `$store.pwa`. |

---

## 3. Detail Implementasi per Komponen

### 3.1. Web App Manifest (`public/manifest.json`)

Berkas `public/manifest.json` memberi tahu sistem operasi dan browser cara memasang serta menampilkan aplikasi:

- **Identitas**: `name` adalah `"Soho Coffee - Digital Loyalty & POS"`, dengan `short_name` `"Soho Coffee"`.
- **Titik Masuk & Ruang Lingkup**:
  - `start_url`: `"/app"` (saat ikon aplikasi dibuka, pengguna langsung diarahkan ke portal member).
  - `scope`: `"/"` (mencakup seluruh rute aplikasi termasuk `/`, `/petunjuk`, `/app/*`, `/pos/*`, dan `/admin/*`).
- **Tampilan**:
  - `display`: `"standalone"` (tampil layaknya aplikasi native tanpa address bar).
  - `orientation`: `"portrait-primary"`.
  - `background_color` & `theme_color`: `"#1c325c"`.
- **Ikon (`icons`)**:
  - `/icons/Logo.png` (`716x757`, `purpose: "any"`)
  - `/icons/icon-192x192.png` (`192x192`, `purpose: "any"`)
  - `/icons/icon-512x512.png` (`512x512`, `purpose: "any"` dan duplikat terpisah dengan `purpose: "maskable"` untuk ikon adaptif Android)
- **Pintasan Aplikasi (`shortcuts`)**:
  - **Kartu Member** (`Member`) mengarah ke `/app`.
  - **Layar Kasir (POS)** (`Kasir`) mengarah ke `/pos`.

### 3.2. Metadata HTML & Dukungan iOS (`resources/views/components/head.blade.php`)

Setiap halaman memuat komponen `<x-head>` yang menyisipkan tag berikut:

```html
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#1c325c">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192x192.png">
<link rel="icon" type="image/svg+xml" href="/icons/icon.svg">
```

Tag `apple-mobile-web-app-*` dan `apple-touch-icon` memastikan perangkat iOS/iPadOS tetap memiliki nama aplikasi, ikon layar utama, dan mode layar penuh saat pengguna memilih *Add to Home Screen* di Safari.

### 3.3. Service Worker & Strategi Cache (`public/sw.js`)

Service Worker menggunakan nama cache `const CACHE_NAME = 'soho-coffee-v3'` dengan siklus hidup berikut:

1. **Fase `install`**:
   - Membuka cache `soho-coffee-v3`.
   - Melakukan precache terhadap daftar `STATIC_ASSETS`:
     - `/manifest.json`
     - `/icons/Logo.png`
     - `/icons/icon-192x192.png`
     - `/icons/icon-512x512.png`
     - `/icons/apple-touch-icon.png`
     - `/icons/icon.svg`
     - `/favicon.ico`
   - Memanggil `self.skipWaiting()` agar Service Worker versi baru langsung aktif tanpa menunggu seluruh tab ditutup.

2. **Fase `activate`**:
   - Membaca seluruh kunci cache di browser (`caches.keys()`).
   - Menghapus semua cache yang namanya bukan `soho-coffee-v3`.
   - Memanggil `self.clients.claim()` agar halaman yang sedang terbuka langsung dikendalikan Service Worker aktif.

3. **Fase `fetch`**:
   - **Pengecualian (Network-Only)**: Jika `request.method !== 'GET'` atau `request.mode === 'navigate'`, Service Worker langsung `return` tanpa mencegat permintaan. Ini mencegah token CSRF kedaluwarsa, respons halaman login/POS yang usang, atau data saldo poin yang tidak sinkron.
   - **Cache-First + Runtime Caching**: Hanya berlaku untuk permintaan same-origin (`url.origin === location.origin`) dengan awalan path:
     - `/build/` (bundle CSS & JS hasil Vite)
     - `/icons/`
     - `/manifest.json`
   - Alurnya: cek `caches.match(request)`. Jika ada di cache, langsung kembalikan. Jika belum ada, ambil lewat `fetch(request)`, dan apabila status HTTP adalah `200`, simpan salinannya (`response.clone()`) ke `soho-coffee-v3`.

### 3.4. Registrasi Service Worker & State Alpine.js (`resources/js/app.js`)

#### Registrasi Service Worker
Saat halaman selesai dimuat (`window.addEventListener('load', ...)`), jika browser mendukung `serviceWorker`, aplikasi memanggil:

```js
navigator.serviceWorker.register('/sw.js').catch(() => {
    // SW registration fallback
});
```

Kegagalan registrasi (misalnya di lingkungan HTTP non-localhost atau mode privat ketat) ditangani diam-diam agar tidak memutus fungsi utama halaman.

#### Alpine Store `$store.pwa`
`Alpine.store('pwa', ...)` memusatkan seluruh logika deteksi perangkat dan UI instalasi:

| State / Method | Fungsi |
| :--- | :--- |
| `isStandalone` | Bernilai `true` jika aplikasi dibuka dari ikon terpasang (`matchMedia('(display-mode: standalone)').matches` atau `window.navigator.standalone === true`). |
| `canPrompt` | Kebalikan dari `isStandalone` (`!this.isStandalone`). Tombol dan banner pasang hanya tampil jika bernilai `true`. |
| `isIOS` | Mendeteksi iPhone/iPad/iPod melalui `userAgent`, termasuk iPadOS modern yang melapor sebagai `MacIntel` dengan `maxTouchPoints > 1`. |
| `deferredPrompt` | Menyimpan objek event `beforeinstallprompt` dari Chromium/Android agar bisa dipicu saat pengguna menekan tombol pasang. |
| `dismissed` | Menentukan apakah banner pasang pada portal pelanggan disembunyikan. Jika `localStorage` memiliki `pwa_install_dismissed_at` kurang dari 24 jam yang lalu, nilai awalnya `true`. |
| `showIOSModal` / `showAndroidModal` | Mengontrol visibilitas modal panduan pemasangan manual untuk iOS Safari atau browser Android tanpa native prompt. |
| `init()` | Menjalankan deteksi standalone, iOS, cek `localStorage`, serta mendaftarkan listener `beforeinstallprompt` (dengan `e.preventDefault()`) dan `appinstalled`. |
| `dismiss()` | Mengatur `dismissed = true` dan mencatat timestamp saat ini ke `localStorage` (`pwa_install_dismissed_at`). |
| `install()` | Menjalankan alur instalasi bertingkat: iOS -> buka `showIOSModal`; ada `deferredPrompt` -> tampilkan dialog instalasi bawaan browser (`prompt()`); tidak ada `deferredPrompt` -> buka `showAndroidModal`. |
| `closeModals()` | Menutup kedua modal panduan (`showIOSModal = false`, `showAndroidModal = false`). |

Saat event `appinstalled` dipicu oleh browser, store langsung mereset `deferredPrompt`, menandai `isStandalone = true`, menyembunyikan seluruh tombol/banner (`canPrompt = false`, `dismissed = true`), dan menutup modal panduan.

### 3.5. Titik Masuk Antarmuka & Modal Panduan

| Area Aplikasi | Elemen UI Pemasangan | Modal Panduan yang Digunakan |
| :--- | :--- | :--- |
| **Portal Pelanggan** (`customer.blade.php`) | Tombol **Pasang App** di header + banner **Simpan ke layar utama HP** (`Pasang` / `Tutup`, disembunyikan saat cetak lewat `data-print-hide`). | `<x-pwa-modals />` |
| **Panel Admin / Owner** (`admin.blade.php`) | Tombol **Install App** di pojok kanan atas header. | `<x-pwa-modals />` |
| **Layar Kasir POS** (`pos/index.blade.php`) | Tombol **Install POS** di header POS. | `<x-pwa-modals />` (via `layouts/guest.blade.php`) |
| **Login Staf** (`auth/login.blade.php`) | Tombol **Install Soho Coffee** di bagian bawah kartu login. | `<x-pwa-modals />` (via `layouts/guest.blade.php`) |
| **Beranda & Petunjuk** (`home.blade.php`, `landing.blade.php`) | Tombol **Pasang di HP** pada seksi *Simpan di Layar Utama HP* (berubah menjadi teks *"Sudah terpasang di perangkat ini."* saat `canPrompt === false`). | Modal inline bawaan halaman (terhubung ke `$store.pwa`) |

Seluruh modal panduan mendukung penutupan melalui tombol `Tutup` / `Saya Mengerti`, klik area gelap di luar modal (*backdrop*), maupun tombol keyboard `Escape` (`x-on:keydown.escape.window="$store.pwa.closeModals()"`).

---

## 4. Diagram Alur Cara Kerja

### 4.1. Alur Pemasangan Aplikasi (`$store.pwa.install()`)

```mermaid
flowchart TD
    A["Halaman Dimuat (init)"] --> B{"Mode Standalone?"}
    B -- "Ya" --> C["canPrompt = false (Sembunyikan tombol & banner pasang)"]
    B -- "Tidak" --> D["canPrompt = true (Tampilkan tombol pasang)"]
    D --> E["Browser memicu beforeinstallprompt?"]
    E -- "Ya (Chrome/Edge/Android)" --> F["e.preventDefault() & simpan ke deferredPrompt"]
    E -- "Tidak (iOS Safari / Browser lain)" --> G["deferredPrompt = null"]
    F --> H["Pengguna klik tombol Pasang"]
    G --> H
    H --> I{"Perangkat iOS / iPadOS?"}
    I -- "Ya" --> J["Buka Modal Panduan iOS Safari (showIOSModal = true)"]
    I -- "Tidak" --> K{"deferredPrompt tersedia?"}
    K -- "Ya" --> L["Panggil deferredPrompt.prompt()"]
    L --> M{"Pengguna pilih Accepted?"}
    M -- "Ya" --> N["dismiss() + event appinstalled mematikan canPrompt"]
    M -- "Tidak" --> O["Reset deferredPrompt = null"]
    K -- "Tidak" --> P["Buka Modal Panduan Android Fallback (showAndroidModal = true)"]
```

### 4.2. Alur Permintaan Jaringan pada Service Worker (`public/sw.js`)

```mermaid
flowchart TD
    R["Request Masuk ke Service Worker"] --> M{"Method === GET dan mode !== navigate?"}
    M -- "Tidak (POST/PUT/DELETE/HTML Page)" --> NET1["Lewati SW (Langsung ke Server Laravel)"]
    M -- "Ya" --> ORG{"Same-Origin dan path /build/*, /icons/*, atau /manifest.json?"}
    ORG -- "Tidak (API/Storage/External)" --> NET2["Lewati SW (Langsung ke Jaringan)"]
    ORG -- "Ya" --> CM{"Ada di Cache soho-coffee-v3?"}
    CM -- "Ya" --> HIT["Kembalikan dari Cache (Cache-First)"]
    CM -- "Tidak" --> FETCH["Ambil dari Server (fetch)"]
    FETCH --> OK{"Status HTTP === 200?"}
    OK -- "Ya" --> PUT["Simpan salinan ke Cache soho-coffee-v3 & kembalikan respons"]
    OK -- "Tidak" --> RET["Kembalikan respons tanpa menyimpan ke Cache"]
```

---

## 5. Cara Kerja End-to-End

1. **Kunjungan Pertama**:
   - Browser membaca `<link rel="manifest" href="/manifest.json">` dari `<x-head>`.
   - Setelah `window.load`, `resources/js/app.js` mendaftarkan `/sw.js`.
   - Service Worker menjalankan event `install` untuk precache manifest dan ikon ke `soho-coffee-v3`, lalu `activate` untuk membersihkan cache versi sebelumnya.
2. **Penawaran Pemasangan**:
   - Pada portal pelanggan (`/app/*`), banner **Simpan ke layar utama HP** muncul otomatis selama belum dalam mode `standalone` dan belum ditutup dalam 24 jam terakhir.
   - Jika pengguna menekan **Tutup**, waktu penutupan dicatat di `localStorage` (`pwa_install_dismissed_at`), sehingga banner tidak muncul lagi selama 24 jam, sementara tombol **Pasang App** di header tetap dapat diakses kapan saja.
3. **Proses Instalasi Berdasarkan Perangkat**:
   - **Android (Chrome / Edge dengan `beforeinstallprompt`)**: Klik **Pasang** langsung membuka dialog pemasangan native browser. Setelah terpasang, event `appinstalled` menyembunyikan seluruh tombol instalasi.
   - **Android / Browser lain tanpa `beforeinstallprompt`**: Klik **Pasang** membuka modal panduan 3 langkah melalui menu browser (`⋮` -> *Pasang aplikasi* / *Tambahkan ke Layar Utama*).
   - **iOS / iPadOS Safari**: Karena Safari tidak mendukung `beforeinstallprompt`, klik **Pasang** membuka modal panduan 3 langkah (*Bagikan/Share* -> *Tambah ke Layar Utama* -> *Tambah*).
4. **Penggunaan Setelah Terpasang**:
   - Pengguna mengetuk ikon **Soho Coffee** di layar utama HP; aplikasi terbuka langsung ke `/app` (atau `/pos` jika membuka lewat shortcut *Kasir*) dalam tampilan `standalone`.
   - Aset CSS/JS Vite di `/build/*` dan ikon di `/icons/*` dimuat cepat dari cache `soho-coffee-v3`, sedangkan seluruh halaman HTML, autentikasi OTP/PIN, penukaran voucer, dan transaksi POS selalu berkomunikasi langsung ke server Laravel.

---

## 6. Deployment, Pemeliharaan & Batasan

### Prasyarat Produksi
- **Wajib HTTPS**: Service Worker dan event `beforeinstallprompt` hanya aktif pada origin aman (`https://...`) atau `http://localhost` saat pengembangan lokal.
- **Asset Build**: Pastikan `npm run build` selalu dijalankan sebelum deployment agar berkas di `public/build/` diperbarui dengan hash baru yang otomatis di-cache ulang oleh Service Worker.

### Pembaruan Versi Cache (`CACHE_NAME`)
Jika ada perubahan pada berkas statis non-hashed (seperti `/manifest.json` atau berkas di `/icons/`):
1. Naikkan nilai konstanta `CACHE_NAME` di `public/sw.js` (misalnya dari `'soho-coffee-v3'` menjadi `'soho-coffee-v4'`).
2. Saat pengguna membuka aplikasi kembali, Service Worker baru akan melakukan precache ulang dan otomatis menghapus cache versi lama pada fase `activate`.

### Verifikasi & Debugging
Di Chrome/Edge Desktop:
1. Buka **DevTools** -> tab **Application**.
2. Periksa panel **Manifest**: pastikan nama, `start_url: /app`, ikon, dan `shortcuts` terbaca tanpa error.
3. Periksa panel **Service Workers**: pastikan `/sw.js` berstatus `activated and is running`.
4. Periksa panel **Cache Storage**: pastikan terdapat entri `soho-coffee-v3` berisi manifest, ikon, dan berkas `/build/*`.

### Batasan Saat Ini & Catatan Teknis
- **Tidak mendukung mode offline penuh untuk halaman HTML/transaksi**: Sesuai desain pada `public/sw.js`, navigasi halaman (`request.mode === 'navigate'`) dan request non-`GET` sengaja tidak di-cache demi menjaga keamanan sesi, token CSRF, dan konsistensi stok/poin real-time.
- **Berkas `public/favicon.ico`**: Saat ini `public/favicon.ico` tercantum di `STATIC_ASSETS` pada `public/sw.js` dengan ukuran 0 byte. Disarankan mengisi berkas favicon valid agar precache dan tampilan ikon tab browser lebih optimal.

