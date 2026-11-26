"""Fase 1: kontrol af databaseskemaet mod lokal SQLite.

Kører migrationerne i en hukommelsesdatabase og tester femsbilledgrænsen
(acceptkriterie 12–16) samt grundlæggende trigram-søgning.
Kør: python3 -I tests/schema/test_schema.py
"""
import pathlib
import sqlite3
import sys

ROOT = pathlib.Path(__file__).resolve().parents[2]
db = sqlite3.connect(":memory:", isolation_level=None)
db.execute("PRAGMA foreign_keys = ON")
for f in sorted((ROOT / "migrations").glob("*.sql")):
    db.executescript(f.read_text(encoding="utf-8"))

ok = 0
def check(name, cond):
    global ok
    if not cond:
        print("FEJL:", name); sys.exit(1)
    ok += 1; print("ok  ", name)

def expect_limit(sql, params=()):
    try:
        db.execute(sql, params); return False
    except sqlite3.IntegrityError as e:
        return "BILLEDGRAENSE" in str(e)

n = 0
def uid(p):
    global n; n += 1; return f"{p}_{n}"

def person(name):
    return db.execute("INSERT INTO persons (uid, display_name, sort_name) VALUES (?,?,?)", (uid("p"), name, name.lower())).lastrowid
def band(name):
    return db.execute("INSERT INTO bands (uid, name, sort_name) VALUES (?,?,?)", (uid("b"), name, name.lower())).lastrowid
def event(name):
    return db.execute("INSERT INTO events (uid, name, sort_name) VALUES (?,?,?)", (uid("e"), name, name.lower())).lastrowid
def shoot(ev, name):
    return db.execute("INSERT INTO photoshoots (uid, event_id, name) VALUES (?,?,?)", (uid("s"), ev, name)).lastrowid
def image(ev, ps=None):
    u = uid("i")
    return db.execute("INSERT INTO image_references (uid, image_url, url_norm, event_id, photoshoot_id) VALUES (?,?,?,?,?)",
                      (u, f"https://example.test/{u}.jpg", f"example.test/{u}.jpg", ev, ps)).lastrowid

ida = person("Ida Marstrand"); jonas = person("Jonas Brix")
lavvande = band("Lavvande")
nordlys = event("Nordlys Festival 2025"); kyst = event("Kystfestival 2024")

# 12. Fem individuelle billedlinks
imgs = [image(nordlys) for _ in range(5)]
for i in imgs:
    db.execute("INSERT INTO image_persons (image_id, person_id) VALUES (?,?)", (i, ida))
check("12 fem billeder af samme person fra samme begivenhed tilladt", True)

# 13. Sjette afvises
check("13 sjette billede fra samme begivenhed afvises",
      expect_limit("INSERT INTO image_persons (image_id, person_id) VALUES (?,?)", (image(nordlys), ida)))

# 14. Omgåelse via flere fotograferinger afvises
s1 = shoot(nordlys, "Lavvande, Store Scene"); s2 = shoot(nordlys, "Backstage")
check("14 omgåelse via ny fotografering under samme begivenhed afvises",
      expect_limit("INSERT INTO image_persons (image_id, person_id) VALUES (?,?)", (image(nordlys, s2), ida)))

# Anden begivenhed har sin egen kvote
db.execute("INSERT INTO image_persons (image_id, person_id) VALUES (?,?)", (image(kyst), ida))
check("    anden begivenhed har egen kvote", True)

# 15. Fem bandbilleder + fem pr. medlem fra samme begivenhed
band_imgs = [image(nordlys, s1) for _ in range(5)]
for i in band_imgs:
    db.execute("INSERT INTO image_bands (image_id, band_id) VALUES (?,?)", (i, lavvande))
for i in [image(nordlys, s1) for _ in range(5)]:
    db.execute("INSERT INTO image_persons (image_id, person_id) VALUES (?,?)", (i, jonas))
check("15 fem bandbilleder og fem pr. medlem fra samme begivenhed",
      expect_limit("INSERT INTO image_bands (image_id, band_id) VALUES (?,?)", (image(nordlys, s1), lavvande)))

# 16. Samme billede på flere profiler – tæller hos hver
shared = image(kyst)
db.execute("INSERT INTO image_persons (image_id, person_id) VALUES (?,?)", (shared, ida))
db.execute("INSERT INTO image_persons (image_id, person_id) VALUES (?,?)", (shared, jonas))
cnt = db.execute("SELECT COUNT(*) FROM image_references WHERE url_norm = (SELECT url_norm FROM image_references WHERE id=?)", (shared,)).fetchone()[0]
check("16 samme billede på flere profiler lagres én gang", cnt == 1)
try:
    db.execute("INSERT INTO image_references (uid, image_url, url_norm) SELECT 'dublet', image_url, url_norm FROM image_references WHERE id=?", (shared,))
    check("    dublet-URL afvises", False)
except sqlite3.IntegrityError:
    check("    dublet-URL afvises", True)

# Flytning af billede ind i en fuld begivenhed afvises
check("    flytning af billede ind i fuld begivenhed afvises",
      expect_limit("UPDATE image_references SET event_id=? WHERE id=?", (nordlys, shared)))

# Gendannelse fra papirkurv må ikke bryde grænsen
db.execute("UPDATE image_references SET deleted_at='2026-11-26' WHERE id=?", (imgs[0],))
db.execute("INSERT INTO image_persons (image_id, person_id) VALUES (?,?)", (image(nordlys), ida))
check("    gendannelse fra papirkurv afvises når pladsen er brugt",
      expect_limit("UPDATE image_references SET deleted_at=NULL WHERE id=?", (imgs[0],)))

# Billede på fotografering skal have fotograferingens begivenhed
try:
    image(kyst, s1); check("    billede/fotografering med forskellig begivenhed afvises", False)
except sqlite3.IntegrityError:
    check("    billede/fotografering med forskellig begivenhed afvises", True)

# 17. Fotografering uden billedlinks
shoot(kyst, "Portræt uden billeder")
check("17 fotografering uden billedlinks", True)

# Bandmedlem bliver ikke automatisk "fotograferet" via bandet
selma = person("Selma Krogh")
db.execute("INSERT INTO band_memberships (band_id, person_id, instrument) VALUES (?,?,?)", (lavvande, selma, "bas"))
db.execute("INSERT INTO event_bands (event_id, band_id) VALUES (?,?)", (nordlys, lavvande))
st = db.execute("SELECT status_cached FROM persons WHERE id=?", (selma,)).fetchone()[0]
check("    bandmedlem forbliver 'relateret' når kun bandet er fotograferet", st == "relateret")

# Søgning: trigram, delvise ord og normaliserede varianter
db.execute("INSERT INTO search_index (entity_type, entity_id, name, aliases, context) VALUES ('person', ?, 'ida marstrand', '', 'lavvande vokal')", (ida,))
db.execute("INSERT INTO search_index (entity_type, entity_id, name, aliases, context) VALUES ('person', ?, 'mette møller mette moller mette moeller', '', '')", (person("Mette Møller"),))
def search(q):
    return db.execute("SELECT entity_id FROM search_index WHERE search_index MATCH ? ORDER BY rank", ('"' + q.replace('"','""') + '"',)).fetchall()
check("    delvis søgning 'arstr' finder Marstrand", len(search("arstr")) == 1)
check("    'moller' finder Møller", len(search("moller")) == 1)
check("    søgning på bandkontekst 'lavvande' finder medlem", len(search("lavvande")) == 1)

print(f"\n{ok} kontroller bestået")
