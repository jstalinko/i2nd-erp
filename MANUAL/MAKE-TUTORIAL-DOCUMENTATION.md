# MAKE-TUTORIAL-DOCUMENTATION.md
# PRD — Tutorial & Documentation Generator with Antigravity

- **Lokasi:** `MANUAL/MAKE-TUTORIAL-DOCUMENTATION.md`
- **Status:** Draft PRD
- **Target:** Gemini CLI / Antigravity CLI (`agy`) dan Antigravity IDE
- **Bahasa dokumentasi:** Bahasa Indonesia
- **Output:** Tutorial Markdown dengan screenshot aktual dari aplikasi localhost.

---

# 1. Product Overview

## 1.1 Latar Belakang

Project ERP toko handphone memiliki banyak modul, fitur, role, dan workflow operasional. Pengguna membutuhkan dokumentasi yang mudah dipahami, lengkap dengan gambar aktual dari aplikasi.

Pembuatan tutorial secara manual membutuhkan waktu karena developer harus:

1. Membuka aplikasi.
2. Login menggunakan akun demo.
3. Menavigasi halaman.
4. Menjalankan skenario.
5. Mengambil screenshot.
6. Menyimpan gambar.
7. Menulis penjelasan.
8. Memasukkan gambar ke Markdown.
9. Memastikan tutorial sesuai dengan implementasi terbaru.

Kita ingin mengotomatisasi pekerjaan tersebut menggunakan Gemini melalui Antigravity CLI dan Antigravity IDE.

## 1.2 Tujuan

Membuat sistem dokumentasi yang dapat:

- Membaca source code dan memahami fitur aplikasi.
- Mengidentifikasi halaman dan workflow.
- Menjalankan aplikasi localhost.
- Membuka browser menggunakan kemampuan browser automation Antigravity.
- Melakukan interaksi UI.
- Mengambil screenshot halaman secara otomatis.
- Menyimpan screenshot ke folder `MANUAL/assets/`.
- Membuat tutorial Markdown.
- Menambahkan caption dan penjelasan pada gambar.
- Memverifikasi tutorial berdasarkan UI aktual.
- Memperbarui dokumentasi ketika UI berubah.

## 1.3 Prinsip Utama

**AI tidak boleh mengarang tampilan aplikasi.**

Seluruh screenshot harus berasal dari browser yang benar-benar membuka aplikasi.

AI tidak boleh:
- Membuat screenshot palsu.
- Menggunakan gambar generatif sebagai pengganti screenshot UI.
- Mengarang nama tombol.
- Mengarang URL atau route.
- Mengarang hasil transaksi.
- Mengklaim screenshot tersimpan padahal file tidak ada.
- Menandai tutorial verified sebelum diuji.

---

# 2. Target Pengguna

| Pengguna | Kebutuhan |
|---|---|
| Owner | Memahami fitur ERP dan laporan |
| Admin | Memahami konfigurasi sistem |
| Manager | Memahami approval dan monitoring |
| Kasir | Memahami penjualan dan pembayaran |
| Staff Gudang | Memahami stok dan transfer |
| Teknisi | Memahami workflow servis |
| Purchasing | Memahami pembelian barang |
| Finance | Memahami transaksi keuangan |
| Developer | Memelihara dokumentasi teknis |
| QA | Memverifikasi langkah tutorial |

---

# 3. Struktur Folder

Buat seluruh dokumentasi di dalam folder `MANUAL/`.

Struktur yang direkomendasikan:

```text
MANUAL/
│
├── README.md
├── MAKE-TUTORIAL-DOCUMENTATION.md
│
├── 00-GETTING-STARTED/
│   ├── 01-login.md
│   ├── 02-dashboard.md
│   └── 03-navigasi-aplikasi.md
│
├── 01-ADMIN/
│   ├── 01-manajemen-user.md
│   ├── 02-role-permission.md
│   └── 03-manajemen-cabang.md
│
├── 02-MASTER-DATA/
│
├── 03-INVENTORY/
│
├── 04-PURCHASING/
│
├── 05-SALES-POS/
│
├── 06-STOCK-TRANSFER/
│
├── 07-SERVICE/
│
├── 08-USED-PHONE/
│
├── 09-FINANCE/
│
├── 10-REPORTS/
│
├── 90-TROUBLESHOOTING/
│
└── assets/
    ├── getting-started/
    ├── admin/
    ├── master-data/
    ├── inventory/
    ├── purchasing/
    ├── sales/
    ├── stock-transfer/
    ├── service/
    ├── used-phone/
    ├── finance/
    └── reports/
```

Catatan:

Struktur di atas adalah usulan. Agent harus memeriksa fitur yang benar-benar tersedia sebelum membuat tutorial modul.

Jangan membuat tutorial untuk fitur yang belum diimplementasikan.

---

# 4. Standar Format Tutorial

Setiap tutorial wajib menggunakan format yang konsisten.

Contoh:

```markdown
# Tutorial Login Aplikasi

> **Untuk:** Semua pengguna
>
> **Tujuan:** Memahami cara login ke aplikasi ERP.
>
> **Prasyarat:** Memiliki akun yang sudah dibuat oleh administrator.
>
> **Terakhir diverifikasi:** 2026-12-17

## 1. Membuka Halaman Login

Buka browser dan akses alamat aplikasi.

![Halaman Login](../assets/getting-started/01-login-page.png)

*Gambar 1. Tampilan halaman login aplikasi ERP.*

## 2. Mengisi Username dan Password

Masukkan username dan password yang sudah diberikan administrator.

![Form Login](../assets/getting-started/02-login-form.png)

*Gambar 2. Form untuk memasukkan kredensial pengguna.*

## 3. Klik Tombol Login

Klik tombol Login untuk masuk ke aplikasi.

**Hasil yang diharapkan:**

Pengguna berhasil masuk dan diarahkan ke halaman dashboard.

## Troubleshooting

Jika login gagal:
- Periksa username.
- Periksa password.
- Hubungi administrator jika akun terkunci.
```

## Aturan penulisan

1. Gunakan Bahasa Indonesia.
2. Jelaskan satu tindakan utama per langkah.
3. Gunakan nama tombol sesuai UI aktual.
4. Sertakan screenshot jika langkah berhubungan dengan UI.
5. Berikan caption pada setiap screenshot.
6. Gunakan alt text yang menjelaskan isi gambar.
7. Jelaskan hasil yang diharapkan.
8. Sertakan troubleshooting jika diperlukan.
9. Jangan menampilkan password atau informasi rahasia.
10. Hindari penjelasan teknis yang tidak dibutuhkan pengguna akhir.

---

# 5. Browser Automation

## 5.1 Target

Browser automation menggunakan Antigravity sebagai jalur utama.

Ada tiga kemungkinan environment:

1. Antigravity CLI.
2. Antigravity IDE.
3. Antigravity App dengan browser bawaan, jika tersedia.

Agent harus mendeteksi environment aktual dan tidak mengasumsikan seluruh kemampuan tersedia di setiap versi.

## 5.2 Antigravity CLI

Agent dapat menggunakan perintah browser Antigravity:

```text
/browser
```

Contoh instruksi:

```text
/browser

Open http://localhost:3000/login.

Use a 1440x900 desktop viewport.

Use the demo account documented in this repository.

Login to the application.

Navigate to Inventory.

Wait until the page is fully loaded.

Capture a screenshot of the Inventory page.

Do not create, update, delete, or submit any business transaction.

Report:
- Current URL
- Current page
- Viewport size
- Screenshot artifact
- Console errors
- Failed network requests
```

Agent harus memeriksa dokumentasi dan versi Antigravity yang sedang digunakan.

## 5.3 Antigravity IDE

Antigravity IDE juga dapat digunakan untuk menjalankan browser workflow melalui kemampuan browser agent yang tersedia.

Alur:

1. Buka repository di Antigravity IDE.
2. Pastikan aplikasi berjalan di localhost.
3. Buka panel agent.
4. Gunakan `/browser`.
5. Berikan instruksi halaman yang akan diuji.
6. Minta screenshot aktual.
7. Verifikasi hasil screenshot.
8. Simpan gambar ke folder `MANUAL/assets/`.

Untuk integrasi browser berbasis Chrome DevTools, periksa ketersediaan Node.js, `npx`, Google Chrome, dan remote debugging.

Jangan menganggap semua mode IDE, Remote SSH, Dev Container, atau cloud workspace dapat mengakses browser lokal dengan cara yang sama.

## 5.4 Antigravity App

Jika Antigravity App memiliki built-in browser yang tersedia pada versi dan akun pengguna, fitur tersebut dapat digunakan sebagai alternatif.

Agent harus membedakan:
- Built-in browser Antigravity App.
- Browser automation berbasis Chrome DevTools.
- Browser automation eksternal seperti Playwright.

Ketiganya tidak boleh dianggap sebagai satu mekanisme yang sama.

## 5.5 Chrome Remote Debugging

Untuk environment yang membutuhkan koneksi Chrome lokal:

1. Jalankan Google Chrome.
2. Buka:

```text
chrome://inspect/#remote-debugging
```

3. Aktifkan remote debugging.
4. Setujui prompt koneksi jika diminta.
5. Pastikan browser dapat diakses oleh agent.
6. Jalankan browser workflow.

Jangan menyimpan session file, cookie, atau kredensial browser ke repository.

---

# 6. Screenshot Automation

## 6.1 Tujuan

Mengambil screenshot secara otomatis dari halaman localhost dan menggunakannya dalam tutorial Markdown.

## 6.2 Screenshot yang Dibutuhkan

Contoh:

| Modul | Halaman | Screenshot |
|---|---|---|
| Login | Login | login-page.png |
| Dashboard | Dashboard | dashboard.png |
| Inventory | Daftar stok | inventory-list.png |
| Inventory | Detail produk | inventory-detail.png |
| Sales | POS | pos-screen.png |
| Purchasing | Purchase Order | purchase-order.png |
| Service | Tiket servis | service-ticket.png |
| Finance | Laporan keuangan | financial-report.png |

Daftar tersebut harus disesuaikan dengan halaman yang benar-benar tersedia.

## 6.3 Ukuran Screenshot

Default:

| Device | Viewport |
|---|---|
| Desktop | 1440 × 900 |
| Laptop | 1366 × 768 |
| Mobile | 390 × 844 |

Untuk tahap pertama, prioritaskan desktop.

Mobile ditambahkan pada halaman yang memang memiliki layout responsive dan membutuhkan tutorial mobile.

## 6.4 Format File

Gunakan PNG sebagai format default.

Contoh:

```text
MANUAL/assets/
├── inventory/
│   ├── 01-inventory-list.png
│   ├── 02-inventory-detail.png
│   └── 03-inventory-adjustment.png
│
└── sales/
    ├── 01-pos-screen.png
    ├── 02-pos-payment.png
    └── 03-pos-success.png
```

## 6.5 Penyimpanan Screenshot

Ini merupakan persyaratan penting.

Agent harus memastikan screenshot benar-benar tersimpan sebagai file di repository.

Contohnya:

```text
MANUAL/assets/inventory/01-inventory-list.png
```

Jangan menganggap screenshot artifact otomatis tersimpan di filesystem.

Jika browser menghasilkan screenshot sebagai artifact atau attachment, agent harus memastikan mekanisme ekspor atau penyimpanannya.

Jika tidak tersedia:
- Laporkan keterbatasannya.
- Jangan membuat file placeholder.
- Jangan membuat Markdown image link yang rusak.
- Gunakan fallback yang telah disetujui.

## 6.6 Fallback Screenshot

Jika Antigravity tidak dapat menyimpan screenshot langsung ke filesystem, pertimbangkan:

- Playwright.
- Chrome DevTools Protocol.
- Chrome DevTools MCP.

Fallback harus disetujui terlebih dahulu dan tidak boleh menambahkan dependency tanpa persetujuan.

Antigravity `/browser` tetap menjadi pilihan utama selama kapabilitasnya tersedia dan memenuhi kebutuhan.

---

# 7. Tutorial Generation Workflow

Workflow utama:

```text
Repository
    |
    v
Read Documentation and PRD
    |
    v
Analyze Source Code
    |
    v
Identify Available Features
    |
    v
Identify Routes and Pages
    |
    v
Start Localhost
    |
    v
Check Browser Availability
    |
    v
Open Browser
    |
    v
Login with Demo Account
    |
    v
Navigate to Target Page
    |
    v
Perform Safe UI Actions
    |
    v
Capture Screenshot
    |
    v
Save Screenshot to MANUAL/assets
    |
    v
Verify Screenshot Files
    |
    v
Generate Tutorial Markdown
    |
    v
Insert Screenshots
    |
    v
Verify Tutorial Against UI
    |
    v
Documentation Complete
```

---

# 8. Functional Requirements

## FR-01 — Repository Discovery

Agent harus:
- Membaca README.
- Membaca GEMINI.md.
- Membaca PRD terkait.
- Mengidentifikasi stack.
- Mengidentifikasi route.
- Mengidentifikasi role.
- Mengidentifikasi halaman UI.
- Mengidentifikasi command menjalankan aplikasi.
- Mengidentifikasi akun demo dan data seed.

Output:

```text
MANUAL/README.md
```

File tersebut berisi inventaris dokumentasi dan status fitur yang sudah diverifikasi.

## FR-02 — Feature Analysis

Agent harus memahami workflow aktual sebelum menulis tutorial.

Contoh inventory:

| Fitur | Route | Role | Status |
|---|---|---|---|
| Login | Aktual dari repository | Semua | Verified |
| Dashboard | Aktual dari repository | Admin | Verified |
| Inventory | Aktual dari repository | Gudang | Verified |

Jangan mengisi route atau status berdasarkan asumsi.

## FR-03 — Localhost Startup

Agent harus:
- Menemukan command startup dari repository.
- Menjalankan aplikasi di environment development.
- Memastikan server siap.
- Memastikan URL dapat dibuka.
- Tidak menghentikan proses lain tanpa izin.

Jangan melakukan reset database atau operasi destruktif hanya untuk mengambil screenshot.

## FR-04 — Browser Navigation

Agent harus mampu:
- Membuka localhost.
- Login menggunakan akun demo yang tersedia.
- Membuka menu.
- Menavigasi halaman.
- Menunggu halaman selesai loading.
- Memeriksa state halaman.
- Mengambil screenshot.

## FR-05 — Screenshot Generation

Agent harus:
- Mengambil screenshot halaman aktual.
- Menentukan viewport.
- Menggunakan nama file konsisten.
- Menyimpan gambar ke folder aset.
- Memverifikasi keberadaan file.
- Menghindari screenshot yang memperlihatkan data sensitif.

## FR-06 — Tutorial Authoring

Agent harus:
- Membuat file Markdown.
- Menjelaskan tujuan.
- Menjelaskan prasyarat.
- Menulis langkah demi langkah.
- Menyisipkan screenshot.
- Menambahkan caption.
- Menambahkan alt text.
- Menambahkan troubleshooting.

## FR-07 — Tutorial Verification

Agent harus mengulang langkah dan memastikan tutorial sesuai dengan UI aktual.

Setiap tutorial harus memiliki status:

- `DRAFT`
- `PARTIALLY VERIFIED`
- `VERIFIED`
- `NEEDS UPDATE`

## FR-08 — Documentation Maintenance

Jika halaman UI berubah, agent harus:
1. Mengidentifikasi tutorial terdampak.
2. Memeriksa screenshot lama.
3. Mengambil ulang screenshot jika diperlukan.
4. Memperbarui penjelasan.
5. Memeriksa semua image links.

---

# 9. Keamanan

Semua proses harus menggunakan development environment.

Ketentuan:

- Jangan menggunakan data pelanggan nyata.
- Jangan menggunakan transaksi produksi.
- Jangan menyimpan password di file dokumentasi.
- Jangan menyimpan token atau API key.
- Jangan mengambil screenshot yang menampilkan informasi rahasia.
- Jangan mengirim transaksi atau notifikasi eksternal.
- Jangan melewati MFA, CAPTCHA, atau kontrol keamanan.
- Jika login membutuhkan interaksi pengguna, minta pengguna menyelesaikannya.

Gunakan data dummy dan akun demo.

---

# 10. Definition of Done

Tutorial dinyatakan selesai jika:

- [ ] Fitur sudah diverifikasi tersedia.
- [ ] Route sudah diperiksa.
- [ ] Tutorial memiliki tujuan.
- [ ] Prasyarat dijelaskan.
- [ ] Langkah-langkah jelas.
- [ ] Nama menu dan tombol sesuai UI.
- [ ] Screenshot berasal dari browser aktual.
- [ ] Screenshot tersimpan sebagai file nyata.
- [ ] Gambar memiliki alt text.
- [ ] Gambar memiliki caption.
- [ ] Semua image links valid.
- [ ] Tidak ada data sensitif.
- [ ] Langkah sudah diuji ulang.
- [ ] Tanggal verifikasi dicantumkan.

Jika screenshot tidak berhasil disimpan, status tutorial tidak boleh `VERIFIED`.

---

# 11. Tahapan Implementasi

Jangan implementasikan semuanya sekaligus.

## PRD-TD-00 — Repository Audit

Tujuan:
- Memeriksa struktur project.
- Memeriksa fitur yang sudah tersedia.
- Memeriksa route.
- Memeriksa role.
- Memeriksa command startup.
- Memeriksa data demo.

Output:

```text
MANUAL/README.md
```

Tidak boleh mengubah source code aplikasi.

## PRD-TD-01 — Documentation Standards

Tujuan:
- Menentukan template tutorial.
- Menentukan struktur folder.
- Menentukan format screenshot.
- Menentukan aturan penamaan.
- Menentukan standar bahasa.

## PRD-TD-02 — Browser Automation Readiness

Tujuan:
- Memeriksa Antigravity CLI.
- Memeriksa Antigravity IDE.
- Memeriksa Node.js dan npx.
- Memeriksa Chrome.
- Memeriksa remote debugging.
- Menguji akses localhost.

Output:

```text
MANUAL/90-TROUBLESHOOTING/browser-setup.md
```

## PRD-TD-03 — Screenshot Automation

Tujuan:
- Menguji `/browser`.
- Membuka localhost.
- Mengambil screenshot.
- Memverifikasi artifact.
- Menyimpan gambar ke folder assets.

Output:

```text
MANUAL/assets/test/
    browser-test.png
```

File hanya boleh dibuat jika screenshot aktual berhasil diperoleh.

## PRD-TD-04 — First Tutorial

Pilih satu fitur sederhana yang sudah tersedia.

Contoh:
- Login.
- Dashboard.
- Daftar inventory.

Buat tutorial lengkap dengan screenshot desktop.

## PRD-TD-05 — Responsive Documentation

Tambahkan screenshot mobile untuk halaman penting.

## PRD-TD-06 — Documentation Maintenance

Buat proses pembaruan dokumentasi ketika UI berubah.

Opsional:
- Markdown lint.
- Broken image link checker.
- Documentation CI.
- Screenshot inventory manifest.

---

# 12. Prompt Utama untuk Gemini CLI

Setelah file ini dibuat, jalankan Antigravity dari root repository.

Gunakan prompt berikut:

```text
Baca file berikut:

- MANUAL/MAKE-TUTORIAL-DOCUMENTATION.md
- GEMINI.md
- README.md
- PRD terkait

Kita akan membuat sistem tutorial dan dokumentasi aplikasi.

PENTING:
Jangan implementasikan semua tahap sekaligus.

Mulai dari PRD-TD-00 saja.

TUGAS:

1. Audit struktur repository.
2. Identifikasi semua modul yang benar-benar tersedia.
3. Identifikasi semua halaman UI.
4. Identifikasi route.
5. Identifikasi role dan permission.
6. Identifikasi command untuk menjalankan aplikasi localhost.
7. Identifikasi akun demo dan data seed.
8. Periksa kemampuan browser automation Antigravity pada environment ini.
9. Buat daftar tutorial yang perlu dibuat.
10. Urutkan tutorial berdasarkan prioritas pengguna.
11. Buat MANUAL/README.md.

BATASAN:

- Jangan mengubah source code.
- Jangan membuat screenshot dahulu.
- Jangan mengarang fitur.
- Jangan mengarang route.
- Jangan mengarang kredensial.
- Tandai fitur yang belum diverifikasi.

Setelah selesai, tampilkan:
- Ringkasan repository.
- Daftar modul.
- Daftar halaman.
- Daftar tutorial yang direkomendasikan.
- Command untuk menjalankan localhost.
- Kesiapan browser automation.
- File yang dibuat.
- Blocker yang ditemukan.

BERHENTI setelah PRD-TD-00.
Tunggu persetujuan sebelum melanjutkan.
```

---

# 13. Prompt Screenshot Browser

Gunakan prompt berikut ketika sudah memasuki PRD-TD-03.

Sesuaikan placeholder dengan hasil audit repository.

```text
/browser

Buka aplikasi pada:

[LOCALHOST_URL]

Gunakan viewport:

1440x900

Login menggunakan akun demo yang sudah tersedia.

Navigasikan ke halaman:

[NAMA_HALAMAN]

Pastikan:
- Halaman sudah selesai loading.
- Tidak ada loading indicator.
- Data demo tampil.
- Tampilan sesuai dengan skenario tutorial.

Jangan:
- Membuat transaksi.
- Mengubah data bisnis.
- Menghapus data.
- Mengirim pembayaran.
- Mengirim notifikasi eksternal.

Ambil screenshot aktual halaman tersebut.

Setelah screenshot diambil, laporkan:

1. URL aktual.
2. Route.
3. Viewport.
4. Kondisi halaman.
5. Console errors.
6. Failed network requests.
7. Screenshot artifact yang dihasilkan.
8. Cara menyimpan screenshot ke folder:

MANUAL/assets/[KATEGORI]/

Jangan mengklaim screenshot sudah tersimpan sebelum memverifikasi file.
```

---

# 14. Screenshot Naming Convention

Gunakan format:

```text
[urutan]-[nama-halaman].png
```

Contoh:

```text
01-login-page.png
02-dashboard.png
03-inventory-list.png
04-inventory-detail.png
05-inventory-adjustment.png
```

Gunakan nama yang deskriptif dan konsisten.

---

# 15. Dokumentasi dan Screenshot Versioning

Setiap tutorial perlu mencatat:

- Tanggal terakhir diverifikasi.
- Route yang diuji.
- Viewport.
- Modul.
- Role pengguna.
- Status verifikasi.

Opsional buat:

```text
MANUAL/assets/manifest.json
```

Contoh struktur:

```json
{
  "screenshots": [
    {
      "file": "inventory/01-inventory-list.png",
      "route": "/inventory",
      "viewport": "1440x900",
      "status": "verified",
      "captured_at": "2026-12-17"
    }
  ]
}
```

Jangan mengisi metadata dengan nilai yang belum diverifikasi.

---

# 16. Acceptance Criteria Utama

Project dokumentasi dianggap berhasil jika:

1. Antigravity dapat membaca struktur project.
2. Agent dapat mengidentifikasi fitur yang tersedia.
3. Aplikasi dapat dijalankan di localhost.
4. Browser automation dapat membuka localhost.
5. Agent dapat mengambil screenshot aktual.
6. Screenshot dapat disimpan ke folder MANUAL/assets.
7. Agent dapat membuat tutorial Markdown.
8. Gambar dapat ditampilkan melalui Markdown.
9. Tutorial sesuai dengan UI aktual.
10. Dokumentasi dapat diperbarui ketika fitur berubah.

---

# 17. Referensi Resmi

Periksa dokumentasi sesuai versi yang digunakan:

- Antigravity Browser:
  https://antigravity.google/docs/browser/

- Browser command:
  https://antigravity.google/docs/commands/browser/

- Antigravity IDE Browser:
  https://antigravity.google/docs/ide/browser/

- Screenshot documentation:
  https://antigravity.google/docs/screenshots/

- Antigravity CLI:
  https://antigravity.google/docs/cli/features/

Catatan: kemampuan browser, versi minimum, dan mekanisme penyimpanan screenshot dapat berubah. Verifikasi pada environment aktual sebelum implementasi.

---

# 18. Keputusan yang Perlu Dikonfirmasi

Sebelum implementasi penuh, tentukan:

1. Bahasa dokumentasi: Bahasa Indonesia atau bilingual?
2. Screenshot: Desktop saja atau desktop dan mobile?
3. Apakah sudah tersedia akun demo?
4. Apakah Playwright boleh ditambahkan sebagai fallback?
5. Dokumentasi untuk internal saja atau juga pengguna eksternal?

**Default yang direkomendasikan:**
- Bahasa Indonesia.
- Desktop sebagai prioritas.
- Mobile untuk halaman penting.
- Akun demo dan data dummy.
- Antigravity `/browser` sebagai pilihan utama.
- Playwright sebagai fallback jika disetujui.
