# Hockey-app

Verktøy for lagledere og spillere i amatørishockey. Organiserer treninger og kamper, genererer rekker automatisk, holder styr på statistikk og synkroniserer med Spond.

**Versjon:** 1.8.4 · **Lisens:** Se [LICENSE](LICENSE)

## Funksjoner

### Spillere og lag
- Spillerdatabase med nivå, posisjon (1–3), draktnummer og foretrukne medspillere
- Flerlagsarkitektur – samme spiller kan spille i flere lag med egne roller og nivåer
- Import og synkronisering av spillerliste via Spond (gruppemedlemmer → spillerliste)
- Automatisk passivisering basert på fremmøterate

### Treninger og rekker
- Automatisk rekke-generering fra deltakerliste (balansert etter nivå og posisjon)
- Dra/slipp-editor – fungerer på PC og telefon
- Import av deltakerlister fra Spond (automatisk via cron eller manuelt)
- Oppmøteregistrering og historikk
- Treningsresultater

### Kamper og kampsekretariat
- Kampkalender med motstander og resultat
- Kampsekretariat: live-registrering av mål, assist og utvisninger med tidtaker
- Scoreboard til storskjerm (token-basert, ingen innlogging kreves)
- Offentlig live-visning for publikum
- Kampstatistikk per spiller (mål, assist, poeng)

### Spond-integrasjon
- Importer kommende aktiviteter fra Spond med deltakerliste
- Del rekker som melding i Spond-hendelsen
- Daglig auto-import og halvtimessynkronisering av deltakerlister (via cron)
- Synkroniser spillerliste med Spond-gruppemedlemmer

### Statistikk og innsikt
- Treningsstatistikk: oppmøte per spiller, per måned og per sesong
- Kampstatistikk: toppscorerliste og seire/tap per spiller
- Bruksstatistikk: sidevisninger og aktive brukere (siste 30 dager)

### Brukerhåndtering
- Flerlagsarkitektur med lag-slugger i URL (`/hockey/{slug}/`)
- Roller: superadmin (alt), admin (sitt lag), bruker (lesevisning)
- Tofaktorautentisering (TOTP/Google Authenticator) for superadmin
- Engangskode-innlogging via e-post
- Passord-reset via e-post
- «Husk meg» i 90 dager

### Drift og oppsett
- Installasjonsveileder – ingen manuell konfigurasjon
- Konfigurerbare farger, lagnavn og sitenavn per lag
- Sesong-håndtering
- Automatisk databasemigrering

## Teknisk stack

- **PHP 8.0+**, ingen eksterne rammeverk
- **SQLite** (`data/hockey.sqlite`) – ingen ekstern databaseserver nødvendig
- PDO prepared statements, CSRF-beskyttelse, sikker sesjonshåndtering
- Responsivt design – fungerer på PC og mobil
- Modulbasert arkitektur (`modules/rekker/`, `modules/kampsekretariat/`)
- Internasjonalisering via `lang/nb.php` og `lang/en.php`

## Installasjon

1. Klon eller last ned repoet til en PHP 8.0+-webserver
2. Åpne `/hockey/setup/` i nettleseren
3. Følg installasjonsveilederne (5 steg)

Ingen manuell databasekonfigurasjon – installasjonsveilederne setter opp SQLite-databasen.

## Roller

| Rolle | Tilgang |
|---|---|
| Superadmin | Alt – lag, brukere, cron-oppsett, Spond-konfigurasjon |
| Admin | Spillere, treninger, rekker og kamper for sitt lag |
| Bruker | Lesevisning av treningsliste, rekker og statistikk |

## Oversettelse / Contributing translations

The app supports Norwegian Bokmål (default) and English. All translatable strings are in two files:

- `lang/nb.php` — Norwegian Bokmål (source of truth)
- `lang/en.php` — English

### Adding a new language

1. Fork the repository on GitHub
2. Copy `lang/en.php` to `lang/XX.php` (where `XX` is the ISO 639-1 code, e.g. `sv` for Swedish)
3. Translate all string values in the new file — **do not change the keys**, only the values
4. Add the new language to the `aktiv_spraak()` function in `includes/funksjoner.php` and to the language dropdown in `views/min-profil.php`
5. Test that the syntax is valid: `php -l lang/XX.php`
6. Verify all keys from `lang/nb.php` are present in your file
7. Open a pull request on GitHub

### Key format

Keys are `snake_case`. Values may contain `{placeholder}` parameters:

```php
'lagre'               => 'Save',
'spiller_ikke_funnet' => 'Player not found',
'kampstat_basert_paa' => 'Based on {ant} completed games',
```

The `t('nøkkel', ['ant' => 5])` function replaces `{ant}` with `5`.

### What you need

- A text editor or IDE
- Basic understanding of PHP arrays (only change string values, not keys or the `return [...]` wrapper)
- Sports terminology in the target language
- All keys from `lang/nb.php` must be present — the app falls back to Norwegian for any missing key

## Bidrag / Contributing

Issues and pull requests are welcome at [github.com/OiPenguin/hockey](https://github.com/OiPenguin/hockey).

## Lisensiering / License

Se [LICENSE](LICENSE).  
Forfatter / Author: Lars Kvisle / Lars Arnesen Termonuklære Industrier
