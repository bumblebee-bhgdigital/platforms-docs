<?php

/**
 * Dokumente Configuration
 * 
 * Diese Config-Datei definiert die Konfiguration für das Modul.
 * 
 * WICHTIG FÜR LLMs:
 * - Ersetze "docs" durch deinen Modul-Namen
 * - Ersetze "Docs" durch deinen Modul-Namen (PascalCase)
 * - Alle Routes müssen mit dem Modul-Prefix beginnen
 * 
 * @see Platform\Core\PlatformCore::registerModule() für Details zur Modul-Registrierung
 */

return [
    /**
     * Routing-Konfiguration
     * 
     * 'mode': 'path' = /docs/... (Standard)
     *         'subdomain' = docs.domain.com/... (Alternative)
     * 'prefix': URL-Präfix für alle Routes
     */
    'routing' => [
        'mode' => env('DOCS_MODE', 'path'),
        'prefix' => 'docs',
    ],
    
    /**
     * Guard für Authentication
     * Standard: 'web'
     */
    'guard' => 'web',

    /**
     * Navigation-Konfiguration
     * 
     * Definiert, wie das Modul in der Hauptnavigation erscheint.
     * 'route': Route-Name für den Link
     * 'icon': Heroicon-Name (ohne heroicon-o- Präfix)
     * 'order': Sortier-Reihenfolge (niedrigere Zahlen = weiter oben)
     */
    'navigation' => [
        'route' => 'docs.dashboard',
        'icon'  => 'heroicon-o-cube',
        'order' => 100, // Hohe Zahl = weiter unten in der Navigation
    ],

    /**
     * Sidebar-Konfiguration
     * 
     * Definiert die Sidebar-Struktur für das Modul.
     * 
     * Struktur:
     * - 'group': Gruppenname (optional)
     * - 'items': Array von Sidebar-Items
     *   - 'label': Anzeige-Text
     *   - 'route': Route-Name
     *   - 'icon': Heroicon-Name
     * 
     * Alternative: 'dynamic' für dynamische Listen (z.B. aus Datenbank)
     *   - 'model': Model-Klasse
     *   - 'team_based': true/false (nach Team filtern)
     *   - 'order_by': Sortier-Feld
     *   - 'route': Basis-Route (wird mit ID erweitert)
     *   - 'icon': Icon für alle Items
     *   - 'label_key': Feldname für Label
     */
    'sidebar' => [
        [
            'group' => 'Allgemein',
            'items' => [
                [
                    'label' => 'Dashboard',
                    'route' => 'docs.dashboard',
                    'icon'  => 'heroicon-o-home',
                ],
                [
                    'label' => 'nx-Showcase',
                    'route' => 'docs.showcase',
                    'icon'  => 'heroicon-o-swatch',
                ],
            ],
        ],
    ],

    /**
     * Versionen (siehe Services/VersionService)
     * session_minutes: 0 = jede Änderung sichert den Vorgängerstand; >0 = nur zu Beginn einer Änderungsrunde.
     * keep_auto: so viele automatische Versionen je Dokument bleiben; benannte Versionen werden nie ausgedünnt.
     */
    'versions' => [
        'session_minutes' => 0,
        'auto_minutes' => 15,
        'keep_auto' => 100,
    ],

    /**
     * Export (siehe Services/DocumentExporter)
     * logo: Pfad zum Logo für den PDF-Kopf (Default: public/logo.png); footer: Text der Fußzeile.
     */
    'export' => [
        'logo' => null,
        'footer' => env('DOCS_EXPORT_FOOTER', 'BHG Digital'),
    ],
];
