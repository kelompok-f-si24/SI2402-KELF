"""Bukti pengujian Selenium per test case - TF-28 Memperbarui Status Lamaran.

Cara pakai (dari folder project, server tes port 8090 sudah menyala):
    python tests\\selenium\\bukti_tf28.py 1      # hanya TC-TF28-01
    python tests\\selenium\\bukti_tf28.py        # semua (01 s/d 06)

Screenshot halaman tersimpan di folder screenshots/. Data uji dibuat sebelum
test case dan dihapus lagi setelahnya.
"""

import json
import os
import shutil
import subprocess
import sys
import time
import urllib.request
from pathlib import Path

from selenium import webdriver
from selenium.common.exceptions import WebDriverException
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import Select, WebDriverWait

PROJECT = Path(__file__).resolve().parents[2]
SHOTS = PROJECT / "screenshots"
BASE = os.environ.get("BASE_URL", "http://127.0.0.1:8090").rstrip("/")
WAIT = 60
EMPLOYER = "tf28.bukti.employer@lokerin.test"
OTHER = "tf28.bukti.employer2@lokerin.test"
SEEKER = "tf28.bukti.pelamar@lokerin.test"
LABELS = ["Menunggu Ditinjau", "Diproses", "Lolos Seleksi", "Ditolak"]

PHP_CODE = r"""<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Application, Company, JobListing, User};
$mails = ['__EMPLOYER__', '__OTHER__', '__SEEKER__'];
$mode = '__MODE__';
if ($mode === 'status') {
    $a = Application::findOrFail((int) '__ID__');
    echo '@@'.json_encode(['status' => $a->status->value, 'updated' => (string) $a->status_updated_at]);
    return;
}
User::whereIn('email', $mails)->get()->each->delete();
if ($mode === 'cleanup') { echo '@@{}'; return; }
$owner = User::factory()->employer()->create(['name' => 'Employer TF-28', 'email' => $mails[0]]);
$other = User::factory()->employer()->create(['name' => 'Employer Lain', 'email' => $mails[1]]);
$seeker = User::factory()->jobSeeker()->create(['name' => 'Pelamar TF-28', 'email' => $mails[2]]);
$company = Company::factory()->for($owner)->create(['name' => 'PT Pengujian TF-28']);
Company::factory()->for($other)->create(['name' => 'PT Perusahaan Lain']);
$job = JobListing::factory()->for($company)->create([
    'title' => 'Software Engineer (TF-28)',
    'status' => App\Enums\JobStatus::Active,
    'published_at' => now(),
    'deadline' => now()->addMonth(),
]);
$a = Application::create([
    'job_listing_id' => $job->id,
    'user_id' => $seeker->id,
    'cover_letter' => 'Lamaran untuk pengujian TF-28.',
    'status' => App\Enums\ApplicationStatus::Pending,
]);
echo '@@'.json_encode(['id' => $a->id]);
"""


def php(mode, app_id=0):
    exe = os.environ.get("PHP_BIN") or shutil.which("php")
    if not exe:
        raise RuntimeError("PHP tidak ditemukan di PATH.")
    code = PHP_CODE
    for key, value in {"__MODE__": mode, "__ID__": str(app_id), "__EMPLOYER__": EMPLOYER,
                       "__OTHER__": OTHER, "__SEEKER__": SEEKER}.items():
        code = code.replace(key, value)
    proc = subprocess.run([exe], input=code, cwd=PROJECT, capture_output=True,
                          text=True, encoding="utf-8", timeout=180)
    if "@@" not in proc.stdout:
        raise RuntimeError(f"Data uji gagal ({mode}): {(proc.stderr or proc.stdout)[-800:]}")
    return json.loads(proc.stdout.split("@@", 1)[1].strip())


def check(condition, message):
    if not condition:
        raise AssertionError(message)


def wait_for(d, condition, message):
    # Halaman bisa sedang berpindah saat dicek, jadi error sesaat diabaikan dan dicoba lagi.
    WebDriverWait(d, WAIT, ignored_exceptions=[WebDriverException]).until(condition, message)


def wait_text(d, text):
    wait_for(d, lambda x: text in x.find_element(By.TAG_NAME, "body").text,
             f"Teks '{text}' tidak muncul di {d.current_url}")


def login(d, email, dashboard):
    d.get(BASE + "/login")
    d.delete_all_cookies()  # keluar dari sesi sebelumnya
    d.get(BASE + "/login")
    d.find_element(By.NAME, "email").send_keys(email)
    d.find_element(By.NAME, "password").send_keys("password")
    d.find_element(By.CSS_SELECTOR, 'form button[type="submit"]').click()
    wait_for(d, lambda x: dashboard in x.current_url, f"Login {email} gagal")


def open_detail(d, app_id):
    d.get(f"{BASE}/employer/pelamar/{app_id}")
    wait_text(d, "Ubah status menjadi")


def submit_status(d, label):
    Select(d.find_element(By.NAME, "status")).select_by_visible_text(label)
    d.find_element(By.XPATH, "//button[contains(., 'Perbarui Status')]").click()
    wait_text(d, f"berhasil diubah menjadi {label}")


def send_patch(d, app_id, status):
    """Kirim PATCH ubah status dari sesi yang sedang login (memakai token CSRF sesi itu)."""
    d.execute_script(
        """const token = document.querySelector('input[name="_token"]').value;
        const f = document.createElement('form');
        f.method = 'POST'; f.action = arguments[0];
        for (const [k, v] of [['_token', token], ['_method', 'PATCH'], ['status', arguments[1]]]) {
            const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; f.append(i);
        }
        document.body.append(f); f.submit();""",
        f"{BASE}/employer/pelamar/{app_id}/status", status)


def expect_forbidden(d, app_id):
    wait_for(d, lambda x: "403" in x.title + x.find_element(By.TAG_NAME, "body").text
             or "Forbidden" in x.title, "Halaman 403 tidak muncul")
    check(php("status", app_id)["status"] == "pending", "Status lamaran ikut berubah")


def tc1(d, app_id):
    login(d, EMPLOYER, "/employer/dashboard")
    open_detail(d, app_id)
    submit_status(d, "Diproses")
    saved = php("status", app_id)
    check(saved["status"] == "processing" and saved["updated"], "Status tidak tersimpan")


def tc2(d, app_id):
    login(d, EMPLOYER, "/employer/dashboard")
    open_detail(d, app_id)
    options = [o.text.strip() for o in Select(d.find_element(By.NAME, "status")).options]
    check(options == LABELS, f"Pilihan status tidak sesuai: {options}")
    for label, value in [("Diproses", "processing"), ("Lolos Seleksi", "passed"),
                         ("Ditolak", "rejected"), ("Menunggu Ditinjau", "pending")]:
        submit_status(d, label)
        check(php("status", app_id)["status"] == value, f"Status {label} tidak tersimpan")
    # Tampilkan keempat pilihan sekaligus supaya terlihat di screenshot.
    d.execute_script("document.querySelector('select[name=status]').size = 4;")


def tc3(d, app_id):
    login(d, EMPLOYER, "/employer/dashboard")
    open_detail(d, app_id)
    send_patch(d, app_id, "hired")
    wait_for(d, lambda x: x.find_elements(By.CSS_SELECTOR, ".form-error"), "Pesan validasi tidak muncul")
    saved = php("status", app_id)
    check(saved["status"] == "pending" and not saved["updated"], "Status tidak valid ikut tersimpan")


def tc4(d, app_id):
    login(d, OTHER, "/employer/dashboard")
    send_patch(d, app_id, "rejected")
    expect_forbidden(d, app_id)


def tc5(d, app_id):
    login(d, SEEKER, "/seeker/dashboard")
    send_patch(d, app_id, "passed")
    expect_forbidden(d, app_id)


def tc6(d, app_id):
    tc1(d, app_id)
    login(d, SEEKER, "/seeker/dashboard")
    d.get(f"{BASE}/seeker/lamaran/{app_id}")
    for text in ("Progres Seleksi", "Diproses", "Perusahaan sedang meninjau lamaran Anda.", "Terakhir diperbarui"):
        wait_text(d, text)


CASES = {
    1: ("Employer memperbarui status lamaran", "ubah_status", tc1),
    2: ("Semua status dapat dipilih", "semua_status", tc2),
    3: ("Status tidak valid ditolak", "status_tidak_valid", tc3),
    4: ("Employer lain tidak dapat mengubah status", "employer_lain_403", tc4),
    5: ("Job seeker tidak dapat mengubah status", "job_seeker_403", tc5),
    6: ("Pelamar melihat perkembangan seleksi", "pelamar_lihat_status", tc6),
}


def run(number):
    title, slug, func = CASES[number]
    case_id = f"TC-TF28-{number:02d}"
    shot = SHOTS / f"{case_id}_{slug}.png"
    start = time.time()
    print(f"\n{case_id} - {title}", flush=True)
    driver = None
    error = None
    try:
        app_id = php("setup")["id"]
        opts = Options()
        opts.add_argument("--window-size=1440,960")
        if os.environ.get("HEADLESS"):
            opts.add_argument("--headless=new")
        driver = webdriver.Chrome(options=opts)
        driver.set_page_load_timeout(120)
        func(driver, app_id)
    except Exception as exc:  # hasil gagal tetap dilaporkan apa adanya
        error = f"{type(exc).__name__}: {str(exc).strip().splitlines()[0] if str(exc).strip() else ''}"
    finally:
        if driver:
            SHOTS.mkdir(exist_ok=True)
            time.sleep(1)
            driver.save_screenshot(str(shot))
            driver.quit()
        try:
            php("cleanup")
        except Exception as exc:
            print("Data uji belum terhapus:", exc)
    print("PASSED" if error is None else f"FAILED - {error}")
    if driver:
        print(f"Screenshot: screenshots/{shot.name}")
    print(f"Durasi: {time.time() - start:.1f} detik", flush=True)
    return error is None


def main():
    try:
        numbers = [int(a) for a in sys.argv[1:]] or list(CASES)
        if any(n not in CASES for n in numbers):
            raise ValueError
    except ValueError:
        sys.exit("Pilih nomor test case 1 sampai 6, misalnya: python tests\\selenium\\bukti_tf28.py 1")
    try:
        html = urllib.request.urlopen(BASE + "/login", timeout=60).read().decode("utf-8", "ignore")
    except Exception as exc:
        sys.exit(f"Server {BASE} belum bisa dibuka ({exc}). Nyalakan dulu: php artisan serve --port=8090 --no-reload")
    if "g-recaptcha" in html:
        sys.exit("reCAPTCHA masih aktif. Nyalakan server dengan $env:RECAPTCHA_ENABLED=\"false\" lebih dulu.")

    print("==================== TEST CASE TF-28 ====================")
    results = [run(n) for n in numbers]
    print(f"\n==================== {sum(results)} passed, {len(results) - sum(results)} failed ====================")
    sys.exit(0 if all(results) else 1)


if __name__ == "__main__":
    main()
