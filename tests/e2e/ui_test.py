"""Browsertest af admin-appen mod en lokal WordPress med fiktive testdata.

Kør: BASE=http://localhost:8890 python3 -I tests/e2e/ui_test.py
Gemmer skærmbilleder i /tmp/ui og fejler ved konsolfejl.
"""
import os
import sys
from playwright.sync_api import sync_playwright, expect

BASE = os.environ.get("BASE", "http://localhost:8890")
USER = os.environ.get("WP_USER", "admin")
PASS = os.environ.get("WP_PASS", "udvikling-admin-123")
OUT = "/tmp/ui"
os.makedirs(OUT, exist_ok=True)

ok = 0
errors = []


def step(name, fn):
    global ok
    try:
        fn()
        ok += 1
        print("ok   ", name)
    except Exception as e:  # noqa: BLE001
        errors.append(name)
        print("FEJL ", name, "→", str(e).splitlines()[0][:200])
        try:
            print("      url:", page.url, "| liste:", page.inner_text("#p-list")[:200].replace("\n", " / "))
            page.screenshot(path=f"{OUT}/fejl-{len(errors)}.png")
        except Exception:  # noqa: BLE001
            pass


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get("CHROME", "/usr/bin/google-chrome"))
    ctx = browser.new_context(viewport={"width": 1440, "height": 900}, locale="da-DK")
    ctx.set_default_timeout(10000)
    page = ctx.new_page()
    console = []
    page.on("console", lambda m: console.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: console.append(str(e) + " | " + (e.stack or "")[:400]))

    def login():
        page.goto(BASE + "/admin/")
        expect(page).to_have_url(lambda u: "wp-login.php" in u) if False else None
        page.fill("#user_login", USER)
        page.fill("#user_pass", PASS)
        page.click("#wp-submit")
        page.wait_for_url(BASE + "/admin/")
        expect(page.locator("h1", has_text="Overblik")).to_be_visible()

    step("login sender til /admin og viser overblikket", login)
    page.screenshot(path=f"{OUT}/1-overblik.png")

    def persons():
        page.click("nav.nav a:has-text('Personer')")
        expect(page.locator("#p-list li.row").first).to_be_visible()
        assert page.locator("#p-list li.row").count() >= 30

    step("personlisten viser de fiktive personer", persons)

    def search():
        page.fill("#p-q", "moeller")
        page.wait_for_timeout(600)
        rows = page.locator("#p-list li.row")
        expect(rows.first).to_contain_text("Mette Møller")
        assert "q=moeller" in page.url

    step("søgning “moeller” finder Mette Møller, og søgningen står i adressen", search)

    def select_and_edit():
        page.fill("#p-q", "marstrand")
        page.wait_for_timeout(600)
        page.locator("#p-list li.row").first.click()
        expect(page.locator("#p-detail h1")).to_have_text("Ida Marstrand")
        page.screenshot(path=f"{OUT}/2-person.png")
        page.keyboard.press("e")
        expect(page.locator("#edit-form")).to_be_visible()
        assert "/rediger" in page.url and "q=marstrand" in page.url
        page.fill("#f-prof", "Sanger, sangskriver og producer")
        page.screenshot(path=f"{OUT}/3-rediger.png")
        page.keyboard.press("Control+Enter")
        expect(page.locator(".toast")).to_contain_text("gemt")
        expect(page.locator("#p-detail")).to_contain_text("producer")
        assert page.input_value("#p-q") == "marstrand"

    step("vælg, redigér med E, gem med Ctrl+Enter – søgningen bevares", select_and_edit)

    def quick_create():
        page.fill("#p-q", "")
        page.wait_for_timeout(500)
        page.locator("body").click(position={"x": 1200, "y": 880})
        page.keyboard.press("n")
        expect(page.locator("#q-name")).to_be_focused()
        page.fill("#q-name", "Kasper Wind")
        expect(page.locator("#q-dup")).to_contain_text("Kasper Vind", timeout=4000)
        page.screenshot(path=f"{OUT}/4-hurtig-oprettelse.png")
        page.fill("#q-name", "Testperson Fiktiv")
        page.select_option("#q-cat", label="   Fodbold")
        page.click("#q-form button[data-v='individuel']")
        page.click("#q-form button[type=submit]")
        expect(page.locator("#p-detail h1")).to_have_text("Testperson Fiktiv")
        expect(page.locator("#p-detail")).to_contain_text("Fodbold")

    step("hurtig oprettelse med N, dubletadvarsel og kategori", quick_create)

    def bulk():
        page.click("#p-bulk-btn")
        page.fill("#b-text", "Ida Marstrand\nNy Fiktiv Person\nKaspar Vindt")
        page.click("#b-check")
        expect(page.locator(".bulk-table")).to_contain_text("Mulig dublet")
        page.screenshot(path=f"{OUT}/5-liste-med-navne.png")
        page.click("#b-create")
        expect(page.locator(".toast")).to_contain_text("1 personer er oprettet")

    step("indsæt liste: kun de nye oprettes", bulk)

    def alpha_and_filter():
        page.click("#p-alpha button[data-l='Å']")
        page.wait_for_timeout(500)
        names = page.locator("#p-list li.row .t").all_inner_texts()
        assert names == ["Åse Bjerre"], names
        assert page.locator("#p-alpha button[data-l='Ø']").is_disabled()
        page.click("#p-alpha button[data-l='Å']")
        page.select_option("#p-status", "ukendt_begivenhed")
        page.wait_for_timeout(500)
        assert page.locator("#p-list li.row .t").all_inner_texts() == ["Bo Kjærsgaard"]
        page.select_option("#p-status", "")

    step("A–Å (Å, tomt Ø) og statusfilter", alpha_and_filter)

    def keyboard_nav():
        page.wait_for_timeout(400)
        page.locator("#p-q").focus()
        page.keyboard.press("ArrowDown")
        page.keyboard.press("ArrowDown")
        expect(page.locator("#p-list li.row.sel")).to_have_count(1)

    step("piletaster flytter markeringen", keyboard_nav)

    def trash_restore():
        page.fill("#p-q", "testperson")
        page.wait_for_timeout(600)
        page.locator("#p-list li.row").first.click()
        page.click("#d-trash")
        page.click("dialog [data-a='yes']")
        expect(page.locator(".toast")).to_contain_text("papirkurven")
        expect(page.locator("#p-list")).not_to_contain_text("Testperson Fiktiv")
        expect(page.locator("#p-detail")).to_contain_text("Vælg en person")

    step("læg i papirkurv med bekræftelse", trash_restore)

    def categories():
        page.click("nav.nav a:has-text('Kategorier')")
        expect(page.locator("h1", has_text="Kategorier")).to_be_visible()
        page.fill("#c-name", "Rappere")
        page.select_option("#c-parent", label="Under Musik")
        page.click("#c-new button[type=submit]")
        expect(page.locator(".toast")).to_contain_text("oprettet")
        expect(page.locator(".cat-row", has_text="Rappere")).to_be_visible()
        page.screenshot(path=f"{OUT}/6-kategorier.png")
        row = page.locator(".cat-row", has_text="Sangere")
        row.locator("button[data-act='delete']").click()
        page.click("dialog [data-a='yes']")
        expect(page.locator(".toast.err")).to_contain_text("bruges af")

    step("kategorier: opret, og en brugt kategori kan ikke slettes", categories)

    def dark_and_back():
        page.click("[data-theme-toggle]")
        page.click("nav.nav a:has-text('Personer')")
        page.wait_for_timeout(500)
        page.go_back()
        expect(page.locator("h1", has_text="Kategorier")).to_be_visible()
        page.go_forward()
        page.locator("#p-list li.row").first.click()
        page.wait_for_timeout(400)
        page.screenshot(path=f"{OUT}/7-moerk.png")
        page.click("[data-theme-toggle]")

    step("mørk tilstand og browserens frem/tilbage", dark_and_back)

    # ---------------------------------------------------------------- Fase 3: relationer
    def person_relations():
        page.goto(BASE + "/admin/personer?q=marstrand")
        page.locator("#p-list li.row").first.click()
        expect(page.locator("#d-groups")).to_contain_text("Lavvande")
        expect(page.locator("#d-events")).to_contain_text("Nordlys Festival 2025")
        expect(page.locator("#d-events")).to_contain_text("Lukket pressemøde")
        expect(page.locator("#p-detail")).to_contain_text("Set udefra")
        page.screenshot(path=f"{OUT}/10-person-relationer.png", full_page=True)

    step("personprofil: bands, begivenheder og tal set udefra", person_relations)

    def band_profile():
        page.click("nav.nav a:has-text('Bands')")
        page.locator("#bands-list li.row", has_text="Lavvande").click()
        expect(page.locator("#bands-detail h1")).to_have_text("Lavvande")
        members = page.locator("#b-members")
        expect(members).to_contain_text("Selma Krogh")
        expect(members.locator("details.former summary")).to_contain_text("Tidligere medlemmer (2)")
        page.screenshot(path=f"{OUT}/11-band.png", full_page=True)

    step("bandprofil med nuværende og tidligere medlemmer", band_profile)

    def band_add_member():
        page.click("[data-act='add-existing']")
        page.fill("dialog.picker input", "mette")
        page.locator("dialog.picker button.pick", has_text="Mette Møller").click()
        page.fill("dialog [name='detail']", "Kor")
        page.fill("dialog [name='start_year']", "2025")
        page.click("dialog button[type=submit]")
        expect(page.locator(".toast")).to_contain_text("tilføjet")
        expect(page.locator("#b-members")).to_contain_text("Mette Møller")
        expect(page.locator("#b-members")).to_contain_text("2025 –")

    step("tilføj eksisterende person som medlem med periode", band_add_member)

    def band_end_member():
        row = page.locator("#b-members tr", has_text="Mette Møller")
        row.locator("button[data-m='end']").click()
        page.fill("dialog [name='end_year']", "2026")
        page.click("dialog button[type=submit]")
        expect(page.locator(".toast")).to_contain_text("historikken")
        expect(page.locator("#b-members details.former")).to_contain_text("Mette Møller")

    step("afslut medlemskab: flyttes til tidligere medlemmer", band_end_member)

    def band_new_person():
        page.click("[data-act='add-new']")
        page.fill("dialog [name='new_name']", "Rune Lavvand")
        page.fill("dialog [name='detail']", "Saxofon")
        page.click("dialog button[type=submit]")
        expect(page.locator(".toast")).to_contain_text("oprettet")
        expect(page.locator("#b-members")).to_contain_text("Rune Lavvand")

    step("opret ny person direkte fra bandprofilen", band_new_person)

    def band_search_member():
        page.fill("#bands-q", "selma")
        page.wait_for_timeout(600)
        expect(page.locator("#bands-list li.row").first).to_contain_text("Medlem: Selma Krogh")
        page.fill("#bands-q", "")
        page.wait_for_timeout(400)

    step("bandsøgning på medlem forklarer matchet", band_search_member)

    def band_quick_dup():
        page.locator("#bands-list").focus()
        page.keyboard.press("n")
        page.fill("#bands-qf [name='name']", "Lavande")
        expect(page.locator("#bands-dup")).to_contain_text("Lavvande")
        page.click("#bands-qcancel")

    step("hurtig oprettelse af band advarer om dublet", band_quick_dup)

    def event_page():
        page.click("nav.nav a:has-text('Begivenheder')")
        expect(page.locator("#begivenheder-nav button[data-n='2025']")).to_be_visible()
        page.locator("#begivenheder-list li.row", has_text="Nordlys Festival 2025").click()
        d = page.locator("#begivenheder-detail")
        expect(d.locator("h1")).to_have_text("Nordlys Festival 2025")
        expect(d).to_contain_text("4.–6. juli 2025")
        expect(d.locator(".part-table")).to_contain_text("Lavvande")
        expect(d.locator(".part-table")).to_contain_text("Freja Holm-Lauridsen")
        expect(d.locator("#ev-shoots")).to_contain_text("Lavvande, Strandscenen")
        page.screenshot(path=f"{OUT}/12-begivenhed.png", full_page=True)

    step("begivenhedsside med deltagere, bands og fotograferinger", event_page)

    def event_change_participation():
        row = page.locator(".part-table tr[data-kind='person']", has_text="Selma Krogh")
        row.locator("button[data-v='individuel']").click()
        expect(page.locator(".toast")).to_contain_text("Gemt")
        expect(page.locator(".part-table tr[data-kind='person']", has_text="Selma Krogh").locator("button[data-v='individuel']")).to_have_class("on")

    step("skift deltagelse direkte i tabellen", event_change_participation)

    def event_add_participant():
        page.click("[data-act='add']")
        page.fill("dialog.picker input", "oliver")
        page.locator("dialog.picker button.pick", has_text="Oliver Tang").click()
        expect(page.locator(".toast")).to_contain_text("tilføjet")
        expect(page.locator(".part-table")).to_contain_text("Oliver Tang")

    step("tilføj deltager via søgning", event_add_participant)

    def event_add_shoot():
        page.click("[data-act='shoot']")
        page.fill("dialog [name='name']", "Comedy-scenen")
        page.locator("dialog tr", has_text="Oliver Tang").locator("input[type=checkbox]").check()
        page.click("dialog button[type=submit]")
        expect(page.locator(".toast")).to_contain_text("oprettet")
        expect(page.locator("#ev-shoots")).to_contain_text("Comedy-scenen")

    step("opret fotografering med deltagere fra begivenheden", event_add_shoot)

    def concert():
        page.click(".colhead [data-action='concert']")
        page.locator("dialog [data-pick='band']").click()
        page.fill("dialog.picker input", "lyset")
        page.locator("dialog.picker button.pick", has_text="Lyset Over Mosen").click()
        page.fill("dialog [name='ev_name']", "Mosefestival 2019")
        page.fill("dialog [name='ev_start_year']", "2019")
        page.fill("dialog [name='ev_city']", "Ringsted")
        page.click("#cc-add-member")
        page.fill("dialog [name='m_name']", "Vera Mose")
        page.fill("dialog [name='m_role']", "Violin")
        page.screenshot(path=f"{OUT}/13-registrer-koncert.png")
        page.click("dialog button[type=submit]")
        expect(page.locator(".toast")).to_contain_text("Koncerten er registreret")
        expect(page.locator("#begivenheder-detail h1")).to_have_text("Mosefestival 2019")
        expect(page.locator(".part-table")).to_contain_text("Lyset Over Mosen")
        expect(page.locator(".part-table")).to_contain_text("Vera Mose")

    step("Registrér koncert: eksisterende band, ny begivenhed og nyt medlem", concert)

    def organizations():
        page.click("nav.nav a:has-text('Organisationer')")
        page.locator("#organisationer-list li.row", has_text="Næstved Boldklub").click()
        expect(page.locator("#o-members")).to_contain_text("Anfører")
        expect(page.locator("#o-members details.former")).to_contain_text("Selma Krogh")

        page.goto(BASE + "/admin/personer?q=N%C3%A6stved%20Boldklub")
        expect(page.locator("#p-list li.row").first).to_contain_text("Tidligere tilknyttet Næstved Boldklub")

    step("organisation med tidligere tilknytning; søgning finder personen via den tidligere klub", organizations)

    def mobile():
        m = ctx.new_page()
        m.set_viewport_size({"width": 390, "height": 844})
        m.goto(BASE + "/admin/personer")
        expect(m.locator("#p-list li.row").first).to_be_visible()
        m.screenshot(path=f"{OUT}/8-mobil-liste.png")
        m.locator("#p-list li.row").first.click()
        expect(m.locator("#p-detail h1")).to_be_visible()
        assert not m.locator(".list-col").is_visible()
        m.screenshot(path=f"{OUT}/9-mobil-person.png")
        m.click("#d-back")
        expect(m.locator(".list-col")).to_be_visible()
        m.close()

    step("mobil: liste og detaljer som to skærme", mobile)

    def no_console_errors():
        bad = [c for c in console if "favicon" not in c and "status of 409" not in c]
        assert bad == [], bad

    step("ingen JavaScript-fejl i konsollen", no_console_errors)
    browser.close()

print(f"\n{ok} bestået, {len(errors)} fejlet")
sys.exit(1 if errors else 0)
