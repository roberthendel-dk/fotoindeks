"""Browsertest af admin-appen mod en lokal WordPress med fiktive testdata.

Kør: BASE=http://localhost:8890 python3 -I tests/e2e/ui_test.py
Gemmer skærmbilleder i /tmp/ui og fejler ved konsolfejl.
"""
import os
import re
import sys
from playwright.sync_api import sync_playwright, expect

BASE = os.environ.get("BASE", "http://localhost:8890")
USER = os.environ.get("WP_USER", "admin")
PASS = os.environ.get("WP_PASS", "udvikling-admin-123")
STATE = {}
OUT = "/tmp/ui"
os.makedirs(OUT, exist_ok=True)

# Fiktive testbilleder (ensfarvede flader) til upload.
from PIL import Image as _Img  # noqa: E402

FILES = []
for _i, _c in enumerate([(200, 90, 60), (60, 120, 200), (90, 160, 90), (180, 160, 60)]):
    _path = f"/tmp/fi-e2e-{_i}.jpg"
    _Img.new("RGB", (1200, 800), _c).save(_path, "JPEG", quality=80)
    FILES.append(_path)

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
        print("FEJL ", name, "→", (str(e).splitlines() or [repr(e)])[0][:200])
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
        page.fill("dialog [name='cc_url']", "https://www.jottacloud.com/s/eksempel-mosefestival")
        page.fill("dialog [name='cc_ltitle']", "Mosefestival 2019 – udvalgte")
        page.set_input_files("#cc-files", FILES[3])
        page.screenshot(path=f"{OUT}/13-registrer-koncert.png")
        page.click("dialog button[type=submit]")
        expect(page.locator(".toast")).to_contain_text("Koncerten er registreret")
        expect(page.locator("#begivenheder-detail h1")).to_have_text("Mosefestival 2019")
        expect(page.locator(".part-table")).to_contain_text("Lyset Over Mosen")
        expect(page.locator(".part-table")).to_contain_text("Vera Mose")
        expect(page.locator("#sec-links")).to_contain_text("Mosefestival 2019 – udvalgte")
        expect(page.locator("#ev-images .gitem")).to_have_count(1)

    step("Registrér koncert: eksisterende band, ny begivenhed og nyt medlem", concert)

    def organizations():
        page.click("nav.nav a:has-text('Organisationer')")
        page.locator("#organisationer-list li.row", has_text="Næstved Boldklub").click()
        expect(page.locator("#o-members")).to_contain_text("Anfører")
        expect(page.locator("#o-members details.former")).to_contain_text("Selma Krogh")

        page.goto(BASE + "/admin/personer?q=N%C3%A6stved%20Boldklub")
        expect(page.locator("#p-list li.row").first).to_contain_text("Tidligere tilknyttet Næstved Boldklub")

    step("organisation med tidligere tilknytning; søgning finder personen via den tidligere klub", organizations)

    # ---------------------------------------------------------------- Fase 4: billeder og links
    def person_images():
        page.goto(BASE + "/admin/personer?q=marstrand")
        page.locator("#p-list li.row").first.click()
        sec = page.locator("#sec-images")
        expect(sec).to_contain_text("Nordlys Festival 2025")
        expect(sec.locator(".sthumb.primary")).to_have_count(1)
        expect(page.locator(".detail-head .av.photo img")).to_have_count(1)
        link = page.locator("#sec-links a[target=_blank]").first
        expect(link).to_have_attribute("rel", "noopener noreferrer")
        expect(page.locator("#sec-links")).to_contain_text("Nordlys 2025 – alle udvalgte")
        # Billedet fra den ikke-offentlige begivenhed er der for administratoren, men markeret.
        expect(sec).to_contain_text("Lukket pressemøde")
        page.screenshot(path=f"{OUT}/14-person-billeder.png", full_page=True)

    step("personprofil: billeder pr. begivenhed, primært billede og arkivlinks", person_images)

    def image_manager_upload_limit():
        group = page.locator("#sec-images .igroup", has_text="Nordlys Festival 2025")
        group.locator("[data-manage]").click()
        d = page.locator("dialog.fi-dialog")
        expect(d.locator("#im-count")).to_contain_text("4 / 5")
        page.set_input_files("#im-files", FILES[0])
        expect(d.locator("#im-count")).to_contain_text("5 / 5")
        page.set_input_files("#im-files", FILES[1])
        expect(d.locator(".itile.failed")).to_contain_text("har nået grænsen")
        page.screenshot(path=f"{OUT}/15-billedhaandtering.png")

    step("billedhåndtering: upload og afvisning af sjette billede", image_manager_upload_limit)

    def image_manager_save():
        d = page.locator("dialog.fi-dialog")
        tiles = d.locator("#im-grid .itile")
        first = tiles.nth(0).get_attribute("data-uid")
        last = tiles.nth(4).get_attribute("data-uid")
        tiles.nth(4).locator("[data-move='-1']").click()
        tiles.nth(3).locator("[data-move='-1']").click()
        tiles.nth(2).locator("[data-move='-1']").click()
        tiles.nth(1).locator("[data-move='-1']").click()
        expect(d.locator("#im-grid .itile").first).to_have_attribute("data-uid", last)
        d.locator(f"#im-grid .itile[data-uid='{first}'] [data-primary]").click()
        d.locator("button[type=submit]").click()
        expect(page.locator(".toast")).to_contain_text("Billederne er gemt")
        strip = page.locator("#sec-images .igroup", has_text="Nordlys Festival 2025").locator(".sthumb")
        expect(strip.first).to_have_attribute("data-img", last)
        expect(page.locator(f"#sec-images .sthumb.primary[data-img='{first}']")).to_have_count(1)

    step("billedhåndtering: rækkefølge og primært billede gemmes", image_manager_save)

    def image_manager_reuse_over_limit():
        page.locator("#sec-images .igroup", has_text="Nordlys Festival 2025").locator("[data-manage]").click()
        d = page.locator("dialog.fi-dialog")
        d.locator("#im-reuse-sum").click()
        d.locator("#im-reuse [data-reuse]").first.click()
        expect(d.locator("#im-count")).to_contain_text("over grænsen")
        d.locator("button[type=submit]").click()
        expect(d.locator(".inline-msg")).to_contain_text("har nået grænsen")
        d.locator("[data-a='no']").click()
        expect(page.locator("#sec-images .igroup", has_text="Nordlys Festival 2025")).to_contain_text("5 / 5")

    step("samlet gem afvises, når en genbrug ville overskride grænsen", image_manager_reuse_over_limit)

    def edit_single_image():
        page.locator("#sec-images .sthumb").first.click()
        d = page.locator("dialog.fi-dialog")
        d.locator("[name='caption']").fill("Ida Marstrand, Strandscenen")
        d.locator("button[type=submit]").click()
        expect(page.locator(".toast")).to_be_visible()
        page.locator("#sec-images .sthumb").first.click()
        expect(page.locator("dialog.fi-dialog [name='caption']")).to_have_value("Ida Marstrand, Strandscenen")
        page.locator("dialog.fi-dialog [data-a='no']").click()

    step("redigér et enkelt billede (billedtekst)", edit_single_image)

    def event_gallery():
        page.goto(BASE + "/admin/begivenheder?q=nordlys%202025")
        page.locator("#begivenheder-list li.row").first.click()
        expect(page.locator("#ev-images .gitem")).to_have_count(10)
        expect(page.locator("#sec-links")).to_contain_text("Nordlys 2025 – alle udvalgte")
        row = page.locator(".part-table tr[data-kind='person']", has_text="Ida Marstrand")
        expect(row.locator("[data-row='images']")).to_contain_text("5 / 5")
        page.screenshot(path=f"{OUT}/16-begivenhed-billeder.png", full_page=True)

    step("begivenhed: galleri, arkivlink og billedtal pr. deltager", event_gallery)

    def event_upload():
        page.click("[data-act='upload']")
        d = page.locator("dialog.fi-dialog")
        d.locator("label.check", has_text="Freja Holm-Lauridsen").locator("input").check()
        page.set_input_files("#eu-files", [FILES[2]])
        d.locator("button[type=submit]").click()
        expect(page.locator(".toast")).to_contain_text("1 billede uploadet")
        expect(page.locator("#ev-images .gitem")).to_have_count(11)

    step("upload til begivenheden med markering af en deltager", event_upload)

    def archive_links():
        page.click("nav.nav a:has-text('Arkivlinks')")
        expect(page.locator("#arkivlinks-list li.row")).to_have_count(4)
        page.locator("#arkivlinks-list li.row", has_text="Nordlys 2025 – alle udvalgte").click()
        det = page.locator("#arkivlinks-detail")
        expect(det.locator("#al-targets tbody tr")).to_have_count(4)
        det.locator("#al-targets tr", has_text="Jonas Brix").locator("[data-detach]").click()
        expect(page.locator(".toast")).to_contain_text("linket findes stadig")
        expect(det.locator("#al-targets tbody tr")).to_have_count(3)
        det.locator("[data-act='delete']").click()
        expect(page.locator(".toast")).to_contain_text("bruges stadig")
        page.screenshot(path=f"{OUT}/17-arkivlink.png", full_page=True)

    step("arkivlink: bruges på flere profiler; fjern fra én; kan ikke slettes i brug", archive_links)

    def archive_link_delete_unused():
        page.locator("#arkivlinks-list li.row", has_text="Portfolio: Musik").click()
        page.locator("#arkivlinks-detail [data-act='delete']").click()
        page.locator("dialog [data-a='yes']").click()
        expect(page.locator(".toast")).to_contain_text("slettet")
        expect(page.locator("#arkivlinks-list li.row")).to_have_count(3)

    step("ubrugt arkivlink kan slettes", archive_link_delete_unused)

    def archive_link_duplicate():
        page.click("#arkivlinks-new")
        page.fill("#arkivlinks-qf [name='url']", "https://www.jottacloud.com/s/eksempel-ida-portraet/")
        page.fill("#arkivlinks-qf [name='name']", "x")
        expect(page.locator("#arkivlinks-dup")).to_contain_text("Ida Marstrand – albumportræt")
        page.click("#arkivlinks-qcancel")

    step("samme adresse genkendes som eksisterende link", archive_link_duplicate)

    def profile_add_link():
        page.goto(BASE + "/admin/bands?q=lavvande")
        page.locator("#bands-list li.row").first.click()
        page.click("[data-links='add']")
        page.fill("dialog [name='url']", "https://www.jottacloud.com/s/eksempel-lavvande-backstage")
        page.fill("dialog [name='title']", "Lavvande backstage")
        page.locator("dialog button[type=submit]").click()
        expect(page.locator("#sec-links")).to_contain_text("Lavvande backstage")

    step("tilføj nyt arkivlink fra en bandprofil", profile_add_link)

    def image_endpoint_protected():
        anon = browser.new_context()
        uid = page.evaluate("""async () => { const r = await fetch(document.querySelector('#fi-config') ? JSON.parse(document.querySelector('#fi-config').textContent).restRoot + '/images?per_page=200' : '', {headers: {'X-WP-Nonce': JSON.parse(document.querySelector('#fi-config').textContent).nonce}}); const j = await r.json(); return j.items.find(i => i.event && i.event.name.startsWith('Lukket')).uid; }""")
        r1 = anon.request.get(BASE + f"/fi-billede/{uid}/lille")
        r2 = page.request.get(BASE + f"/fi-billede/{uid}/lille")
        anon.close()
        assert r1.status == 404, f"anonym fik {r1.status}"
        assert r2.status == 200 and "private" in r2.headers.get("cache-control", ""), f"admin fik {r2.status}"

    step("billede fra ikke-offentlig begivenhed: 404 for anonyme, privat for administrator", image_endpoint_protected)

    # ---------------------------------------------------------------- Fase 5: preview og adgang
    def access_screen():
        page.goto(BASE + "/admin/adgang")
        expect(page.locator("h1")).to_have_text("Brugere og adgang")
        expect(page.locator("#acc-inv")).to_contain_text("Dagbladet Syd")
        page.click("#acc-new")
        page.fill("dialog [name='label']", "Testredaktionen (fiktiv)")
        page.locator("dialog button[type=submit]").click()
        expect(page.locator("dialog .d-h")).to_have_text("Kopiér linket nu")
        url = page.locator("#ni-url").input_value()
        assert "/adgang/" in url and len(url.rsplit("/adgang/", 1)[1].strip("/")) == 43, url
        page.screenshot(path=f"{OUT}/18-adgang-invitation.png")
        page.locator("dialog [data-a='no']").click()
        expect(page.locator("#acc-inv")).to_contain_text("Testredaktionen")
        STATE["invite"] = url

    step("adgang: ny invitation viser linket én gang", access_screen)

    def invitation_works_and_revoke():
        ctx = browser.new_context()
        g = ctx.new_page()
        g.goto(STATE["invite"])
        expect(g.locator("header.top")).to_contain_text("Log ud")
        g.goto(BASE + "/begivenhed/kystfestival-2024/")
        expect(g.locator("h1")).to_contain_text("Kystfestival 2024")
        expect(g.locator(".gk").first).to_be_visible()
        row = page.locator("#acc-inv tr", has_text="Testredaktionen")
        row.locator("[data-inv='revoke']").click()
        page.locator("dialog [data-a='yes']").click()
        expect(page.locator(".toast")).to_contain_text("tilbagekaldt")
        g.goto(BASE + "/begivenhed/kystfestival-2024/")
        expect(g).to_have_url(re.compile(r"/login/"))
        ctx.close()

    step("invitationslink giver adgang; tilbagekaldelse lukker den med det samme", invitation_works_and_revoke)

    def settings_save():
        page.reload()
        page.locator("[data-seg='public_indexing'][data-v='0']").click()
        page.fill("[name='preview_intro']", "Fiktivt arkiv til test.")
        page.click("#acc-form button[type=submit]")
        expect(page.locator(".toast")).to_contain_text("gemt")
        page.screenshot(path=f"{OUT}/19-adgang.png", full_page=True)

    step("adgang: indstillinger gemmes", settings_save)

    def theme_public():
        ctx = browser.new_context(viewport={"width": 1440, "height": 900})
        t = ctx.new_page()
        msgs = []
        t.on("console", lambda m: msgs.append(m.text) if m.type == "error" else None)
        t.goto(BASE + "/")
        expect(t.locator("h1")).to_have_text("Personer i arkivet")
        expect(t.locator(".rows")).to_contain_text("Ida Marstrand")
        expect(t.locator(".hero p")).to_contain_text("Fiktivt arkiv til test.")
        t.click("a:has-text('Galleri')")
        expect(t.locator(".gallery .card").first).to_be_visible()
        t.goto(BASE + "/person/ida-marstrand/")
        expect(t.locator("h1")).to_have_text("Ida Marstrand")
        body = t.content()
        assert "Lukket pressemøde" not in body and "Rådhuset" not in body, "ikke-offentlig begivenhed lækker"
        robots = t.locator("meta[name=robots]").get_attribute("content")
        assert robots.startswith("noindex"), robots  # indeksering er netop slået fra
        t.screenshot(path=f"{OUT}/20-tema-person.png", full_page=True)
        assert msgs == [], msgs  # fx CSP-blokeringer ville stå her
        t.goto(BASE + "/begivenhed/lukket-pressemode-radhuset/")
        assert t.locator("h1").inner_text() == "Siden findes ikke"
        STATE["theme_ctx"] = ctx
        STATE["theme"] = t

    step("tema, offentlig: arkiv, galleri og profil uden det ikke-offentlige; ingen CSP-fejl", theme_public)

    def theme_login_gk():
        t = STATE["theme"]
        t.goto(BASE + "/begivenhed/kystfestival-2024/")
        expect(t).to_have_url(re.compile(r"/login/"))
        t.fill("#adgangskode", "forkert")
        t.click("form.form button[type=submit]")
        expect(t.locator(".error")).to_contain_text("Forkert adgangskode")
        t.fill("#adgangskode", "udvikling-preview-123")
        t.click("form.form button[type=submit]")
        expect(t).to_have_url(re.compile(r"/begivenhed/kystfestival-2024/"))
        expect(t.locator(".gk").first).to_have_text("Kun godkendte")
        t.goto(BASE + "/")
        t.screenshot(path=f"{OUT}/21-tema-godkendt.png", full_page=False)
        t.click("text=Log ud")
        t.goto(BASE + "/begivenhed/kystfestival-2024/")
        expect(t).to_have_url(re.compile(r"/login/"))

    step("tema: login sender tilbage til siden; mærkat for godkendte; log ud", theme_login_gk)

    def theme_dark_mobile():
        t = STATE["theme"]
        t.goto(BASE + "/person/ida-marstrand/")
        t.click("[data-theme-toggle]")
        assert t.evaluate("document.documentElement.getAttribute('data-theme')") == "dark"
        t.set_viewport_size({"width": 390, "height": 844})
        t.reload()
        assert t.evaluate("document.documentElement.getAttribute('data-theme')") == "dark", "valget huskes"
        t.screenshot(path=f"{OUT}/22-tema-mobil-moerk.png", full_page=True)
        STATE["theme_ctx"].close()

    step("tema: mørk tilstand huskes; mobil", theme_dark_mobile)

    def admin_preview_bar():
        page.goto(BASE + "/person/ida-marstrand/")
        expect(page.locator(".adminbar")).to_contain_text("Administrator-visning")
        page.locator(".adminbar summary").click()
        expect(page.locator(".hidden-list")).to_contain_text("Begivenheden er ikke-offentlig")
        page.select_option("#fi-som", "pub")
        expect(page.locator("#fi-som")).to_have_value("pub")
        page.screenshot(path=f"{OUT}/23-vis-som.png")
        page.select_option("#fi-som", "gk")
        expect(page.locator("#fi-som")).to_have_value("gk")

    step("Vis som preview: perspektiv skiftes, skjulte vises med årsag", admin_preview_bar)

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
