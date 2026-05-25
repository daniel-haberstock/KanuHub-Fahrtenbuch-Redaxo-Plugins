# news — News-Addon für REDAXO

Schlankes News-Addon für REDAXO 5 mit Bootstrap-Frontend, yrewrite-Slug-URLs,
Status-Workflow, Sticky-News, SEO-Feldern und automatischem Direkt-Link
für News ohne Langtext.

---

## Features

- News mit Titel, News-Datum, geplantem Veröffentlichungsdatum, Vorschau-Text und Langtext (Redactor)
- Mehrere Bilder pro News — das **erste Bild** ist automatisch das Vorschau- und Header-Bild
- Externer Link (öffnet in neuem Tab) und interner Link (REDAXO-Linkpicker)
- Autor wird aus den REDAXO-Backend-Usern gewählt und unter dem Artikel angezeigt
- Status-Workflow: **Entwurf** → **Veröffentlicht** → **Archiviert**
- **Sticky / Pinned**: wichtige News oben in der Übersicht
- **SEO**: Meta-Title, Meta-Description, OpenGraph-Bild, Canonical-Link
- **Slug-URLs** via yrewrite (`/news/sommerfest-2026/`) — Fallback auf `?news_id=`
- Übersicht mit Pagination (Anzahl pro Seite einstellbar)
- Vorschaubild **neben** dem Titel auf der Detailseite, Galerie der weiteren Bilder unter dem Artikel
- **Auto-Switching**: Übersicht und Detail im selben Modul auf demselben Artikel — kein zweiter Artikel nötig
- **Direkt-Link**: News ohne Langtext leitet den „Weiterlesen“-Button automatisch zum konfigurierten Link
- **Custom Button-Label** pro News
- Slug-URLs sind kollisionssicher (automatisches `-2`, `-3`, … bei Doppelung)

---

## Installation

1. Ordner `news/` nach `redaxo/src/addons/` legen
2. Im REDAXO-Backend: **Addons → news → Installieren** und **Aktivieren**
3. **News → Einstellungen** öffnen und konfigurieren (siehe unten)

Bei einem Update einer bereits installierten Version (`1.0.0` → `1.1.0`) wird die Datenbank
automatisch via `update.php` migriert.

---

## Einstellungen

| Setting | Beschreibung | Default |
|---|---|---|
| **Anzahl News pro Seite** | Anzahl Karten in der Übersicht; bestimmt auch die Pagination | `10` |
| **News-Artikel** | REDAXO-Artikel mit dem News-Modul. Übersicht + Detail laufen auf diesem einen Artikel | – |
| **URL-Modus** | `Slug` (z. B. `/news/sommerfest-2026/`) oder `ID` (`?news_id=42`) | `slug` |

Slug-URLs benötigen `yrewrite`. Ist es nicht installiert, fällt das Addon
automatisch auf ID-URLs zurück.

---

## Modul einbauen

Im REDAXO-Backend unter **System → Module** ein neues Modul anlegen:

**Output:**
```php
<?= NewsRenderer::render() ?>
```

**Input** (kann leer/Hinweistext sein):
```html
<p>News-Modul (Übersicht + Detail in einem). Detailseite via Slug-URL oder ?news_id=.</p>
```

Optional im Template-`<head>` für SEO/OpenGraph:
```php
<?= NewsRenderer::renderMetaTags() ?>
```
(gibt nichts aus, wenn keine Detail-Anfrage vorliegt)

Das Modul auf dem in den Einstellungen konfigurierten **News-Artikel** einbauen.
Übersicht und Detail werden automatisch unterschieden — du brauchst nur **einen** Artikel.

---

## Verhalten ohne Langtext

Hat eine News **keinen Langtext**, springt der „Weiterlesen“-Button (und der Titel-Link)
nicht zur Detailseite, sondern direkt zu:

1. **Externer Link** — falls gesetzt → öffnet in neuem Tab (`target="_blank" rel="noopener noreferrer"`),
   Button-Beschriftung: *„Zum Link“* mit External-Link-Icon
2. **Interner Link** — falls gesetzt → springt zum REDAXO-Artikel
3. **Detailseite** — Fallback wenn weder Link noch Langtext vorhanden sind
   (zeigt Vorschau-Text, Bilder, Autor)

So kannst du z. B. Ankündigungen erstellen, die direkt zum eigentlichen Inhalt
verlinken (Artikel auf einer Partner-Site, PDF, anderer REDAXO-Artikel) — ohne
eine inhaltsleere Detailseite dazwischenzuschalten.

### Custom Button-Label

In der Edit-Maske unter **Verweise → Button-Beschriftung** kannst du pro News
einen eigenen Button-Text vergeben (z. B. *„Zur Ausschreibung“*, *„Zum Programm“*).
Leer lassen für die Default-Beschriftung *„Weiterlesen“* bzw. *„Zum Link“*.

---

## URL-Schema

### Slug-Modus (mit yrewrite)

```
/news-artikel/                                  → Übersicht
/news-artikel/?news_page=2                      → Übersicht, Seite 2
/news-artikel/sommerfest-2026/                  → Detail (Slug-Auflösung)
/news-artikel/?news_id=42                       → Detail (ID-Fallback, immer aktiv)
```

**Wie das technisch funktioniert:** Der `boot.php`-Hook hört auf den
yrewrite-Extension-Point `YREWRITE_PREPARE`. Trifft yrewrite eine URL, die zu
keinem Artikel passt, prüft das Addon, ob das letzte URL-Segment einem
News-Slug entspricht, und mappt die Anfrage transparent auf den News-Artikel
mit gesetztem `news_id`-Parameter.

**Slug-Generierung:** Beim Speichern wird der Slug automatisch aus dem Titel
erzeugt (Umlaute werden transliteriert: `ä → ae`, `ö → oe`, `ü → ue`, `ß → ss`).
Du kannst ihn manuell überschreiben. Bei Kollisionen wird automatisch `-2`,
`-3`, … angehängt.

**Achtung:** Slug-Änderungen brechen alte geteilte Links. Der `?news_id=…`-Fallback
bleibt aber stets gültig.

### ID-Modus

```
/news-artikel.html                              → Übersicht
/news-artikel.html?news_id=42                   → Detail
```

Der Slug-Hook ist im ID-Modus deaktiviert. Empfohlen, falls yrewrite nicht
zur Verfügung steht oder Slug-URLs nicht erwünscht sind.

---

## Debug-Helfer

| URL-Parameter | Effekt |
|---|---|
| `?news_debug=1` | Zeigt eine Diagnose-Seite des yrewrite-Hooks (URL-Matching, Slug-Auflösung, Status) |
| `?news_state=1` | Zeigt am Seitenanfang, ob das Modul Liste oder Detail erkennt (`$_GET[news_id]`, `$_REQUEST[news_id]`, aktuelle Artikel-ID, Modus) |

Beide Helfer sind sichtbar — nicht im Live-Betrieb verlinken.

---

## Datenbank

### `rex_news`

| Feld | Typ | Beschreibung |
|---|---|---|
| `id` | INT, AI | Primärschlüssel |
| `title` | VARCHAR(255) | Titel |
| `slug` | VARCHAR(255) | URL-Slug (eindeutig) |
| `news_date` | DATETIME | Anzeige-Datum auf der News |
| `publish_date` | DATETIME | Ab wann sichtbar (Frontend filtert via `<= NOW()`) |
| `preview_text` | TEXT | Kurzfassung für die Übersicht |
| `long_text` | LONGTEXT | Langtext (HTML aus Redactor) |
| `link_external` | VARCHAR(500) | Externe URL |
| `link_internal` | INT | Interne REDAXO-Artikel-ID |
| `images` | TEXT | Komma-separierte Liste von Mediendateinamen — erstes ist das Vorschaubild |
| `author_id` | INT | `rex_user.id` des Autors |
| `status` | ENUM | `draft`, `published`, `archived` |
| `sticky` | TINYINT(1) | Anpinnen (0/1) |
| `button_label` | VARCHAR(100) | Custom Button-Beschriftung (überschreibt Default) |
| `meta_title` | VARCHAR(255) | SEO Meta-Title |
| `meta_description` | VARCHAR(500) | SEO Meta-Description |
| `og_image` | VARCHAR(255) | OpenGraph-Bild (Mediendateiname) |
| `created_at`, `updated_at` | DATETIME | Automatisch |

Index auf `(status, publish_date)` und `slug`.

---

## Public API

### `NewsRenderer`

| Methode | Zweck |
|---|---|
| `render(?int $perPage)` | **Hauptmethode**: Auto-Switch Liste/Detail |
| `renderList(?int $perPage)` | Übersicht mit Pagination (delegiert auf Detail wenn `news_id` gesetzt) |
| `renderDetail()` | Erzwingt Detail-Rendering (liest `news_id` aus dem Request) |
| `renderMetaTags()` | `<meta>`-Tags + Canonical-Link für die Detailseite |

### `News` (Datenmodell)

| Methode | Zweck |
|---|---|
| `get(int $id)` | News laden inkl. Autor-Daten |
| `getBySlug(string $slug)` | News über Slug laden |
| `published(int $page, int $perPage)` | Paginierte Liste der veröffentlichten News |
| `detailUrl(array\|int $news)` | URL der Detailseite (Slug oder ID, je nach Modus) |
| `primaryLink(array $news)` | Liefert URL inkl. `target`/`rel` für Übersicht-Buttons (Direkt-Link bei fehlendem Langtext) |
| `listUrl(int $page = 1)` | URL der Übersichtsseite |
| `newsArticleId()` | Konfigurierte Artikel-ID des News-Artikels |
| `previewImage(array $news)` | Erstes Bild = Vorschaubild |
| `galleryImages(array $news)` | Bilder ab dem zweiten (Galerie unter dem Artikel) |
| `makeSlug(string $title)` | Erzeugt URL-Slug aus Titel |
| `ensureUniqueSlug(string $base, int $excludeId)` | Macht Slug eindeutig (`-2`, `-3`, …) |

---

## Update-Sicherheit gegenüber yrewrite

Das Addon nutzt ausschließlich öffentliche yrewrite-API:

- Extension Point `YREWRITE_PREPARE`
- `rex_yrewrite::getFullUrlByArticleId()`

Beide Aufrufe sind in `try/catch (\Throwable)` gewrappt und werden mit
`method_exists()` geprüft. Bei API-Drift, fehlendem yrewrite oder unerwarteten
Werten greift transparent der `?news_id=`-Fallback — die Site bleibt
funktional.

Dieser Ansatz wurde bewusst gewählt, um künftige yrewrite-Updates zu überleben,
ohne das Addon brechen zu lassen.

---

## Performance

- Backend-Login-Check (`rex_backend_login::createUser()`) ist pro Request
  gecached — wird nur ausgeführt, wenn eine nicht-veröffentlichte News
  abgerufen wird (Vorschau für eingeloggte Backend-User)
- Slug-URL-Präfix wird pro Request gecached — der yrewrite-URL-Lookup
  passiert maximal einmal
- Frontend-CSS wird einmalig inline ausgegeben — keine extra HTTP-Anfrage,
  doppelte Ausgabe wird über statisches Flag verhindert
- Alle Listen-Queries nutzen den Index `(status, publish_date)`

---

## Versionen

- **1.1.0** — `button_label`-Spalte für Custom-Button-Beschriftung
- **1.0.0** — Erstveröffentlichung
