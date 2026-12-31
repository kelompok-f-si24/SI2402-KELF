# Automated Testing Selenium + Pytest — Lokerin (US Employer Melihat Daftar Pelamar)

Folder ini berisi pengujian end-to-end berbasis browser Google Chrome menggunakan **Python**, **Selenium WebDriver**, dan **Pytest** untuk fitur **Melihat Daftar Pelamar** oleh Employer pada aplikasi Laravel **Lokerin**.

## Struktur Folder

```text
testing-lokerin/
│
├── conftest.py                       # Fixture Pytest (WebDriver, login sesi, screenshot & report otomatis)
├── config.py                         # Konfigurasi URL, timeout, route, dan input kredensial aman (getpass)
├── test_employer_daftar_pelamar.py   # 7 skenario pengujian (TC-EMP-01 s.d. TC-EMP-06 & TC-EMP-08)
├── requirements.txt                  # Daftar dependensi Python (selenium, pytest)
├── README.md                         # Panduan menjalankan pengujian
├── screenshots/                      # Screenshot otomatis saat ada test gagal
└── reports/                          # Laporan hasil pengujian (HTML & Markdown)
```

## Prasyarat Data Uji & Server

Pastikan hal berikut sudah tersedia sebelum menjalankan pengujian:

1. **Server Laravel berjalan** di `http://127.0.0.1:8000` (misalnya jalankan di terminal lain: `php artisan serve --host=127.0.0.1 --port=8000`).
2. **Google Chrome** terpasang dan terdapat koneksi internet pada eksekusi pertama (untuk Selenium Manager mengunduh ChromeDriver jika belum ada di cache).
3. **Data pada database lokal tersedia** (tanpa menghapus/mengubah data existing):
   - Akun **Employer** yang sudah melengkapi profil perusahaan, memiliki minimal 1 lowongan yang sudah ada pelamarnya (`>= 1 pelamar`) dan minimal 1 lowongan tanpa pelamar (`0 pelamar` untuk `TC-EMP-06`).

## Menjalankan Pengujian di PowerShell VS Code

Buka terminal di root project (`C:\Users\Monaliza\Documents\TubesF\SI2402-KELF`), lalu ikuti langkah berikut:

### 1. Aktivasi Virtual Environment

```powershell
.\.venv\Scripts\Activate.ps1
```

*(Jika muncul error ExecutionPolicy di PowerShell, jalankan terlebih dahulu: `Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass`)*

### 2. Instalasi Dependensi (Jika Belum Terpasang)

```powershell
pip install -r testing-lokerin\requirements.txt
```

### 3. Pindah ke Folder `testing-lokerin`

```powershell
cd testing-lokerin
```

### 4. Menjalankan Seluruh Test

```powershell
python -m pytest -v
```

Saat menjalankan test yang memerlukan login, terminal akan meminta:
- **Email akun** (diketik biasa)
- **Password akun** (menggunakan `getpass`, tidak akan terlihat saat diketik demi keamanan)

Kredensial hanya diminta **1 kali** di awal sesi dan tidak pernah disimpan ke file, log, screenshot, atau laporan.

### 5. Menjalankan Test Berdasarkan File

```powershell
python -m pytest -v test_employer_daftar_pelamar.py
```

### 6. Menjalankan Test Berdasarkan ID atau Keyword

```powershell
# Menjalankan satu skenario berdasarkan ID
python -m pytest -v -k "TC_EMP_01"
python -m pytest -v -k "TC_EMP_08"

# Menjalankan hanya skenario Positive atau Negative
python -m pytest -v -m positive
python -m pytest -v -m negative
```

### 7. Mode Headless (Opsional — Tanpa Jendela Browser Terbuka)

```powershell
$env:HEADLESS = "1"
python -m pytest -v
```

## Melihat Hasil Pengujian, Screenshot, dan Laporan

- **Output Terminal:** Menampilkan status `PASSED` / `FAILED` untuk tiap skenario.
- **Screenshot Kegagalan:** Tersimpan otomatis di `testing-lokerin/screenshots/` dengan format `<TC-ID>_failed_<timestamp>.png`.
- **Laporan Hasil Pengujian:** Tersimpan otomatis di `testing-lokerin/reports/`:
  - `reports/report_employer_daftar_pelamar.html` (buka di browser untuk tampilan tabel rapi)
  - `reports/report_employer_daftar_pelamar.md`
