# KanuHub — REDAXO-Addons

> Teil des [**KanuHub**](https://kanuhub.de)-Ökosystems — Open-Source-Module
> für Kanu-/Sportvereine.

Dieses Repo bündelt **vier REDAXO-Addons**, die zusammen die Verbindung
zwischen einer REDAXO-basierten Vereinswebsite, dem
[Fahrtenbuch](https://github.com/daniel-haberstock/KanuHub-Fahrtenbuch) und der
[Vereins-App](https://github.com/daniel-haberstock/KanuHub-App) herstellen.

Alle Addons sind mit dem Präfix `kanuhub_` benannt – so erkennt ihr im
REDAXO-Backend auf einen Blick, welche Erweiterungen aus dem KanuHub-
Projekt stammen.

> **Optional!** Nur installieren, wenn euer Verein REDAXO + YCom für die
> Vereinswebsite nutzt. Ohne REDAXO funktionieren Fahrtenbuch und App
> ebenfalls – nur mit eingebauter Mitgliederverwaltung statt verteilter
> Pflege.

## Inhalt

```
git_redaxo_plugin/
├── kanuhub_fahrtenbuch_auth/   Login + Mitglieder- + Termin-API fürs Fahrtenbuch
│   ├── boot.php
│   ├── lib/                    api_auth.php, api_members.php, api_termine.php, fahrtenbuch_db.php
│   ├── modules/                REDAXO-Frontend-Module (Statistik, Fahrten, Newsletter)
│   └── package.yml
├── kanuhub_member_import/      CSV-Mitglieder-Import aus externen Verwaltungen
├── kanuhub_news/               Vereins-News mit App-Sync (Push-Verteilung)
└── kanuhub_newsletter/         Newsletter mit Cronjob-Versand + Archiv im internen Bereich
```

## Die vier Addons

### `kanuhub_fahrtenbuch_auth` — Login & API-Brücke

Stellt eine kleine HTTP-API bereit, über die das Fahrtenbuch
- den Mitglieder-Login gegen YCom prüft (`POST /api/fahrtenbuch/auth`),
- Mitgliederdaten abfragt,
- Termine aus REDAXO abruft.

Login-Daten und Termine bleiben in REDAXO als „Single Source of Truth";
das Fahrtenbuch holt sie live, ohne sie zu duplizieren. Im Unterordner
`modules/` liegen zusätzlich REDAXO-Frontend-Module für die Anzeige von
Statistik, Fahrtenhistorie und Newsletter im internen Mitgliederbereich.

### `kanuhub_member_import` — CSV-Import

Liest eine Mitgliederliste aus einer externen Vereinsverwaltung (CSV-Export)
und bringt sie nach YCom. Praktisch für Vereine, die ihre Stammdaten in
einer Beitragsverwaltungs-Software pflegen und trotzdem nicht doppelt
eintragen wollen.

### `kanuhub_news` — Vereins-News

Verwaltung von News-Beiträgen für die Vereinswebsite mit Bildern, Kategorien
und Termin-Verknüpfung. Die Vereins-App holt diese News über einen
HTTP-Endpunkt ab und verteilt sie als Push-Nachricht an die Mitglieder.

### `kanuhub_newsletter` — Newsletter-System

Strukturierte Vereins-Newsletter mit Cronjob-Versand. Alle ausgesendeten
Ausgaben landen automatisch in einem **Archiv im internen Bereich** der
Webseite – abrufbar auch Wochen oder Monate später.

## Installation

Pro Addon im REDAXO-Backend:

1. Ordner-Inhalt unter `redaxo/src/addons/<addon-name>/` ablegen (also so,
   dass `package.yml` direkt unter `addons/kanuhub_…/` liegt).
2. Backend → **Addons** → installieren + aktivieren.
3. Berechtigungen prüfen (Pages → Permissions).

Voraussetzungen:
- REDAXO 5.12+ (Mindestversion variiert je Addon, siehe jeweilige `package.yml`)
- YCom-Addon aktiv (für Mitglieder-Login)
- PHP 7.4+

Frontend-Module aus `kanuhub_fahrtenbuch_auth/modules/` werden separat als
REDAXO-Module angelegt — Anleitung siehe
[`kanuhub_fahrtenbuch_auth/modules/README.md`](kanuhub_fahrtenbuch_auth/modules/README.md).

## Beispiel-Konfiguration im Fahrtenbuch

In `config/config.php` des Fahrtenbuchs:

```php
define('REDAXO_API_TOKEN',         'EUER_TOKEN');
define('REDAXO_AUTH_API_URL',      'https://verein.kanuhub.de/api/fahrtenbuch/auth');
define('REDAXO_TERMINE_API_URL',   'https://verein.kanuhub.de/api/fahrtenbuch/termine');
```

## Anpassung an euren Verein

Vereinsname, Logo und Farben pflegt ihr in eurer REDAXO-Webseite – die
Addons laufen branding-neutral und übernehmen das vorhandene Design der
Website.

## Lizenz

AGPL-3.0 — siehe [LICENSE](LICENSE).

## Status

Stabil, in Produktion bei einem Verein im Einsatz seit 2025.
