"""
Automated Testing Selenium + Pytest — US: Employer Melihat Daftar Pelamar (Lokerin)

Skenario yang diuji (7 skenario):
- Positive: TC-EMP-01 s.d. TC-EMP-05
- Negative: TC-EMP-06, TC-EMP-08

Batasan ruang lingkup:
- Hanya menguji alur melihat, memfilter, dan mengakses detail daftar pelamar serta pembatasan akses.
- Tidak mengubah status lamaran, menerima/menolak kandidat, membuat lowongan, atau melamar pekerjaan.
"""

from __future__ import annotations

import re

import pytest
from selenium.common.exceptions import TimeoutException
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select, WebDriverWait

import config


def _wait(driver) -> WebDriverWait:
    return WebDriverWait(driver, config.EXPLICIT_WAIT_TIMEOUT)


def _open_applicants_page_via_sidebar(driver) -> None:
    """Navigasi ke halaman daftar pelamar melalui menu sidebar dashboard Employer."""
    wait = _wait(driver)
    menu_link = wait.until(
        EC.element_to_be_clickable((By.CSS_SELECTOR, "aside#sidebar nav a[href*='/employer/pelamar']"))
    )
    menu_link.click()
    wait.until(EC.url_contains(config.ROUTES["employer_applicants"]))
    wait.until(EC.text_to_be_present_in_element((By.TAG_NAME, "h1"), "Daftar Pelamar"))


def _get_applicant_rows(driver):
    """Ambil seluruh baris pelamar pada tabel daftar pelamar."""
    return driver.find_elements(By.CSS_SELECTOR, "table tbody tr")


# =============================================================================
# SKENARIO POSITIVE (TC-EMP-01 s.d. TC-EMP-05)
# =============================================================================


@pytest.mark.positive
class TestEmployerDaftarPelamarPositive:
    def test_TC_EMP_01_employer_mengakses_halaman_daftar_pelamar(self, employer_driver) -> None:
        """
        SC-EMP-01 (AC-01): Employer mengakses halaman daftar pelamar
        melalui dashboard atau menu navigasi sidebar.
        """
        driver = employer_driver
        wait = _wait(driver)

        # Pastikan berada di dashboard Employer dan tidak tertahan di form profil perusahaan
        assert config.ROUTES["employer_dashboard"] in driver.current_url, (
            "Employer belum memiliki profil perusahaan atau tidak berada di dashboard Employer."
        )

        # Verifikasi tautan tersedia di dashboard dan sidebar
        dashboard_links = driver.find_elements(By.CSS_SELECTOR, "a[href*='/employer/pelamar']")
        assert len(dashboard_links) > 0, "Tautan menuju halaman Daftar Pelamar tidak ditemukan di dashboard."

        # Klik menu navigasi sidebar "Daftar Pelamar"
        _open_applicants_page_via_sidebar(driver)

        heading = wait.until(EC.visibility_of_element_located((By.TAG_NAME, "h1")))
        assert "Daftar Pelamar" in heading.text
        assert driver.find_elements(By.CSS_SELECTOR, "select[name='job']"), "Filter lowongan tidak tampil."
        assert driver.find_elements(By.CSS_SELECTOR, "input[name='q']"), "Input pencarian kandidat tidak tampil."

    def test_TC_EMP_02_sistem_menampilkan_daftar_kandidat_milik_employer(self, employer_driver) -> None:
        """
        SC-EMP-02 (AC-02): Sistem menampilkan daftar kandidat yang melamar
        pada lowongan milik Employer yang sedang login dan tidak menampilkan milik Employer lain.
        """
        driver = employer_driver
        _open_applicants_page_via_sidebar(driver)

        # Ambil seluruh judul lowongan yang dimiliki Employer dari dropdown filter <select name="job">
        job_select = Select(_wait(driver).until(EC.presence_of_element_located((By.CSS_SELECTOR, "select[name='job']"))))
        owned_job_titles = {
            opt.text.strip()
            for opt in job_select.options
            if opt.get_attribute("value")
        }
        assert len(owned_job_titles) > 0, (
            "Data uji tidak mencukupi: Employer yang login belum memiliki lowongan pekerjaan."
        )

        rows = _get_applicant_rows(driver)
        assert len(rows) > 0, (
            "Data uji tidak mencukupi: Belum ada kandidat yang melamar pada lowongan Employer ini "
            "(empty state tampil). Sediakan minimal 1 lamaran untuk menguji SC-EMP-02."
        )

        # Pastikan seluruh baris pelamar yang tampil melamar pada lowongan milik Employer ini
        for row in rows:
            applied_job_title = row.find_element(By.CSS_SELECTOR, "td:nth-child(2)").text.strip()
            assert applied_job_title in owned_job_titles, (
                f"Ditemukan pelamar pada lowongan '{applied_job_title}' yang bukan milik Employer login."
            )

        # Jika disediakan nama kandidat milik Employer lain via env, pastikan tidak ikut tampil
        other_candidate_name = config.get_optional_test_param("LOKERIN_OTHER_CANDIDATE_NAME")
        if other_candidate_name:
            assert other_candidate_name not in driver.page_source, (
                f"Kandidat milik Employer lain ('{other_candidate_name}') ikut ditampilkan di daftar pelamar."
            )

    def test_TC_EMP_03_sistem_menampilkan_informasi_dasar_pelamar(self, employer_driver) -> None:
        """
        SC-EMP-03 (AC-03): Sistem menampilkan informasi dasar setiap pelamar
        (nama pelamar, foto profil / avatar, posisi yang dilamar, dan tanggal melamar).
        """
        driver = employer_driver
        _open_applicants_page_via_sidebar(driver)

        rows = _get_applicant_rows(driver)
        assert len(rows) > 0, (
            "Data uji tidak mencukupi: Tidak ada data pelamar untuk memeriksa informasi dasar (SC-EMP-03)."
        )

        for idx, row in enumerate(rows, start=1):
            # 1. Nama pelamar (kolom 1 -> p.font-medium)
            name_el = row.find_element(By.CSS_SELECTOR, "td:nth-child(1) p.font-medium")
            candidate_name = name_el.text.strip()
            assert candidate_name != "", f"Nama pelamar pada baris ke-{idx} kosong."

            # 2. Foto profil atau avatar fallback inisial (komponen x-avatar di kolom 1)
            avatar_imgs = row.find_elements(By.CSS_SELECTOR, "td:nth-child(1) img")
            avatar_initials = row.find_elements(By.CSS_SELECTOR, "td:nth-child(1) div.rounded-full")
            assert len(avatar_imgs) > 0 or len(avatar_initials) > 0, (
                f"Komponen foto profil/avatar pelamar pada baris ke-{idx} tidak ditemukan."
            )
            if avatar_imgs:
                src = avatar_imgs[0].get_attribute("src") or ""
                assert src.strip() != "", f"Atribut src foto profil pada baris ke-{idx} kosong."

            # 3. Posisi / lowongan yang dilamar (kolom 2)
            position_text = row.find_element(By.CSS_SELECTOR, "td:nth-child(2)").text.strip()
            assert position_text != "", f"Posisi yang dilamar pada baris ke-{idx} kosong."

            # 4. Tanggal melamar (kolom 3)
            applied_date_text = row.find_element(By.CSS_SELECTOR, "td:nth-child(3)").text.strip()
            assert re.search(r"\d{1,2}\s+\w+\s+\d{4}", applied_date_text), (
                f"Format tanggal melamar pada baris ke-{idx} tidak sesuai ('{applied_date_text}')."
            )

    def test_TC_EMP_04_employer_melihat_daftar_pelamar_berdasarkan_lowongan(self, employer_driver) -> None:
        """
        SC-EMP-04 (AC-04): Employer membuka daftar lowongan miliknya, memilih satu lowongan,
        dan melihat pelamar khusus untuk lowongan tersebut.
        """
        driver = employer_driver
        wait = _wait(driver)

        # Buka halaman daftar lowongan Employer (/employer/lowongan)
        jobs_menu = wait.until(
            EC.element_to_be_clickable((By.CSS_SELECTOR, "aside#sidebar nav a[href$='/employer/lowongan']"))
        )
        jobs_menu.click()
        wait.until(EC.url_contains(config.ROUTES["employer_jobs"]))
        wait.until(EC.text_to_be_present_in_element((By.TAG_NAME, "h1"), "Daftar Lowongan"))

        # Cari tautan jumlah pelamar (> 0 pelamar) pada tabel lowongan
        applicant_links = driver.find_elements(By.CSS_SELECTOR, "table tbody tr a[href*='/employer/pelamar?job=']")
        target_link = None
        selected_job_title = ""

        for link in applicant_links:
            count_match = re.search(r"(\d+)\s+pelamar", link.text.strip())
            if count_match and int(count_match.group(1)) > 0:
                row = link.find_element(By.XPATH, "./ancestor::tr")
                selected_job_title = row.find_element(By.CSS_SELECTOR, "td:nth-child(1) p.font-medium").text.strip()
                target_link = link
                break

        assert target_link is not None, (
            "Data uji tidak mencukupi: Tidak ditemukan lowongan dengan minimal 1 pelamar di /employer/lowongan."
        )

        href = target_link.get_attribute("href") or ""
        job_id_match = re.search(r"[?&]job=(\d+)", href)
        assert job_id_match, f"Parameter ?job= tidak ditemukan pada tautan '{href}'."
        expected_job_id = job_id_match.group(1)

        target_link.click()
        wait.until(EC.url_contains(f"job={expected_job_id}"))
        wait.until(EC.text_to_be_present_in_element((By.TAG_NAME, "h1"), "Daftar Pelamar"))

        # Pastikan dropdown filter memilih lowongan yang sesuai
        job_select = Select(driver.find_element(By.CSS_SELECTOR, "select[name='job']"))
        assert job_select.first_selected_option.get_attribute("value") == expected_job_id

        # Pastikan semua pelamar yang tampil memang melamar untuk lowongan tersebut
        rows = _get_applicant_rows(driver)
        assert len(rows) > 0, f"Pelamar untuk lowongan '{selected_job_title}' seharusnya tampil."
        for row in rows:
            job_col = row.find_element(By.CSS_SELECTOR, "td:nth-child(2)").text.strip()
            assert job_col == selected_job_title, (
                f"Ditemukan pelamar dari lowongan '{job_col}', padahal filter memilih '{selected_job_title}'."
            )

    def test_TC_EMP_05_employer_melihat_detail_informasi_kandidat(self, employer_driver) -> None:
        """
        SC-EMP-05 (AC-05): Employer memilih salah satu kandidat dari daftar pelamar
        dan membuka halaman detail informasi kandidat.
        """
        driver = employer_driver
        wait = _wait(driver)
        _open_applicants_page_via_sidebar(driver)

        rows = _get_applicant_rows(driver)
        assert len(rows) > 0, (
            "Data uji tidak mencukupi: Belum ada pelamar untuk melihat detail kandidat (SC-EMP-05)."
        )

        first_row = rows[0]
        expected_name = first_row.find_element(By.CSS_SELECTOR, "td:nth-child(1) p.font-medium").text.strip()
        expected_email = first_row.find_element(By.CSS_SELECTOR, "td:nth-child(1) p.text-xs").text.strip()
        expected_job = first_row.find_element(By.CSS_SELECTOR, "td:nth-child(2)").text.strip()

        detail_btn = first_row.find_element(By.CSS_SELECTOR, "a[href*='/employer/pelamar/']")
        detail_btn.click()

        wait.until(EC.url_matches(r"/employer/pelamar/\d+$"))
        heading = wait.until(EC.visibility_of_element_located((By.TAG_NAME, "h1")))
        assert "Detail Kandidat" in heading.text

        # Verifikasi komponen detail kandidat yang dirender di show.blade.php
        candidate_heading = wait.until(EC.visibility_of_element_located((By.TAG_NAME, "h2"))).text.strip()
        assert candidate_heading == expected_name
        assert expected_email in driver.page_source
        assert f"Melamar untuk {expected_job}" in driver.page_source
        assert "Pendidikan" in driver.page_source
        assert "Pengalaman Kerja" in driver.page_source
        assert "Skill" in driver.page_source
        assert "Status Lamaran" in driver.page_source
        assert "CV Kandidat" in driver.page_source


# =============================================================================
# SKENARIO NEGATIVE (TC-EMP-06 & TC-EMP-08)
# =============================================================================


@pytest.mark.negative
class TestEmployerDaftarPelamarNegative:
    def test_TC_EMP_06_sistem_menampilkan_pesan_belum_ada_pelamar(self, employer_driver) -> None:
        """
        SC-EMP-06 (AC-06): Apabila belum terdapat pelamar pada lowongan pekerjaan yang dipilih,
        sistem menampilkan pesan empty state bahwa belum ada pelamar.
        """
        driver = employer_driver
        wait = _wait(driver)

        # Buka /employer/lowongan untuk menemukan lowongan dengan "0 pelamar" secara non-destruktif
        jobs_menu = wait.until(
            EC.element_to_be_clickable((By.CSS_SELECTOR, "aside#sidebar nav a[href$='/employer/lowongan']"))
        )
        jobs_menu.click()
        wait.until(EC.url_contains(config.ROUTES["employer_jobs"]))
        wait.until(EC.text_to_be_present_in_element((By.TAG_NAME, "h1"), "Daftar Lowongan"))

        zero_applicant_link = None
        for link in driver.find_elements(By.CSS_SELECTOR, "table tbody tr a[href*='/employer/pelamar?job=']"):
            if re.search(r"\b0\s+pelamar\b", link.text.strip()):
                zero_applicant_link = link
                break

        assert zero_applicant_link is not None, (
            "Data uji tidak mencukupi: Tidak ditemukan lowongan dengan 0 pelamar untuk menguji SC-EMP-06. "
            "Sediakan minimal 1 lowongan milik Employer tanpa pelamar."
        )

        zero_applicant_link.click()
        wait.until(EC.url_contains(config.ROUTES["employer_applicants"]))
        wait.until(EC.text_to_be_present_in_element((By.TAG_NAME, "h1"), "Daftar Pelamar"))

        assert len(_get_applicant_rows(driver)) == 0, "Tabel seharusnya kosong untuk lowongan tanpa pelamar."
        assert "Belum ada pelamar" in driver.page_source
        assert "Kandidat yang melamar lowongan Anda akan tampil di sini." in driver.page_source

    def test_TC_EMP_08_guest_mencoba_mengakses_halaman_daftar_pelamar(self, guest_driver) -> None:
        """
        SC-EMP-08 (AC-08): Pengguna belum login (Guest) mencoba membuka URL
        halaman daftar pelamar dan diarahkan ke halaman login.
        """
        driver = guest_driver
        wait = _wait(driver)

        driver.get(f"{config.BASE_URL}{config.ROUTES['employer_applicants']}")

        try:
            wait.until(EC.url_contains(config.ROUTES["login"]))
        except TimeoutException as exc:
            raise AssertionError(
                f"Guest tidak diarahkan ke halaman login. URL aktual: {driver.current_url}"
            ) from exc

        assert config.ROUTES["login"] in driver.current_url
        assert driver.find_elements(By.NAME, "email"), "Form login (input email) tidak tampil."
        assert driver.find_elements(By.NAME, "password"), "Form login (input password) tidak tampil."
        assert "Daftar Pelamar" not in driver.title
