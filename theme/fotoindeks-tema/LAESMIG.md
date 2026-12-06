# Fotoindeks-tema (version 1.6.0)

Den eksterne preview-visning af Fotoindeks: arkiv (liste og galleri), bands, begivenheder, motiver (genrefotos m.m.), person-, band-, begivenheds- og motivprofiler, søgning, kontakt og login.

## Installation

1. Installér og aktivér først pluginet **Fotoindeks** (`fotoindeks-1.6.0.zip`).
2. Upload `fotoindeks-tema-1.6.0.zip` under **Udseende → Temaer → Tilføj nyt → Upload tema**, og aktivér.
3. Gå til **Indstillinger → Permalinks**, og tryk **Gem** én gang. (Pluginet gør det normalt selv.)
4. Indstil adgang i Fotoindeks-administrationen under **Brugere og adgang**.

## Sådan virker det

- Temaet læser **aldrig** databasen. Al data kommer fra pluginets `fotoindeks_view()`, som allerede er filtreret efter den besøgendes perspektiv (offentlig besøgende eller godkendt bruger) og kun indeholder felter fra en whitelist.
- Login-siden viser de måder, der er slået til: adgangskode (fælles eller en adgangsgruppes), egen bruger med kode og login-link til arbejdsmail. Et login-link fra mailen åbner en side med knappen **Log ind** (1.6.0).
- Pluginet afgør adgang, statuskode, cache og `noindex`, før temaet tegner siden. En ikke-offentlig side giver samme 404 som en adresse, der ikke findes. En side kun for godkendte sender offentlige besøgende til login.
- Temaet kalder ikke `wp_head()`/`wp_footer()`, så intet indlejret script eller stil fra WordPress eller andre plugins kommer med. Siden sendes med en streng Content Security Policy (kun egne filer).
- Fira Sans (SIL Open Font License) ligger i `assets/fonts/`. Ingen eksterne fonte, CDN'er eller analytics.
- Lys/mørk huskes i browseren (localStorage). Filtre virker også uden JavaScript.

## Filer

```
style.css          Temaets hoved og al CSS
functions.php      Hjælpere til visning (escaping, billeder, mærkat "Kun godkendte")
index.php          Vælger skabelon ud fra pluginets view
parts/*.php        header, footer, arkiv, card, bands, begivenheder, motiver, person, band, begivenhed, motiv, event-list, soeg, kontakt, login, adgang, 404
assets/tema.js     Lys/mørk og filtre, der sender sig selv
assets/fonts/      Fira Sans
```
