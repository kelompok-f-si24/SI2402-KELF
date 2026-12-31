"""
Konfigurasi Automated Testing (Selenium + Pytest) untuk Lokerin.

Catatan Keamanan:
- Jangan menyimpan email atau password akun di dalam file ini.
- Kredensial dibaca dari environment variable runtime (jika disetel) atau
  diminta melalui terminal saat test dimulai (password tersembunyi via getpass).
"""

from __future__ import annotations

import getpass
import os
from dataclasses import dataclass
from pathlib import Path
from typing import Any

# Lokasi direktori testing-lokerin
TESTING_DIR: Path = Path(__file__).resolve().parent
PROJECT_ROOT: Path = TESTING_DIR.parent
SCREENSHOTS_DIR: Path = TESTING_DIR / "screenshots"
REPORTS_DIR: Path = TESTING_DIR / "reports"

# Pastikan folder output tersedia
SCREENSHOTS_DIR.mkdir(parents=True, exist_ok=True)
REPORTS_DIR.mkdir(parents=True, exist_ok=True)

# Konfigurasi aplikasi & browser
BASE_URL: str = os.environ.get("LOKERIN_BASE_URL", "http://127.0.0.1:8000").rstrip("/")
BROWSER_NAME: str = "chrome"
HEADLESS: bool = os.environ.get("HEADLESS", "").strip().lower() in {"1", "true", "yes"}
WINDOW_SIZE: str = os.environ.get("LOKERIN_WINDOW_SIZE", "1440,950")
EXPLICIT_WAIT_TIMEOUT: int = int(os.environ.get("LOKERIN_WAIT_TIMEOUT", "15"))
PAGE_LOAD_TIMEOUT: int = int(os.environ.get("LOKERIN_PAGE_TIMEOUT", "30"))

# Route aktual aplikasi Lokerin (sesuai routes/web.php)
ROUTES: dict[str, str] = {
    "login": "/login",
    "jobs_public": "/lowongan",
    "employer_dashboard": "/employer/dashboard",
    "employer_company": "/employer/perusahaan",
    "employer_jobs": "/employer/lowongan",
    "employer_applicants": "/employer/pelamar",
    "seeker_dashboard": "/seeker/dashboard",
}


@dataclass(frozen=True)
class Credentials:
    email: str
    password: str

    def __repr__(self) -> str:
        return f"Credentials(email={self.email!r}, password='***')"


def _prompt_with_capture_suspended(capmanager: Any, prompt_fn: Any) -> str:
    """Jalankan fungsi input terminal sambil menangguhkan capture Pytest sementara."""
    if capmanager is not None:
        capmanager.suspend_global_capture(in_=True)
        try:
            return prompt_fn()
        finally:
            capmanager.resume_global_capture()
    return prompt_fn()


def prompt_credentials(
    role_label: str,
    email_env: str,
    password_env: str,
    capmanager: Any = None,
) -> Credentials:
    """
    Ambil kredensial dari environment variable runtime atau input terminal.
    Password menggunakan getpass agar tidak terlihat di layar dan tidak dicatat.
    """
    email = os.environ.get(email_env, "").strip()
    password = os.environ.get(password_env, "")

    if not email:
        def _ask_email() -> str:
            return input(f"\n[Input Kredensial] Masukkan email {role_label}: ").strip()

        email = _prompt_with_capture_suspended(capmanager, _ask_email)

    if not password:
        def _ask_password() -> str:
            return getpass.getpass(f"[Input Kredensial] Masukkan password {role_label} (tersembunyi): ")

        password = _prompt_with_capture_suspended(capmanager, _ask_password)

    if not email or not password:
        raise ValueError(f"Email dan password {role_label} harus diisi untuk menjalankan pengujian.")

    return Credentials(email=email, password=password)


def get_optional_test_param(env_name: str) -> str:
    """Ambil parameter opsional pengujian dari environment variable runtime."""
    return os.environ.get(env_name, "").strip()
