# Jottacloud – delingslinks og billedvisning

Status: **delvist undersøgt. Kræver et rigtigt testlink fra dig, før konklusionen er endelig.**

## Det vi ved nu

- Jottacloud kan dele enkeltfiler, grupper af filer, mapper og fotoalbummer via offentlige links (`https://jottacloud.com/s/<id>`). Delte mapper til samarbejde er en anden mekanisme, som Fotoindeks ikke bruger.
- Jottacloud har ikke et officielt, dokumenteret offentligt API eller en dokumenteret thumbnail-adresse for delte billeder.
- **Jottacloud er midt i en omlægning af sine adresser.** Ifølge en ændring i rclone fra 17. november 2026 flytter Jottacloud indhold væk fra `www.jottacloud.com`. Webappen flytter til `app.jottacloud.com`, og direkte downloadlinks vil fremover kun virke via `content.jottacloud.com`. Der er ikke oplyst nogen dato for, hvornår de gamle adresser holder op med at virke.

## Konsekvenser for designet

1. **Webdelingslinks** (`jottacloud.com/s/...`) åbner Jottaclouds egen visning. De fungerer altid som klikbare arkivlinks, og det er den sikre kerne i systemet.
2. **Direkte billedvisning** i `<img>` afhænger af, om Jottacloud returnerer selve billedfilen fra en stabil adresse uden at blokere andre domæner (Cross-Origin-Resource-Policy, Referer-kontrol). Det skal testes.
3. **Billedstørrelse.** Selv hvis direkte links virker, kan de levere originalen (ofte 10–40 MB). Fem originaler under hver begivenhed på en profil er for tungt. Derfor har hvert billedlink et separat felt til thumbnail-adresse, og thumbnails vises kun, hvis det felt er udfyldt med en let version. Uden thumbnail vises en diskret pladsholder med et link.
4. **Adresseskift.** Alle URL'er gemmes præcis som indtastet. Administrationen får et værktøj til at omskrive værtsnavne i bulk (fx `www.jottacloud.com` → `content.jottacloud.com`), med forhåndsvisning af hvor mange links der berøres. Det gør det billigt at følge med, når Jottacloud ændrer adresser.
5. **Linktest** foregår i din browser (billedet forsøges indlæst, og resultatet gemmes) og ikke fra Worker'en. Det sparer subrequests, og det rammer ikke Jottacloud fra Cloudflares servere.
6. Der laves ingen proxy, ingen cache og ingen omgåelse af adgangskontrol. Et privat Jottacloud-link sendes aldrig til preview-brugere.

## Testplan (kræver dit input)

Del følgende fra Jottacloud med offentligt link, gerne testbilleder uden betydning:

1. Et enkelt billede.
2. Et album eller en mappe med 3–5 billeder.

Jeg tester så:
- om linket kan vises direkte i `<img>` på et andet domæne,
- om varianten med `content.jottacloud.com` virker,
- hvilke headers der returneres (Content-Type, Cross-Origin-Resource-Policy, cache),
- om der findes en mindre version (thumbnail) af billedet,
- om adressen er den samme efter et døgn (stabilitet).

Mit arbejdsmiljø kan ikke selv nå jottacloud.com, så testen sker via browseren på din computer, når du giver lov.

## Påmindelse fra kravspecifikationen

Når et Jottacloud-link først er vist i preview, kan det kopieres og deles videre. Fotoindeks kan ikke tilbagekalde det. Det kan kun Jottacloud, ved at du sletter delingen dér.
