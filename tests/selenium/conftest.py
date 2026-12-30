"""Konfigurasi pytest, fixture Selenium, dan laporan hasil pengujian TF-29."""

from __future__ import annotations

import json
import os
import shutil
import subprocess
import time
import urllib.parse
import urllib.request
from datetime import datetime
from pathlib import Path
from typing import Any

import pytest
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait

PROJECT_ROOT = Path(__file__).resolve().parents[2]
FIXTURE_SCRIPT = Path(__file__).resolve().with_name("tf29_fixture.php")
SCREENSHOTS_DIR = PROJECT_ROOT / "screenshots"
REPORTS_DIR = PROJECT_ROOT / "reports"
REPORT_FILE = REPORTS_DIR / "hasil_pengujian.txt"

BASE_URL = os.environ.get("BASE_URL", "http://127.0.0.1:8000").rstrip("/")
ADMIN_EMAIL = os.environ.get("ADMIN_EMAIL", "admin@lokerin.test")
ADMIN_PASSWORD = os.environ.get("ADMIN_PASSWORD")
HEADLESS = os.environ.get("HEADLESS", "").strip().lower() in ("1", "true", "yes")
START_TEST_SERVER = os.environ.get("START_TEST_SERVER", "").strip().lower() in ("1", "true", "yes")
WRITE_REPORT = os.environ.get("WRITE_REPORT", "").strip().lower() in ("1", "true", "yes")
WAIT_TIMEOUT = 15

# Metadata resmi sesuai dokumen Dokumentasi_Testing_TF-29.xlsx
TC_METADATA: dict[str, dict[str, str]] = {
    "test_tc_us29_001": {
        "id": "TC-US29-001",
        "title": "Menampilkan Daftar Pengguna",
        "ac": "AC-01",
        "expected": (
            "Halaman pengelolaan pengguna berhasil dibuka dan menampilkan daftar pengguna "
            "beserta nama, email, nomor telepon, role, status akun, dan tanggal pendaftaran."
        ),
        "screenshot": "TC-US29-001_user_list.png",
    },
    "test_tc_us29_002": {
        "id": "TC-US29-002",
        "title": "Pencarian Pengguna Berdasarkan Nama atau Email",
        "ac": "AC-02",
        "expected": (
            "Sistem menampilkan pengguna yang sesuai dengan nama yang dicari dan "
            "pengguna yang sesuai dengan email yang dicari."
        ),
        "screenshot": "TC-US29-002_search_user.png",
    },
    "test_tc_us29_003": {
        "id": "TC-US29-003",
        "title": "Filter Pengguna Berdasarkan Role dan Status",
        "ac": "AC-02",
        "expected": (
            "Nilai role dan status yang dipilih tampil pada filter dan daftar hanya "
            "menampilkan pengguna yang sesuai dengan kriteria filter."
        ),
        "screenshot": "TC-US29-003_filter_user.png",
    },
    "test_tc_us29_004": {
        "id": "TC-US29-004",
        "title": "Membuka Detail Pengguna",
        "ac": "AC-03",
        "expected": (
            "Sistem berhasil membuka halaman detail pengguna yang dipilih melalui tombol Detail "
            "dan detail yang ditampilkan sesuai dengan pengguna yang dipilih."
        ),
        "screenshot": "TC-US29-004_open_user_detail.png",
    },
    "test_tc_us29_005": {
        "id": "TC-US29-005",
        "title": "Memverifikasi Informasi Detail Pengguna",
        "ac": "AC-04",
        "expected": (
            "Sistem menampilkan informasi detail milik pengguna yang dipilih sesuai data "
            "tersimpan dan tidak tertukar dengan pengguna lain."
        ),
        "screenshot": "TC-US29-005_verify_user_detail.png",
    },
    "test_tc_us29_006": {
        "id": "TC-US29-006",
        "title": "Mengaktifkan Pengguna Nonaktif",
        "ac": "AC-05",
        "expected": (
            "Pengguna nonaktif berhasil diaktifkan melalui aksi Aktifkan dan konfirmasi; "
            "status akun berubah menjadi Aktif."
        ),
        "screenshot": "TC-US29-006_activate_user.png",
    },
    "test_tc_us29_007": {
        "id": "TC-US29-007",
        "title": "Menonaktifkan Pengguna Aktif",
        "ac": "AC-06",
        "expected": (
            "Dialog konfirmasi penonaktifan ditampilkan; pengguna aktif berhasil dinonaktifkan "
            "setelah konfirmasi dan status akun berubah menjadi Nonaktif."
        ),
        "screenshot": "TC-US29-007_deactivate_user.png",
    },
    "test_tc_us29_008": {
        "id": "TC-US29-008",
        "title": "Konfirmasi Penghapusan Pengguna",
        "ac": "AC-07, AC-08",
        "expected": (
            "Dialog konfirmasi penghapusan ditampilkan dan meminta konfirmasi admin; "
            "setelah dikonfirmasi, akun pengguna dihapus dan tidak lagi tampil di daftar."
        ),
        "screenshot": "TC-US29-008_delete_user.png",
    },
    "test_tc_us29_009": {
        "id": "TC-US29-009",
        "title": "Membatalkan Penghapusan Pengguna",
        "ac": "AC-08",
        "expected": (
            "Dialog konfirmasi penghapusan ditampilkan; setelah admin membatalkan atau menutup "
            "dialog, pengguna tidak terhapus dan tetap tampil pada daftar pengguna."
        ),
        "screenshot": "TC-US29-009_cancel_delete_user.png",
    },
}

_TC_RESULTS: dict[str, dict[str, str]] = {}
_ACTUAL_NOTES: dict[str, str] = {}
_CAPTURED_SCREENSHOTS: dict[str, str] = {}
_SESSION_START_TIME: float = time.monotonic()


def pytest_sessionstart(session: pytest.Session) -> None:
    global _SESSION_START_TIME
    _SESSION_START_TIME = time.monotonic()


def _find_php() -> str:
    env_php = os.environ.get("PHP_BIN")
    if env_php and Path(env_php).exists():
        return env_php

    which_php = shutil.which("php")
    if which_php:
        return which_php

    laragon_php_dir = Path(r"C:\laragon\bin\php")
    if laragon_php_dir.exists():
        candidates = sorted(laragon_php_dir.glob("php-*/php.exe"), reverse=True)
        if candidates:
            return str(candidates[0])

    raise RuntimeError("Executable PHP tidak ditemukan. Atur environment variable PHP_BIN.")


def run_fixture(mode: str, *args: str) -> dict[str, Any]:
    """Jalankan helper fixture TF-29 (setup/status/set-status/cleanup)."""
    php_bin = _find_php()
    proc = subprocess.run(
        [php_bin, str(FIXTURE_SCRIPT), mode, *args],
        cwd=str(PROJECT_ROOT),
        capture_output=True,
        text=True,
        encoding="utf-8",
        timeout=60,
        check=False,
    )
    if proc.returncode != 0:
        raise RuntimeError(
            f"Fixture TF-29 gagal ({mode}): {proc.stderr.strip() or proc.stdout.strip()}"
        )
    return json.loads(proc.stdout.strip())


def _server_is_up(url: str) -> bool:
    try:
        with urllib.request.urlopen(url.rstrip("/") + "/login", timeout=3) as resp:
            return resp.status == 200
    except Exception:
        return False


def _login_has_recaptcha(url: str) -> bool:
    with urllib.request.urlopen(url.rstrip("/") + "/login", timeout=5) as resp:
        html = resp.read().decode("utf-8", errors="ignore")
    return "g-recaptcha" in html


def save_evidence(driver: webdriver.Chrome, filename: str) -> Path:
    """Simpan screenshot evidence ke folder screenshots/ dan pastikan valid."""
    SCREENSHOTS_DIR.mkdir(parents=True, exist_ok=True)
    path = SCREENSHOTS_DIR / filename
    ok = driver.save_screenshot(str(path))
    assert ok and path.exists() and path.stat().st_size > 0, (
        f"Gagal menyimpan screenshot evidence: {path}"
    )
    return path


def record_actual_result(test_func_name: str, text: str, screenshot: str | None = None) -> None:
    _ACTUAL_NOTES[test_func_name] = text
    if screenshot:
        _CAPTURED_SCREENSHOTS[test_func_name] = screenshot


@pytest.fixture(scope="session")
def base_url() -> str:
    """Pastikan server aplikasi siap dijangkau (opsional start server tes terpisah)."""
    proc: subprocess.Popen[bytes] | None = None
    parsed = urllib.parse.urlparse(BASE_URL)
    host = parsed.hostname or "127.0.0.1"
    port = parsed.port or (443 if parsed.scheme == "https" else 80)

    if not _server_is_up(BASE_URL):
        if not START_TEST_SERVER:
            pytest.fail(
                f"Server tidak dapat dijangkau di {BASE_URL}. "
                "Jalankan server Laravel terlebih dahulu atau set START_TEST_SERVER=1."
            )

        php_bin = _find_php()
        env = {
            **os.environ,
            "RECAPTCHA_ENABLED": "false",
            "CACHE_STORE": "array",
        }
        proc = subprocess.Popen(
            [php_bin, "artisan", "serve", f"--host={host}", f"--port={port}"],
            cwd=str(PROJECT_ROOT),
            env=env,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )

        deadline = time.time() + 30
        while time.time() < deadline:
            if _server_is_up(BASE_URL):
                break
            time.sleep(0.5)
        else:
            subprocess.run(
                ["taskkill", "/F", "/T", "/PID", str(proc.pid)],
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
                check=False,
            )
            pytest.fail(f"Server tes gagal dijalankan pada {BASE_URL}.")

    if _login_has_recaptcha(BASE_URL):
        if proc is not None:
            subprocess.run(
                ["taskkill", "/F", "/T", "/PID", str(proc.pid)],
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
                check=False,
            )
        pytest.fail(
            f"Halaman login {BASE_URL}/login mengaktifkan reCAPTCHA. "
            "Automation tidak boleh membypass CAPTCHA. Gunakan server testing lokal "
            "dengan RECAPTCHA_ENABLED=false dan CACHE_STORE=array (lihat tests/selenium/README.md)."
        )

    try:
        yield BASE_URL
    finally:
        if proc is not None:
            subprocess.run(
                ["taskkill", "/F", "/T", "/PID", str(proc.pid)],
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
                check=False,
            )


@pytest.fixture(scope="session")
def tf29_users() -> dict[str, dict[str, Any]]:
    """Buat akun khusus testing TF-29 dan selalu hapus kembali saat sesi berakhir."""
    data = run_fixture("setup")
    try:
        yield data
    finally:
        run_fixture("cleanup")


@pytest.fixture(scope="session")
def admin_credentials() -> tuple[str, str]:
    """Ambil kredensial Admin dari environment variable (tanpa hardcode password)."""
    if not ADMIN_PASSWORD:
        pytest.fail(
            "Environment variable ADMIN_PASSWORD belum diatur. "
            "Atur ADMIN_EMAIL dan ADMIN_PASSWORD sebelum menjalankan pytest."
        )
    return ADMIN_EMAIL, ADMIN_PASSWORD


@pytest.fixture()
def driver(request: pytest.FixtureRequest) -> webdriver.Chrome:
    """Inisialisasi Chrome WebDriver baru untuk setiap test case dan tutup setelah selesai."""
    SCREENSHOTS_DIR.mkdir(parents=True, exist_ok=True)
    REPORTS_DIR.mkdir(parents=True, exist_ok=True)

    options = Options()
    options.add_argument("--window-size=1440,960")
    options.add_argument("--no-first-run")
    options.add_argument("--no-default-browser-check")
    options.add_argument("--disable-gpu")
    if HEADLESS:
        options.add_argument("--headless=new")

    browser = webdriver.Chrome(options=options)
    browser.set_page_load_timeout(30)
    try:
        yield browser
    finally:
        # Jika test gagal sebelum sempat menyimpan evidence sendiri, simpan kondisi kegagalan
        meta = TC_METADATA.get(request.node.name)
        report = getattr(request.node, "rep_call", None)
        if meta and report and report.failed and request.node.name not in _CAPTURED_SCREENSHOTS:
            try:
                save_evidence(browser, meta["screenshot"])
                _CAPTURED_SCREENSHOTS[request.node.name] = meta["screenshot"]
            except Exception:
                pass
        browser.quit()


def login_as_admin(driver: webdriver.Chrome, base_url: str, email: str, password: str) -> None:
    """Helper login Admin menggunakan selector aktual pada resources/views/auth/login.blade.php."""
    driver.get(f"{base_url}/login")
    wait = WebDriverWait(driver, WAIT_TIMEOUT)

    email_input = wait.until(EC.visibility_of_element_located((By.NAME, "email")))
    password_input = wait.until(EC.visibility_of_element_located((By.NAME, "password")))
    email_input.clear()
    email_input.send_keys(email)
    password_input.clear()
    password_input.send_keys(password)

    driver.find_element(By.CSS_SELECTOR, 'button[type="submit"]').click()

    wait.until(
        lambda d: "/admin/dashboard" in d.current_url,
        f"Login Admin gagal atau tidak diarahkan ke /admin/dashboard (URL aktual: {driver.current_url})",
    )
    wait.until(EC.visibility_of_element_located((By.ID, "sidebar")))


def open_users_page_via_sidebar(driver: webdriver.Chrome) -> None:
    """Klik menu Pengguna pada sidebar admin."""
    wait = WebDriverWait(driver, WAIT_TIMEOUT)
    menu_link = wait.until(
        EC.element_to_be_clickable(
            (By.XPATH, "//aside[@id='sidebar']//a[normalize-space(.)='Pengguna']")
        )
    )
    menu_link.click()
    wait.until(lambda d: "/admin/pengguna" in d.current_url)
    wait.until(EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Manajemen Pengguna')]")))


@pytest.fixture()
def admin_session(
    driver: webdriver.Chrome,
    base_url: str,
    admin_credentials: tuple[str, str],
) -> webdriver.Chrome:
    """Browser sudah login sebagai Admin dan siap menjalankan skenario TF-29."""
    email, password = admin_credentials
    login_as_admin(driver, base_url, email, password)
    return driver


@pytest.hookimpl(tryfirst=True, hookwrapper=True)
def pytest_runtest_makereport(item: pytest.Item, call: pytest.CallInfo[Any]):
    outcome = yield
    report = outcome.get_result()
    setattr(item, f"rep_{report.when}", report)

    if item.name not in TC_METADATA:
        return

    meta = TC_METADATA[item.name]
    if report.when == "call":
        if report.passed:
            status = "PASSED"
            reason = _ACTUAL_NOTES.get(item.name, "Actual result sesuai expected result.")
        elif report.skipped:
            status = "SKIPPED"
            reason = _ACTUAL_NOTES.get(item.name, str(report.longrepr))
        else:
            status = "FAILED"
            reason = _ACTUAL_NOTES.get(item.name) or _extract_failure_line(report.longreprtext)
        _TC_RESULTS[item.name] = {
            "id": meta["id"],
            "title": meta["title"],
            "ac": meta["ac"],
            "expected": meta["expected"],
            "actual": reason,
            "status": status,
            "screenshot": f"screenshots/{_CAPTURED_SCREENSHOTS.get(item.name, meta['screenshot'])}",
        }
    elif report.when == "setup" and report.failed:
        _TC_RESULTS[item.name] = {
            "id": meta["id"],
            "title": meta["title"],
            "ac": meta["ac"],
            "expected": meta["expected"],
            "actual": f"Setup gagal: {_extract_failure_line(report.longreprtext)}",
            "status": "FAILED",
            "screenshot": f"screenshots/{meta['screenshot']}",
        }
    elif report.when == "setup" and report.skipped:
        _TC_RESULTS[item.name] = {
            "id": meta["id"],
            "title": meta["title"],
            "ac": meta["ac"],
            "expected": meta["expected"],
            "actual": f"Skipped pada setup: {report.longrepr}",
            "status": "SKIPPED",
            "screenshot": f"screenshots/{meta['screenshot']}",
        }


def _extract_failure_line(longreprtext: str) -> str:
    for line in reversed(longreprtext.splitlines()):
        stripped = line.strip()
        if stripped.startswith(("Failed:", "AssertionError:", "E   ")):
            return stripped.replace("E   ", "").strip()
    return longreprtext.strip().splitlines()[-1] if longreprtext.strip() else "Pengujian gagal."


def _write_report(exit_duration: float) -> None:
    REPORTS_DIR.mkdir(parents=True, exist_ok=True)
    ordered_keys = list(TC_METADATA.keys())
    rows = [_TC_RESULTS[k] for k in ordered_keys if k in _TC_RESULTS]

    passed = sum(1 for r in rows if r["status"] == "PASSED")
    failed = sum(1 for r in rows if r["status"] == "FAILED")
    skipped = sum(1 for r in rows if r["status"] == "SKIPPED")

    lines = [
        "====================================================================================================",
        "LAPORAN HASIL AUTOMATION TESTING — TF-29 PENGELOLAAN PENGGUNA",
        "====================================================================================================",
        f"Tanggal Eksekusi : {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}",
        f"Base URL Target  : {BASE_URL}",
        f"Browser          : Google Chrome ({'Headless' if HEADLESS else 'Headed'})",
        "Framework        : Python + Selenium WebDriver + pytest",
        f"Durasi Eksekusi  : {exit_duration:.2f} detik",
        "",
        "| TC ID | Skenario Pengujian | Expected Result | Actual Result | Status | Screenshot Evidence |",
        "|---|---|---|---|---|---|",
    ]

    for row in rows:
        expected = row["expected"].replace("\n", " ").replace("|", "/")
        actual = row["actual"].replace("\n", " ").replace("|", "/")
        lines.append(
            f"| {row['id']} | {row['title']} ({row['ac']}) | {expected} | {actual} | "
            f"{row['status']} | {row['screenshot']} |"
        )

    lines.extend([
        "",
        "====================================================================================================",
        "RINGKASAN PENGUJIAN",
        "====================================================================================================",
        f"Total Test Case : {len(rows)}",
        f"PASSED          : {passed}",
        f"FAILED          : {failed}",
        f"SKIPPED         : {skipped}",
        "",
        "Kesimpulan:",
    ])

    if failed == 0 and skipped == 0 and len(rows) == 9:
        lines.append("- Seluruh 9 test case TF-29 berhasil dijalankan dan memenuhi acceptance criteria.")
    else:
        lines.append(
            f"- Dari {len(rows)} test case yang dijalankan, {passed} PASSED, {failed} FAILED, dan {skipped} SKIPPED."
        )
        failed_ids = [r["id"] for r in rows if r["status"] == "FAILED"]
        if failed_ids:
            lines.append(
                "- Test case yang gagal: " + ", ".join(failed_ids) + "."
            )
            lines.append(
                "- Catatan: Fitur hapus pengguna (AC-07) dan dialog konfirmasi penghapusan (AC-08) "
                "belum tersedia pada aplikasi Laravel. Route yang terdaftar hanya GET admin/pengguna, "
                "GET admin/pengguna/{user}, dan PATCH admin/pengguna/{user}/status. "
                "Tidak ada route DELETE, method destroy() pada Admin\\UserController, maupun tombol Hapus "
                "pada view admin/users/index.blade.php dan admin/users/show.blade.php."
            )

    lines.extend([
        "",
        "Catatan Keamanan Data & Lingkungan:",
        "- Pengujian menggunakan 2 akun khusus fixture TF-29 (tf29.seeker.aktif@lokerin.test dan "
        "tf29.employer.nonaktif@lokerin.test) yang dibuat sebelum pengujian dan dihapus otomatis saat selesai.",
        "- Status awal kedua akun fixture dipulihkan kembali setelah TC-US29-006 dan TC-US29-007 dijalankan.",
        "- Akun pengguna asli dan akun Admin tidak diubah maupun dihapus.",
        "- Jika dijalankan terhadap server tes terpisah dengan RECAPTCHA_ENABLED=false dan CACHE_STORE=array, "
        "hal tersebut mengikuti panduan resmi pada tests/selenium/README.md tanpa memodifikasi source code Laravel.",
        "",
    ])

    REPORT_FILE.write_text("\n".join(lines), encoding="utf-8")


def pytest_terminal_summary(terminalreporter, exitstatus, config) -> None:
    if not _TC_RESULTS:
        return

    terminalreporter.write_line("")
    terminalreporter.write_line("==================== TEST CASE TF-29 ====================")
    terminalreporter.write_line("")

    for key, meta in TC_METADATA.items():
        if key not in _TC_RESULTS:
            continue
        res = _TC_RESULTS[key]
        terminalreporter.write_line(f"{meta['id']} - {meta['title']}")
        terminalreporter.write_line(res["status"])
        terminalreporter.write_line("")

    # Tulis laporan otomatis saat full run (9 TC) atau ketika WRITE_REPORT=1
    duration = max(0.0, time.monotonic() - _SESSION_START_TIME)
    if WRITE_REPORT or len(_TC_RESULTS) == len(TC_METADATA):
        _write_report(duration)
