"""Selenium + pytest Automation Testing — TF-29 Pengelolaan Pengguna.

Acuan utama: Dokumentasi_Testing_TF-29.xlsx
- Sheet 1: Test Case TF-29 (TC-US29-001 s.d. TC-US29-009)
- Sheet 2: Acceptance Criteria (AC-01 s.d. AC-08)

Selector diverifikasi langsung dari source code Laravel:
- routes/web.php
- app/Http/Controllers/Admin/UserController.php
- resources/views/auth/login.blade.php
- resources/views/components/layouts/dashboard.blade.php
- resources/views/admin/users/index.blade.php
- resources/views/admin/users/show.blade.php
- resources/views/components/confirm-modal.blade.php
"""

from __future__ import annotations

from typing import Any

import pytest
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select, WebDriverWait

from tests.selenium.conftest import (
    TC_METADATA,
    WAIT_TIMEOUT,
    open_users_page_via_sidebar,
    record_actual_result,
    run_fixture,
    save_evidence,
)


# ---------------------------------------------------------------------------
# Helper functions (selector berdasarkan HTML aktual Laravel)
# ---------------------------------------------------------------------------

def _search_users(
    driver: webdriver.Chrome,
    base_url: str,
    query: str = "",
    role: str = "",
    active: str = "",
) -> None:
    """Buka halaman /admin/pengguna lalu jalankan pencarian/filter via form GET."""
    driver.get(f"{base_url}/admin/pengguna")
    wait = WebDriverWait(driver, WAIT_TIMEOUT)

    search_input = wait.until(EC.visibility_of_element_located((By.NAME, "q")))
    search_input.clear()
    if query:
        search_input.send_keys(query)

    role_select = Select(driver.find_element(By.NAME, "role"))
    role_select.select_by_value(role)

    status_select = Select(driver.find_element(By.NAME, "active"))
    status_select.select_by_value(active)

    driver.find_element(By.CSS_SELECTOR, 'form[method="GET"] button[type="submit"]').click()
    wait.until(EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Manajemen Pengguna')]")))


def _table_rows(driver: webdriver.Chrome):
    return driver.find_elements(By.CSS_SELECTOR, "table tbody tr")


def _find_user_row(driver: webdriver.Chrome, email: str):
    """Cari baris <tr> berdasarkan email pengguna yang tampil di tabel."""
    for row in _table_rows(driver):
        if email.lower() in row.text.lower():
            return row
    return None


def _find_delete_elements(scope) -> list[Any]:
    """Cari tombol/link/form aksi hapus pengguna (Hapus / Delete / method DELETE)."""
    xpath = (
        ".//*[self::button or self::a]["
        "contains(translate(normalize-space(.), 'HAPUS', 'hapus'), 'hapus') "
        "or contains(translate(normalize-space(.), 'DELETE', 'delete'), 'delete') "
        "or contains(translate(@aria-label, 'HAPUS', 'hapus'), 'hapus') "
        "or contains(translate(@aria-label, 'DELETE', 'delete'), 'delete')"
        "] | .//input[@name='_method' and translate(@value, 'delete', 'DELETE')='DELETE']"
    )
    return scope.find_elements(By.XPATH, xpath)


def _highlight_element(driver: webdriver.Chrome, element) -> None:
    """Beri garis tepi halus pada kolom aksi agar jelas terlihat di screenshot evidence."""
    driver.execute_script(
        "arguments[0].style.outline='2px solid #dc2626'; arguments[0].style.outlineOffset='2px';",
        element,
    )


def _wait_flash_message(driver: webdriver.Chrome, expected_substring: str) -> str:
    wait = WebDriverWait(driver, WAIT_TIMEOUT)
    alert = wait.until(
        EC.visibility_of_element_located((By.CSS_SELECTOR, 'div[data-alert][role="alert"]'))
    )
    wait.until(lambda _d: expected_substring in alert.text)
    return alert.text.strip()


def _wait_toggle_modal(driver: webdriver.Chrome, modal_id: str):
    wait = WebDriverWait(driver, WAIT_TIMEOUT)
    modal = wait.until(EC.visibility_of_element_located((By.ID, modal_id)))
    assert "flex" in (modal.get_attribute("class") or ""), (
        f"Modal konfirmasi #{modal_id} tidak terbuka dalam state aktif."
    )
    return modal


def _get_detail_dl_map(driver: webdriver.Chrome) -> dict[str, str]:
    """Ambil pasangan label -> nilai dari <dl> profil utama halaman detail."""
    pairs: dict[str, str] = {}
    for row in driver.find_elements(By.CSS_SELECTOR, "dl > div"):
        dts = row.find_elements(By.TAG_NAME, "dt")
        dds = row.find_elements(By.TAG_NAME, "dd")
        if dts and dds:
            pairs[dts[0].text.strip()] = dds[0].text.strip()
    return pairs


# ---------------------------------------------------------------------------
# TC-US29-001 s.d. TC-US29-009 (TEPAT 9 TEST CASE)
# ---------------------------------------------------------------------------

@pytest.mark.tf29
def test_tc_us29_001(
    admin_session: webdriver.Chrome,
    base_url: str,
    tf29_users: dict[str, dict[str, Any]],
) -> None:
    """TC-US29-001 (AC-01): Menampilkan daftar pengguna terdaftar."""
    d = admin_session
    meta = TC_METADATA["test_tc_us29_001"]

    # Step 1-2: Admin sudah login lalu klik menu Pengguna pada sidebar admin
    open_users_page_via_sidebar(d)
    assert "/admin/pengguna" in d.current_url

    # Step 3: Verifikasi header kolom dan kelengkapan data baris pengguna
    # Catatan: class .table-th memakai CSS text-transform: uppercase sehingga .text mengembalikan huruf kapital
    headers = [th.text.strip().upper() for th in d.find_elements(By.CSS_SELECTOR, "table thead th")]
    assert headers == ["PENGGUNA", "TELEPON", "ROLE", "STATUS", "TERDAFTAR", "AKSI"], (
        f"Header tabel tidak sesuai: {headers}"
    )

    rows = _table_rows(d)
    assert len(rows) >= 2, f"Daftar pengguna terlalu sedikit: {len(rows)} baris."

    active_user = tf29_users["active_user"]
    target_row = _find_user_row(d, active_user["email"])
    assert target_row is not None, f"Pengguna uji {active_user['email']} tidak tampil."

    cells = target_row.find_elements(By.TAG_NAME, "td")
    assert active_user["name"] in cells[0].text
    assert active_user["email"] in cells[0].text
    assert active_user["phone"] in cells[1].text
    assert active_user["role_label"] in cells[2].text
    assert active_user["status_label"] in cells[3].text
    assert active_user["created_at_formatted"] in cells[4].text

    save_evidence(d, meta["screenshot"])
    record_actual_result(
        "test_tc_us29_001",
        (
            f"Halaman /admin/pengguna terbuka via sidebar dengan {len(rows)} baris pengguna. "
            "Kolom Pengguna (nama & email), Telepon, Role, Status, Terdaftar, dan Aksi tampil lengkap."
        ),
        meta["screenshot"],
    )


@pytest.mark.tf29
def test_tc_us29_002(
    admin_session: webdriver.Chrome,
    base_url: str,
    tf29_users: dict[str, dict[str, Any]],
) -> None:
    """TC-US29-002 (AC-02): Pencarian pengguna berdasarkan nama atau email."""
    d = admin_session
    meta = TC_METADATA["test_tc_us29_002"]
    active_user = tf29_users["active_user"]
    inactive_user = tf29_users["inactive_user"]

    # Step 1-3: Cari berdasarkan nama pengguna
    _search_users(d, base_url, query=active_user["name"])
    name_rows = _table_rows(d)
    assert len(name_rows) >= 1, "Hasil pencarian nama tidak menampilkan pengguna."
    assert _find_user_row(d, active_user["email"]) is not None
    assert _find_user_row(d, inactive_user["email"]) is None
    assert all(
        active_user["name"].lower() in r.text.lower()
        or active_user["email"].lower() in r.text.lower()
        for r in name_rows
    ), "Ada hasil pencarian nama yang tidak sesuai kata kunci."

    # Step 4-6: Ganti kata kunci dengan email pengguna, lalu klik Cari
    search_input = d.find_element(By.NAME, "q")
    search_input.clear()
    search_input.send_keys(inactive_user["email"])
    d.find_element(By.CSS_SELECTOR, 'form[method="GET"] button[type="submit"]').click()

    wait = WebDriverWait(d, WAIT_TIMEOUT)
    wait.until(lambda x: inactive_user["email"] in x.find_element(By.NAME, "q").get_attribute("value"))
    wait.until(EC.visibility_of_element_located((By.CSS_SELECTOR, "table tbody tr")))

    email_rows = _table_rows(d)
    assert len(email_rows) == 1, f"Seharusnya 1 hasil pencarian email, ditemukan {len(email_rows)}."
    assert _find_user_row(d, inactive_user["email"]) is not None
    assert _find_user_row(d, active_user["email"]) is None

    save_evidence(d, meta["screenshot"])
    record_actual_result(
        "test_tc_us29_002",
        (
            f"Pencarian nama '{active_user['name']}' menampilkan {len(name_rows)} hasil sesuai; "
            f"pencarian email '{inactive_user['email']}' menampilkan {len(email_rows)} hasil tepat."
        ),
        meta["screenshot"],
    )


@pytest.mark.tf29
def test_tc_us29_003(
    admin_session: webdriver.Chrome,
    base_url: str,
    tf29_users: dict[str, dict[str, Any]],
) -> None:
    """TC-US29-003 (AC-02): Filter pengguna berdasarkan role dan status akun."""
    d = admin_session
    meta = TC_METADATA["test_tc_us29_003"]
    active_user = tf29_users["active_user"]
    inactive_user = tf29_users["inactive_user"]

    # Step 1-3: Pilih role 'employer' dan status '0' (Nonaktif), lalu klik Cari
    d.get(f"{base_url}/admin/pengguna")
    wait = WebDriverWait(d, WAIT_TIMEOUT)
    role_select = Select(wait.until(EC.visibility_of_element_located((By.NAME, "role"))))
    status_select = Select(d.find_element(By.NAME, "active"))

    role_select.select_by_value("employer")
    status_select.select_by_value("0")
    assert role_select.first_selected_option.get_attribute("value") == "employer"
    assert status_select.first_selected_option.get_attribute("value") == "0"

    d.find_element(By.CSS_SELECTOR, 'form[method="GET"] button[type="submit"]').click()
    wait.until(lambda x: "role=employer" in x.current_url and "active=0" in x.current_url)
    wait.until(EC.visibility_of_element_located((By.CSS_SELECTOR, "table tbody tr")))

    # Step 4: Nilai filter tetap terpilih dan hanya baris Employer + Nonaktif yang tampil
    role_after = Select(d.find_element(By.NAME, "role")).first_selected_option.get_attribute("value")
    status_after = Select(d.find_element(By.NAME, "active")).first_selected_option.get_attribute("value")
    assert role_after == "employer"
    assert status_after == "0"

    rows = _table_rows(d)
    assert len(rows) >= 1
    assert _find_user_row(d, inactive_user["email"]) is not None
    assert _find_user_row(d, active_user["email"]) is None

    for row in rows:
        cells = row.find_elements(By.TAG_NAME, "td")
        assert cells[2].text.strip() == "Employer", f"Role tidak sesuai filter: {cells[2].text}"
        assert cells[3].text.strip() == "Nonaktif", f"Status tidak sesuai filter: {cells[3].text}"

    save_evidence(d, meta["screenshot"])
    record_actual_result(
        "test_tc_us29_003",
        (
            f"Filter role=employer & active=0 tetap terpilih setelah submit; "
            f"seluruh {len(rows)} baris yang tampil sesuai kriteria (Employer, Nonaktif)."
        ),
        meta["screenshot"],
    )


@pytest.mark.tf29
def test_tc_us29_004(
    admin_session: webdriver.Chrome,
    base_url: str,
    tf29_users: dict[str, dict[str, Any]],
) -> None:
    """TC-US29-004 (AC-03): Membuka detail pengguna melalui tombol Detail."""
    d = admin_session
    meta = TC_METADATA["test_tc_us29_004"]
    target_user = tf29_users["active_user"]

    # Step 1-2: Buka daftar pengguna dan pastikan baris pengguna terlihat
    d.get(f"{base_url}/admin/pengguna")
    wait = WebDriverWait(d, WAIT_TIMEOUT)
    wait.until(EC.visibility_of_element_located((By.CSS_SELECTOR, "table tbody tr")))

    row = _find_user_row(d, target_user["email"])
    assert row is not None, f"Baris pengguna {target_user['email']} tidak ditemukan."

    # Step 3: Klik tombol Detail pada baris pengguna tersebut
    detail_link = row.find_element(By.XPATH, ".//a[contains(normalize-space(.), 'Detail')]")
    expected_href = f"/admin/pengguna/{target_user['id']}"
    assert expected_href in (detail_link.get_attribute("href") or "")
    detail_link.click()

    # Step 4: Halaman detail terbuka sesuai pengguna yang dipilih
    wait.until(lambda x: expected_href in x.current_url)
    heading = wait.until(EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Detail Pengguna')]")))
    assert "Detail Pengguna" in heading.text
    assert target_user["name"] in d.page_source
    assert target_user["email"] in d.page_source

    save_evidence(d, meta["screenshot"])
    record_actual_result(
        "test_tc_us29_004",
        (
            f"Tombol Detail mengarahkan ke {expected_href}; halaman Detail Pengguna terbuka "
            f"dan menampilkan akun '{target_user['name']}'."
        ),
        meta["screenshot"],
    )


@pytest.mark.tf29
def test_tc_us29_005(
    admin_session: webdriver.Chrome,
    base_url: str,
    tf29_users: dict[str, dict[str, Any]],
) -> None:
    """TC-US29-005 (AC-04): Memverifikasi kesesuaian informasi detail pengguna."""
    d = admin_session
    meta = TC_METADATA["test_tc_us29_005"]
    target_user = tf29_users["inactive_user"]
    other_user = tf29_users["active_user"]

    # Step 1-2: Buka halaman detail pengguna (akun berbeda dari TC-004 agar bukti screenshot unik)
    d.get(f"{base_url}/admin/pengguna/{target_user['id']}")
    wait = WebDriverWait(d, WAIT_TIMEOUT)
    wait.until(EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Detail Pengguna')]")))

    # Step 3: Verifikasi data yang tampil sesuai database dan tidak tertukar dengan pengguna lain
    profile_name = d.find_element(By.CSS_SELECTOR, "div.card h2").text.strip()
    profile_email = d.find_element(By.CSS_SELECTOR, "div.card h2 + p").text.strip()
    dl_map = _get_detail_dl_map(d)

    assert profile_name == target_user["name"], f"Nama tidak cocok: {profile_name}"
    assert profile_email == target_user["email"], f"Email tidak cocok: {profile_email}"
    assert dl_map.get("Telepon") == target_user["phone"], f"Telepon tidak cocok: {dl_map.get('Telepon')}"
    assert dl_map.get("Terdaftar") == target_user["created_at_formatted"], (
        f"Tanggal terdaftar tidak cocok: {dl_map.get('Terdaftar')}"
    )
    assert target_user["role_label"] in d.page_source
    assert target_user["status_label"] in d.page_source
    assert "Perusahaan" in d.page_source

    # Pastikan tidak tertukar dengan pengguna lain
    assert other_user["name"] not in profile_name
    assert other_user["email"] not in profile_email
    assert other_user["email"] not in d.page_source

    save_evidence(d, meta["screenshot"])
    record_actual_result(
        "test_tc_us29_005",
        (
            f"Detail pengguna '{profile_name}' ({profile_email}) sesuai data tersimpan "
            f"(Telepon: {dl_map.get('Telepon')}, Role: {target_user['role_label']}, "
            f"Status: {target_user['status_label']}, Terdaftar: {dl_map.get('Terdaftar')}) "
            "dan tidak tertukar dengan pengguna lain."
        ),
        meta["screenshot"],
    )


@pytest.mark.tf29
def test_tc_us29_006(
    admin_session: webdriver.Chrome,
    base_url: str,
    tf29_users: dict[str, dict[str, Any]],
) -> None:
    """TC-US29-006 (AC-05): Mengaktifkan pengguna nonaktif dan memulihkan status awal."""
    d = admin_session
    meta = TC_METADATA["test_tc_us29_006"]
    target_email = tf29_users["inactive_user"]["email"]
    target_name = tf29_users["inactive_user"]["name"]
    target_id = tf29_users["inactive_user"]["id"]

    # Catat status awal akun khusus testing (wajib Nonaktif)
    initial_state = run_fixture("status", target_email)
    assert initial_state["is_active"] is False, "Status awal akun uji TC-006 harus Nonaktif."

    try:
        # Step 1: Cari pengguna dengan status Nonaktif (tanpa filter active=0 agar setelah
        # aktivasi, redirect back() tetap menampilkan baris akun beserta badge Aktif & flash alert)
        _search_users(d, base_url, query=target_email)
        row = _find_user_row(d, target_email)
        assert row is not None, f"Akun nonaktif {target_email} tidak ditemukan."
        assert "Nonaktif" in row.find_elements(By.TAG_NAME, "td")[3].text

        # Step 2: Klik tombol Aktifkan
        modal_id = f"toggle-user-{target_id}"
        activate_btn = row.find_element(By.CSS_SELECTOR, f'button[data-modal-open="{modal_id}"]')
        assert "Aktifkan" in activate_btn.text
        activate_btn.click()

        # Step 3-4: Amati dialog konfirmasi dan konfirmasi aktivasi
        modal = _wait_toggle_modal(d, modal_id)
        assert "Aktifkan akun?" in modal.text
        assert "Ya, aktifkan" in modal.text
        modal.find_element(By.CSS_SELECTOR, 'button[type="submit"]').click()

        # Step 5: Periksa flash message, badge status UI, dan status di database
        flash_text = _wait_flash_message(d, f"Akun {target_name} berhasil diaktifkan.")
        _updated_state = run_fixture("status", target_email)
        assert _updated_state["is_active"] is True, "Status di database belum berubah menjadi Aktif."

        updated_row = _find_user_row(d, target_email)
        assert updated_row is not None
        assert "Aktif" in updated_row.find_elements(By.TAG_NAME, "td")[3].text

        # Screenshot menampilkan flash notifikasi sukses DAN badge status Aktif sekaligus
        save_evidence(d, meta["screenshot"])
        record_actual_result(
            "test_tc_us29_006",
            (
                f"Modal 'Aktifkan akun?' muncul, konfirmasi 'Ya, aktifkan' berhasil. "
                f"Notifikasi: '{flash_text}'. Status akun berubah Nonaktif -> Aktif (UI & DB) "
                "lalu dipulihkan kembali ke Nonaktif."
            ),
            meta["screenshot"],
        )
    finally:
        # Selalu pulihkan status awal akun testing walaupun test gagal
        run_fixture("set-status", target_email, "1" if initial_state["is_active"] else "0")


@pytest.mark.tf29
def test_tc_us29_007(
    admin_session: webdriver.Chrome,
    base_url: str,
    tf29_users: dict[str, dict[str, Any]],
) -> None:
    """TC-US29-007 (AC-06): Menonaktifkan pengguna aktif dan memulihkan status awal."""
    d = admin_session
    meta = TC_METADATA["test_tc_us29_007"]
    target_email = tf29_users["active_user"]["email"]
    target_name = tf29_users["active_user"]["name"]
    target_id = tf29_users["active_user"]["id"]

    # Catat status awal akun khusus testing (wajib Aktif)
    initial_state = run_fixture("status", target_email)
    assert initial_state["is_active"] is True, "Status awal akun uji TC-007 harus Aktif."

    try:
        # Step 1: Cari pengguna dengan status Aktif (tanpa filter active=1 agar setelah
        # deaktivasi, redirect back() tetap menampilkan baris akun beserta badge Nonaktif & flash alert)
        _search_users(d, base_url, query=target_email)
        row = _find_user_row(d, target_email)
        assert row is not None, f"Akun aktif {target_email} tidak ditemukan."
        assert "Aktif" in row.find_elements(By.TAG_NAME, "td")[3].text

        # Step 2: Klik tombol Nonaktifkan
        modal_id = f"toggle-user-{target_id}"
        deactivate_btn = row.find_element(By.CSS_SELECTOR, f'button[data-modal-open="{modal_id}"]')
        assert "Nonaktifkan" in deactivate_btn.text
        deactivate_btn.click()

        # Step 3-4: Amati dialog konfirmasi dan klik tombol konfirmasi penonaktifan
        modal = _wait_toggle_modal(d, modal_id)
        assert "Nonaktifkan akun?" in modal.text
        assert "Ya, nonaktifkan" in modal.text
        modal.find_element(By.CSS_SELECTOR, 'button[type="submit"]').click()

        # Step 5: Periksa notifikasi, database, dan tampilan status Nonaktif
        flash_text = _wait_flash_message(d, f"Akun {target_name} berhasil dinonaktifkan.")
        updated_state = run_fixture("status", target_email)
        assert updated_state["is_active"] is False, "Status di database belum berubah menjadi Nonaktif."

        updated_row = _find_user_row(d, target_email)
        assert updated_row is not None
        assert "Nonaktif" in updated_row.find_elements(By.TAG_NAME, "td")[3].text

        # Screenshot menampilkan flash notifikasi sukses DAN badge status Nonaktif sekaligus
        save_evidence(d, meta["screenshot"])
        record_actual_result(
            "test_tc_us29_007",
            (
                f"Modal 'Nonaktifkan akun?' muncul, konfirmasi 'Ya, nonaktifkan' berhasil. "
                f"Notifikasi: '{flash_text}'. Status akun berubah Aktif -> Nonaktif (UI & DB) "
                "lalu dipulihkan kembali ke Aktif."
            ),
            meta["screenshot"],
        )
    finally:
        # Selalu pulihkan status awal akun testing walaupun test gagal
        run_fixture("set-status", target_email, "1" if initial_state["is_active"] else "0")


@pytest.mark.tf29
def test_tc_us29_008(
    admin_session: webdriver.Chrome,
    base_url: str,
    tf29_users: dict[str, dict[str, Any]],
) -> None:
    """TC-US29-008 (AC-07, AC-08): Konfirmasi penghapusan pengguna."""
    d = admin_session
    meta = TC_METADATA["test_tc_us29_008"]
    target_user = tf29_users["active_user"]

    # Step 1-2: Buka halaman pengelolaan pengguna dan pilih akun uji yang akan dihapus
    _search_users(d, base_url, query=target_user["email"])
    row = _find_user_row(d, target_user["email"])
    assert row is not None, f"Akun uji {target_user['email']} tidak ditemukan."

    action_cell = row.find_elements(By.TAG_NAME, "td")[-1]
    action_labels = [
        el.text.strip()
        for el in action_cell.find_elements(By.CSS_SELECTOR, "a, button")
        if el.is_displayed() and el.text.strip()
    ]
    delete_elements = _find_delete_elements(row)

    # Sorot kolom Aksi pada screenshot evidence kondisi aktual
    _highlight_element(d, action_cell)
    save_evidence(d, meta["screenshot"])

    if not delete_elements:
        msg = (
            f"Fitur hapus pengguna tidak tersedia pada /admin/pengguna untuk akun {target_user['email']} "
            f"(aksi yang tersedia hanya: {', '.join(action_labels) or 'tidak ada'}). "
            "Route DELETE admin/pengguna/{user} dan method destroy() pada Admin\\UserController "
            "juga tidak ada, sehingga AC-07 (hapus) dan AC-08 (konfirmasi hapus) belum terpenuhi."
        )
        record_actual_result("test_tc_us29_008", msg, meta["screenshot"])
        pytest.fail(msg)

    # Jika di masa mendatang fitur hapus sudah diimplementasikan, lanjutkan verifikasi konfirmasi
    delete_elements[0].click()
    pytest.fail("Dialog konfirmasi hapus belum diverifikasi otomatis.")


@pytest.mark.tf29
def test_tc_us29_009(
    admin_session: webdriver.Chrome,
    base_url: str,
    tf29_users: dict[str, dict[str, Any]],
) -> None:
    """TC-US29-009 (AC-08): Membatalkan penghapusan pengguna melalui dialog konfirmasi."""
    d = admin_session
    meta = TC_METADATA["test_tc_us29_009"]
    target_user = tf29_users["inactive_user"]

    # Step 1: Buka halaman pengelolaan pengguna dan pastikan akun uji tersedia
    _search_users(d, base_url, query=target_user["email"])
    row = _find_user_row(d, target_user["email"])
    assert row is not None, f"Akun uji {target_user['email']} tidak ditemukan."

    list_delete_elements = _find_delete_elements(row)

    # Cek pula halaman detail untuk memastikan tidak ada tombol Hapus di sana
    d.get(f"{base_url}/admin/pengguna/{target_user['id']}")
    wait = WebDriverWait(d, WAIT_TIMEOUT)
    wait.until(EC.visibility_of_element_located((By.XPATH, "//h1[contains(., 'Detail Pengguna')]")))
    detail_delete_elements = _find_delete_elements(d.find_element(By.TAG_NAME, "main"))

    # Kembali ke area header halaman detail sebagai screenshot evidence kondisi aktual (tanpa aksi Hapus)
    header_actions = d.find_elements(By.XPATH, "//h1[contains(., 'Detail Pengguna')]/ancestor::div[1]/following-sibling::div")
    if header_actions:
        _highlight_element(d, header_actions[0])
    save_evidence(d, meta["screenshot"])

    if not list_delete_elements and not detail_delete_elements:
        msg = (
            f"Dialog pembatalan penghapusan tidak dapat dijalankan karena tombol Hapus "
            f"tidak tersedia pada halaman /admin/pengguna maupun /admin/pengguna/{target_user['id']} "
            "(aksi yang tersedia hanya Detail dan Aktifkan/Nonaktifkan). "
            f"Akun {target_user['email']} tetap ada di sistem, namun AC-08 belum terpenuhi."
        )
        record_actual_result("test_tc_us29_009", msg, meta["screenshot"])
        pytest.fail(msg)

    pytest.fail("Alur pembatalan dialog hapus belum dapat diverifikasi.")
