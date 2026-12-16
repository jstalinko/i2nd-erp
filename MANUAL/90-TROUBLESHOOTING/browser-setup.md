# Setup & Troubleshooting Browser Automation (`PRD-TD-02`)

> **Status:** `VERIFIED` — Koneksi Chrome Remote Debugging (`127.0.0.1:9222`) dan pengambilan screenshot aktual dari aplikasi (`http://127.0.0.1:8001`) berhasil diverifikasi.
> **Terakhir diperiksa:** 2026-12-17

---

## 1. Hasil Pemeriksaan Environment Aktual

| Komponen | Status | Detail |
|---|---|---|
| PHP | Tersedia | `8.2.36` (`/usr/bin/php`) |
| Composer | Tersedia | `/usr/local/bin/composer` |
| Node.js / npm / npx | Tersedia | `v20.20.2` (`/home/shn/.nvm/versions/node/v20.20.2/bin/node`) |
| Google Chrome / Chromium di `$PATH` | Tidak ditemukan | `which google-chrome chromium chromium-browser` tidak menemukan binary |
| Playwright di `$PATH` | Tidak ditemukan | Belum terpasang |
| Antigravity `browser` (`chrome_devtools` MCP) | **Terhubung & Terverifikasi** | Terhubung ke Chrome Remote Debugging pada `127.0.0.1:9222` |
| Server Localhost | **Berjalan** | `http://127.0.0.1:8001` (merespons `200 OK` untuk `/login` dan `/dashboard`) |
| Penyimpanan Screenshot | **Terverifikasi** | `take_screenshot` menyimpan PNG di folder artifact subagent, lalu disalin ke `MANUAL/assets/` |

---

## 2. Error yang Ditemukan Saat Uji `PRD-TD-02`

Saat subagent `browser` mencoba membuka `http://127.0.0.1:8000/login` pada viewport `1440x900`:

```text
Could not connect to Chrome via the `chrome_devtools` MCP server.
Could not find DevToolsActivePort for chrome at /home/shn/.config/google-chrome/DevToolsActivePort (ENOENT: no such file or directory)
```

---

## 3. Cara Mengaktifkan Chrome Remote Debugging (Jalur Utama)

1. Jalankan **Google Chrome** di mesin lokal/desktop.
2. Buka alamat berikut pada tab Chrome:
   ```text
   chrome://inspect/#remote-debugging
   ```
3. Aktifkan opsi **Remote Debugging** (atau port debugging) dan setujui prompt koneksi jika diminta.
4. Pastikan file `DevToolsActivePort` terbentuk di profil Chrome default:
   ```text
   /home/shn/.config/google-chrome/DevToolsActivePort
   ```
5. Pastikan hanya ada satu proses Chrome yang mendengarkan port debugging tersebut (hentikan proses duplikat/stale jika perlu).
6. Setelah aktif, lanjutkan pengujian `PRD-TD-03` untuk mengambil screenshot aktual halaman `/login`.

---

## 4. Alternatif Fallback (Jika Chrome Lokal Tidak Tersedia)

Sesuai Bagian 6.6 [MAKE-TUTORIAL-DOCUMENTATION.md](../MAKE-TUTORIAL-DOCUMENTATION.md), jika Google Chrome dengan remote debugging tidak tersedia pada environment ini, pertimbangkan:
- **Playwright** (memerlukan persetujuan sebelum menambah dependency).
- **Chrome DevTools Protocol / Chromium headless** (memerlukan instalasi binary browser).

Jangan membuat file screenshot placeholder atau menandai tutorial `VERIFIED` sebelum screenshot aktual dari browser berhasil diambil dan disimpan ke `MANUAL/assets/`.
