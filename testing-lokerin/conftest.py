"""
Konfigurasi fixture Pytest, manajemen WebDriver Chrome, screenshot otomatis saat gagal,
dan generator laporan hasil pengujian ke folder reports/.
"""

from __future__ import annotations

import html
import re
from datetime import datetime
from typing import Any, Generator

import pytest
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait

import config as app_config

# Penampung hasil setiap test case untuk laporan akhir sesi
_TEST_RESULTS: list[dict[str, Any]] = []


def pytest_configure(config: pytest.Config) -> None:
    config.addinivalue_line("markers", "positive: Skenario pengujian positif")
    config.addinivalue_line("markers", "negative: Skenario pengujian negatif")


def _create_chrome_driver() -> webdriver.Chrome:
    """Inisialisasi Selenium WebDriver untuk Google Chrome."""
    options = Options()
    options.add_argument(f"--window-size={app_config.WINDOW_SIZE}")
    options.add_argument("--no-first-run")
    options.add_argument("--no-default-browser-check")
    options.add_argument("--disable-gpu")
    if app_config.HEADLESS:
        options.add_argument("--headless=new")

    driver = webdriver.Chrome(options=options)
    driver.set_page_load_timeout(app_config.PAGE_LOAD_TIMEOUT)
    return driver


def login_as(driver: webdriver.Chrome, credentials: app_config.Credentials, expected_path_fragment: str) -> None:
    """
    Helper login melalui halaman /login aktual Lokerin.
    Selector mengacu pada resources/views/auth/login.blade.php:
    - input[name='email']
    - input[name='password']
    - button[type='submit']
    """
    wait = WebDriverWait(driver, app_config.EXPLICIT_WAIT_TIMEOUT)
    driver.get(f"{app_config.BASE_URL}{app_config.ROUTES['login']}")

    email_input = wait.until(EC.visibility_of_element_located((By.NAME, "email")))
    password_input = wait.until(EC.visibility_of_element_located((By.NAME, "password")))
    submit_btn = wait.until(EC.element_to_be_clickable((By.CSS_SELECTOR, "form button[type='submit']")))

    email_input.clear()
    email_input.send_keys(credentials.email)
    password_input.clear()
    password_input.send_keys(credentials.password)
    submit_btn.click()

    wait.until(
        lambda d: expected_path_fragment in d.current_url or "Email atau password salah." in d.page_source or "429" in d.title,
        f"Timeout menunggu proses login menuju '{expected_path_fragment}'. URL aktual: {driver.current_url}",
    )

    if "Email atau password salah." in driver.page_source:
        raise AssertionError(f"Login gagal untuk akun '{credentials.email}': Email atau password salah.")

    if expected_path_fragment not in driver.current_url:
        raise AssertionError(
            f"Setelah login dengan '{credentials.email}', URL tidak mengarah ke '{expected_path_fragment}'. "
            f"URL aktual: {driver.current_url}"
        )


def _extract_tc_id(nodeid: str) -> str:
    match = re.search(r"TC_EMP_\d{2}", nodeid)
    if match:
        return match.group(0).replace("_", "-")
    return nodeid.split("::")[-1]


def _extract_metadata(item: pytest.Item) -> tuple[str, str]:
    ac = "-"
    test_type = "Positive" if item.get_closest_marker("positive") else (
        "Negative" if item.get_closest_marker("negative") else "-"
    )
    doc = getattr(item.obj, "__doc__", "") or ""
    ac_match = re.search(r"AC-\d{2}", doc)
    if ac_match:
        ac = ac_match.group(0)
    return ac, test_type


def _sanitize_message(message: str, session_creds: list[app_config.Credentials]) -> str:
    """Pastikan password tidak pernah muncul dalam log atau laporan."""
    sanitized = message
    for cred in session_creds:
        if cred and cred.password:
            sanitized = sanitized.replace(cred.password, "***")
    return sanitized


@pytest.fixture(scope="session")
def _cred_cache() -> list[app_config.Credentials]:
    return []


@pytest.fixture(scope="session")
def employer_credentials(request: pytest.FixtureRequest, _cred_cache: list[app_config.Credentials]) -> app_config.Credentials:
    """Minta kredensial Employer sekali saja per sesi pengujian."""
    capmanager = request.config.pluginmanager.getplugin("capturemanager")
    creds = app_config.prompt_credentials(
        role_label="Employer",
        email_env="LOKERIN_EMPLOYER_EMAIL",
        password_env="LOKERIN_EMPLOYER_PASSWORD",
        capmanager=capmanager,
    )
    _cred_cache.append(creds)
    return creds


@pytest.fixture(scope="session")
def _employer_session_driver(employer_credentials: app_config.Credentials) -> Generator[webdriver.Chrome, None, None]:
    """
    Browser Chrome khusus sesi Employer.
    Login dilakukan 1 kali per sesi agar menghindari rate limit login Laravel (throttle:5,1).
    """
    driver = _create_chrome_driver()
    try:
        login_as(driver, employer_credentials, expected_path_fragment=app_config.ROUTES["employer_dashboard"])
        yield driver
    finally:
        driver.quit()


@pytest.fixture(scope="function")
def employer_driver(_employer_session_driver: webdriver.Chrome) -> webdriver.Chrome:
    """Fixture per-test untuk skenario Employer dengan halaman awal dashboard yang bersih."""
    driver = _employer_session_driver
    driver.get(f"{app_config.BASE_URL}{app_config.ROUTES['employer_dashboard']}")
    WebDriverWait(driver, app_config.EXPLICIT_WAIT_TIMEOUT).until(
        lambda d: app_config.ROUTES["employer_dashboard"] in d.current_url or app_config.ROUTES["employer_company"] in d.current_url
    )
    return driver


@pytest.fixture(scope="function")
def guest_driver() -> Generator[webdriver.Chrome, None, None]:
    """Fixture browser Chrome baru tanpa sesi login (Guest)."""
    driver = _create_chrome_driver()
    try:
        yield driver
    finally:
        driver.quit()


@pytest.hookimpl(tryfirst=True, hookwrapper=True)
def pytest_runtest_makereport(item: pytest.Item, call: pytest.CallInfo[Any]) -> Generator[None, Any, None]:
    outcome = yield
    rep = outcome.get_result()

    if rep.when in ("setup", "call") and (rep.when == "call" or rep.failed):
        existing_idx = next((i for i, r in enumerate(_TEST_RESULTS) if r["nodeid"] == item.nodeid), None)

        screenshot_path: str = ""
        if rep.failed:
            active_driver = None
            for fixture_name in ("employer_driver", "guest_driver", "_employer_session_driver"):
                if fixture_name in item.funcargs:
                    candidate = item.funcargs[fixture_name]
                    if candidate is not None:
                        active_driver = candidate
                        break

            if active_driver is not None:
                tc_id = _extract_tc_id(item.nodeid)
                timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
                filename = f"{tc_id}_failed_{timestamp}.png"
                target_file = app_config.SCREENSHOTS_DIR / filename
                try:
                    active_driver.save_screenshot(str(target_file))
                    screenshot_path = str(target_file.relative_to(app_config.TESTING_DIR))
                except Exception:
                    screenshot_path = ""

        status = "PASSED" if rep.passed else ("SKIPPED" if rep.skipped else "FAILED")
        cred_cache: list[app_config.Credentials] = item.funcargs.get("_cred_cache", []) if hasattr(item, "funcargs") else []
        error_detail = ""
        if rep.failed and rep.longrepr:
            error_detail = _sanitize_message(str(rep.longrepr).splitlines()[-1], cred_cache)

        ac, test_type = _extract_metadata(item)
        entry = {
            "nodeid": item.nodeid,
            "tc_id": _extract_tc_id(item.nodeid),
            "name": item.name,
            "ac": ac,
            "type": test_type,
            "status": status,
            "duration": round(getattr(rep, "duration", 0.0), 2),
            "error": error_detail,
            "screenshot": screenshot_path,
        }

        if existing_idx is not None:
            _TEST_RESULTS[existing_idx] = entry
        else:
            _TEST_RESULTS.append(entry)


def pytest_sessionfinish(session: pytest.Session, exitstatus: int) -> None:
    """Simpan laporan hasil pengujian ke folder reports/ (Markdown dan HTML)."""
    if not _TEST_RESULTS:
        return

    now_str = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    total = len(_TEST_RESULTS)
    passed = sum(1 for r in _TEST_RESULTS if r["status"] == "PASSED")
    failed = sum(1 for r in _TEST_RESULTS if r["status"] == "FAILED")
    skipped = sum(1 for r in _TEST_RESULTS if r["status"] == "SKIPPED")

    md_lines = [
        "# Laporan Automated Testing Selenium — US Employer Melihat Daftar Pelamar",
        "",
        f"- **Aplikasi:** Lokerin (`{app_config.BASE_URL}`)",
        f"- **Waktu Eksekusi:** {now_str}",
        f"- **Total Test:** {total} | **Passed:** {passed} | **Failed:** {failed} | **Skipped:** {skipped}",
        "",
        "| ID | Tipe | AC | Nama Test | Status | Durasi (s) | Screenshot | Catatan |",
        "| :---: | :---: | :---: | :--- | :---: | :---: | :--- | :--- |",
    ]

    for r in _TEST_RESULTS:
        ss = f"`{r['screenshot']}`" if r["screenshot"] else "-"
        err = r["error"].replace("|", "\\|") if r["error"] else "-"
        md_lines.append(
            f"| {r['tc_id']} | {r['type']} | {r['ac']} | `{r['name']}` | **{r['status']}** | {r['duration']} | {ss} | {err} |"
        )

    md_report = app_config.REPORTS_DIR / "report_employer_daftar_pelamar.md"
    md_report.write_text("\n".join(md_lines) + "\n", encoding="utf-8")

    rows_html = []
    for r in _TEST_RESULTS:
        badge_color = "#16a34a" if r["status"] == "PASSED" else ("#dc2626" if r["status"] == "FAILED" else "#d97706")
        ss_cell = f"<code>{html.escape(r['screenshot'])}</code>" if r["screenshot"] else "-"
        err_cell = html.escape(r["error"]) if r["error"] else "-"
        rows_html.append(
            f"<tr>"
            f"<td><strong>{html.escape(r['tc_id'])}</strong></td>"
            f"<td>{html.escape(r['type'])}</td>"
            f"<td>{html.escape(r['ac'])}</td>"
            f"<td><code>{html.escape(r['name'])}</code></td>"
            f"<td style='color:{badge_color};font-weight:bold'>{html.escape(r['status'])}</td>"
            f"<td>{r['duration']}s</td>"
            f"<td>{ss_cell}</td>"
            f"<td>{err_cell}</td>"
            f"</tr>"
        )

    html_content = f"""<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Laporan Testing Selenium - Lokerin</title>
<style>
  body {{ font-family: system-ui, -apple-system, sans-serif; margin: 2rem; color: #1e293b; }}
  h1 {{ color: #0f172a; margin-bottom: 0.25rem; }}
  .summary {{ background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1rem 1.25rem; margin: 1rem 0 1.5rem; }}
  table {{ width: 100%; border-collapse: collapse; font-size: 0.9rem; }}
  th, td {{ border: 1px solid #cbd5e1; padding: 0.6rem 0.75rem; text-align: left; vertical-align: top; }}
  th {{ background: #0f172a; color: #ffffff; }}
  tr:nth-child(even) {{ background: #f8fafc; }}
</style>
</head>
<body>
  <h1>Laporan Automated Testing Selenium — US Employer Melihat Daftar Pelamar</h1>
  <div class="summary">
    <strong>Aplikasi:</strong> Lokerin ({html.escape(app_config.BASE_URL)}) &nbsp;|&nbsp;
    <strong>Waktu:</strong> {html.escape(now_str)} &nbsp;|&nbsp;
    <strong>Total:</strong> {total} &nbsp;|&nbsp;
    <strong>Passed:</strong> <span style="color:#16a34a">{passed}</span> &nbsp;|&nbsp;
    <strong>Failed:</strong> <span style="color:#dc2626">{failed}</span> &nbsp;|&nbsp;
    <strong>Skipped:</strong> {skipped}
  </div>
  <table>
    <thead>
      <tr>
        <th>ID</th><th>Tipe</th><th>AC</th><th>Nama Test</th><th>Status</th><th>Durasi</th><th>Screenshot</th><th>Catatan</th>
      </tr>
    </thead>
    <tbody>
      {''.join(rows_html)}
    </tbody>
  </table>
</body>
</html>
"""
    html_report = app_config.REPORTS_DIR / "report_employer_daftar_pelamar.html"
    html_report.write_text(html_content, encoding="utf-8")
