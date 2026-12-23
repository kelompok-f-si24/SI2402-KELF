"""
Selenium E2E - Lokerin (SI2402-KELF)
=====================================
Menguji alur autentikasi + status lamaran:
  LOGIN    : form login, login sukses per peran, password salah
  TF-5     : register akun sesuai peran (job seeker / employer)
  TF-7     : logout aman lewat tombol UI di dashboard (akhiri sesi)
  TF-28    : employer memperbarui status lamaran -> pelamar melihat perkembangannya

Cara pakai (dari folder project):
    python tests\\selenium\\test_lokerin.py                 # jalankan semua test
    python tests\\selenium\\test_lokerin.py TestLogin       # jalankan sebagian
    $env:HEADLESS='1'; python tests\\selenium\\test_lokerin.py   # mode tanpa jendela browser

Catatan:
- Script menjalankan `php artisan serve` sendiri di port 8090 (dimatikan otomatis
  di akhir) dengan RECAPTCHA_ENABLED=false + CACHE_STORE=array. Untuk membuka web
  manual pakai: http://localhost:8000 (reCAPTCHA aktif normal di sana).
- Butuh Chrome terinstall + internet (Selenium Manager mengunduh chromedriver
  sekali saja).
- Menu sidebar otomatis menyembunyikan fitur yang route/controller-nya belum ada
  (milik tiket lain) — test memakai menu yang tersedia.
- Test TF-28 menyiapkan data lewat tf28_fixture.php (employer khusus + perusahaan
  + lowongan + lamaran sementara) dan menghapusnya lagi setelah selesai.
"""

import json
import os
import subprocess
import sys
import time
import unittest
import urllib.request
import uuid
from pathlib import Path

from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select, WebDriverWait

PROJECT = Path(__file__).resolve().parents[2]
PHP = r"C:\laragon\bin\php\php-8.4.27-Win32-vs17-x64\php.exe"
PORT = int(os.environ.get("LOKERIN_PORT", "8090"))
BASE = f"http://127.0.0.1:{PORT}"
WAIT = 15

_server_proc = None


# ---------------------------------------------------------------------------
# Server & browser helpers
# ---------------------------------------------------------------------------

def server_up():
    try:
        with urllib.request.urlopen(BASE + "/", timeout=3) as resp:
            return resp.status == 200
    except Exception:
        return False


def ensure_server():
    """Start `php artisan serve` di port tes jika belum ada yang jalan."""
    global _server_proc
    if server_up():
        return

    _server_proc = subprocess.Popen(
        [PHP, "artisan", "serve", "--host=127.0.0.1", f"--port={PORT}"],
        cwd=str(PROJECT),
        # reCAPTCHA dinonaktifkan + cache array (throttle login tidak menyimpan
        # hitungan antar-request) hanya di server test supaya hasil deterministik.
        env={**os.environ, "RECAPTCHA_ENABLED": "false", "CACHE_STORE": "array"},
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )

    deadline = time.time() + 30
    while time.time() < deadline:
        if server_up():
            return
        time.sleep(0.5)

    raise RuntimeError(
        f"Server {BASE} gagal start. Coba manual: php artisan serve --port={PORT}"
    )


def stop_server():
    if _server_proc is None:
        return
    subprocess.run(
        ["taskkill", "/F", "/T", "/PID", str(_server_proc.pid)],
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )


def make_driver():
    opts = Options()
    opts.add_argument("--window-size=1400,950")
    opts.add_argument("--no-first-run")
    opts.add_argument("--no-default-browser-check")
    if os.environ.get("HEADLESS"):
        opts.add_argument("--headless=new")
    driver = webdriver.Chrome(options=opts)
    driver.set_page_load_timeout(30)
    return driver


def wait_url(driver, fragment, timeout=WAIT):
    """Tunggu sampai URL browser mengandung teks tertentu."""
    WebDriverWait(driver, timeout).until(
        lambda d: fragment in d.current_url,
        f"Timeout: URL tidak pernah berisi '{fragment}' (aktual: {driver.current_url})",
    )


def wait_text(driver, text, timeout=WAIT):
    """Tunggu sampai teks muncul di halaman."""
    WebDriverWait(driver, timeout).until(
        lambda d: text in d.page_source,
        f"Timeout: teks '{text}' tidak muncul di halaman",
    )


# ---------------------------------------------------------------------------
# Alur aplikasi
# ---------------------------------------------------------------------------

def isi_form_register(driver, name, email, password, role):
    """Isi form register + pilih radio peran (radio sr-only, klik via JS)."""
    driver.find_element(By.NAME, "name").send_keys(name)
    driver.find_element(By.NAME, "email").send_keys(email)
    driver.find_element(By.NAME, "password").send_keys(password)
    driver.find_element(By.NAME, "password_confirmation").send_keys(password)
    radio = driver.find_element(
        By.CSS_SELECTOR, f'input[name="role"][value="{role}"]'
    )
    driver.execute_script("arguments[0].click()", radio)


def submit(driver):
    driver.find_element(By.CSS_SELECTOR, 'button[type="submit"]').click()


def email_unik(prefix):
    return f"selenium.{prefix}.{uuid.uuid4().hex[:8]}@lokerin.test"


def run_tf28_fixture(mode, *args):
    """Jalankan tf28_fixture.php (setup/cleanup) dan kembalikan output-nya."""
    out = subprocess.check_output(
        [PHP, str(Path(__file__).with_name("tf28_fixture.php")), mode, *map(str, args)],
        cwd=str(PROJECT),
        timeout=120,
    )
    return out.decode("utf-8").strip()


# ===========================================================================
# LOGIN
# ===========================================================================

class TestLogin(unittest.TestCase):
    """Login: pengguna terdaftar bisa masuk dan diarahkan ke dashboard perannya,
    sedangkan kredensial salah ditolak dengan pesan yang jelas."""

    def setUp(self):
        self.driver = make_driver()

    def tearDown(self):
        self.driver.quit()

    def test_01_form_login_tampil(self):
        d = self.driver
        d.get(BASE + "/login")

        self.assertIn("Selamat Datang Kembali", d.page_source)
        email = d.find_element(By.NAME, "email")
        password = d.find_element(By.NAME, "password")
        self.assertEqual(email.get_attribute("type"), "email")
        self.assertEqual(password.get_attribute("type"), "password")
        self.assertTrue(email.get_attribute("required"), "input email harus wajib diisi")
        self.assertTrue(password.get_attribute("required"), "input password harus wajib diisi")
        self.assertTrue(d.find_elements(By.NAME, "remember"), "checkbox 'Ingat saya' tidak ada")
        self.assertTrue(d.find_elements(By.LINK_TEXT, "Daftar gratis"), "link ke halaman daftar tidak ada")

    def test_02_login_sukses_sebagai_job_seeker(self):
        d = self.driver
        d.get(BASE + "/login")
        d.find_element(By.NAME, "email").send_keys("seeker@lokerin.test")
        d.find_element(By.NAME, "password").send_keys("password")
        submit(d)

        # diarahkan ke dashboard sesuai peran + halaman tampil sempurna
        wait_url(d, "/seeker/dashboard")
        wait_text(d, "Kelengkapan Profil")
        self.assertIn("Job Seeker", d.page_source)  # label peran di header

    def test_03_login_gagal_password_salah(self):
        d = self.driver
        d.get(BASE + "/login")
        d.find_element(By.NAME, "email").send_keys("seeker@lokerin.test")
        d.find_element(By.NAME, "password").send_keys("password-salah")
        submit(d)

        wait_text(d, "Email atau password salah.")
        self.assertIn("/login", d.current_url, "harus tetap di halaman login")

    def test_04_login_sukses_sebagai_employer(self):
        d = self.driver
        d.get(BASE + "/login")
        d.find_element(By.NAME, "email").send_keys("employer@lokerin.test")
        d.find_element(By.NAME, "password").send_keys("password")
        submit(d)

        wait_url(d, "/employer/dashboard")
        wait_text(d, "Profil perusahaan belum dibuat")  # akun demo belum punya perusahaan
        self.assertIn("Employer", d.page_source)  # label peran di header


# ===========================================================================
# TF-5 : Register
# ===========================================================================

class TestTF5Register(unittest.TestCase):
    """TF-5: Sebagai pengguna baru, saya ingin mendaftarkan akun agar dapat
    menggunakan Lokerin sesuai peran saya."""

    def setUp(self):
        self.driver = make_driver()

    def tearDown(self):
        self.driver.quit()

    def test_01_form_daftar_tampil(self):
        d = self.driver
        d.get(BASE + "/register")

        self.assertIn("Buat Akun Baru", d.page_source)
        for field in ("name", "email", "password", "password_confirmation"):
            self.assertTrue(d.find_elements(By.NAME, field), f"field '{field}' tidak ada")

        radios = d.find_elements(By.CSS_SELECTOR, 'input[name="role"]')
        self.assertEqual(len(radios), 2, "harus ada 2 pilihan peran")
        nilai = [r.get_attribute("value") for r in radios]
        self.assertIn("job_seeker", nilai)
        self.assertIn("employer", nilai)
        self.assertNotIn("admin", nilai, "peran admin tidak boleh bisa dipilih")

        self.assertTrue(d.find_elements(By.LINK_TEXT, "Masuk"), "link ke login tidak ada")

    def test_02_validasi_form_kosong(self):
        d = self.driver
        d.get(BASE + "/register")

        # atribut required HTML5 memblokir submit kosong di sisi browser;
        # lepas dulu supaya validasi server (Laravel) yang diuji
        d.execute_script(
            "document.querySelectorAll('input[required]').forEach("
            "i => i.removeAttribute('required'));"
        )
        submit(d)

        wait_text(d, "Nama wajib diisi.")
        self.assertIn("Email wajib diisi.", d.page_source)
        self.assertIn("Password wajib diisi.", d.page_source)
        self.assertIn("/register", d.current_url, "harus tetap di halaman register")

    def test_03_validasi_email_duplikat_dan_password_tidak_cocok(self):
        d = self.driver
        d.get(BASE + "/register")
        d.find_element(By.NAME, "name").send_keys("Tester Duplikat")
        d.find_element(By.NAME, "email").send_keys("seeker@lokerin.test")  # sudah terdaftar
        d.find_element(By.NAME, "password").send_keys("password123")
        d.find_element(By.NAME, "password_confirmation").send_keys("password456")  # beda
        submit(d)

        wait_text(d, "Email sudah terdaftar")
        self.assertIn("Konfirmasi password tidak cocok.", d.page_source)

    def test_04_daftar_sebagai_job_seeker(self):
        d = self.driver
        email = email_unik("seeker")
        d.get(BASE + "/register")
        isi_form_register(d, "Selenium Job Seeker", email, "password123", "job_seeker")
        submit(d)

        # redirect ke dashboard sesuai peran, halaman tampil sempurna,
        # dan muncul pesan sukses registrasi
        wait_url(d, "/seeker/dashboard")
        wait_text(d, "Kelengkapan Profil")
        self.assertIn("Selenium Job Seeker", d.page_source)  # nama di header/flash
        self.assertIn("berhasil dibuat", d.page_source)  # flash sukses
        self.assertNotIn("/register", d.current_url, "gagal daftar, masih di form")

    def test_05_daftar_sebagai_employer(self):
        d = self.driver
        email = email_unik("employer")
        d.get(BASE + "/register")
        isi_form_register(d, "Selenium Employer", email, "password123", "employer")
        submit(d)

        # redirect ke dashboard employer + empty state profil perusahaan
        wait_url(d, "/employer/dashboard")
        wait_text(d, "Profil perusahaan belum dibuat")
        self.assertIn("Selenium Employer", d.page_source)
        self.assertIn("berhasil dibuat", d.page_source)
        self.assertNotIn("/register", d.current_url, "gagal daftar, masih di form")


# ===========================================================================
# TF-7 : Logout
# ===========================================================================

class TestTF7Logout(unittest.TestCase):
    """TF-7: Sebagai pengguna yang login, saya ingin logout agar dapat
    mengakhiri sesi dengan aman."""

    def setUp(self):
        self.driver = make_driver()

    def tearDown(self):
        self.driver.quit()

    def test_01_logout_lewat_tombol_ui(self):
        d = self.driver

        # 1. login sebagai job seeker (akun demo)
        d.get(BASE + "/login")
        self.assertIn("Selamat Datang Kembali", d.page_source)
        d.find_element(By.NAME, "email").send_keys("seeker@lokerin.test")
        d.find_element(By.NAME, "password").send_keys("password")
        submit(d)
        wait_url(d, "/seeker/dashboard")

        # 2. dashboard tampil sempurna → klik tombol Logout di sidebar
        wait_text(d, "Kelengkapan Profil")
        self.assertIn("Job Seeker", d.page_source)  # role tampil di header
        d.find_element(By.CSS_SELECTOR, 'button[data-modal-open="logout-modal"]').click()

        # 3. modal konfirmasi muncul → klik "Ya, logout"
        confirm = WebDriverWait(d, WAIT).until(
            EC.visibility_of_element_located(
                (By.XPATH, "//div[@id='logout-modal']//button[@type='submit']")
            ),
            "Modal konfirmasi logout tidak muncul",
        )
        self.assertIn("Keluar dari Lokerin?", d.page_source)
        confirm.click()

        # 4. berhasil logout → kembali ke beranda
        WebDriverWait(d, WAIT).until(
            lambda x: x.current_url.rstrip("/") == BASE,
            f"Logout gagal, URL akhir: {d.current_url}",
        )
        self.assertIn("LOKERIN", d.page_source.upper())

        # 5. sesi benar-benar mati → halaman yang butuh login diarahkan ke login
        d.get(BASE + "/seeker/dashboard")
        wait_url(d, "/login")
        self.assertIn("/login", d.current_url, "sesi masih hidup setelah logout!")

        # 6. halaman publik tetap bisa dibuka sebagai guest
        d.get(BASE + "/login")
        self.assertIn("Selamat Datang Kembali", d.page_source)


# ===========================================================================
# TF-28 : Perbarui status lamaran (employer -> pelamar)
# ===========================================================================

class TestTF28StatusLamaran(unittest.TestCase):
    """TF-28: Sebagai employer, saya ingin memperbarui status lamaran agar
    pencari kerja mengetahui perkembangan seleksi."""

    @classmethod
    def setUpClass(cls):
        cls.fixture = json.loads(run_tf28_fixture("setup"))

    @classmethod
    def tearDownClass(cls):
        run_tf28_fixture("cleanup")

    def setUp(self):
        self.driver = make_driver()

    def tearDown(self):
        self.driver.quit()

    def test_01_employer_ubah_status_lalu_pelamar_lihat(self):
        d = self.driver
        app_id = self.fixture["application_id"]

        # 1. login sebagai employer fixture
        d.get(BASE + "/login")
        d.find_element(By.NAME, "email").send_keys(self.fixture["employer_email"])
        d.find_element(By.NAME, "password").send_keys("password")
        submit(d)
        wait_url(d, "/employer/dashboard")
        wait_text(d, "Ringkasan aktivitas rekrutmen")

        # 2. daftar pelamar memuat lamaran kandidat (status awal: pending)
        d.get(BASE + "/employer/pelamar")
        wait_text(d, "Daftar Pelamar")
        self.assertIn(self.fixture["job_title"], d.page_source)
        self.assertIn(self.fixture["seeker_name"], d.page_source)
        self.assertIn("Menunggu Ditinjau", d.page_source)

        # 3. buka detail kandidat → dropdown status berisi 4 pilihan
        d.get(BASE + f"/employer/pelamar/{app_id}")
        wait_text(d, "Detail Kandidat")
        pilih = Select(d.find_element(By.CSS_SELECTOR, 'select[name="status"]'))
        label = [o.text.strip() for o in pilih.options]
        self.assertEqual(label, ["Menunggu Ditinjau", "Diproses", "Lolos Seleksi", "Ditolak"])

        # 4. ubah status → Diproses, klik "Perbarui Status"
        pilih.select_by_visible_text("Diproses")
        d.find_element(
            By.XPATH,
            "//button[@type='submit' and contains(normalize-space(.), 'Perbarui Status')]",
        ).click()

        wait_text(d, "berhasil diubah menjadi Diproses")
        pilih = Select(d.find_element(By.CSS_SELECTOR, 'select[name="status"]'))
        self.assertEqual(pilih.first_selected_option.text.strip(), "Diproses")

        # 5. logout lewat tombol UI (modal konfirmasi)
        d.find_element(By.CSS_SELECTOR, 'button[data-modal-open="logout-modal"]').click()
        confirm = WebDriverWait(d, WAIT).until(
            EC.visibility_of_element_located(
                (By.XPATH, "//div[@id='logout-modal']//button[@type='submit']")
            ),
            "Modal konfirmasi logout tidak muncul",
        )
        confirm.click()
        WebDriverWait(d, WAIT).until(lambda x: x.current_url.rstrip("/") == BASE)

        # 6. login sebagai pelamar → lihat perkembangan seleksi
        d.get(BASE + "/login")
        d.find_element(By.NAME, "email").send_keys(self.fixture["seeker_email"])
        d.find_element(By.NAME, "password").send_keys("password")
        submit(d)
        wait_url(d, "/seeker/dashboard")

        d.get(BASE + f"/seeker/lamaran/{app_id}")
        wait_text(d, "Progres Seleksi")
        self.assertIn("Diproses", d.page_source)
        self.assertIn("Perusahaan sedang meninjau lamaran Anda.", d.page_source)
        self.assertIn("Terakhir diperbarui", d.page_source)


# ===========================================================================

def main():
    ensure_server()
    try:
        program = unittest.main(verbosity=2, exit=False, module=__name__)
        sys.exit(0 if program.result.wasSuccessful() else 1)
    finally:
        stop_server()


if __name__ == "__main__":
    main()
