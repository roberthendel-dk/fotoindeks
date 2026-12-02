# Jottacloud – kun manuelle links

*Opdateret 02.12.2026. Erstatter den tidligere undersøgelse af direkte billedvisning.*

## Beslutning

- Fotoindeks bruger **ikke** Jottaclouds API og henter aldrig noget fra Jottacloud.
- Du indsætter selv links til albummer, mapper, begivenheder eller enkeltbilleder. Fotoindeks gemmer titel, adresse, type, dato og synlighed og viser linket som en knap ("Album ↗"), der åbner Jottacloud i en ny fane.
- **Billeder, der vises i Fotoindeks, uploader du selv** til WordPress (se `02-wordpress-arkitektur.md`). Et uploadet billede kan have et link til originalen i Jottacloud.

## Hvad det giver

- Intet i Fotoindeks går i stykker, hvis Jottacloud ændrer adresser eller teknik. (Jottacloud er i gang med at flytte direkte links til `content.jottacloud.com`, jf. en ændring i rclone fra 17.11.2026. Det berører ikke Fotoindeks.)
- Et link gemmes én gang og kan knyttes til mange profiler. Retter du det ét sted, slår det igennem overalt.
- Linktest, omskrivning af værtsnavne i bulk og thumbnail-adresser er ikke nødvendige og udgår.

## Påmindelse

Når et Jottacloud-link er gjort synligt i preview, kan modtageren kopiere og dele det videre. Fotoindeks kan ikke tilbagekalde et delt Jottacloud-link. Det kan kun gøres i Jottacloud ved at slette delingen dér.
