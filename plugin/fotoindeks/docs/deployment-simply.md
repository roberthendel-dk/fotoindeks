# Deployment på Simply.com

Vejledning til at sætte Fotoindeks 1.0.0 op på et webhotel hos Simply.com og til at opdatere det bagefter. Du skal bruge:

- et PHP-webhotel hos Simply.com med et domæne eller underdomæne (fx `index.roberthendel.dk`),
- de to ZIP-filer `fotoindeks-1.3.0.zip` (plugin) og `fotoindeks-tema-1.3.0.zip` (tema),
- adgang til Simply.com's kontrolpanel.

Fotoindeks kræver ingen andre plugins, ingen Node og ingen Composer på serveren.

## 1. Forbered webhotellet

1. **PHP-version:** Vælg PHP 8.2, 8.3 eller 8.4 i kontrolpanelet under webhotellets PHP-indstillinger. Hæv gerne grænserne:
   - `upload_max_filesize` og `post_max_size`: mindst 32 MB (billeder og gendannelse af backup),
   - `memory_limit`: 256 MB,
   - `max_execution_time`: 60 sekunder eller mere.
2. **Database:** Opret en MySQL-database i kontrolpanelet. Notér databasenavn, brugernavn, adgangskode og værtsnavn (står i kontrolpanelet). Databasen skal være **MySQL 8.0**. MariaDB virker ikke fuldt, fordi den danske sortering `utf8mb4_da_0900_ai_ci` og ngram-søgningen mangler.
3. **SSL:** Slå gratis SSL (Let's Encrypt) til for domænet, så siden kører på `https://`. Uden https sendes login og cookies ukrypteret.

## 2. Installér WordPress

Brug Simply.com's WordPress-installation i kontrolpanelet, eller upload WordPress selv med SFTP. Kontrollér bagefter i `wp-config.php` (ligger i webhotellets rodmappe):

```php
define( 'DB_NAME', '…' );          // fra kontrolpanelet
define( 'DB_USER', '…' );
define( 'DB_PASSWORD', '…' );      // står kun i wp-config.php på serveren – aldrig i git
define( 'DB_HOST', '…' );
define( 'DB_CHARSET', 'utf8mb4' );
$table_prefix = 'wp_';

// Unikke nøgler: hent nye på https://api.wordpress.org/secret-key/1.1/salt/
define( 'AUTH_KEY', '…' ); // … og de syv andre

define( 'WP_DEBUG', false );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISALLOW_FILE_EDIT', true );   // ingen kode-redigering i WordPress' admin
define( 'FORCE_SSL_ADMIN', true );
```

Under **Indstillinger → Generelt** skal både WordPress-adressen og webstedsadressen begynde med `https://`.

## 3. Installér Fotoindeks

1. **Plugins → Tilføj nyt → Upload plugin** → vælg `fotoindeks-1.3.0.zip` → **Installér nu** → **Aktivér**. Aktiveringen opretter de 45 tabeller (`wp_fi_…`), standardkategorierne, rollerne og den daglige oprydning.
2. **Udseende → Temaer → Tilføj nyt → Upload tema** → vælg `fotoindeks-tema-1.3.0.zip` → **Aktivér**.
3. **Indstillinger → Permalinks:** vælg **Indlægsnavn**, og tryk **Gem**. Det gør adresserne `/admin`, `/fi-billede/`, `/person/…` osv. aktive.
4. Gå til `https://ditdomæne.dk/admin` → **Værktøjer → Systemtjek**. Alle punkter skal være *OK*. Se afsnit 6, hvis noget står som *Fejl*.

## 4. Cron (daglig oprydning)

Fotoindeks rydder op én gang i døgnet: revisionslog ældre end 24 måneder, udløbne sessioner, gamle loginforsøg og afbrudte importer. WordPress kører kun sine planlagte opgaver, når siden får besøg. Ligger alt bag login, kan der gå lang tid mellem besøgene, så sæt en rigtig cron op:

**Simply.com's cron-system (nemmest):** I kontrolpanelet under *Website* kan du angive en adresse, som Simply.com åbner med faste mellemrum. Angiv
`https://ditdomæne.dk/wp-cron.php?doing_wp_cron` med et interval på fx hver time.

**Eller via SSH** (kun PHP-webhotel): log ind, kør `crontab -e`, og tilføj
`17 * * * * php /sti/til/webroot/wp-cron.php >/dev/null 2>&1`
(stien står i kontrolpanelet).

Når cron kører fra serveren, kan du slå WordPress' egen besøgsstyrede cron fra i `wp-config.php`:

```php
define( 'DISABLE_WP_CRON', true );
```

Systemtjekket viser, hvornår oprydningen næste gang kører, og advarer, hvis den ikke har kørt i tre døgn.

## 5. Mail (invitationer)

Invitationer kan sendes som mail fra **Brugere og adgang**. WordPress bruger PHP's `mail()`, som virker hos Simply.com. Kommer mailene i spam, så send via SMTP med en mailkonto på domænet. Læg oplysningerne i `wp-config.php` (aldrig i git):

```php
define( 'SMTP_HOST', 'smtp…' );   // fra Simply.com's mailopsætning
define( 'SMTP_USER', 'fotoindeks@ditdomæne.dk' );
define( 'SMTP_PASS', '…' );
define( 'SMTP_PORT', 587 );
```

og en lille *must-use*-fil `wp-content/mu-plugins/smtp.php`:

```php
<?php
add_action( 'phpmailer_init', static function ( $m ) {
    $m->isSMTP();
    $m->Host = SMTP_HOST; $m->Port = SMTP_PORT; $m->SMTPAuth = true;
    $m->Username = SMTP_USER; $m->Password = SMTP_PASS; $m->SMTPSecure = 'tls';
    $m->From = SMTP_USER; $m->FromName = 'Fotoindeks';
} );
```

Invitationslinket vises også på skærmen, så det kan altid kopieres og sendes på anden vis.

## 6. Hvis systemtjekket viser fejl

| Punkt | Hvad du gør |
|---|---|
| **Billedfiler kan ikke hentes direkte** = *Fejl (svar 200)* | Apache læser ikke `wp-content/uploads/fotoindeks/.htaccess`. Kontrollér, at filen findes. Bed ellers Simply.com's support om at tillade `.htaccess` (AllowOverride) i uploads-mappen. **Gå ikke i drift, før punktet er OK** – ellers kan billeder fra ikke-offentlige begivenheder hentes, hvis man kender filnavnet. |
| **https** | Slå SSL til, og ret adresserne under Indstillinger → Generelt. |
| **Databaseserver** = MariaDB eller MySQL 5.7 | Opret en MySQL 8-database, og flyt WordPress dertil (se backupvejledningen). |
| **Pæne adresser** | Indstillinger → Permalinks → Indlægsnavn → Gem. |
| **Daglig oprydning (cron)** = ikke planlagt | Deaktivér og aktivér pluginet; opsæt cron som i afsnit 4. |
| **Fotoindeks-tabeller** < 45 eller **Databaseversion** | Deaktivér og aktivér pluginet. Hjælper det ikke, så kig i fejlloggen (kontrolpanelet) efter "Migration … fejlede". |

## 7. Første gang i brug

1. Gå til **Brugere og adgang**. Den offentlige del er **slået fra** som standard, så hele siden ligger bag login, indtil du vælger andet.
2. Opret de kategorier, du mangler, og begynd at registrere – eller importér under **Værktøjer → Import**.
3. Hent en backup under **Værktøjer → Eksport og backup**, når de første data er lagt ind.
4. Gennemgå tjeklisten i [`manuelle-tests.md`](manuelle-tests.md) én gang på serveren.

## 8. Opdatering til en ny version

1. **Tag en backup først:** Værktøjer → Eksport og backup → *Hent backup (JSON)*, og gerne Simply.com's egen backup.
2. **Plugins → Tilføj nyt → Upload plugin** → vælg den nye ZIP → **Erstat nuværende med uploadet**. Gør det samme for temaet under Udseende → Temaer.
3. Åbn `/admin`. Nye databasemigrationer kører automatisk ved første sidevisning. De er aldrig destruktive: de tilføjer tabeller og kolonner, men sletter eller ændrer ikke dine data.
4. Kør **Systemtjek**.

## 9. Udrulning med SSH og rsync (valgfrit)

Har du SSH, kan pluginet og temaet lægges direkte op fra en udpakket kopi af ZIP-filerne:

```bash
rsync -av --delete fotoindeks/      bruger@server:/sti/til/webroot/wp-content/plugins/fotoindeks/
rsync -av --delete fotoindeks-tema/ bruger@server:/sti/til/webroot/wp-content/themes/fotoindeks-tema/
```

`--delete` fjerner kun filer i plugin- og temamappen – aldrig billederne, som ligger i `wp-content/uploads/fotoindeks/`. Åbn derefter `/admin` én gang, så eventuelle migrationer kører.

## 10. Afinstallation

Deaktivering sletter intet. Sletter du pluginet under Plugins, bevares data som standard. Vil du fjerne alt, skal du først sætte indstillingen `fotoindeks_delete_on_uninstall` (kontakt udvikleren) – og tage en backup.
