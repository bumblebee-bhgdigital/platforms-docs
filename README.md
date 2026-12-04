# Platform Dokumente

Dieses Modul dient als **Template und Startpunkt** für neue Module in der Platform.

## 📋 Übersicht

Dieses Template zeigt die **minimale Struktur** eines Platform-Moduls:
- ✅ Service Provider mit Modul-Registrierung
- ✅ Config-Datei mit Navigation und Sidebar
- ✅ Route (Dashboard)
- ✅ Livewire Components (Dashboard, Sidebar)
- ✅ Leeres, aber funktionsfähiges Dashboard mit beiden innenliegenden Sidebars (links & rechts)
- ✅ **nx-Design-System** (Notion-Look) — Referenz-Setup für neue Module (siehe `DESIGN.md`)
- ✅ Vollständige Dokumentation für LLMs

> **Design:** Dieses Modul ist das **Referenz-/Beispielmodul für nx**. Rahmen bleiben `x-ui-*`
> (bereits auf nx-Tokens), aller Inhalt baut mit `x-nx-*` + `var(--nx-*)`. Details in
> [`DESIGN.md`](DESIGN.md) · Kanon: `platform/ui-tailwind/docs/nx-design-system.md`.

Das Dashboard startet **leer** (Platzhalter-Content), damit ein neues Modul
sauber bei null beginnt — die Page-Shell inkl. auf-/zuklappbarer Sidebars ist
aber bereits verdrahtet.

## 🚀 Schnellstart

### 1. Modul kopieren und umbenennen

```bash
# Kopiere das Template-Modul
cp -r platform/modules/docs platform/modules/dein-modul-name

# Gehe in das neue Modul
cd platform/modules/dein-modul-name
```

### 2. Dateien umbenennen und anpassen

**WICHTIG:** Ersetze in ALLEN Dateien:
- `Docs` → `DeinModulName` (Namespace)
- `docs` → `dein-modul-name` (Verzeichnisname, Route-Prefix)
- `docs` → `dein_modul_name` (Config-Key, Tabellennamen)

**Dateien die angepasst werden müssen:**
- `composer.json` - Name, Namespace, Provider
- `config/docs.php` → `config/dein-modul-name.php`
- `src/DocsServiceProvider.php` → `src/DeinModulNameServiceProvider.php`
- Alle PHP-Dateien: Namespace ändern
- Alle Blade-Dateien: `docs::` → `dein-modul-name::`
- Routes: `docs` → `dein-modul-name`

### 3. Composer registrieren

Füge das Modul zur Hauptanwendung hinzu:

**In `composer.json` der Hauptanwendung:**
```json
{
  "require": {
    "martin3r/platform-dein-modul-name": "dev-main"
  },
  "repositories": [
    {
      "type": "path",
      "url": "../platform/modules/dein-modul-name"
    }
  ]
}
```

Dann:
```bash
composer update
```

### 4. Config publizieren (optional)

```bash
php artisan vendor:publish --tag=config --provider="Platform\DeinModulName\DeinModulNameServiceProvider"
```

## 📁 Struktur

```
docs/
├── composer.json              # Package-Definition
├── config/
│   └── docs.php    # Modul-Konfiguration
├── database/
│   └── migrations/            # Migrationen (optional)
├── resources/
│   └── views/
│       └── livewire/
│           ├── dashboard.blade.php    # Dashboard-View (leer, mit beiden Sidebars)
│           ├── showcase.blade.php     # nx-Showcase (alle x-nx-* Komponenten live)
│           └── sidebar.blade.php      # Sidebar-View
├── routes/
│   └── web.php                # Web-Routes
├── src/
│   ├── DocsServiceProvider.php  # Service Provider
│   └── Livewire/
│       ├── Dashboard.php       # Dashboard Component
│       ├── Showcase.php        # nx-Komponenten-Showcase (Design-Referenz)
│       └── Sidebar.php        # Sidebar Component
├── DESIGN.md                   # nx-Design-Brief (verbindlich für den Content)
├── LLM_GUIDE.md                # Patterns & Komponenten für LLMs
└── README.md                   # Diese Datei
```

## 🔧 Wichtige Komponenten

### Service Provider

Der `DocsServiceProvider` ist das Herzstück des Moduls:

1. **register()**: Config wird hier geladen (Laravel Best Practice)
2. **boot()**: 
   - Modul wird bei PlatformCore registriert
   - Routes werden geladen (nur wenn Modul aktiv)
   - Views und Livewire-Komponenten werden registriert

### Config-Datei

Die Config (`config/docs.php`) definiert:
- **routing**: Route-Modus (path/subdomain) und Prefix
- **navigation**: Hauptnavigation (Icon, Route, Order)
- **sidebar**: Sidebar-Struktur für das Modul

### Routes

- `/docs` → Dashboard
- `/docs/showcase` → nx-Showcase (lebendes Verzeichnis aller `x-nx-*` Komponenten)

### Livewire Components

- **Dashboard**: Hauptübersicht (leer, mit linker & rechter Sidebar)
- **Showcase**: Lebendes Verzeichnis aller `x-nx-*` Komponenten (Design-Referenz)
- **Sidebar**: Modul-spezifische Sidebar

## 📝 Anpassungen für dein Modul

### 1. Models hinzufügen

Erstelle Models in `src/Models/`:
```php
<?php
namespace Platform\DeinModulName\Models;

use Illuminate\Database\Eloquent\Model;
use Platform\ActivityLog\Traits\LogsActivity;

class DeinModulNameEntity extends Model
{
    use LogsActivity;
    
    protected $table = 'dein_modul_name_entities';
    // ...
}
```

### 2. Migrationen erstellen

```bash
php artisan make:migration create_dein_modul_name_entities_table
```

### 3. Livewire Components erweitern

Füge neue Components in `src/Livewire/` hinzu:
- Index-Views für Listen
- Create/Edit Modals
- Show-Views für Details

### 4. Routes erweitern

In `routes/web.php`:
```php
Route::get('/entities', Entity\Index::class)->name('dein-modul-name.entities.index');
```

## 🎯 Best Practices

1. **nx-Design-System**: Inhalt mit `x-nx-*` + `var(--nx-*)` bauen, Rahmen mit `x-ui-page*`.
   Keine `var(--ui-*)`/ENV-Farben, keine Gradients/Schatten (siehe `DESIGN.md`)
2. **Immer Team-basiert**: Nutze `$user->currentTeam->id` für Team-Filterung
3. **Activity Logging**: Nutze `LogsActivity` Trait für Models
4. **UUIDs**: Verwende UUIDs für alle Models (UuidV7)
5. **Policies**: Erstelle Policies für Authorization
6. **Sidebars**: Beide Sidebars (links & rechts) in allen Views
7. **Modals**: `x-nx-modal`, immer innerhalb von `<x-ui-page>` platzieren

## 🤖 Für LLMs

Dieses Template ist so strukturiert, dass LLMs es verstehen können:

- **Klare Namenskonventionen**: Alles folgt dem Muster `{modul-name}`
- **Ausführliche Kommentare**: Alle wichtigen Stellen sind dokumentiert
- **Konsistente Struktur**: Gleiche Struktur wie andere Module (HCM, Planner)
- **Beispiel**: Das leere Dashboard zeigt die Page-Shell mit beiden Sidebars

**Wichtige Patterns:**
- Service Provider Pattern (wie in HCM/Planner)
- Livewire Component Pattern
- Route Registration Pattern
- Sidebar Pattern (links & rechts)

## 📚 Weitere Ressourcen

- Siehe `platform/modules/hcm` für komplexere Beispiele
- Siehe `platform/modules/planner` für Modals und erweiterte Features
- Siehe `platform/core/src/PlatformCore.php` für Modul-Registrierung

## ✅ Checkliste für neues Modul

- [ ] Modul kopiert und umbenannt
- [ ] Alle Namespaces angepasst
- [ ] Composer.json angepasst
- [ ] Config-Datei angepasst
- [ ] Routes angepasst
- [ ] Service Provider angepasst
- [ ] Views angepasst
- [ ] In Hauptanwendung registriert
- [ ] `composer dump-autoload` ausgeführt
- [ ] Config publiziert (optional)
- [ ] Getestet

## 🐛 Troubleshooting

**Routen funktionieren nicht:**
- Config publiziert? → `php artisan vendor:publish --tag=config`
- Config-Cache geleert? → `php artisan config:clear`
- Route-Cache geleert? → `php artisan route:clear`

**Modul erscheint nicht in Navigation:**
- Modul in Datenbank registriert? → Prüfe `modules` Tabelle
- Config korrekt? → Prüfe `config/dein-modul-name.php`

**Livewire Components nicht gefunden:**
- Service Provider registriert? → Prüfe `composer.json`
- `composer dump-autoload` ausgeführt?

## MCP-Tools (Präfix = Modul-Key `docs`)

Anleitung für Agenten: `docs.guide.GET` (optional `topic`). Alle Tools akzeptieren `team_id` (Default: aktuelles Team) und adressieren Dokumente über `document_id` (ID oder UUID).

| Tool | Zweck |
|------|-------|
| `docs.documents.GET` | Liste / ganzes Dokument mit Block-IDs, Version, offenen Platzhaltern |
| `docs.documents.POST` | Anlegen (Gerüst mit Platzhaltern oder Markdown-Import) |
| `docs.documents.PUT` | Titel und Status ändern |
| `docs.documents.DELETE` | Soft-Delete; `docs.documents.restore.POST` stellt wieder her |
| `docs.documents.duplicate.POST` | Kopie als Entwurf (neue block_ids) |
| `docs.documents.batch.POST` | Atomare Blockoperationen mit `if_version` |
| `docs.documents.export.GET` | Export (markdown, pdf, docx; Binärformate als `content_base64`) |
| `docs.versions.GET` | Versionen mit Diff zum aktuellen Stand; `version_id` = Schnappschuss |
| `docs.versions.POST` | Benannte Version festhalten (bleibt dauerhaft) |
| `docs.versions.restore.POST` | Wiederherstellen (umkehrbar, block_ids stabil) |
| `docs.links.GET` / `.POST` / `.DELETE` | Dokumente an Kontexte hängen (Morph-Alias + ID, Rolle); am Objekt abfragbar |
| `docs.comments.GET` / `.POST` / `.PUT` / `.DELETE` | Kommentar-Threads (Dokument/Block/Textstelle), Antworten, erledigen; `batch.POST` mit `comment_id` verweist auf die Änderung |
| Datenblöcke (`type` in `batch.POST`/Dokument-Inhalt) | `table` (Markdown-Tabelle), `chart` (JSON: kind bar\|line, labels, series), `date`, `mention` (user\|agent, Benachrichtigung bei Personen), `reference` (Morph-Alias + ID, Live-Titel) |
| `docs.preview.GET` | Prüfung: Probleme je Block, Gliederung, Kennzahlen |

## Datenmodell

- `docs_documents`: Dokument (uuid, team_id, title, status draft|done|archived, version – steigt mit jeder Änderung, Soft-Delete)
- `docs_blocks`: geordnete Blöcke (block_id = stabile ULID, type heading|paragraph|list|code|quote|divider|table|pending, content als Markdown-Text, position)
- `docs_document_versions`: Schnappschüsse (kind auto|manual|before_restore, label)
- `docs_document_links`: Verknüpfung Dokument ↔ Kontext (Morph-Alias linkable_type + linkable_id, role)
- `docs_comments`: Threads am Dokument/Block (parent_id für Antworten, anchor_text, resolved_at)

Arbeitsweise für Agenten: Gerüst anlegen (`docs.documents.POST` mit `placeholders`), mit `docs.documents.GET` Block-IDs und Version lesen, per `docs.documents.batch.POST` mit `if_version` füllen, mit `docs.links.POST` an den Kontext hängen, mit `docs.documents.export.GET` exportieren (aktuell Markdown; PDF/Word folgen mit #1092). Bei fehlenden oder falschen Parametern antworten die Tools mit `VALIDATION_ERROR` und dem erwarteten Schema.

## Tests

`tests/run-in-app.sh tests/Feature/<Test>.php` führt Feature-Tests in der Verifikations-App `/app` aus (sqlite `:memory:`, nie die Live-DB).
