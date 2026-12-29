# Hockey-app – Prosjektinstruksjoner for Claude

**Versjon:** 1.0.0  
**Repo:** https://github.com/OiPenguin/hockey  
**URL:** https://lak.kvisle.no/hockey  
**Forfatter:** Lars Kvisle / Lars Arnesen Termonuklære Industrier

---

## Arkitektur

Selvstendig PHP 8.0+-applikasjon uten eksterne rammeverk. Modulbasert. Åpen kildekode.

```
hockey/
├── config.php          ← ikke i git, genereres av installer
├── config.example.php  ← mal
├── index.php           ← router
├── version.php         ← APP_VERSION
├── includes/
│   ├── funksjoner.php  ← db(), sesjon, auth, CSRF, flash, h(), url(), moduler, t(), aktiv_spraak()
│   ├── header.php      ← HTML-topp (injiserer CSS-variabler fra innstillinger)
│   └── footer.php      ← HTML-bunn + script-tags
├── lang/
│   ├── nb.php          ← norsk bokmål (standardspråk, alle strenger)
│   └── en.php          ← engelsk (alle strenger oversatt)
├── views/
│   ├── logg-inn.php
│   ├── hjem.php
│   └── admin/          ← brukere, spillere, import, innstillinger, moduler
├── modules/
│   └── rekker/         ← rekke-generering, trening, deltakerliste, editor
├── public/css/main.css ← felles stiler, CSS custom properties
├── public/css/pc.css   ← kun PC (media «not all and (max-width: 768px)»): sidemeny-grid, toppmeny
├── public/css/mobil.css← kun mobil (media max-width 768px): skuffemeny, tabeller som kort
├── public/js/main.js   ← dra/slipp (desktop + touch)
├── setup/
│   ├── index.php       ← installasjonsveileder (5 steg)
│   ├── install.sql     ← databaseskjema (idempotent)
│   └── migrering.php   ← kjøres av superadmin etter versjonsbump
└── data/changelog.php
```

---

## Rollesystem

| Rolle | Verdi | Tilgang |
|---|---|---|
| Superadmin | 3 | Alt |
| Admin | 2 | Spillere, treninger, rekker |
| Bruker | 1 | Ikke aktiv i 0.1.x |

Funksjon: `krev_rolle(int $krev)` / `har_rolle(int $krev)`

---

## Multilag-arkitektur (1.0.0)

URL-struktur: `lak.kvisle.no/hockey/{slug}/` – slug hentes fra `lag`-tabellen.

Routeren i `index.php` ekstraherer første URL-segment og setter lag-kontekst via `sett_aktiv_lag()`.
Alle views henter `aktiv_lag_id()` og filtrerer DB-spørringer på `lag_id`.

- Superadmin (rolle=3): kan se alle lag, `lag_id=NULL` i brukere
- Admin (rolle=2): knyttes til ett lag, `lag_id = lag.id` i brukere
- Lag-kontekst: `aktiv_lag()` / `aktiv_lag_id()` i `includes/funksjoner.php`
- `url($sti)` inkluderer automatisk lag-slug i genererte URLer

## Databasetabeller

| Tabell | Innhold |
|---|---|
| `lag` | Hockey-team (slug, navn, aktiv) |
| `brukere` | Admin-logins (lag_id=NULL for superadmin) |
| `spillere` | Globale individer (navn, kontakt, bilde, notat) – ikke per-lag |
| `lag_spillere` | Per-lag spillerdata (nivå, posisjon, status, foretrukne medspillere, bruker_id) |
| `steder` | Treningssteder (lag_id=NULL for delte steder) |
| `treninger` | Treningsøkter (lag_id FK) |
| `deltakelse` | Spillere per trening |
| `rekker` | Lagret rekkeoppstilling per trening (lag_id=1/2 = Lag A/B, IKKE FK til lag-tabellen) |
| `innstillinger` | Nøkkel/verdi per lag (UNIQUE lag_id+nokkel) |
| `innlogging_tokens` | Husket innlogging (90 dager, per enhet) |
| `passord_tokens` | Passord-reset-lenker (type='reset') og engangskoder (type='otp') |

### Spillere-arkitektur (v0.7.0)

Spillere er globale individer — samme person kan spille i flere lag. Per-lag data
(rating, posisjoner, status, foretrukne medspillere) lagres i `lag_spillere`.

Alle views og moduler JOINer alltid begge tabeller:
```sql
SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn,
       ls.nivaa, ls.posisjon1, ls.spillerstatus
FROM spillere s
JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
WHERE s.aktiv = 1 AND ls.aktiv = 1
```

---

## Konfigurering via innstillinger-tabellen

Alle konfigurerbare verdier lagres i `innstillinger` og hentes med `innstilling($nokkel, $standard)`:

| Nøkkel | Standard | Beskrivelse |
|---|---|---|
| `sitenavn` | Hockey-app | Vises i toppmeny og tittel |
| `slogan` | (tom) | Under logoen |
| `farge_primaer` | #1a5276 | Toppmeny og primærfarge |
| `farge_aksent` | #e74c3c | Aksentfarge (knapper) |
| `farge_bakgrunn` | #f4f6f8 | Bakgrunnsfargen |
| `lag_a_navn` | Lag A | Navn på første lag i rekker |
| `lag_b_navn` | Lag B | Navn på andre lag |
| `modul_rekker` | 1 | 1=aktiv, 0=deaktivert |

---

## Moduler

Hvert modul i `modules/{id}/module.php` returnerer manifest-array:
```php
return [
    'id'          => 'rekker',
    'navn'        => 'Rekker',
    'versjon'     => '0.1.0',
    'beskrivelse' => '...',
    'krev_rolle'  => 2,
    'nav'         => ['tittel' => 'Rekker', 'url' => 'rekker'],
    'ruter'       => ['rekker' => '/path/to/view.php', ...],
];
```

Aktiver/deaktiver via `innstillinger`-tabellen (`modul_{id}` = 1/0).

---

## Rekke-algoritme (modules/rekker/includes/algoritme.php)

Klassen `RekkeAlgoritme::generer(array $spillere, array $opsjoner)`:
1. Skiller keepere fra feltspillere
2. Regner ut slots basert på antall (20 = full, 19 = -1 back lag A, osv.)
3. Snake-draft med nivåbalansering mellom to lag
4. Forsøker å holde foretrukne medspillere på samme lag
5. Plasserer spillere på foretrukket posisjon der mulig
6. Returnerer strukturert array med lag, rekker og ventesone

`RekkeAlgoritme::til_tekst()` genererer kopierbar tekst for Spond.

---

## Resultat (1.2.0)

`modules/rekker/includes/resultat.php` har all logikk for resultat på rekkesidene (`resultat_hent`, `resultat_lagre_fra_post`, `resultat_boks`). Brukes av både `rekker/vis` og `rekker/rediger`. Lagres i `treningsresultat`, én rad per aktivitet. Offentlig delingslenke og rolle 1 ser resultatet, men kan ikke endre det.

`rekker/rediger?tom=1` viser tomt oppsett uten automatisk forslag (brukes etter «Slett rekker»).

---

## Absolutt designprinsipp: superadmin fasiliterer alt

**Ordinære admin-brukere skal aldri trenge servertilgang, teknisk kompetanse eller manuell konfigurasjon for å bruke applikasjonen.**

- Superadmin setter opp alt én gang — cron-jobber, Spond-integrasjon, tokens, nye lag — og det virker automatisk for alle lag, inkludert lag som legges til senere.
- Cron-løsninger skal alltid gå på tvers av alle aktive lag (én URL, én token), ikke per-lag-URL som admin må sette opp manuelt.
- Admin skal aldri behøve å gå til tredjeparts-tjenester (cron-job.org, server, SSH) for å ta i bruk funksjonalitet.
- Ny funksjonalitet som krever oppsett, skal bygges slik at superadmin gjør det én gang og alle lag arver det automatisk.

---

## Absolutt regel: spillerrangering er kun for admin

**Spillerrangering (`nivå`/`nivaa`) skal aldri vises for andre enn admin.**

- Feltet brukes internt av rekke-algoritmen for balansering mellom lag.
- Visning av `nivå`-kolonnen er kun tillatt i admin-panel (admin-sider). Rolle 1 (bruker) skal aldri se det.
- Gjelder alle tabeller, spillerkort, profiler og API-svar som kan nås av ikke-admin.

---

## Absolutt regel: ingen sideveis skrolling

**Siden skal ALDRI scrolle sideveis — verken på mobil eller desktop.**

- `body { overflow-x: clip; }` er alltid satt i `main.css`. Fjern det aldri.
- Tabeller pakkes alltid i `.tabell-wrapper` (har `overflow-x: auto` og scroller innvendig).
- Grid-barn og flex-barn trenger alltid `min-width: 0` for å kunne krympe.
- Elementer med fast bredde (`min-width`, `width`) som er brede nok til å sprenge layouten, må unngås.
- Test alltid at siden ikke har horisontal scrollbar etter endringer i layout.

---

## PC og mobil (1.3.0)

- Tre stilark lastes i `includes/header.php`: `main.css` (felles), `pc.css` og `mobil.css` (med `media`-attributt). Grensen er 768px. Legg mobilregler i `mobil.css`, ikke som `@media` i `main.css`.
- Adminmenyen bygges av `admin_meny_lenker()` i `includes/funksjoner.php`. Den brukes både i sidemenyen (`views/admin/sidemeny.php`, PC) og i skuffemenyen fra hamburgeren øverst til venstre (mobil). Ny menylenke legges bare inn der.
- Tabeller med `<thead>` blir kort på mobil. `main.js` (`initTabellEtiketter`) kopierer kolonneoverskriften inn i `data-etikett` på hver celle. Første celle blir kortets overskrift, celle uten overskrift blir knapperaden. `.tabell--kompakt` og `.tabell--rull` beholdes som tabell og scroller inne i `.tabell-wrapper`.
- To kolonner som skal bli én på mobil: bruk klassen `.to-kol`, ikke inline `grid-template-columns`.
- Siden skal aldri scrolle sideveis på mobil. Grid-barn har `min-width: 0`.
- `aktivitet_startet($dato, $starttid)` avgjør om resultat kan registreres. Spond-aktiviteter før i dag er bare oversikt (`spond_er_historisk()`).

## Auth-system (0.2.0)

- `includes/epost.php` – PHP mail()-wrapper (HTML+tekst, multipart)
- Husket innlogging: `innlogging_tokens`, 90-dagers sliding-window cookie `HOCKEY_REM`
- Passord-reset: `passord_tokens` type='reset', token = 64-char hex, 30 min
- Engangskode: `passord_tokens` type='otp', token = 6-sifret kode, 10 min
- TOTP (RFC 6238) tofaktorautentisering for superadmin: valgfri, aktiveres fra Min profil. `includes/totp.php` (ren PHP, ingen avhengigheter). Felter: `brukere.totp_secret`, `brukere.totp_aktiv`, `brukere.totp_backup_koder`. Views: `views/totp-oppsett.php`, `views/bekreft-totp.php`. Husk-meg blokkeres for superadmin med TOTP aktivert.

## Bruker-rollen (0.2.0)

Rolle=1 er aktivert. Tilgang:
- Lesevisning av treningsliste og rekker (`rekker`, `rekker/vis`)
- Treningsstatistikk (`rekker/statistikk`)

Ingen tilgang til: admin-seksjonen, oppretting/redigering av treninger eller rekker.

## Spond-integrasjon

### Uoffisielt API (`includes/spond.php`)

Spond har ikke et offisielt API. Integrasjonen bruker `SpondKlient` — en reverse-engineered curl/JSON-klient mot `https://api.spond.com/core/v1/`.

**Autentisering:**  
`POST auth2/login` med `{email, password}` → returnerer `accessToken.token` (Bearer JWT).  
Innlogging skjer alltid ved behov (ingen token-caching mellom requests).

**Tilgjengelige metoder:**

| Metode | Endepunkt | Beskrivelse |
|---|---|---|
| `loggInn($epost, $passord)` | POST auth2/login | Henter Bearer-token |
| `hentGrupper()` | GET groups | Lister alle grupper brukeren er med i |
| `hentGruppeDetaljer($id)` | GET groups (filtrert) | Gruppe med `subGroups` og `members` |
| `hentMedlemmer($gruppeId)` | (via hentGruppeDetaljer) | Medlemsarray med profil og subGroupIds |
| `hentHendelser($gruppeId, $dager)` | GET sponds (min/maxStartTimestamp) | I dag + 14 dager, norsk tid, uten avlyste |
| `hentTidligereHendelser($gruppeId, $dager)` | GET sponds | Siste dager, nyeste først |
| `hentHendelserMellom($gruppeId, $fra, $til)` | GET sponds | Vilkårlig tidsrom |
| `hentHendelse($id)` | GET sponds/{id} | Full hendelse (location, timestamps, alle responses) |

Hjelpefunksjoner: `spond_tid()` (UTC → norsk tid) og `spond_finn_pameldte()` (påmeldte → spillere). Bruk alltid disse.

**Respons-struktur (hendelse):**
```json
{
  "id": "UUID",
  "heading": "Trening",
  "startTimestamp": "2026-12-15T17:00:00Z",
  "endTimestamp":   "2026-12-15T19:00:00Z",
  "location": { "feature": "Treningssted AS" },
  "responses": {
    "acceptedIds": ["medlems-uuid-1", "medlems-uuid-2"],
    "declinedIds": [...],
    "unansweredIds": [...]
  }
}
```

**Respons-struktur (gruppemedlem):**
```json
{
  "id": "UUID",
  "profile": { "id": "profil-uuid", "firstName": "...", "lastName": "...", "email": "..." },
  "subGroupIds": ["ug-uuid-1"]
}
```

**ID-er:** `acceptedIds` er medlems-ID (`members[].id`), mens `spillere.spond_id` normalt er profil-ID (`members[].profile.id`). Må oversettes via medlemslisten.

**Feilhåndtering:**  
HTTP-feil og ugyldige svar gir `null`/tom liste og tekst i `sisteFeil` – sjekk den før en tom liste tolkes som «ingen».  
`$klient->sisteHttpKode`, `$klient->sisteRaaSvar`, `$klient->sisteFeil` etter hvert kall.

**Passordlagring:**  
Passord krypteres med AES-256-CBC (`spond_krypter`) og lagres i `innstillinger`-tabellen som `spond_passord_krypt`. Nøkkel: `sha256(APP_SECRET . 'spond')`.

### Bruksflyt

1. **Spond-aktiviteter** (`views/admin/spond-aktiviteter.php`): viser kommende hendelser, importerer som trening + deltakere via `spillere.spond_id`-kobling. Duplikatsjekk via `treninger.spond_event_id` (unik per lag).
2. **Spond-synkronisering** (`views/admin/spond-sync.php`): sammenligner gruppemedlemmer med spillerliste, foreslår nye/fjernede/statusendrede basert på undergruppekartlegging (`innstillinger.spond_subgruppe_map` som JSON).
3. **Spond-integrasjon** (`views/admin/spond.php`): konfigurerer epost/passord/gruppe-ID og undergruppe→status-mapping.

### Kjente begrensninger

- Ingen offisiell API-dokumentasjon — endepunkter kan endre seg uten varsel.
- Bearer-token har ukjent utløpstid; ny innlogging per sidevisning er tryggere enn token-caching.
- `scheduled=true` betyr «ta med hendelser med usendt invitasjon», ikke «kommende». Tidsrom må alltid angis.
- Kun `acceptedIds` importeres som deltakere — `unansweredIds` ignoreres ved import.

### Utvidelsespunkter

- Token-caching i sesjon: `$_SESSION['spond_token']` + utløpstid kan redusere antall innlogginger.
- Push-meldinger via Spond er ikke tilgjengelig i det uoffisielle API-et.

---

## Internasjonalisering (i18n) — ALLTID bruk t()

**Absolutt regel: alle strenger som vises til bruker skal alltid hentes via `t()`.**  
Hardkodede norske (eller engelske) strenger i views og funksjoner er ikke tillatt.

### Teknisk løsning

| Element | Beskrivelse |
|---|---|
| `lang/nb.php` | Returner array med alle norske strenger (standardspråk) |
| `lang/en.php` | Returner array med alle engelske strenger (én-til-én med nb.php) |
| `t($nokkel)` | Henter streng for brukerens aktive språk. Støtter `{placeholder}`-erstatning via `$data`-array |
| `aktiv_spraak()` | Returnerer 'nb' eller 'en' basert på `$_SESSION['bruker']['spraak']` |

### Regler

- **Én nøkkel i nb.php = én nøkkel i en.php** — alltid begge filer oppdateres simultant
- **Nøkkel-format:** `snake_case`, gruppert etter kontekst (auth_, meny_, ks_, osv.)
- **Parameterformat:** `{nøkkelnavn}` i strengen, f.eks. `'Hei {navn}!'` → `t('hei', ['navn' => $bruker['navn']])`
- **HTML i strenger:** unngå der mulig. Hvis nødvendig: bruk `t()` uten `h()` rundt, og escape URL-er inne i strengen eksplisitt med `h(url(...))`
- **Flash-meldinger:** også disse via `t()`, f.eks. `flash_sett('ok', t('lagret'))`
- **Statisk cache-nøkkel:** `t()` bruker `static $cache = []` nøklet på språkkode — endres ikke ved ny deploy, men korrigeres automatisk ved ny request med annet språk

### Brukervalgt vs. lagsstandard

Prioritet i `aktiv_spraak()`:
1. `$_SESSION['bruker']['spraak']` — brukerens personlige valg (satt fra Min profil)
2. `innstillinger.lag_spraak` — lagets standard (satt av admin/superadmin i Innstillinger)
3. Hardkodet 'nb' som siste fallback

Superadmin med `lag_id = NULL` arver ikke lag-standard ved innlogging (fordi `$lag_id` er 0). Sett personlig språk fra Min profil.

---

## Konvensjoner (arves fra eksisterende prosjekter)

- **Språk i kode:** Norsk bokmål som standard. All UI-tekst via `t()` — se seksjonen over
- **Database:** PDO prepared statements, aldri rå SQL
- **Rammeverk:** Ingen – ren PHP
- **Escaping:** h() på all output
- **CSRF:** csrf_felt() i alle POST-skjemaer, csrf_verifiser() ved mottak
- **Passord:** password_hash(..., PASSWORD_BCRYPT)
- **ALL CAPS:** Aldri i UI, heller ikke via `text-transform: uppercase`. Skill overskrifter med farget strek til venstre (som `.rekke-etikett`), etiketter med dempet farge/halvfet, og nøkkeltall med `.nokkelinfo` (etikett over verdi)
- **Versjon:** Bumpes i version.php ved enhver endring som pushes
- **Feil:** Logges til data/php-errors.log, vises aldri til bruker

---

## Database

SQLite — filen ligger på `data/hockey.sqlite`. Ingen ekstern databaseserver.
Genereres av installasjonsveileder (`setup/index.php`) ved første oppstart.

Skjema: `setup/install.sql` (SQLite-syntax, idempotent)

## Deploy

Utlegging skjer automatisk ved `git push` til `main` (GitHub og serveren samtidig), se «Utlegging» i rotmappens `CLAUDE.md` (fra 18.12.2026). Kontroller at push skriver `remote: Lagt ut: hockey …`.

`deploy/pull.php` og `deploy/webhook.php` er ikke lenger i bruk. Ikke kjør `pull.php`: den endrer filer utenom git, og neste push blir da avvist.

Kjør migrering etter versjonsbump: https://lak.kvisle.no/hockey/setup/migrering.php

---

## Etter utlegging

### Migrering etter versjonsbump

**Claude kjører alltid migrering selv etter push — Lars skal ikke trenge å gjøre det.**

Fremgangsmåte (trenger ikke innlogging):
```bash
# 1. Hent token fra serverens config.php
ssh kuffokex@91.189.182.5 "cd ~/lak.kvisle.no/hockey && /opt/plesk/php/8.3/bin/php -r 'require \"config.php\"; echo substr(hash(\"sha256\", APP_SECRET . \"migrate_emergency\"), 0, 20);'"

# 2. Kjør migrering med token
ssh kuffokex@91.189.182.5 "curl -sS 'https://lak.kvisle.no/hockey/setup/migrate_emergency.php?t=TOKEN'"
```

Svaret viser `Nåværende db_versjon` og `Ny db_versjon` — sjekk at versjonen er lik migrasjonsnummeret for siste skjemaendring. Hvis `db_versjon` ikke endret seg var det ingen ny migrasjon å kjøre.

---

## VIKTIG: Serverbegrensninger på lak.kvisle.no

**Alltid sjekk disse begrensningene før du foreslår operasjoner.**

### OPcache (LiteSpeed, plesk6)

Testet 18.12.2026: `validate_timestamps=1` og `revalidate_freq=2`. Mellomlageret deles mellom PHP-prosessene, og endrede filer slår inn av seg selv etter ca. 3 sekunder. Det trengs ingen tømming etter deploy.

- Filer må få nytt tidsstempel når de endres, ellers vises gammel kode
- `opcache_reset()` og `opcache_invalidate()` virker. `opcache_get_status()` er sperret av leverandøren
- `.user.ini` med `auto_prepend_file` → `auto_patch.php` ble fjernet i v1.3.3. Det var en omvei for `validate_timestamps=0`. Ikke innfør den igjen
- `bootstrap.php` (engangsskript fra installasjonen, åpent uten innlogging) ble slettet i v1.3.4.

**Fungerer:**
- `setup/migrate_emergency.php` for nødmigrering uten login

**Fungerer IKKE:**
- Port 7080: kjører Apache (ikke LiteSpeed admin), ingen restart-API
- `pcntl_fork()`: ikke tilgjengelig i web-PHP
- `/proc`: blokkert av CageFS
- SSH service/systemctl: blokkert av chrootsh
- LiteSpeed PID-filer: finnes ikke i standard stier

---

## Alltid ved ny funksjonalitet

1. Bump `APP_VERSION` i `version.php`
2. Legg til i `data/changelog.php`
3. Legg til migrasjon i `setup/migrering.php` ved skjemaendringer (IKKE separat .sql-fil)
4. Oppdater denne CLAUDE.md ved arkitekturvalg eller nye moduler

## VIKTIG: Alltid fulle URLer

Gi **alltid** fulle URLer til Lars — aldri relative stier:

| Hva | Full URL |
|---|---|
| Migrering | https://lak.kvisle.no/hockey/setup/migrering.php |
| Nødmigrering | https://lak.kvisle.no/hockey/setup/migrate_emergency.php?t=TOKEN |
| Appen | https://lak.kvisle.no/hockey/ |
| Kampsekretariat | https://lak.kvisle.no/hockey/{slug}/kampsekretariat |
| Live-pub | https://lak.kvisle.no/hockey/{slug}/kampsekretariat/live-pub?t={token} |
| Scoreboard | https://lak.kvisle.no/hockey/{slug}/kampsekretariat/scoreboard?t={token} |

## Kampsekretariat – arkitektur (v1.8.1)

Modul under `modules/kampsekretariat/`:

| Fil | Rolle |
|---|---|
| `views/live.php` | Admin-kontrollside (krever rolle 2) |
| `views/live-pub.php` | Offentlig live-visning (token-basert, ingen login) |
| `views/scoreboard.php` | Stor skjerm/resultavtavle (token-basert, ingen login) |
| `views/api-live.php` | POST-API for admin-handlinger (mål, utvisning, periode) |
| `views/api-pub.php` | GET-API for scoreboard polling |

**Databasetabeller:**
- `kampsekretariat_kamper` — kamper med deling_token, hjemme/borte, perioder
- `kampsekretariat_maal` — registrerte mål med periode/tid/scorer/assist
- `kampsekretariat_perioder` — periodeoversikt med startet/avsluttet
- `kampsekretariat_utvisninger` — utvisninger med varighet_type og varighet_min

**varighet_type-verdier:** `2`, `3`, `5`, `9`, `match`, `tilpasss`, `dobbel_3_9`
Dobbeltstraff 3+9 lagres som `dobbel_3_9` med varighet_min=12.

**Lagnavn-logikk:** Bruk `aktiv_lag()['navn']` (ikke `innstilling('sitenavn')`) for lagnavn i kampsekretariat-visninger. `sitenavn` vises som diskret vannmerke. For intern treningskamp: rekker-tabellen gir lagnavnene.

---

## Gjensidig læring fra alle prosjekter (desember 2026)

Gjennomgang av alle prosjekter (fact-s-tavle, sparing, strom, middag, brewlabel) avdekket mønstre og feilkilder som gjelder på tvers.

### Bugmønstre å unngå (dokumentert fra hockey-sesjon desember 2026)

**Rolledropdown:** Alle gyldige roller skal alltid eksistere som `<option>`-elementer. Mangler en rolle (f.eks. `value="1"` for Bruker), velger nettleseren første tilgjengelige alternativ og viser feil rolle for brukeren.

**Modulknapper og krev_rolle:** Sjekk alltid `krev_rolle` på modulknapper som vises på landingssiden, ikke bare ved sideinnlasting i selve modulen. Rolle=1-brukere så Kampfunksjon-knapp de ikke hadde tilgang til — og fikk feilmelding.

**JS `<select>`-filtrering med `hidden`:** Når du filtrerer alternativer med `option.hidden = true`, sjekk alltid om det valgte alternativet er skjult og nullstill valget:
```javascript
const valgt = sel.options[sel.selectedIndex];
if (valgt && valgt.value && valgt.hidden) sel.value = '';
```
Ellers fortsetter den skjulte verdien å være valgt uten at brukeren ser det.

### Slett bruker — riktig rekkefølge

Alltid i denne rekkefølgen for å unngå fremmednøkkelfeil og etterlatte data:

```php
$pdo->prepare('UPDATE lag_spillere SET bruker_id = NULL WHERE bruker_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM passord_tokens WHERE bruker_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM innlogging_tokens WHERE bruker_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM brukere WHERE id = ?')->execute([$id]);
```

Superadmin (`rolle >= 3`) kan aldri slettes — verken av seg selv eller andre superadmins. Sjekk dette alltid både i admin-panel og Min profil.

### E-post til admin ved viktige hendelser

Send alltid e-post til alle aktive admins ved:
- Ny brukerregistrering (implementert v1.9.27, se `views/registrer.php`)
- Bruker sletter egen konto (implementert v1.9.30, se `views/min-profil.php`)

### Idempotente migrasjoner (fra fact-s-tavle)

Alle `setup/migrering.php`-blokker skal alltid være idempotente: `CREATE TABLE IF NOT EXISTS`, `CREATE INDEX IF NOT EXISTS`, og beskyttede `ALTER TABLE`-blokker (sjekk om kolonnen finnes via `PRAGMA table_info` eller tilsvarende). Hockey bruker dette allerede i `setup/install.sql` — hold det konsekvent i alle migreringer.

### UI-mønstre bekreftet fra fact-s-tavle

- **Lese- og redigeringsmodus skal ligne hverandre.** Skifte fra les til rediger skal ikke flytte elementer. Foretrekk inline-redigering over separate `/rediger`-sider der det er mulig.
- **Sorterbare tabeller med live-søk** skal brukes for alle admin-lister som kan vokse over 20 rader.
- **Tastaturnavigasjon:** Legg til korrekt `tabindex` på interaktive elementer i skjemaer og tabeller.

### Visuell størrelse

Standard `--tekst-grunnlag` er satt til `0.9375rem` (15px) etter tilbakemelding fra testbruker (27.12.2026). 16px (1rem) opplevdes som for stort på typiske PC-skjermer. Juster ikke dette uten at Lars eksplisitt ber om det.
