# Hockey-app

Verktøy for lagledere i amatørishockey. Genererer rekker til treningsøkter basert på deltakerliste, posisjoner og nivå.

## Funksjoner (v0.1.x)

- Spillerdatabase med nøkkeldata (posisjon, nivå, foretrukket medspiller)
- Automatisk rekke-generering basert på deltakerliste
- Dra/slipp-editor – fungerer på PC og telefon
- Import av deltakerliste fra Spond (lim inn tekst, CSV eller JSON)
- Kopier rekker til utklippstavle – klar til liming i Spond
- Konfigurerbart sitenavn, slogan, lagnavn og farger
- Modulbasert arkitektur
- Installasjonsveileder – ingen manuell konfig

## Teknisk

- PHP 8.0+, MySQL, ingen eksterne rammeverk
- PDO prepared statements, CSRF-beskyttelse, sikker sesjonshåndtering
- Responsivt design

## Installasjon

1. Last ned eller klon repoen til webserveren
2. Åpne `/hockey/setup/` i nettleseren
3. Følg installasjonsveilederne (5 steg)

## Lisensiering

MIT-lisens. Se [LICENSE](LICENSE).

## Bidrag

Issues og pull requests er velkomne på [github.com/OiPenguin/hockey-app](https://github.com/OiPenguin/hockey-app).
