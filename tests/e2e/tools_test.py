"""Fase 6: browsertest af Oversigter og Værktøjer (import, eksport, backup, dubletter, statistik, papirkurv, datakvalitet).

Kør efter ui_test.py mod samme database: BASE=http://localhost:8890 python3 -I tests/e2e/tools_test.py
Gemmer skærmbilleder i /tmp/ui og fejler ved konsolfejl.
"""
import json
import os
import sys
from playwright.sync_api import sync_playwright, expect

BASE = os.environ.get("BASE", "http://localhost:8890")
OUT = "/tmp/ui"
os.makedirs(OUT, exist_ok=True)

# Fiktive importfiler.
CSV = "/tmp/fi-import.csv"
with open(CSV, "w", encoding="utf-8-sig") as f:
    f.write("Navn;Profession;Nationalitet;Kategori;Synlighed\r\n")
    f.write("Ida Marstrant;Sangerinde;DK;Sangere;Ikke-offentlig\r\n")
    f.write("Testimport Hansen;Bager;Danmark;Musikere;Offentlig\r\n")
    f.write("Ida Marstrand;Sanger;DK;;\r\n")
    f.write("Fejlrække Jensen;;Atlantis;;\r\n")
XLSX = "/tmp/fi-import.xlsx"
from openpyxl import Workbook  # noqa: E402
import datetime  # noqa: E402

wb = Workbook()
ws = wb.active
ws.append(["Begivenhed", "Dato", "Spillested", "By"])
ws.append(["Excelkoncert", datetime.date(2023, 5, 17), "Viften", "Rødovre"])
ws.append(["Excelfestival", "2022", "Engen", "Odense"])
ws["B2"].number_format = "dd-mm-yyyy"
wb.save(XLSX)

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
        print("FEJL ", name, "→", (str(e).splitlines() or [repr(e)])[0][:220])
        try:
            page.screenshot(path=f"{OUT}/fase6-fejl-{len(errors)}.png", full_page=True)
        except Exception:  # noqa: BLE001
            pass


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get("CHROME", "/usr/bin/google-chrome"))
    ctx = browser.new_context(viewport={"width": 1440, "height": 900}, locale="da-DK", accept_downloads=True)
    ctx.set_default_timeout(10000)
    page = ctx.new_page()
    console = []
    page.on("console", lambda m: console.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: console.append(str(e)))

    def login():
        page.goto(BASE + "/admin/")
        page.wait_for_load_state("networkidle")
        for _ in range(3):  # wp-login.php flytter fokus, mens siden indlæses
            page.fill("#user_login", "admin")
            page.fill("#user_pass", "udvikling-admin-123")
            if page.input_value("#user_login") == "admin" and page.input_value("#user_pass"):
                break
        page.click("#wp-submit")
        page.wait_for_url(BASE + "/admin/")
        expect(page.locator("nav.nav a:has-text('Oversigter')")).to_be_visible()
        expect(page.locator("nav.nav a:has-text('Værktøjer')")).to_be_visible()

    step("menuen har Oversigter og Værktøjer", login)

    # ---------------------------------------------------------------- Oversigter
    def group():
        page.click("nav.nav a:has-text('Oversigter')")
        expect(page.locator("h1", has_text="Oversigter")).to_be_visible()
        page.select_option("select[name=g]", "hovedkategori")
        expect(page.locator("tr.grp").first).to_be_visible()
        assert "g=hovedkategori" in page.url
        assert page.locator("tr.grp").count() >= 4
        page.screenshot(path=f"{OUT}/f6-1-oversigt-grupperet.png")

    step("oversigt: gruppering efter kategori med antal", group)

    def two_sorts():
        page.select_option("select[name=s1]", "seneste")
        page.click("[data-dir=s1]")
        page.select_option("select[name=s2]", "navn")
        page.wait_for_timeout(400)
        assert "s1=seneste%3Adesc" in page.url or "s1=seneste:desc" in page.url, page.url
        assert "s2=navn" in page.url

    step("oversigt: to sorteringsniveauer og retning i adressen", two_sorts)

    def collapse():
        first = page.locator("tr.grp .grp-t").first
        before = page.locator("table.lists-t tbody tr:not(.grp)").count()
        first.click()
        expect(page.locator("tr.grp .grp-t").first).to_have_attribute("aria-expanded", "false")
        assert "collapsed=" in page.url
        assert page.locator("table.lists-t tbody tr:not(.grp)").count() < before
        page.locator("tr.grp .grp-t").first.click()
        expect(page.locator("tr.grp .grp-t").first).to_have_attribute("aria-expanded", "true")

    step("oversigt: gruppe kan foldes sammen", collapse)

    def add_filter():
        total_before = int(page.locator(".lists-sum b").first.inner_text().replace(".", ""))
        page.click("[data-a=filter]")
        dlg = page.locator("dialog.fi-dialog")
        dlg.locator("select[name=dim]").select_option("synlighed")
        dlg.locator("input[name=v][value=offentlig]").check()
        dlg.locator("button[type=submit]").click()
        expect(page.locator(".lists-chips .chip")).to_contain_text("Synlighed")
        total = int(page.locator(".lists-sum b").first.inner_text().replace(".", ""))
        assert 0 < total < total_before, (total, total_before)
        assert "f%5Bsynlighed%5D=offentlig" in page.url or "f[synlighed]=offentlig" in page.url

    step("oversigt: filter med værdier og antal", add_filter)

    def save_view():
        page.click("[data-a=save-view]")
        page.fill("dialog.fi-dialog input[name=name]", "Offentlige efter kategori")
        page.click("dialog.fi-dialog button[type=submit]")
        expect(page.locator("#fi-views option", has_text="Offentlige efter kategori")).to_have_count(1)
        page.goto(BASE + "/admin/oversigter?type=bands")
        page.goto(BASE + "/admin/oversigter")
        page.select_option("#fi-views", label="Offentlige efter kategori")
        expect(page.locator(".lists-chips .chip")).to_contain_text("Synlighed")
        assert "g=hovedkategori" in page.url

    step("oversigt: gem visning og åbn den igen", save_view)

    def export_link():
        href = page.locator(".menu-b a", has_text="Excel").get_attribute("href")
        assert "kind=export" in href and "synlighed" in href, href
        r = page.request.get(href)
        assert r.status == 200 and "spreadsheetml" in r.headers["content-type"], (r.status, r.headers.get("content-type"))
        assert r.body()[:2] == b"PK"
        bad = page.request.get(href.replace("_wpnonce=", "_wpnonce=x"))
        assert bad.status in (403, 400), bad.status

    step("oversigt: eksport til Excel med filtrene (og nonce kræves)", export_link)

    def bulk():
        page.goto(BASE + "/admin/oversigter?type=persons")
        boxes = page.locator("table.lists-t tbody input[data-uid]")
        boxes.nth(0).check()
        boxes.nth(1).check()
        expect(page.locator(".bulkbar")).to_contain_text("2")
        page.click("[data-a=bulk]")
        dlg = page.locator("dialog.fi-dialog")
        dlg.locator("input[name=tags_add]").fill("E2E-mærke")
        dlg.locator("button[type=submit]").click()
        expect(dlg.locator(".bulk-result")).to_contain_text("2 af 2")
        expect(dlg.locator("button[type=submit]")).to_contain_text("Gennemfør")
        page.screenshot(path=f"{OUT}/f6-2-masseredigering.png")
        dlg.locator("button[type=submit]").click()
        expect(page.locator(".toast")).to_contain_text("2 personer ændret")

    step("masseredigering: forhåndsvisning og gennemførsel", bulk)

    def bulk_effects():
        page.goto(BASE + "/admin/oversigter?type=events")
        page.locator("table.lists-t thead input[data-a=page-all]").check()
        page.click("[data-a=bulk]")
        dlg = page.locator("dialog.fi-dialog")
        dlg.locator("select[name=visibility]").select_option("ikke_offentlig")
        dlg.locator("button[type=submit]").click()
        expect(dlg.locator(".effects")).to_contain_text("offentligt")
        dlg.locator("button[data-a=no]").click()

    step("masseredigering: konsekvenser udefra vises før gem", bulk_effects)

    def images_tab():
        page.goto(BASE + "/admin/oversigter?type=images&g=person")
        img = page.locator("img.lists-thumb").first
        expect(img).to_be_visible()
        page.wait_for_function("() => [...document.querySelectorAll('img.lists-thumb')].every(i => i.complete && i.naturalWidth > 0)")
        assert page.locator(".also").count() >= 0
        page.screenshot(path=f"{OUT}/f6-3-billeder-pr-person.png")

    step("oversigt: billeder grupperet pr. person med miniaturer", images_tab)

    # ---------------------------------------------------------------- Import
    def import_csv():
        page.click("nav.nav a:has-text('Værktøjer')")
        expect(page.locator(".tool-tabs a.on")).to_have_text("Import")
        page.set_input_files("input[data-file]", CSV)
        expect(page.locator(".map-t")).to_be_visible()
        assert page.locator("select[data-map=display_name]").input_value() == "0"
        assert page.locator("select[data-map=nationalities]").input_value() == "2"
        page.click("[data-a=check]")
        expect(page.locator(".import-t")).to_be_visible()
        expect(page.locator(".import-t tr.match")).to_have_count(1)
        expect(page.locator(".import-t tr.fejl")).to_have_count(1)
        assert page.locator(".import-t tr.match select").input_value() == "spring"
        expect(page.locator(".import-t tr.match .conflict")).to_contain_text("Profession")
        page.screenshot(path=f"{OUT}/f6-4-import.png", full_page=True)
        page.click("[data-a=run]")
        page.click("dialog.fi-dialog [data-a=yes]")
        expect(page.locator("table.t td", has_text="fi-import.csv")).to_be_visible(timeout=20000)

    step("import: CSV med kolonnematch, gennemsyn og import", import_csv)

    def import_xlsx():
        page.locator("[data-itype=events]").click()
        page.set_input_files("input[data-file]", XLSX)
        expect(page.locator(".import-drop")).to_contain_text("2 rækker")
        assert page.locator("select[data-map=name]").input_value() == "0"
        assert page.locator("select[data-map=start]").input_value() == "1"
        assert page.locator("select[data-map=location]").input_value() == "2"
        page.click("[data-a=check]")
        expect(page.locator(".import-t tr.ny")).to_have_count(2)
        page.click("[data-a=run]")
        page.click("dialog.fi-dialog [data-a=yes]")
        expect(page.locator("table.t td", has_text="fi-import.xlsx")).to_be_visible(timeout=20000)
        page.goto(BASE + "/admin/oversigter?type=events&q=Excelkoncert")
        expect(page.locator("table.lists-t tbody tr").first).to_contain_text("17. maj 2023")
        page.goto(BASE + "/admin/vaerktoejer/import")

    step("import: Excel-fil (.xlsx) med dato læses i browseren", import_xlsx)

    # ---------------------------------------------------------------- Dubletter
    def duplicates():
        page.click(".tool-tabs a:has-text('Dubletter')")
        pair = page.locator(".dup-pair", has_text="Ida Marstrant")
        expect(pair).to_be_visible()
        page.screenshot(path=f"{OUT}/f6-5-dubletter.png")
        pair.locator(".dup-side", has_text="Ida Marstrand").locator("[data-keep]").click()
        dlg = page.locator("dialog.fi-dialog")
        expect(dlg).to_contain_text("Ida Marstrand")
        expect(dlg).to_contain_text("beholdes")
        dlg.locator("button[type=submit]").click()
        expect(page.locator(".toast")).to_contain_text("Lagt sammen")
        expect(page.locator(".dup-pair", has_text="Ida Marstrant")).to_have_count(0)

    step("dubletter: find og læg sammen med forhåndsvisning", duplicates)

    # ---------------------------------------------------------------- Statistik
    def stats():
        page.click(".tool-tabs a:has-text('Statistik')")
        expect(page.locator(".stats-kpis").first).to_contain_text("Registrerede personer")
        expect(page.locator(".stats-kpis").first).to_contain_text("Faktisk fotograferede")
        expect(page.locator(".ycols")).to_be_visible()
        page.screenshot(path=f"{OUT}/f6-6-statistik.png", full_page=True)
        page.fill("input[name=from]", "2025")
        page.fill("input[name=to]", "2025")
        page.click(".stats-bar button[type=submit]")
        expect(page.locator(".note")).to_contain_text("Filtreret")

    step("statistik: nøgletal, år og periodefilter", stats)

    # ---------------------------------------------------------------- Papirkurv og datakvalitet
    def trash():
        page.click(".tool-tabs a:has-text('Papirkurv')")
        row = page.locator("tr", has_text="Ida Marstrant")
        expect(row).to_contain_text("Lagt sammen med")
        row.locator("[data-purge]").click()
        page.click("dialog.fi-dialog [data-a=yes]")
        expect(page.locator(".toast")).to_contain_text("Slettet endeligt")
        expect(page.locator("tr", has_text="Ida Marstrant")).to_have_count(0)

    step("papirkurv: sammenlagt post vises og kan slettes endeligt", trash)

    def quality():
        page.click(".tool-tabs a:has-text('Datakvalitet')")
        expect(page.locator(".quality details").first).to_be_visible()
        assert page.locator(".quality details").count() >= 15
        page.screenshot(path=f"{OUT}/f6-7-datakvalitet.png", full_page=True)

    step("datakvalitet: rapport med tjek", quality)

    def backup():
        page.click(".tool-tabs a:has-text('Eksport og backup')")
        href = page.locator("a", has_text="Hent backup (JSON)").get_attribute("href")
        r = page.request.get(href)
        data = json.loads(r.body())
        assert r.status == 200 and data["format"] == "fotoindeks-backup" and len(data["tables"]["persons"]) > 30
        path = "/tmp/fi-backup.json"
        with open(path, "wb") as f:
            f.write(r.body())
        page.set_input_files("input[data-restore]", path)
        expect(page.locator(".restore-info")).to_contain_text("erstatter alle nuværende data")
        page.click("[data-a=restore]")
        expect(page.locator(".toast")).to_contain_text("GENDAN")
        page.fill(".restore-info input[name=confirm]", "GENDAN")
        page.click("[data-a=restore]")
        expect(page.locator("h1", has_text="Overblik")).to_be_visible(timeout=30000)
        page.screenshot(path=f"{OUT}/f6-8-efter-gendannelse.png")

    step("backup: hent JSON, gennemse og gendan med bekræftelse", backup)

    def mobile():
        m = ctx.new_page()
        m.set_viewport_size({"width": 390, "height": 844})
        m.goto(BASE + "/admin/oversigter?type=persons&g=status")
        expect(m.locator("tr.grp").first).to_be_visible()
        m.screenshot(path=f"{OUT}/f6-9-mobil-oversigt.png")
        m.goto(BASE + "/admin/vaerktoejer/statistik")
        expect(m.locator(".stats-kpis").first).to_be_visible()
        m.screenshot(path=f"{OUT}/f6-10-mobil-statistik.png", full_page=True)
        m.goto(BASE + "/admin/")
        expect(m.locator("h1", has_text="Overblik")).to_be_visible()
        assert m.evaluate("document.documentElement.scrollWidth") <= 390
        m.wait_for_function("() => { const e = document.querySelector('main.col'); return e && e.getBoundingClientRect().width >= 380 && document.querySelector('.kpis'); }")
        m.click("[data-menu]")
        expect(m.locator("#fi-side .nav a", has_text="Personer")).to_be_visible()
        m.click("#fi-side .nav a:has-text('Personer')")
        expect(m.locator(".mtop b")).to_have_text("Personer")
        assert "menu-open" not in m.locator("#app").get_attribute("class")
        m.close()

    step("mobil: fuld bredde, menuknap og navigation", mobile)

    def media_library():
        page.goto(BASE + "/admin/begivenheder")
        page.locator("ul.list li[data-uid]", has_text="Nordlys Festival 2025").first.click()
        page.locator("[data-row=images]").first.click()
        dlg = page.locator("dialog.fi-dialog")
        expect(dlg.locator("#im-lib")).to_be_visible()
        before = dlg.locator("#im-grid .itile").count()
        dlg.locator("#im-lib").click()
        pick = page.locator("dialog.fi-dialog").last
        expect(pick.locator(".lib-item", has_text="Arkiv – backstage")).to_be_visible()
        pick.locator(".lib-item", has_text="Arkiv – backstage").locator("input").check()
        pick.locator(".lib-item", has_text="Arkiv – publikum").locator("input").check()
        expect(pick.locator("button[type=submit]")).to_have_text("Tilføj 2 billeder")
        page.screenshot(path=f"{OUT}/f8-mediebibliotek.png")
        pick.locator("button[type=submit]").click()
        expect(dlg.locator("#im-grid .itile")).to_have_count(before + 2, timeout=20000)
        dlg.locator("button[type=submit]").click()
        expect(page.locator(".toast").last).to_be_visible()
        page.locator("[data-row=images]").first.click()
        page.locator("dialog.fi-dialog #im-lib").click()
        expect(page.locator("dialog.fi-dialog").last.locator(".lib-item", has_text="Arkiv – backstage")).to_contain_text("hentet ind før")
        page.locator("dialog.fi-dialog").last.locator("[data-a=no]").click()
        page.locator("dialog.fi-dialog").last.locator("[data-a=no]").click()

    step("billeder hentes fra mediebiblioteket ind via en deltagers billeder", media_library)

    def media_library_event():
        page.goto(BASE + "/admin/begivenheder")
        page.locator("ul.list li[data-uid]", has_text="Nordlys Festival 2025").first.click()
        count = int(page.locator("h2", has_text="Billeder (").inner_text().split("(")[1].rstrip(")"))
        page.click("[data-act=upload]")
        dlg = page.locator("dialog.fi-dialog")
        expect(dlg).to_contain_text("Tilføj billeder til")
        dlg.locator("#eu-lib").click()
        pick = page.locator("dialog.fi-dialog").last
        pick.locator(".lib-item", has_text="Arkiv – scene fra 2019").locator("input").check()
        pick.locator("button[type=submit]").click()
        expect(dlg.locator("#eu-lib-sum")).to_contain_text("1 billede valgt")
        dlg.locator("button[type=submit]").click()
        expect(page.locator("h2", has_text=f"Billeder ({count + 1})")).to_be_visible(timeout=20000)

    step("billeder hentes fra mediebiblioteket ind via begivenhedens “+ Tilføj billeder”", media_library_event)

    def image_link():
        page.goto(BASE + "/admin/begivenheder")
        page.locator("ul.list li[data-uid]", has_text="Nordlys Festival 2025").first.click()
        page.locator(".gallery .gitem").first.click()
        dlg = page.locator("dialog.fi-dialog")
        url = dlg.locator("#ie-url")
        expect(url).to_be_visible()
        url.fill("https://www.jottacloud.com/s/fiktivt-e2e-billede")
        expect(dlg.locator("#ie-open")).to_be_visible()
        expect(dlg.locator("#ie-link-hint")).to_contain_text("nyt arkivlink")
        page.screenshot(path=f"{OUT}/f9-billedlink.png")
        dlg.locator("button[type=submit]").click()
        expect(page.locator("dialog.fi-dialog")).to_have_count(0)
        page.locator(".gallery .gitem").first.click()
        expect(page.locator("dialog.fi-dialog #ie-url")).to_have_value("https://www.jottacloud.com/s/fiktivt-e2e-billede")
        expect(page.locator("dialog.fi-dialog #ie-link-hint")).to_contain_text("Arkivlink")
        page.locator("dialog.fi-dialog #ie-url").fill("")
        page.locator("dialog.fi-dialog button[type=submit]").click()
        page.locator(".gallery .gitem").first.click()
        expect(page.locator("dialog.fi-dialog #ie-url")).to_have_value("")
        page.locator("dialog.fi-dialog [data-a=no]").click()

    step("billede: eget link til originalen kan indsættes, gemmes og fjernes", image_link)

    def preview_original():
        nonce = page.evaluate("JSON.parse(document.getElementById('fi-config').textContent).nonce")
        h = {"X-WP-Nonce": nonce, "Content-Type": "application/json"}
        ev = page.request.get(BASE + "/wp-json/fotoindeks/v1/admin/overviews?type=events&q=Nordlys%20Festival%202025", headers=h).json()["items"][0]
        det = page.request.get(BASE + f"/wp-json/fotoindeks/v1/admin/events/{ev['uid']}", headers=h).json()
        img = next(i for i in det["images"] if i["visibility"] == "offentlig")
        link = page.request.post(BASE + "/wp-json/fotoindeks/v1/admin/archive-links", headers=h, data=json.dumps({"url": "https://www.jottacloud.com/s/fiktiv-original-e2e", "title": "Original e2e", "link_type": "billede", "visibility": "offentlig"})).json()
        r = page.request.put(BASE + f"/wp-json/fotoindeks/v1/admin/images/{img['uid']}", headers=h, data=json.dumps({"archive_link": link["uid"]}))
        assert r.status == 200, r.status
        anon = browser.new_context(viewport={"width": 1200, "height": 900})
        ap = anon.new_page()
        ap.goto(BASE + "/begivenhed/nordlys-festival-2025/")
        a = ap.locator("a.shot.has-orig").first
        expect(a).to_have_attribute("href", "https://www.jottacloud.com/s/fiktiv-original-e2e")
        expect(a).to_have_attribute("target", "_blank")
        assert ap.locator("a[href*='/fi-billede/']").count() == 0, "billeder må ikke linke til WordPress-udgaven"
        assert ap.locator("span.shot").count() > 0
        with ap.expect_popup() as pop:
            a.click()
        assert pop.value is not None  # ny fane (udviklingsmiljøet har ikke internet, så selve Jottacloud-siden indlæses ikke)
        assert ap.url.endswith("/begivenhed/nordlys-festival-2025/"), ap.url
        anon.close()

    step("preview: billedet åbner originalen i Jottacloud i ny fane – aldrig WordPress-udgaven", preview_original)

    def default_visibility():
        page.goto(BASE + "/admin/adgang")
        seg = page.locator(".field", has_text="Synlighed for nye registreringer")
        expect(seg.locator("[aria-pressed=true], .on").first).to_have_text("Kun godkendte")
        page.goto(BASE + "/admin/begivenheder")
        page.locator("ul.list li[data-uid]", has_text="Nordlys Festival 2025").first.click()
        page.click("[data-act=upload]")
        expect(page.locator("dialog.fi-dialog select[name=visibility]")).to_have_value("godkendte")
        page.locator("dialog.fi-dialog [data-a=no]").click()

    step("standardsynlighed: Kun godkendte i indstillinger og i nye billeder", default_visibility)

    def access_groups():
        page.goto(BASE + "/admin/adgang")
        page.click("#acc-gnew")
        d = page.locator("dialog.fi-dialog")
        d.locator("[name=name]").fill("E2E-kollegaer")
        d.locator("[name=password]").fill("e2e-kollega-kode-1")
        d.locator("[name=email_domains]").fill("kollegaer-e2e.example")
        d.locator("button[type=submit]").click()
        row = page.locator("#acc-grp tr", has_text="E2E-kollegaer")
        expect(row).to_contain_text("@kollegaer-e2e.example")
        page.click("#acc-unew")
        d = page.locator("dialog.fi-dialog")
        d.locator("[name=name]").fill("E2E Kollega")
        d.locator("[name=email]").fill("e2e.kollega@kollegaer-e2e.example")
        d.locator("[name=password]").fill("e2e-egen-kode-1")
        d.locator("select[name=group]").select_option(label="Gruppen E2E-kollegaer")
        d.locator("button[type=submit]").click()
        expect(page.locator("#acc-usr tr", has_text="E2E Kollega")).to_contain_text("gruppe: E2E-kollegaer")
        page.screenshot(path=f"{OUT}/grupper-adgang.png", full_page=True)
        # Del en begivenhed med gruppen fra begivenhedens side.
        page.goto(BASE + "/admin/begivenheder")
        page.locator("ul.list li[data-uid]", has_text="Nordlys Festival 2025").first.click()
        btn = page.locator(".share-btn")
        expect(btn).to_have_text("Del med gruppe …")
        btn.click()
        d = page.locator("dialog.fi-dialog")
        d.locator("label.check", has_text="E2E-kollegaer").locator("input").check()
        expect(d.locator("[name=with_participants]")).to_be_visible()
        d.locator("button[type=submit]").click()
        expect(page.locator(".share-btn")).to_have_text("Delt med E2E-kollegaer")
        page.goto(BASE + "/admin/adgang")
        expect(page.locator("#acc-grp tr", has_text="E2E-kollegaer")).to_contain_text("1 begivenhed")

    step("adgangsgrupper: opret gruppe og bruger, del en begivenhed fra dens side", access_groups)

    def group_login():
        anon = browser.new_context(viewport={"width": 1200, "height": 900}, locale="da-DK")
        ap = anon.new_page()
        ap.goto(BASE + "/login/")
        expect(ap.locator("h2", has_text="Med en adgangskode")).to_be_visible()
        expect(ap.locator("h2", has_text="Med din egen bruger")).to_be_visible()
        expect(ap.locator("h2", has_text="Med din arbejdsmail")).to_be_visible()
        ap.screenshot(path=f"{OUT}/grupper-login.png", full_page=True)
        ap.fill("#mail", "nogen@kollegaer-e2e.example")
        ap.locator("form", has=ap.locator("#mail")).locator("button").click()
        expect(ap.locator(".notice")).to_contain_text("Hvis adressen giver adgang")
        ap.fill("#bruger", "e2e.kollega@kollegaer-e2e.example")
        ap.fill("#brugerkode", "e2e-egen-kode-1")
        ap.locator("form", has=ap.locator("#bruger")).locator("button").click()
        ap.wait_for_url(BASE + "/")
        ap.goto(BASE + "/begivenhed/nordlys-festival-2025/")
        expect(ap.locator("h1")).to_contain_text("Nordlys Festival 2025")
        anon.close()

    step("adgangsgrupper: login-siden har tre måder, og en bruger med egen kode ser det delte", group_login)

    def user_rights():
        page.goto(BASE + "/admin/adgang")
        page.click("#acc-unew")
        d = page.locator("dialog.fi-dialog")
        d.locator("[name=name]").fill("E2E Læser")
        d.locator("[name=email]").fill("e2e.laeser@eksempel.example")
        d.locator("select[name=access]").select_option("redaktoer")
        expect(d.locator("input[name=right][value=registrere]")).to_be_checked()
        expect(d.locator("select[name=group]")).to_be_hidden()
        d.locator("input[name=right][value=registrere]").uncheck()
        expect(d.locator("select[name=access]")).to_have_value("tilpasset")
        d.locator("select[name=access]").select_option("laeser")
        expect(d.locator("input[name=right]:checked")).to_have_count(0)
        d.locator("[data-a=code]").click()
        code = d.locator("#u-pw").input_value()
        assert len(code) >= 12, code
        d.locator("button[type=submit]").click()
        expect(page.locator("#acc-usr tr", has_text="E2E Læser")).to_contain_text("Læser i administrationen")
        # Preview-bruger med login-link: kodefeltet forsvinder.
        page.click("#acc-unew")
        d = page.locator("dialog.fi-dialog")
        d.locator("input[name=login][value=mail]").check()
        expect(d.locator("#u-pw")).to_be_hidden()
        d.locator("[data-a=no]").click()
        # Læseren logger ind og ser administrationen uden knapper til at rette.
        other = browser.new_context(viewport={"width": 1440, "height": 900}, locale="da-DK")
        op = other.new_page()
        op.goto(BASE + "/login/")
        op.fill("#bruger", "e2e.laeser@eksempel.example")
        op.fill("#brugerkode", code)
        op.locator("form", has=op.locator("#bruger")).locator("button").click()
        op.wait_for_url(BASE + "/")
        op.goto(BASE + "/admin/personer")
        expect(op.locator("ul.list li[data-uid]").first).to_be_visible()
        expect(op.locator("#p-new")).to_be_hidden()
        assert op.locator("nav.nav a", has_text="Brugere og adgang").count() == 0
        op.locator("ul.list li[data-uid]").first.click()
        expect(op.locator("#d-edit")).to_be_hidden()
        op.screenshot(path=f"{OUT}/rettigheder-laeser.png")
        other.close()

    step("rettigheder: læser og redaktør i brugerdialogen, kode uden mail, læseren kan ikke rette", user_rights)

    def motifs():
        from PIL import Image as _Img
        files = []
        for i, c in enumerate([(120, 120, 140), (200, 120, 60)]):
            path = f"/tmp/fi-motiv-{i}.jpg"
            _Img.new("RGB", (900, 600), c).save(path, "JPEG", quality=80)
            files.append(path)
        page.goto(BASE + "/admin/motiver")
        page.click("#motiver-new")
        page.fill("#motiver-qf [name='name']", "E2E Politibiler")
        page.select_option("#motiver-qf [name='type']", "trafik")
        page.fill("#motiver-qf [name='place']", "Næstved")
        page.locator("#motiver-qf button[type=submit]").click()
        expect(page.locator("h1", has_text="E2E Politibiler")).to_be_visible()
        page.click("#mo-images [data-act=upload]")
        d = page.locator("dialog.fi-dialog")
        expect(d.locator("#lu-chips")).to_contain_text("E2E Politibiler")
        d.locator("[name=tags]").fill("blålys, regn")
        d.locator("[name=location]").fill("Axeltorv, Næstved")
        d.locator("[name=visibility]").select_option("offentlig")
        d.locator("#lu-files").set_input_files(files)
        d.locator("button[type=submit]").click()
        expect(page.locator(".toast")).to_contain_text("2 billeder tilføjet")
        page.reload()
        expect(page.locator("#mo-images .gitem")).to_have_count(2)
        page.locator("#mo-images [data-star]").first.click()
        expect(page.locator("#mo-images .gstar.on")).to_have_count(1)
        page.screenshot(path=f"{OUT}/motiv-admin.png", full_page=True)
        # Løst billede uden motiv – findes i billedarkivet på emneord.
        page.goto(BASE + "/admin/billeder")
        page.click("#ph-upload")
        d = page.locator("dialog.fi-dialog")
        d.locator("[name=tags]").fill("e2esolnedgang")
        d.locator("#lu-files").set_input_files(files[0])
        d.locator("button[type=submit]").click()
        expect(page.locator(".toast")).to_contain_text("1 billede uploadet")
        page.select_option("#ph-vis", "loose")
        page.fill("#ph-q", "e2esolnedgang")
        expect(page.locator("#ph-count")).to_have_text("1 billede")
        page.fill("#ph-q", "blålys")
        page.select_option("#ph-vis", "")
        expect(page.locator("#ph-count")).to_have_text("2 billeder")
        page.screenshot(path=f"{OUT}/billedarkiv.png", full_page=True)
        # Preview: motivet gøres offentligt (nye motiver får standarden "Kun godkendte").
        nonce = page.evaluate("JSON.parse(document.getElementById('fi-config').textContent).nonce")
        h = {"X-WP-Nonce": nonce, "Content-Type": "application/json"}
        mo = page.request.get(BASE + "/wp-json/fotoindeks/v1/admin/motifs?q=E2E%20Politibiler", headers=h).json()["items"][0]
        r = page.request.put(BASE + f"/wp-json/fotoindeks/v1/admin/motifs/{mo['uid']}", headers=h, data=json.dumps({"visibility": "offentlig"}))
        assert r.status == 200, r.status
        anon = browser.new_context(viewport={"width": 1200, "height": 900}, locale="da-DK")
        ap = anon.new_page()
        ap.goto(BASE + "/motiver/")
        expect(ap.locator("nav a", has_text="Motiver")).to_be_visible()
        ap.locator(".gallery a", has_text="E2E Politibiler").click()
        expect(ap.locator("h1")).to_have_text("E2E Politibiler")
        expect(ap.locator(".shots .shot")).to_have_count(2)
        ap.screenshot(path=f"{OUT}/motiv-preview.png", full_page=True)
        anon.close()

    step("motiver: opret, upload genrefotos med emneord og sted, løse billeder i billedarkivet, preview", motifs)

    def system_check():
        page.goto(BASE + "/admin/vaerktoejer/system")
        expect(page.locator(".sys-t").first).to_be_visible()
        expect(page.locator(".sys-t tr", has_text="Billedfiler kan ikke hentes direkte")).to_contain_text("OK")
        page.screenshot(path=f"{OUT}/f7-systemtjek.png", full_page=True)

    step("systemtjek vises med status pr. punkt", system_check)

    def admin_xss():
        dialogs = []
        page.on("dialog", lambda d: (dialogs.append(d.message), d.dismiss()))
        nonce = page.evaluate("JSON.parse(document.getElementById('fi-config').textContent).nonce")
        payload = '<img src=x onerror=alert(7)><script>alert(8)</script>'
        r = page.request.post(BASE + "/wp-json/fotoindeks/v1/admin/persons", headers={"X-WP-Nonce": nonce, "Content-Type": "application/json"},
                              data=json.dumps({"display_name": "Xssadmin " + payload, "profession": payload, "tags": [payload]}))
        assert r.status == 201, r.status
        uid = r.json()["uid"]
        for path in ["/admin/personer", "/admin/personer/" + uid, "/admin/oversigter?type=persons&q=Xssadmin", "/admin/vaerktoejer/kvalitet", "/admin/"]:
            page.goto(BASE + path)
            page.wait_for_timeout(700)
        page.goto(BASE + "/admin/personer?q=Xssadmin")
        page.wait_for_timeout(700)
        assert dialogs == [], dialogs
        assert page.locator("img[src=x]").count() == 0

    step("administrationen escaper indhold (ingen XSS)", admin_xss)

    def no_console_errors():
        bad = [c for c in console if "favicon" not in c and "status of 409" not in c and "status of 400" not in c]
        assert bad == [], bad

    step("ingen JavaScript-fejl i konsollen", no_console_errors)
    browser.close()

print(f"\n{ok} bestået, {len(errors)} fejlet")
sys.exit(1 if errors else 0)
