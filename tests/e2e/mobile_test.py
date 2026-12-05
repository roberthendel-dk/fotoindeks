"""Fase 7: mobil- og tablettest af alle skærme i administrationen og alle preview-sider.

Kontrollerer i 390×844 (iPhone), 412×915 (Android) og 768×1024 (tablet), at siden ikke kan rulles vandret,
at hovedindholdet fylder bredden, at intet element stikker ud over kanten (tabeller må rulle i deres egen boks),
og at mobilmenuen virker. Kør efter de andre browsertests: python3 -I tests/e2e/mobile_test.py
"""
import os
import sys
from playwright.sync_api import sync_playwright, expect

BASE = os.environ.get("BASE", "http://localhost:8890")
OUT = "/tmp/ui/mobil"
os.makedirs(OUT, exist_ok=True)
SIZES = [("iphone", 390, 844), ("android", 412, 915), ("tablet", 768, 1024)]
IPHONE_UA = "Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1"
OVERFLOW_JS = """() => {
  const w = innerWidth;
  const bad = [...document.querySelectorAll('body *')].filter(e => {
    const r = e.getBoundingClientRect();
    if (!r.width || r.right <= w + 1) return false;
    if (e.closest('.side,dialog')) return false;
    for (let a = e.parentElement; a && a !== document.body; a = a.parentElement) {
      const ox = getComputedStyle(a).overflowX;
      if (ox === 'auto' || ox === 'scroll' || ox === 'hidden' || ox === 'clip') return false;  // ruller i sin egen boks
    }
    const st = getComputedStyle(e);
    return st.position !== 'fixed' && st.visibility !== 'hidden';
  }).slice(0, 3).map(e => e.tagName.toLowerCase() + '.' + String(e.className).split(' ')[0] + '→' + Math.round(e.getBoundingClientRect().right));
  return { scroll: document.documentElement.scrollWidth, bad };
}"""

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
        print("FEJL ", name, "→", (str(e).splitlines() or [repr(e)])[0][:240])


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get("CHROME", "/usr/bin/google-chrome"))
    console = []

    def new_ctx(w, h):
        ctx = browser.new_context(viewport={"width": w, "height": h}, device_scale_factor=2, is_mobile=w < 700, has_touch=True, user_agent=IPHONE_UA if w < 700 else None, locale="da-DK")
        ctx.set_default_timeout(10000)
        return ctx

    def login(page):
        page.goto(BASE + "/admin/")
        page.wait_for_load_state("networkidle")
        for _ in range(3):
            page.fill("#user_login", "admin")
            page.fill("#user_pass", "udvikling-admin-123")
            if page.input_value("#user_login") == "admin":
                break
        page.click("#wp-submit")
        page.wait_for_selector("#app:not([aria-busy])")

    # Stier til administrationen (uid'er hentes fra API'et).
    ctx = new_ctx(390, 844)
    page = ctx.new_page()
    page.on("pageerror", lambda e: console.append(str(e)))
    login(page)
    nonce = page.evaluate("JSON.parse(document.getElementById('fi-config').textContent).nonce")

    def first_uid(t):
        r = page.request.get(BASE + f"/wp-json/fotoindeks/v1/admin/overviews?type={t}", headers={"X-WP-Nonce": nonce})
        return r.json()["items"][0]["uid"]

    admin_paths = ["", "personer", "personer/" + first_uid("persons"), "bands", "bands/" + first_uid("bands"), "organisationer", "organisationer/" + first_uid("organizations"),
                   "begivenheder", "begivenheder/" + first_uid("events"), "arkivlinks", "oversigter", "oversigter?type=images&g=person", "kategorier",
                   "vaerktoejer/import", "vaerktoejer/eksport", "vaerktoejer/dubletter", "vaerktoejer/statistik", "vaerktoejer/papirkurv", "vaerktoejer/kvalitet", "vaerktoejer/system", "adgang"]
    ctx.storage_state(path="/tmp/fi-admin-state.json")
    ctx.close()

    for name, w, h in SIZES:
        def admin_screens(name=name, w=w, h=h):
            c = browser.new_context(viewport={"width": w, "height": h}, device_scale_factor=2, is_mobile=w < 700, has_touch=True, storage_state="/tmp/fi-admin-state.json", locale="da-DK")
            pg = c.new_page()
            pg.on("pageerror", lambda e: console.append(str(e)))
            problems = []
            for i, path in enumerate(admin_paths):
                pg.goto(BASE + "/admin/" + path)
                try:
                    pg.wait_for_selector("#app main:visible, #app .col:visible", timeout=20000)
                except Exception:
                    problems.append(f"{path}: lastede ikke ({pg.url})")
                    pg.screenshot(path=f"{OUT}/fejl-{name}-{i:02d}.png")
                    continue
                pg.wait_for_timeout(500)
                r = pg.evaluate(OVERFLOW_JS)
                main_w = pg.evaluate("() => Math.max(...[...document.querySelectorAll('#app main, #app .col')].filter(e => e.offsetParent).map(e => e.getBoundingClientRect().width), 0)")
                if r["scroll"] > w or r["bad"] or (w < 700 and main_w < w - 2):
                    problems.append(f"{path or 'overblik'}: scroll {r['scroll']}, bredde {round(main_w)}, {r['bad']}")
                if name != "tablet":
                    pg.screenshot(path=f"{OUT}/{name}-admin-{i:02d}.png")
            c.close()
            assert problems == [], problems

        step(f"{name} {w}px: alle {len(admin_paths)} skærme i administrationen uden vandret rulning", admin_screens)

    def mobile_menu():
        c = browser.new_context(viewport={"width": 390, "height": 844}, is_mobile=True, has_touch=True, storage_state="/tmp/fi-admin-state.json")
        pg = c.new_page()
        pg.goto(BASE + "/admin/")
        expect(pg.locator(".mtop")).to_be_visible()
        expect(pg.locator("#fi-side")).not_to_be_in_viewport()
        pg.tap("[data-menu]")
        expect(pg.locator("[data-menu]")).to_have_attribute("aria-expanded", "true")
        expect(pg.locator("#fi-side .nav a", has_text="Værktøjer")).to_be_in_viewport()
        pg.screenshot(path=f"{OUT}/iphone-menu.png")
        pg.tap(".side-scrim", position={"x": 375, "y": 600})
        expect(pg.locator("[data-menu]")).to_have_attribute("aria-expanded", "false")
        pg.tap("[data-menu]")
        pg.keyboard.press("Escape")
        expect(pg.locator("[data-menu]")).to_have_attribute("aria-expanded", "false")
        pg.tap("[data-menu]")
        pg.tap("#fi-side .nav a:has-text('Begivenheder')")
        expect(pg.locator(".mtop b")).to_have_text("Begivenheder")
        expect(pg.locator("#fi-side")).not_to_be_in_viewport()
        c.close()

    step("iphone: menuknap åbner og lukker menuen (tryk udenfor, Esc og valg)", mobile_menu)

    def desktop_no_topbar():
        c = browser.new_context(viewport={"width": 1440, "height": 900}, storage_state="/tmp/fi-admin-state.json")
        pg = c.new_page()
        pg.goto(BASE + "/admin/")
        expect(pg.locator("#fi-side .nav")).to_be_visible()
        expect(pg.locator(".mtop")).to_be_hidden()
        c.close()

    step("desktop: sidemenu altid synlig, ingen topbjælke", desktop_no_topbar)

    # Preview (temaet) som administrator: alle sidetyper.
    def preview_pages():
        c = browser.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True, user_agent=IPHONE_UA, storage_state="/tmp/fi-admin-state.json")
        pg = c.new_page()
        pg.on("pageerror", lambda e: console.append(str(e)))
        pg.goto(BASE + "/")
        links = pg.eval_on_selector_all("a[href]", "as => as.map(a => a.getAttribute('href'))")
        pick = lambda pre: next((l for l in links if pre in l), None)  # noqa: E731
        pg.goto(BASE + "/bands/")
        blinks = pg.eval_on_selector_all("a[href*='/band/']", "as => as.map(a => a.getAttribute('href'))")
        pg.goto(BASE + "/begivenheder/")
        elinks = pg.eval_on_selector_all("a[href*='/begivenhed/']", "as => as.map(a => a.getAttribute('href'))")
        paths = ["/", "/?visning=galleri", pick("/person/"), "/bands/", blinks[0] if blinks else None, "/begivenheder/", elinks[0] if elinks else None, "/soeg/?q=ida", "/kontakt/", "/ukendt-side-xyz/"]
        problems = []
        for i, path in enumerate([x for x in paths if x]):
            pg.goto(path if path.startswith("http") else BASE + path)
            pg.wait_for_timeout(400)
            r = pg.evaluate(OVERFLOW_JS)
            if r["scroll"] > 390 or r["bad"]:
                problems.append(f"{path}: {r}")
            pg.screenshot(path=f"{OUT}/iphone-preview-{i:02d}.png", full_page=True)
        lc = browser.new_context(viewport={"width": 390, "height": 844}, is_mobile=True, has_touch=True)
        lp = lc.new_page()
        lp.goto(BASE + "/login/")
        r = lp.evaluate(OVERFLOW_JS)
        if r["scroll"] > 390 or r["bad"]:
            problems.append(f"/login/: {r}")
        lp.screenshot(path=f"{OUT}/iphone-preview-login.png")
        lc.close()
        c.close()
        assert problems == [], problems

    step("iphone: alle preview-sider (arkiv, galleri, profiler, søgning, kontakt, login, 404) uden vandret rulning", preview_pages)

    def touch_targets():
        c = browser.new_context(viewport={"width": 390, "height": 844}, is_mobile=True, has_touch=True, storage_state="/tmp/fi-admin-state.json")
        pg = c.new_page()
        pg.goto(BASE + "/admin/")
        box = pg.locator("[data-menu]").bounding_box()
        assert box["width"] >= 44 and box["height"] >= 44, box
        pg.goto(BASE + "/")
        small = pg.evaluate("() => [...document.querySelectorAll('header a, header button, nav a, .letters a')].filter(e => e.offsetParent && (e.getBoundingClientRect().height < 24 || e.getBoundingClientRect().width < 24)).map(e => e.textContent.trim()).slice(0, 5)")
        assert small == [], small
        c.close()

    step("iphone: knapper og links i menuer er store nok til en finger", touch_targets)

    def reduced_motion():
        c = browser.new_context(viewport={"width": 390, "height": 844}, reduced_motion="reduce", storage_state="/tmp/fi-admin-state.json")
        pg = c.new_page()
        pg.goto(BASE + "/admin/")
        pg.wait_for_selector("#fi-side")
        t = pg.evaluate("getComputedStyle(document.getElementById('fi-side')).transitionDuration")
        assert t in ("0s", ""), t
        c.close()

    step("bevægelse slås fra ved prefers-reduced-motion", reduced_motion)

    def no_errors():
        assert console == [], console

    step("ingen JavaScript-fejl", no_errors)
    browser.close()

print(f"\n{ok} bestået, {len(errors)} fejlet")
sys.exit(1 if errors else 0)
