# REDAXO-Module für das Fahrtenbuch-Ökosystem

> Teil des [**KanuHub**](https://kanuhub.de)-Ökosystems — Open-Source-Module
> für Kanu-/Sportvereine.

Dieser Ordner enthält **REDAXO-Module** (keine Addons), die als Bausteine
ins Frontend eurer Vereinswebsite eingebunden werden. Sie ergänzen das
Auth-Plugin (siehe Hauptverzeichnis) und stellen Statistik, Fahrten-
Historie und Newsletter im internen Bereich der Webseite zur Verfügung.

## Was ist in diesem Ordner?

| Datei                          | Zweck                                                                                     |
|--------------------------------|-------------------------------------------------------------------------------------------|
| `fahrtenbuch_statistik.php`    | Persönliche Statistik + Errungenschaften (Badges) eingeloggter Mitglieder                |
| `fahrtenbuch_fahrten.php`      | Eigene Fahrtenhistorie, filterbar nach Paddeljahr                                          |
| `newsletter.php`               | Vereinsinterner Newsletter mit Archiv im Mitgliederbereich                                 |

Beide Fahrtenbuch-Module greifen über die Datei
[`../lib/fahrtenbuch_db.php`](../lib/fahrtenbuch_db.php) live auf die
Fahrtenbuch-Datenbank zu — kein Datenduplikat, keine Synchronisation.

## Installation

REDAXO-Module legt man im Backend an:

1. Im REDAXO-Backend → **Module** → **Neu**.
2. Modulname vergeben (z.B. *„Fahrtenbuch · Statistik"*).
3. Den **Eingabe-Bereich** leer lassen (oder eine kleine Beschreibung
   für Redakteure).
4. Den Inhalt der entsprechenden Datei aus diesem Ordner in den
   **Ausgabe-Bereich** kopieren.
5. Speichern.
6. Modul einer Vorlage zuordnen (z.B. „interner Bereich").
7. Auf einer Seite im Mitgliederbereich das Modul einbinden.

## Voraussetzungen

- REDAXO 5.12+ mit aktivem **YCom-Addon** (Mitgliederlogin)
- Aktives **fahrtenbuch_auth**-Addon (siehe Hauptverzeichnis des Repos)
- Konfigurierter Zugang zur Fahrtenbuch-Datenbank in
  `lib/fahrtenbuch_db.php` (Hostname, Datenbank, User, Passwort)

## Anpassung an euren Verein

Vereinsname, Vereinslogo, Farbschema etc. sind nicht in den Modulen
hartcodiert — die Module nutzen das CSS und Layout eurer Webseite. Wenn
ihr ein eigenes Design habt, ergänzen die Module sich nahtlos ein. Wer
einzelne Texte ändern möchte (Überschriften, Beschriftungen), passt das
PHP einfach direkt an — REDAXO-Module sind reine Vorlagen.

## Datenschutz

Die Module zeigen Daten ausschließlich an eingeloggte Mitglieder. Wer
das Flag `hide_statistics` für sein Mitglied gesetzt hat, taucht in der
öffentlichen Rangliste als *„Versteckter Paddler"* auf, sieht die eigene
Bilanz aber selbst weiterhin uneingeschränkt.

## Lizenz

AGPL-3.0 (gleiche Lizenz wie das Hauptprojekt).
