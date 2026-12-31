"""
Pengujian Fungsional Sprint 2 dengan Selenium + pytest
TF-24 : Riwayat lamaran (Job Seeker)
TF-27 : Profil kandidat (Employer)

Cara menjalankan (dari folder utama project):
    pytest tests/selenium/test_tf24_tf27.py -v

Server dan database uji dibuat otomatis lalu dihapus setelah selesai.
Database asli tidak dipakai, dan "php artisan serve" tidak perlu dijalankan.
Foto halaman tiap test case yang lolos tersimpan di tests/selenium/screenshots.
"""

import base64
import os
import re
import shutil
import sqlite3
import subprocess
import tempfile
import time
import urllib.request
from pathlib import Path

import pytest
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import Select, WebDriverWait

PROJECT = Path(__file__).resolve().parents[2]
PHP = shutil.which("php")
PORT = int(os.environ.get("PORT_UJI", 8125))
BASE = f"http://127.0.0.1:{PORT}"
WAIT = 30
FOTO = Path(__file__).resolve().parent / "screenshots"

SEEKER = "uji.pelamar@lokerin.test"
SEEKER_LENGKAP = "uji.lengkap@lokerin.test"
EMPLOYER = "uji.employer@lokerin.test"
EMPLOYER_LAIN = "uji.employer.lain@lokerin.test"

DATA_UJI = r"""
use App\Models\{Application, Company, Education, JobListing, Skill, User, WorkExperience};
$pass = ["password" => Illuminate\Support\Facades\Hash::make("password")];
$seeker = User::factory()->jobSeeker()->create($pass + ["name" => "Budi Pelamar", "email" => "uji.pelamar@lokerin.test"]);
$lengkap = User::factory()->jobSeeker()->create($pass + ["name" => "Sari Lengkap", "email" => "uji.lengkap@lokerin.test"]);
$employer = User::factory()->employer()->create($pass + ["name" => "Employer Uji", "email" => "uji.employer@lokerin.test"]);
$lain = User::factory()->employer()->create($pass + ["name" => "Employer Lain", "email" => "uji.employer.lain@lokerin.test"]);
$company = Company::factory()->for($employer)->create(["name" => "PT Uji Selenium", "is_verified" => true]);
Company::factory()->for($lain)->create(["name" => "PT Lain", "is_verified" => true]);
$job = JobListing::factory()->create(["company_id" => $company->id, "title" => "Backend Engineer Uji",
    "status" => "active", "deadline" => now()->addMonth(), "published_at" => now()]);
Education::factory()->create(["user_id" => $lengkap->id, "institution" => "Universitas Uji"]);
Skill::factory()->create(["user_id" => $lengkap->id, "name" => "Laravel Uji"]);
WorkExperience::factory()->create(["user_id" => $lengkap->id, "company_name" => "PT Pengalaman Uji"]);
$app = Application::factory()->create(["user_id" => $lengkap->id, "job_listing_id" => $job->id,
    "cv_path" => null, "cv_original_name" => null]);
echo "JOB={$job->id} APP={$app->id}";
"""


# ---------------------------------------------------------------- persiapan

@pytest.fixture(scope="session")
def uji():
    """Siapkan database sementara, data uji, dan server."""
    tmp = Path(tempfile.mkdtemp(prefix="lokerin-uji-"))
    db = tmp / "uji.sqlite"
    db.touch()
    (tmp / "unduhan").mkdir()
    cv = tmp / "CV-Budi.pdf"
    cv.write_bytes(
        b"%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
        b"2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n"
    )
    env = {
        **os.environ,
        "DB_CONNECTION": "sqlite",
        "DB_DATABASE": str(db),
        "RECAPTCHA_ENABLED": "false",
        "CACHE_STORE": "array",
    }

    def artisan(*args):
        hasil = subprocess.run([PHP, "artisan", *args], cwd=PROJECT, env=env,
                               capture_output=True, text=True, encoding="utf-8")
        assert hasil.returncode == 0, hasil.stdout + hasil.stderr
        return hasil.stdout

    artisan("migrate", "--force")
    keluaran = artisan("tinker", "--execute", DATA_UJI)
    cocok = re.search(r"JOB=(\d+) APP=(\d+)", keluaran)
    assert cocok, f"Data uji gagal dibuat: {keluaran}"

    server = subprocess.Popen(
        [PHP, "artisan", "serve", "--no-reload", "--host=127.0.0.1", f"--port={PORT}"],
        cwd=PROJECT, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        for _ in range(60):
            try:
                urllib.request.urlopen(BASE + "/login", timeout=5)
                break
            except OSError:
                time.sleep(0.5)
        else:
            pytest.fail("Server uji tidak menyala")
        yield {"job": cocok[1], "lengkap": cocok[2], "cv": cv, "unduhan": tmp / "unduhan"}
    finally:
        subprocess.run(["taskkill", "/F", "/T", "/PID", str(server.pid)], capture_output=True)
        koneksi = sqlite3.connect(db)
        berkas = [b for (b,) in koneksi.execute(
            "select file_path from cvs union select cv_path from applications") if b]
        koneksi.close()
        for b in berkas:
            (PROJECT / "storage/app/private" / b).unlink(missing_ok=True)
        shutil.rmtree(tmp, ignore_errors=True)


@pytest.fixture(scope="session")
def masuk(uji):
    """Buka satu browser per akun, sudah dalam keadaan login."""
    browser = {}

    def _masuk(email):
        if email not in browser:
            opsi = webdriver.ChromeOptions()
            opsi.add_argument("--window-size=1366,900")
            if os.environ.get("HEADLESS"):
                opsi.add_argument("--headless=new")
            opsi.add_experimental_option("prefs", {
                "download.default_directory": str(uji["unduhan"]),
                "download.prompt_for_download": False,
                "plugins.always_open_pdf_externally": True,
            })
            d = browser[email] = webdriver.Chrome(options=opsi)
            d.get(BASE + "/login")
            d.find_element(By.NAME, "email").send_keys(email)
            d.find_element(By.NAME, "password").send_keys("password")
            klik(d, "//button[@type='submit' and normalize-space()='Masuk']")
            tunggu(d, lambda: "/dashboard" in d.current_url, "login gagal")
        return browser[email]

    yield _masuk
    for d in browser.values():
        d.quit()


@pytest.fixture(scope="session")
def lamaran(uji, masuk):
    """Budi mengunggah CV lalu melamar lewat tampilan web. Hasil: id lamaran."""
    d = masuk(SEEKER)
    d.get(BASE + "/seeker/cv")
    d.find_element(By.ID, "cv").send_keys(str(uji["cv"]))
    klik(d, "//button[normalize-space()='Unggah CV']")
    tunggu(d, lambda: "CV berhasil diunggah" in teks(d), "CV tidak terunggah")
    d.get(f"{BASE}/seeker/lowongan/{uji['job']}")
    d.find_element(By.NAME, "cover_letter").send_keys("Surat lamaran dari Budi")
    klik(d, "//*[@data-modal-open='apply-modal']")
    klik(d, "//button[contains(., 'Ya, kirim lamaran')]")
    tunggu(d, lambda: re.search(r"/seeker/lamaran/\d+$", d.current_url), "lamaran tidak terkirim")
    return d.current_url.rsplit("/", 1)[1]


# ------------------------------------------------------------------ bantuan

def tunggu(d, syarat, pesan):
    return WebDriverWait(d, WAIT).until(lambda _: syarat(), f"{pesan} (halaman: {d.current_url})")


def klik(d, xpath):
    el = d.find_element(By.XPATH, xpath)
    tunggu(d, el.is_displayed, f"tombol tidak tampil: {xpath}")
    d.execute_script("arguments[0].scrollIntoView({block: 'center'})", el)
    time.sleep(0.4)
    el.click()


def teks(d):
    return d.find_element(By.TAG_NAME, "body").text


def kode_http(d):
    return d.execute_script("return performance.getEntriesByType('navigation')[0].responseStatus")


def foto(d, folder, nama):
    """Simpan foto satu halaman penuh sebagai bukti test case."""
    (FOTO / folder).mkdir(parents=True, exist_ok=True)
    d.execute_script("window.scrollTo(0, 0)")
    time.sleep(0.5)
    hasil = d.execute_cdp_cmd("Page.captureScreenshot", {"captureBeyondViewport": True})
    (FOTO / folder / f"{nama}.png").write_bytes(base64.b64decode(hasil["data"]))


def pastikan(d, *daftar):
    isi = teks(d).lower()
    hilang = [t for t in daftar if t.lower() not in isi]
    assert not hilang, f"Teks tidak muncul: {hilang}"


# ------------------------------------------------- TF-24 riwayat lamaran

def test_TF24_01_riwayat_kosong(masuk):
    d = masuk(SEEKER)
    d.get(BASE + "/seeker/lamaran")
    pastikan(d, "Belum ada riwayat lamaran", "Cari Lowongan")
    foto(d, "TF-24", "TC-US20-001")


def test_TF24_02_lamaran_baru_masuk_riwayat(masuk, lamaran):
    d = masuk(SEEKER)
    d.get(BASE + "/seeker/lamaran")
    baris = d.find_elements(By.CSS_SELECTOR, "tbody tr")
    assert len(baris) == 1, "Riwayat harus berisi tepat 1 lamaran milik sendiri"
    for isi in ("Backend Engineer Uji", "PT Uji Selenium", "Menunggu Ditinjau"):
        assert isi in baris[0].text
    foto(d, "TF-24", "TC-US20-002")


def test_TF24_03_detail_lamaran(masuk, lamaran):
    d = masuk(SEEKER)
    d.get(BASE + "/seeker/lamaran")
    klik(d, "//tbody//a[contains(., 'Detail')]")
    tunggu(d, lambda: d.current_url.endswith(f"/seeker/lamaran/{lamaran}"), "detail tidak terbuka")
    pastikan(d, "Backend Engineer Uji", "Progres Seleksi", "Surat lamaran dari Budi",
             "CV-Budi.pdf", "Ringkasan Lowongan")
    foto(d, "TF-24", "TC-US20-003")


def test_TF24_04_lamaran_orang_lain_ditolak(masuk, lamaran):
    d = masuk(SEEKER_LENGKAP)
    d.get(f"{BASE}/seeker/lamaran/{lamaran}")
    assert kode_http(d) == 403
    foto(d, "TF-24", "TC-US20-004")


# -------------------------------------------------- TF-27 profil kandidat

def test_TF27_01_buka_profil_dari_daftar_pelamar(masuk, lamaran):
    d = masuk(EMPLOYER)
    d.get(BASE + "/employer/pelamar")
    klik(d, f"//a[contains(@href, '/employer/pelamar/{lamaran}')]")
    tunggu(d, lambda: "Detail Kandidat" in teks(d), "profil tidak terbuka")
    pastikan(d, "Budi Pelamar", SEEKER, "Surat lamaran dari Budi")
    foto(d, "TF-27", "TC-US23-001")


def test_TF27_02_profil_lengkap(uji, masuk):
    d = masuk(EMPLOYER)
    d.get(f"{BASE}/employer/pelamar/{uji['lengkap']}")
    pastikan(d, "Sari Lengkap", "Universitas Uji", "PT Pengalaman Uji", "Laravel Uji")
    foto(d, "TF-27", "TC-US23-002")


def test_TF27_03_profil_belum_lengkap(masuk, lamaran):
    d = masuk(EMPLOYER)
    d.get(f"{BASE}/employer/pelamar/{lamaran}")
    pastikan(d, "belum menambahkan riwayat pendidikan", "belum menambahkan pengalaman kerja",
             "belum menambahkan skill")
    foto(d, "TF-27", "TC-US23-003")


def test_TF27_04_unduh_cv(uji, masuk, lamaran):
    d = masuk(EMPLOYER)
    d.get(f"{BASE}/employer/pelamar/{lamaran}")
    klik(d, "//a[contains(., 'Unduh CV')]")
    hasil = uji["unduhan"] / "CV-Budi.pdf"
    tunggu(d, hasil.exists, "CV tidak terunduh")
    assert hasil.read_bytes() == uji["cv"].read_bytes(), "Isi CV berbeda dari yang diunggah"
    foto(d, "TF-27", "TC-US23-004")


def test_TF27_05_pelamar_tanpa_cv(uji, masuk):
    d = masuk(EMPLOYER)
    d.get(f"{BASE}/employer/pelamar/{uji['lengkap']}")
    pastikan(d, "Tidak ada CV yang dilampirkan")
    assert not d.find_elements(By.PARTIAL_LINK_TEXT, "Unduh CV")
    foto(d, "TF-27", "TC-US23-005")


def test_TF27_06_employer_lain_ditolak(masuk, lamaran):
    d = masuk(EMPLOYER_LAIN)
    d.get(f"{BASE}/employer/pelamar/{lamaran}")
    assert kode_http(d) == 403
    foto(d, "TF-27", "TC-US23-006")


# --------------------------------------------- hubungan TF-27 dan TF-24

def test_TF24_05_status_baru_muncul_di_riwayat(masuk, lamaran):
    e = masuk(EMPLOYER)
    e.get(f"{BASE}/employer/pelamar/{lamaran}")
    Select(e.find_element(By.NAME, "status")).select_by_value("processing")
    klik(e, "//button[contains(., 'Perbarui Status')]")
    tunggu(e, lambda: "berhasil diubah" in teks(e), "status tidak tersimpan")

    d = masuk(SEEKER)
    d.get(BASE + "/seeker/lamaran")
    assert "Diproses" in d.find_element(By.CSS_SELECTOR, "tbody tr").text
    foto(d, "TF-24", "TC-US20-005")
