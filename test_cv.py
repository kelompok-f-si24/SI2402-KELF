"""
Selenium E2E - TF-23 Unggah CV (Lokerin)

  TC-TF23-01  Unggah CV valid (positif)
  TC-TF23-02  Format file tidak sesuai (negatif)
  TC-TF23-03  Ukuran file melebihi 2 MB (negatif)
  TC-TF23-04  Ganti CV lama dengan CV baru (positif)

Persiapan:
  pip install selenium
  php artisan serve            (jalankan di terminal terpisah)

Menjalankan:
  python test_tf23_cv.py

PERHATIAN: TC-TF23-01 menghapus CV milik akun uji (prakondisi "belum ada CV").
"""

import hashlib
import unittest
import urllib.request
import zipfile
from pathlib import Path

from selenium import webdriver
from selenium.common.exceptions import TimeoutException
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait

BASE = "http://127.0.0.1:8000"
EMAIL = "seeker1@gmail.com"
PASSWORD = "password"
WAIT = 15

FOLDER = Path(r"D:\file testing ppl")
CV_VALID = FOLDER / "CV_Benar.pdf"
CV_SALAH_FORMAT = FOLDER / "cv_salah_format.csv"
CV_TERLALU_BESAR = FOLDER / "CV_lebih_2mb"
CV_BARU = FOLDER / "CV_Benar2.pdf"
FOLDER_SCREENSHOT = FOLDER / "screenshot_TF23"

BATAS_UKURAN = 2048 * 1024  # sama dengan rule max:2048 di CvUploadRequest

CARD_CV = (By.XPATH, "//h2[normalize-space()='CV Saat Ini']/parent::div")
FORM_UNGGAH = 'form[enctype="multipart/form-data"]'


# ---------------------------------------------------------------------------
# Data uji: file hanya dibuat jika BELUM ada (file Anda tidak ditimpa)
# ---------------------------------------------------------------------------

def buat_pdf(path, ukuran):
    isi = (b"%PDF-1.4\n"
           b"1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
           b"2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
           b"3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\n")
    penutup = b"trailer<</Root 1 0 R>>\n%%EOF\n"
    pengisi = b"%" + b"A" * max(0, ukuran - len(isi) - len(penutup) - 2) + b"\n"
    path.write_bytes(isi + pengisi + penutup)


def buat_docx(path):
    ns = "http://schemas.openxmlformats.org"
    tipe = "application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"
    with zipfile.ZipFile(path, "w", zipfile.ZIP_DEFLATED) as z:
        # [Content_Types].xml harus pertama agar dikenali sebagai DOCX
        z.writestr("[Content_Types].xml",
                   f'<?xml version="1.0"?><Types xmlns="{ns}/package/2006/content-types">'
                   '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                   f'<Override PartName="/word/document.xml" ContentType="{tipe}"/></Types>')
        z.writestr("_rels/.rels",
                   f'<?xml version="1.0"?><Relationships xmlns="{ns}/package/2006/relationships">'
                   f'<Relationship Id="rId1" Type="{ns}/officeDocument/2006/relationships/officeDocument" '
                   'Target="word/document.xml"/></Relationships>')
        z.writestr("word/document.xml",
                   f'<?xml version="1.0"?><w:document xmlns:w="{ns}/wordprocessingml/2006/main">'
                   '<w:body><w:p><w:r><w:t>CV Baru v2 - Budi Santoso</w:t></w:r></w:p></w:body></w:document>')


def siapkan_file_uji():
    FOLDER.mkdir(parents=True, exist_ok=True)
    FOLDER_SCREENSHOT.mkdir(exist_ok=True)
    if not CV_VALID.exists():
        buat_pdf(CV_VALID, 200 * 1024)
    if not CV_SALAH_FORMAT.exists():
        # PNG 1x1 piksel
        CV_SALAH_FORMAT.write_bytes(bytes.fromhex(
            "89504e470d0a1a0a0000000d4948445200000001000000010806000000"
            "1f15c4890000000d49444154789c6360000002000154a24f5d00000000"
            "49454e44ae426082"))
    if not CV_TERLALU_BESAR.exists():
        buat_pdf(CV_TERLALU_BESAR, 3 * 1024 * 1024)
    if not CV_BARU.exists():
        buat_docx(CV_BARU)

    # Pastikan data uji memang sesuai skenarionya
    assert CV_VALID.stat().st_size < BATAS_UKURAN, f"{CV_VALID.name} harus di bawah 2 MB"
    assert CV_BARU.stat().st_size < BATAS_UKURAN, f"{CV_BARU.name} harus di bawah 2 MB"
    assert CV_TERLALU_BESAR.stat().st_size > BATAS_UKURAN, f"{CV_TERLALU_BESAR.name} harus di atas 2 MB"


def sha256(data):
    return hashlib.sha256(data).hexdigest()


# ---------------------------------------------------------------------------
# Test
# ---------------------------------------------------------------------------

class TestUnggahCV(unittest.TestCase):

    @classmethod
    def setUpClass(cls):
        siapkan_file_uji()
        cls.driver = webdriver.Chrome()
        cls.driver.maximize_window()
        cls.wait = WebDriverWait(cls.driver, WAIT)
        try:
            cls.login()
        except Exception:
            cls.driver.save_screenshot(str(FOLDER_SCREENSHOT / "login_gagal.png"))
            cls.driver.quit()
            raise

    @classmethod
    def tearDownClass(cls):
        cls.driver.quit()

    @classmethod
    def login(cls):
        """Login sekali saja, karena aplikasi membatasi 5 percobaan per menit."""
        d = cls.driver
        d.get(BASE + "/login")
        d.find_element(By.NAME, "email").send_keys(EMAIL)
        d.find_element(By.NAME, "password").send_keys(PASSWORD)

        if d.find_elements(By.CSS_SELECTOR, ".g-recaptcha"):
            cls.wait.until(EC.frame_to_be_available_and_switch_to_it(
                (By.CSS_SELECTOR, "iframe[title='reCAPTCHA']")))
            cls.wait.until(EC.element_to_be_clickable((By.ID, "recaptcha-anchor"))).click()
            d.switch_to.default_content()
            print("\nJika muncul tantangan reCAPTCHA, selesaikan manual (maks. 120 detik).")
            WebDriverWait(d, 120).until(lambda x: x.execute_script(
                "return document.getElementById('g-recaptcha-response')?.value"))

        d.find_element(By.CSS_SELECTOR, 'button[type="submit"]').click()
        cls.wait.until(EC.url_contains("/seeker/dashboard"),
                       "Login gagal. Cek email/password atau reCAPTCHA.")

    def tearDown(self):
        nama = self.id().split(".")[-1]
        self.driver.save_screenshot(str(FOLDER_SCREENSHOT / f"{nama}.png"))

    # -- helper -------------------------------------------------------------

    def buka_halaman_cv(self):
        self.driver.get(BASE + "/seeker/cv")
        self.wait.until(EC.presence_of_element_located(CARD_CV))

    def nama_cv(self):
        """Nama file CV yang tampil, atau None jika belum ada CV."""
        card = self.driver.find_element(*CARD_CV)
        nama = card.find_elements(By.CSS_SELECTOR, "p.truncate")
        return nama[0].text if nama else None

    def unggah(self, path):
        d = self.driver
        d.find_element(By.ID, "cv").send_keys(str(path))
        self.assertEqual(d.find_element(By.ID, "cv-file-name").text, path.name)
        tombol = d.find_element(By.CSS_SELECTOR, f'{FORM_UNGGAH} button[type="submit"]')
        tombol.click()
        self.wait.until(EC.staleness_of(tombol))
        self.wait.until(EC.presence_of_element_located(CARD_CV))

    def teks_elemen(self, selector):
        try:
            return self.wait.until(EC.visibility_of_element_located((By.CSS_SELECTOR, selector))).text
        except TimeoutException:
            self.fail(f"Pesan '{selector}' tidak muncul di halaman")

    def hapus_cv_jika_ada(self):
        self.buka_halaman_cv()
        if self.nama_cv() is None:
            return
        self.driver.find_element(By.CSS_SELECTOR, '[data-modal-open="delete-cv-modal"]').click()
        tombol = self.wait.until(EC.element_to_be_clickable(
            (By.CSS_SELECTOR, '#delete-cv-modal button[type="submit"]')))
        tombol.click()
        self.wait.until(EC.staleness_of(tombol))
        self.wait.until(EC.presence_of_element_located(CARD_CV))
        self.assertIsNone(self.nama_cv(), "CV lama gagal dihapus")

    def unduh_cv(self):
        """Unduh CV memakai sesi login browser, kembalikan isi filenya."""
        cookie = "; ".join(f"{c['name']}={c['value']}" for c in self.driver.get_cookies())
        req = urllib.request.Request(BASE + "/seeker/cv/unduh", headers={"Cookie": cookie})
        with urllib.request.urlopen(req, timeout=WAIT) as resp:
            self.assertIn("attachment", resp.headers.get("Content-Disposition", ""),
                          "Respons bukan file unduhan")
            return resp.read()

    # -- test case ----------------------------------------------------------

    def test_01_unggah_cv_valid(self):
        """TC-TF23-01"""
        self.hapus_cv_jika_ada()
        self.assertIn("Belum ada CV", self.driver.find_element(*CARD_CV).text)

        self.unggah(CV_VALID)

        self.assertIn("CV berhasil diunggah.", self.teks_elemen('[data-alert] p'))
        self.assertEqual(self.nama_cv(), CV_VALID.name)
        self.assertEqual(sha256(self.unduh_cv()), sha256(CV_VALID.read_bytes()),
                         "File yang diunduh berbeda dengan yang diunggah")

    def test_02_tolak_format_tidak_sesuai(self):
        """TC-TF23-02"""
        self.buka_halaman_cv()
        sebelum = self.nama_cv()

        self.unggah(CV_SALAH_FORMAT)

        self.assertEqual(self.teks_elemen("p.form-error"),
                         "Format CV harus PDF, DOC, atau DOCX.")
        self.buka_halaman_cv()
        self.assertEqual(self.nama_cv(), sebelum, "Data CV berubah padahal file ditolak")

    def test_03_tolak_ukuran_terlalu_besar(self):
        """TC-TF23-03"""
        self.buka_halaman_cv()
        sebelum = self.nama_cv()

        self.unggah(CV_TERLALU_BESAR)

        self.assertEqual(self.teks_elemen("p.form-error"), "Ukuran CV maksimal 2 MB.")
        self.buka_halaman_cv()
        self.assertEqual(self.nama_cv(), sebelum, "Data CV berubah padahal file ditolak")

    def test_04_ganti_cv(self):
        """TC-TF23-04"""
        self.buka_halaman_cv()
        if self.nama_cv() is None:  # prakondisi: sudah punya CV
            self.unggah(CV_VALID)
        self.assertIsNotNone(self.nama_cv(), "Prakondisi gagal: CV lama belum ada")

        self.unggah(CV_BARU)

        self.assertIn("CV berhasil diganti.", self.teks_elemen('[data-alert] p'))
        self.assertEqual(self.nama_cv(), CV_BARU.name)
        self.assertEqual(sha256(self.unduh_cv()), sha256(CV_BARU.read_bytes()),
                         "File yang diunduh bukan versi terbaru")


if __name__ == "__main__":
    unittest.main(verbosity=2)