# 🍼 Babylog

Ein Baby-Tracker für Eltern: Stillen mit Timer pro Seite, Flasche, Windeln, Gewicht — für beide Elternteile
auf dem eigenen Handy, synchron.

Symfony 8.1 API + zwei React/Vite/Tailwind-Apps (App und Admin) + MariaDB 11.4, komplett in Docker.

## Loslegen

```bash
make up
make migrate && make migrate-test
make test
```

| URL | |
|-----|--|
| http://localhost:8096 | App — registrieren, Baby anlegen, loslegen |
| http://localhost:8096/admin/ | Admin — braucht `ROLE_ADMIN` |
| localhost:3319 | MariaDB |

Ersten Admin anlegen: in der App registrieren, dann

```bash
make console ARGS='app:user:promote du@example.com'
```

## Funktionen

- **Login per E-Mail** mit Registrierung; mit „Angemeldet bleiben“ ein Jahr ab letzter
  Nutzung, sonst bis der Tab geschlossen wird; jedes Gerät meldet sich einzeln an und ab.
- **Babys** anlegen, bearbeiten, löschen; **Partner als Bezugsperson hinzufügen** (per E-Mail eines
  bestehenden Kontos) — beide sehen und erfassen alles.
- **Stillen**: Timer pro Brust (L/R tippen startet, wechselt, pausiert), Zurücksetzen, Stop,
  Startzeit nachträglich korrigieren, manuell nachtragen, Liste aller Einträge mit Filter, Vorschlag
  für die nächste Seite.
- **Flasche**: Menge in ml und Muttermilch oder Pulvermilch, Uhrzeit anpassbar, Tagesmenge.
- **Abpumpen**: Menge in ml und Seite (links, rechts, beide), Tagesmenge; zählt nicht als Mahlzeit.
  Beikost folgt.
- **Windel**: ein Tipp auf Nass / Voll / Beides / Trocken, Uhrzeit anpassbar, Tageszähler.
- **Gewicht**: in Gramm oder Kilogramm eingeben, Verlaufskurve, Zu-/Abnahme je Messung.
- **Übersicht**: letzte Mahlzeit (oder laufender Timer), letzte Windel, letztes Gewicht, heute.
- **Admin**: Kennzahlen, Konten (Admin-Rechte vergeben), Babys mit Eintragszahlen.

Details zu Architektur und Entscheidungen: [CLAUDE.md](CLAUDE.md). Deployment:
[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).
