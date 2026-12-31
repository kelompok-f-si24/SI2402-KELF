"""Selenium + pytest Automation Testing — TF-32 Dashboard Admin.

Acuan utama: Test_Case_TF-32_Dashboard_Admin (1).xlsx
- Sheet 1: Test Case TF-32 (TC-US32-001 s.d. TC-US32-008)
- Acceptance Criteria: AC-01 s.d. AC-06

Menggunakan kembali fixture dan konfigurasi Selenium dari TF-29 (`tests/selenium/conftest.py`)
tanpa mengubah konfigurasi TF-29 maupun source code aplikasi Laravel.

Selector diverifikasi langsung dari source code Laravel:
- routes/web.php
- app/Http/Controllers/Admin/DashboardController.php
- resources/views/admin/dashboard.blade.php
- resources/views/components/stat-card.blade.php
- resources/views/components/layouts/dashboard.blade.php
- resources/views/admin/users/index.blade.php
- resources/views/admin/companies/index.blade.php
- resources/views/admin/jobs/index.blade.php
"""

from __future__ import annotations

import json
import os
import subprocess
import time
from contextlib import contextmanager
from datetime import datetime
from pathlib import Path
from typing import Any, Iterator

import pytest
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait

from tests.selenium.conftest import (
    BASE_URL,
    HEADLESS,
    PROJECT_ROOT,
    WAIT_TIMEOUT,
    _find_php,
)

SELENIUM_DIR = Path(__file__).resolve().parent
TF32_SCREENSHOTS_DIR = SELENIUM_DIR / "screenshots" / "TF-32"
TF32_REPORTS_DIR = SELENIUM_DIR / "reports"
TF32_REPORT_FILE = TF32_REPORTS_DIR / "hasil_pengujian_TF32.txt"
WRITE_TF32_REPORT = os.environ.get("WRITE_TF32_REPORT", "").strip().lower() in ("1", "true", "yes")

TF32_META: dict[str, dict[str, str]] = {
    "TC-US32-001": {
        "ac": "AC-01",
        "scenario": "Memastikan Dashboard Admin ditampilkan setelah admin berhasil login dan mengakses menu Dashboard.",
        "expected": "Halaman Dashboard Admin berhasil ditampilkan dan memuat informasi ringkasan aktivitas sistem.",
        "screenshot": "TC-US32-001.png",
    },
    "TC-US32-002": {
        "ac": "AC-02",
        "scenario": "Memastikan jumlah seluruh pengguna terdaftar pada dashboard sesuai dengan data di database.",
        "expected": "Jumlah pengguna pada dashboard sesuai dengan total data pengguna pada database.",
        "screenshot": "TC-US32-002.png",
    },
    "TC-US32-003": {
        "ac": "AC-03",
        "scenario": "Memastikan jumlah perusahaan terdaftar pada dashboard sesuai dengan data di database.",
        "expected": "Jumlah perusahaan pada dashboard sesuai dengan total data perusahaan pada database.",
        "screenshot": "TC-US32-003.png",
    },
    "TC-US32-004": {
        "ac": "AC-04",
        "scenario": "Memastikan jumlah lowongan pekerjaan pada dashboard sesuai dengan data di database.",
        "expected": "Jumlah lowongan pekerjaan pada dashboard sesuai dengan total data lowongan pada database.",
        "screenshot": "TC-US32-004.png",
    },
    "TC-US32-005": {
        "ac": "AC-05",
        "scenario": "Memastikan jumlah lamaran pekerjaan yang masuk pada dashboard sesuai dengan data di database.",
        "expected": "Jumlah lamaran pekerjaan pada dashboard sesuai dengan total data lamaran pada database.",
        "screenshot": "TC-US32-005.png",
    },
    "TC-US32-006": {
        "ac": "AC-06",
        "scenario": "Memastikan admin dapat mengakses halaman pengelolaan pengguna melalui navigasi pada dashboard.",
        "expected": "Sistem mengarahkan admin ke halaman pengelolaan pengguna.",
        "screenshot": "TC-US32-006.png",
    },
    "TC-US32-007": {
        "ac": "AC-06",
        "scenario": "Memastikan admin dapat mengakses halaman pengelolaan perusahaan melalui navigasi pada dashboard.",
        "expected": "Sistem mengarahkan admin ke halaman pengelolaan perusahaan.",
        "screenshot": "TC-US32-007.png",
    },
    "TC-US32-008": {
        "ac": "AC-06",
        "scenario": "Memastikan admin dapat mengakses halaman pengelolaan lowongan pekerjaan melalui navigasi pada dashboard.",
        "expected": "Sistem mengarahkan admin ke halaman pengelolaan lowongan pekerjaan.",
        "screenshot": "TC-US32-008.png",
    },
}

_TF32_RESULTS: dict[str, dict[str, str]] = {}
_TF32_START_TIME: float = time.monotonic()


# ---------------------------------------------------------------------------
# Helper read-only database & Selenium
# ---------------------------------------------------------------------------

def _query_db_counts() -> dict[str, Any]:
    """Ambil hitungan data aktual database secara read-only menggunakan Laravel DB Query Builder."""
    php_bin = _find_php()
    php_code = r"""
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::class;
$data = [
    'users_total' => $db::table('users')->count(),
    'users_by_role' => $db::table('users')->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role')->toArray(),
    'companies_total' => $db::table('companies')->count(),
    'jobs_total' => $db::table('job_listings')->count(),
    'jobs_by_status' => $db::table('job_listings')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->toArray(),
    'applications_total' => $db::table('applications')->count(),
    'applications_by_status' => $db::table('applications')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->toArray(),
];
echo json_encode($data, JSON_UNESCAPED_UNICODE);
"""
    proc = subprocess.run(
        [php_bin, "-r", php_code],
        cwd=str(PROJECT_ROOT),
        capture_output=True,
        text=True,
        encoding="utf-8",
        timeout=30,
        check=False,
    )
    if proc.returncode != 0:
        raise RuntimeError(
            f"Gagal membaca jumlah data database: {proc.stderr.strip() or proc.stdout.strip()}"
        )
    return json.loads(proc.stdout.strip())


def _save_tf32_screenshot(driver: webdriver.Chrome, tc_id: str) -> Path:
    TF32_SCREENSHOTS_DIR.mkdir(parents=True, exist_ok=True)
    path = TF32_SCREENSHOTS_DIR / TF32_META[tc_id]["screenshot"]
    ok = driver.save_screenshot(str(path))
    assert ok and path.exists() and path.stat().st_size > 0, (
        f"Gagal menyimpan screenshot TF-32: {path}"
    )
    return path


def _open_dashboard(driver: webdriver.Chrome, base_url: str) -> None:
    wait = WebDriverWait(driver, WAIT_TIMEOUT)
    if "/admin/dashboard" not in driver.current_url:
        driver.get(f"{base_url}/admin/dashboard")
    wait.until(lambda d: "/admin/dashboard" in d.current_url)
    wait.until(EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Monitoring Sistem')]")))


def _click_sidebar_dashboard(driver: webdriver.Chrome) -> None:
    wait = WebDriverWait(driver, WAIT_TIMEOUT)
    link = wait.until(
        EC.element_to_be_clickable(
            (By.XPATH, "//aside[@id='sidebar']//a[normalize-space(.)='Dashboard']")
        )
    )
    link.click()
    wait.until(lambda d: "/admin/dashboard" in d.current_url)
    wait.until(EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Monitoring Sistem')]")))


def _find_stat_card(driver: webdriver.Chrome, label: str):
    """Cari elemen komponen x-stat-card pada Dashboard Admin berdasarkan label persis."""
    xpath = (
        "//main//*[self::a or self::div]"
        "[contains(concat(' ', normalize-space(@class), ' '), ' card ')]"
        f"[.//p[normalize-space(.)='{label}']]"
    )
    return WebDriverWait(driver, WAIT_TIMEOUT).until(
        EC.visibility_of_element_located((By.XPATH, xpath))
    )


def _read_stat_card_int(driver: webdriver.Chrome, label: str) -> tuple[Any, int]:
    card = _find_stat_card(driver, label)
    raw_value = card.find_element(By.CSS_SELECTOR, "p.text-2xl").text.strip()
    digits = raw_value.replace(".", "").replace(",", "")
    assert digits.isdigit(), f"Nilai kartu '{label}' bukan angka valid: '{raw_value}'"
    return card, int(digits)


def _highlight_cards(driver: webdriver.Chrome, *cards: Any) -> None:
    for card in cards:
        driver.execute_script(
            "arguments[0].style.outline='3px solid #2563eb'; arguments[0].style.outlineOffset='2px';",
            card,
        )


def _write_tf32_report(duration_sec: float) -> None:
    TF32_REPORTS_DIR.mkdir(parents=True, exist_ok=True)
    ordered_ids = list(TF32_META.keys())
    rows = [_TF32_RESULTS[tc_id] for tc_id in ordered_ids if tc_id in _TF32_RESULTS]

    passed = sum(1 for r in rows if r["status"] == "PASS")
    failed = sum(1 for r in rows if r["status"] == "FAIL")
    blocked = sum(1 for r in rows if r["status"] == "BLOCKED")

    lines = [
        "====================================================================================================",
        "LAPORAN HASIL AUTOMATION TESTING — TF-32 DASHBOARD ADMIN",
        "====================================================================================================",
        f"Tanggal Eksekusi : {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}",
        f"Base URL Target  : {BASE_URL}",
        f"Browser          : Google Chrome ({'Headless' if HEADLESS else 'Headed'})",
        "Framework        : Python + Selenium WebDriver + pytest",
        f"Durasi Eksekusi  : {duration_sec:.2f} detik",
        "Lokasi Evidence  : tests/selenium/screenshots/TF-32/",
        "",
        "| Test Case ID | AC | Test Scenario | Expected Result | Actual Result | Status | Keterangan | Screenshot Evidence |",
        "|---|---|---|---|---|---|---|---|",
    ]

    for row in rows:
        lines.append(
            "| {id} | {ac} | {scenario} | {expected} | {actual} | {status} | {note} | {screenshot} |".format(
                id=row["id"],
                ac=row["ac"],
                scenario=row["scenario"].replace("|", "/"),
                expected=row["expected"].replace("|", "/"),
                actual=row["actual"].replace("\n", " ").replace("|", "/"),
                status=row["status"],
                note=row["note"].replace("\n", " ").replace("|", "/"),
                screenshot=row["screenshot"],
            )
        )

    lines.extend([
        "",
        "====================================================================================================",
        "RINGKASAN PENGUJIAN TF-32",
        "====================================================================================================",
        f"Total Test Case : {len(rows)}",
        f"PASS            : {passed}",
        f"FAIL            : {failed}",
        f"BLOCKED         : {blocked}",
        "",
        "Catatan Implementasi Dashboard Admin (dari source code aktual):",
        "- Route: GET admin/dashboard (Admin\\DashboardController::__invoke).",
        "- Kartu 'Total Pengguna' menghitung seluruh baris tabel users (semua role).",
        "- Kartu 'Pencari Kerja' dan 'Employer' masing-masing menghitung users berdasarkan kolom role.",
        "- Kartu 'Perusahaan' menghitung seluruh baris tabel companies.",
        "- Kartu lowongan pada dashboard dipecah menjadi 'Lowongan Aktif' (status='active') dan",
        "  'Lowongan Ditutup' (status='closed'); tidak terdapat satu kartu gabungan 'Total Lowongan'.",
        "- Kartu 'Total Lamaran' menghitung seluruh baris tabel applications (semua status).",
        "- Pengujian tidak mengubah maupun menghapus data di database.",
        "- Jika dijalankan pada server tes terpisah dengan RECAPTCHA_ENABLED=false dan CACHE_STORE=array,",
        "  konfigurasi tersebut mengikuti panduan resmi pada tests/selenium/README.md tanpa mengubah source code Laravel.",
        "",
    ])

    TF32_REPORT_FILE.write_text("\n".join(lines), encoding="utf-8")


@contextmanager
def _track_tc(driver: webdriver.Chrome, tc_id: str) -> Iterator[dict[str, str]]:
    """Catat status PASS/FAIL/BLOCKED aktual dan pastikan screenshot evidence tetap tersimpan."""
    meta = TF32_META[tc_id]
    state: dict[str, str] = {"actual": "", "note": "-", "screenshot_saved": "0"}
    try:
        yield state
        if state["screenshot_saved"] != "1":
            _save_tf32_screenshot(driver, tc_id)
            state["screenshot_saved"] = "1"
        _TF32_RESULTS[tc_id] = {
            "id": tc_id,
            "ac": meta["ac"],
            "scenario": meta["scenario"],
            "expected": meta["expected"],
            "actual": state["actual"] or "Actual result sesuai expected result.",
            "status": "PASS",
            "note": state["note"],
            "screenshot": f"tests/selenium/screenshots/TF-32/{meta['screenshot']}",
        }
    except pytest.skip.Exception as exc:
        if state["screenshot_saved"] != "1":
            try:
                _save_tf32_screenshot(driver, tc_id)
            except Exception:
                pass
        _TF32_RESULTS[tc_id] = {
            "id": tc_id,
            "ac": meta["ac"],
            "scenario": meta["scenario"],
            "expected": meta["expected"],
            "actual": f"Test diblokir/dilewati: {exc}",
            "status": "BLOCKED",
            "note": str(exc),
            "screenshot": f"tests/selenium/screenshots/TF-32/{meta['screenshot']}",
        }
        raise
    except Exception as exc:
        if state["screenshot_saved"] != "1":
            try:
                _save_tf32_screenshot(driver, tc_id)
            except Exception:
                pass
        _TF32_RESULTS[tc_id] = {
            "id": tc_id,
            "ac": meta["ac"],
            "scenario": meta["scenario"],
            "expected": meta["expected"],
            "actual": state["actual"] or str(exc),
            "status": "FAIL",
            "note": str(exc),
            "screenshot": f"tests/selenium/screenshots/TF-32/{meta['screenshot']}",
        }
        raise


@pytest.fixture(scope="module", autouse=True)
def tf32_report_writer() -> Iterator[None]:
    """Tulis laporan hasil pengujian TF-32 saat full suite dijalankan atau WRITE_TF32_REPORT=1."""
    global _TF32_START_TIME
    _TF32_START_TIME = time.monotonic()
    _TF32_RESULTS.clear()
    yield
    duration = max(0.0, time.monotonic() - _TF32_START_TIME)
    if _TF32_RESULTS and (WRITE_TF32_REPORT or len(_TF32_RESULTS) == len(TF32_META)):
        _write_tf32_report(duration)


# ---------------------------------------------------------------------------
# TC-US32-001 s.d. TC-US32-008 (TEPAT 8 TEST CASE)
# ---------------------------------------------------------------------------

def test_tc_us32_001(admin_session: webdriver.Chrome, base_url: str) -> None:
    """TC-US32-001 (AC-01): Memastikan Dashboard Admin ditampilkan setelah admin berhasil login."""
    d = admin_session
    tc_id = "TC-US32-001"
    with _track_tc(d, tc_id) as rec:
        # Admin sudah berhasil login melalui fixture admin_session -> akses menu Dashboard pada sidebar
        _click_sidebar_dashboard(d)

        assert "/admin/dashboard" in d.current_url, f"URL tidak sesuai: {d.current_url}"
        heading = d.find_element(By.XPATH, "//h1[contains(., 'Monitoring Sistem')]").text.strip()
        assert "Monitoring Sistem" in heading
        assert "Ringkasan data utama dan aktivitas platform Lokerin." in d.page_source
        assert "Aktivitas 6 Bulan Terakhir" in d.page_source
        assert "Status Lamaran" in d.page_source
        assert "Pengguna Terbaru" in d.page_source
        assert "Lowongan Terbaru" in d.page_source

        _save_tf32_screenshot(d, tc_id)
        rec["screenshot_saved"] = "1"
        rec["actual"] = (
            "Admin berhasil login dan mengakses menu Dashboard (/admin/dashboard). "
            "Halaman 'Monitoring Sistem' beserta kartu ringkasan, grafik aktivitas 6 bulan, "
            "status lamaran, pengguna terbaru, dan lowongan terbaru tampil."
        )


def test_tc_us32_002(admin_session: webdriver.Chrome, base_url: str) -> None:
    """TC-US32-002 (AC-02): Memastikan jumlah pengguna terdaftar sesuai dengan data database."""
    d = admin_session
    tc_id = "TC-US32-002"
    with _track_tc(d, tc_id) as rec:
        _open_dashboard(d, base_url)
        db = _query_db_counts()

        total_card, ui_users = _read_stat_card_int(d, "Total Pengguna")
        seekers_card, ui_seekers = _read_stat_card_int(d, "Pencari Kerja")
        employers_card, ui_employers = _read_stat_card_int(d, "Employer")

        db_users = int(db["users_total"])
        db_seekers = int(db["users_by_role"].get("job_seeker", 0))
        db_employers = int(db["users_by_role"].get("employer", 0))

        _highlight_cards(d, total_card, seekers_card, employers_card)
        _save_tf32_screenshot(d, tc_id)
        rec["screenshot_saved"] = "1"

        rec["actual"] = (
            f"Dashboard: Total Pengguna={ui_users}, Pencari Kerja={ui_seekers}, Employer={ui_employers}. "
            f"Database (users): total={db_users}, job_seeker={db_seekers}, employer={db_employers}."
        )
        assert ui_users == db_users, f"Total Pengguna tidak cocok (UI={ui_users}, DB={db_users})"
        assert ui_seekers == db_seekers, f"Pencari Kerja tidak cocok (UI={ui_seekers}, DB={db_seekers})"
        assert ui_employers == db_employers, f"Employer tidak cocok (UI={ui_employers}, DB={db_employers})"


def test_tc_us32_003(admin_session: webdriver.Chrome, base_url: str) -> None:
    """TC-US32-003 (AC-03): Memastikan jumlah perusahaan terdaftar sesuai dengan data database."""
    d = admin_session
    tc_id = "TC-US32-003"
    with _track_tc(d, tc_id) as rec:
        _open_dashboard(d, base_url)
        db = _query_db_counts()

        company_card, ui_companies = _read_stat_card_int(d, "Perusahaan")
        db_companies = int(db["companies_total"])

        _highlight_cards(d, company_card)
        _save_tf32_screenshot(d, tc_id)
        rec["screenshot_saved"] = "1"

        rec["actual"] = (
            f"Dashboard: Perusahaan={ui_companies}. "
            f"Database (companies): total={db_companies}."
        )
        assert ui_companies == db_companies, (
            f"Jumlah Perusahaan tidak cocok (UI={ui_companies}, DB={db_companies})"
        )


def test_tc_us32_004(admin_session: webdriver.Chrome, base_url: str) -> None:
    """TC-US32-004 (AC-04): Memastikan jumlah lowongan pekerjaan sesuai dengan data database."""
    d = admin_session
    tc_id = "TC-US32-004"
    with _track_tc(d, tc_id) as rec:
        _open_dashboard(d, base_url)
        db = _query_db_counts()

        # DashboardController memisahkan lowongan menjadi Lowongan Aktif (status='active')
        # dan Lowongan Ditutup (status='closed'); tidak ada satu kartu gabungan "Total Lowongan".
        active_card, ui_active = _read_stat_card_int(d, "Lowongan Aktif")
        closed_card, ui_closed = _read_stat_card_int(d, "Lowongan Ditutup")
        ui_total_jobs = ui_active + ui_closed

        db_active = int(db["jobs_by_status"].get("active", 0))
        db_closed = int(db["jobs_by_status"].get("closed", 0))
        db_total_jobs = int(db["jobs_total"])

        _highlight_cards(d, active_card, closed_card)
        _save_tf32_screenshot(d, tc_id)
        rec["screenshot_saved"] = "1"

        rec["actual"] = (
            f"Dashboard: Lowongan Aktif={ui_active}, Lowongan Ditutup={ui_closed} "
            f"(jumlah gabungan={ui_total_jobs}). Database (job_listings): active={db_active}, "
            f"closed={db_closed}, total={db_total_jobs}."
        )
        rec["note"] = (
            "Dashboard menampilkan rincian per status ('Lowongan Aktif' dan 'Lowongan Ditutup'), "
            "bukan satu kartu tunggal 'Total Lowongan'."
        )
        assert ui_active == db_active, f"Lowongan Aktif tidak cocok (UI={ui_active}, DB={db_active})"
        assert ui_closed == db_closed, f"Lowongan Ditutup tidak cocok (UI={ui_closed}, DB={db_closed})"
        assert ui_total_jobs == db_total_jobs, (
            f"Total lowongan (aktif+ditutup) tidak cocok dengan total tabel job_listings "
            f"(UI={ui_total_jobs}, DB={db_total_jobs})"
        )


def test_tc_us32_005(admin_session: webdriver.Chrome, base_url: str) -> None:
    """TC-US32-005 (AC-05): Memastikan jumlah lamaran pekerjaan sesuai dengan data database."""
    d = admin_session
    tc_id = "TC-US32-005"
    with _track_tc(d, tc_id) as rec:
        _open_dashboard(d, base_url)
        db = _query_db_counts()

        apps_card, ui_apps = _read_stat_card_int(d, "Total Lamaran")
        db_apps = int(db["applications_total"])

        # Cross-check angka tengah pada widget Status Lamaran (donut chart)
        donut_total_text = d.find_element(
            By.XPATH,
            "//h2[normalize-space(.)='Status Lamaran']/following-sibling::div[1]//span[contains(@class,'text-2xl')]",
        ).text.strip()
        donut_total = int(donut_total_text.replace(".", "").replace(",", ""))

        _highlight_cards(d, apps_card)
        _save_tf32_screenshot(d, tc_id)
        rec["screenshot_saved"] = "1"

        rec["actual"] = (
            f"Dashboard: Total Lamaran={ui_apps}, widget Status Lamaran={donut_total}. "
            f"Database (applications semua status): total={db_apps}."
        )
        assert ui_apps == db_apps, f"Total Lamaran tidak cocok (UI={ui_apps}, DB={db_apps})"
        assert donut_total == db_apps, (
            f"Total widget Status Lamaran tidak cocok dengan DB (Widget={donut_total}, DB={db_apps})"
        )


def test_tc_us32_006(admin_session: webdriver.Chrome, base_url: str) -> None:
    """TC-US32-006 (AC-06): Memastikan navigasi ke halaman pengelolaan pengguna berfungsi."""
    d = admin_session
    tc_id = "TC-US32-006"
    with _track_tc(d, tc_id) as rec:
        _open_dashboard(d, base_url)
        wait = WebDriverWait(d, WAIT_TIMEOUT)

        # Pastikan link sidebar Pengguna juga mengarah ke route aktual /admin/pengguna
        sidebar_link = d.find_element(By.XPATH, "//aside[@id='sidebar']//a[normalize-space(.)='Pengguna']")
        assert "/admin/pengguna" in (sidebar_link.get_attribute("href") or "")

        # Klik kartu ringkasan 'Total Pengguna' pada body Dashboard Admin
        users_card = _find_stat_card(d, "Total Pengguna")
        assert users_card.tag_name == "a"
        assert "/admin/pengguna" in (users_card.get_attribute("href") or "")
        users_card.click()

        wait.until(lambda x: "/admin/pengguna" in x.current_url)
        heading = wait.until(
            EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Manajemen Pengguna')]"))
        )
        assert "Manajemen Pengguna" in heading.text

        _save_tf32_screenshot(d, tc_id)
        rec["screenshot_saved"] = "1"
        rec["actual"] = (
            f"Klik navigasi kartu 'Total Pengguna' dari Dashboard Admin mengarahkan ke "
            f"{d.current_url} dengan heading '{heading.text.strip()}'. "
            "Link sidebar 'Pengguna' juga mengarah ke /admin/pengguna."
        )


def test_tc_us32_007(admin_session: webdriver.Chrome, base_url: str) -> None:
    """TC-US32-007 (AC-06): Memastikan navigasi ke halaman pengelolaan perusahaan berfungsi."""
    d = admin_session
    tc_id = "TC-US32-007"
    with _track_tc(d, tc_id) as rec:
        _open_dashboard(d, base_url)
        wait = WebDriverWait(d, WAIT_TIMEOUT)

        # Pastikan link sidebar Perusahaan juga mengarah ke route aktual /admin/perusahaan
        sidebar_link = d.find_element(By.XPATH, "//aside[@id='sidebar']//a[normalize-space(.)='Perusahaan']")
        assert "/admin/perusahaan" in (sidebar_link.get_attribute("href") or "")

        # Klik kartu ringkasan 'Perusahaan' pada body Dashboard Admin
        company_card = _find_stat_card(d, "Perusahaan")
        assert company_card.tag_name == "a"
        assert "/admin/perusahaan" in (company_card.get_attribute("href") or "")
        company_card.click()

        wait.until(lambda x: "/admin/perusahaan" in x.current_url)
        heading = wait.until(
            EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Manajemen Perusahaan')]"))
        )
        assert "Manajemen Perusahaan" in heading.text

        _save_tf32_screenshot(d, tc_id)
        rec["screenshot_saved"] = "1"
        rec["actual"] = (
            f"Klik navigasi kartu 'Perusahaan' dari Dashboard Admin mengarahkan ke "
            f"{d.current_url} dengan heading '{heading.text.strip()}'. "
            "Link sidebar 'Perusahaan' juga mengarah ke /admin/perusahaan."
        )


def test_tc_us32_008(admin_session: webdriver.Chrome, base_url: str) -> None:
    """TC-US32-008 (AC-06): Memastikan navigasi ke halaman pengelolaan lowongan pekerjaan berfungsi."""
    d = admin_session
    tc_id = "TC-US32-008"
    with _track_tc(d, tc_id) as rec:
        _open_dashboard(d, base_url)
        wait = WebDriverWait(d, WAIT_TIMEOUT)

        # Pastikan link sidebar Lowongan juga mengarah ke route aktual /admin/lowongan
        sidebar_link = d.find_element(By.XPATH, "//aside[@id='sidebar']//a[normalize-space(.)='Lowongan']")
        assert "/admin/lowongan" in (sidebar_link.get_attribute("href") or "")

        # Klik link 'Kelola' pada bagian 'Lowongan Terbaru' di body Dashboard Admin
        jobs_manage_link = wait.until(
            EC.element_to_be_clickable(
                (By.XPATH, "//h2[normalize-space(.)='Lowongan Terbaru']/following-sibling::a[normalize-space(.)='Kelola']")
            )
        )
        assert "/admin/lowongan" in (jobs_manage_link.get_attribute("href") or "")
        jobs_manage_link.click()

        wait.until(lambda x: "/admin/lowongan" in x.current_url)
        heading = wait.until(
            EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Manajemen Lowongan')]"))
        )
        assert "Manajemen Lowongan" in heading.text

        _save_tf32_screenshot(d, tc_id)
        rec["screenshot_saved"] = "1"
        rec["actual"] = (
            f"Klik navigasi 'Kelola' pada bagian 'Lowongan Terbaru' di Dashboard Admin mengarahkan ke "
            f"{d.current_url} dengan heading '{heading.text.strip()}'. "
            "Link sidebar 'Lowongan' juga mengarah ke /admin/lowongan."
        )
