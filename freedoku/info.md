# 🚀 Über dieses Wiki: Micro-Enterprise Architektur

Dieses System ist eine **High-Performance "Flat-File" Lösung** für technische Dokumentation. Es verzichtet bewusst auf komplexe Datenbanken zugunsten von Geschwindigkeit, Sicherheit und Portabilität.

### Die Highlights

* **Zero-Database:** Keine MySQL-Datenbank nötig. Der Speicher ist eine lokale JSON-Datei. Wartungsfrei und extrem robust.
* **Backup & Restore:** Der gesamte Ordner ist das Backup. Umzug auf einen neuen Server funktioniert per `Copy & Paste` in Sekunden.
* **Kein Vendor Lock-in:** Alle Inhalte sind reines **Markdown**. Die Daten gehören dir und sind auch ohne dieses Tool lesbar.
* **Mandantenfähig:** Code und Daten sind getrennt. Für ein neues Kunden-Wiki einfach den Ordner kopieren und die `config.php` anpassen.
* **Performance:** Seitenaufbau im Millisekunden-Bereich, da PHP die Daten direkt im Arbeitsspeicher verarbeitet.

---

**Tech Stack:** PHP 8.x • HTML5/CSS3 (App-Layout) • JSON (Storage) • EasyMDE (Editor) • PrismJS (Highlighting)

---

## Drittbibliotheken & Lizenzen

Alle eingebundenen Bibliotheken werden **lokal gehostet** (keine CDN-Abhängigkeit) und stehen unter permissiven Open-Source-Lizenzen:

| Bibliothek | Lizenz |
|---|---|
| EasyMDE | MIT |
| Prism.js (+ Plugins) | MIT |
| KaTeX | MIT |
| GitHub Markdown CSS | MIT |
| Google Fonts (lokal) | Open Font License (OFL) |

**Hinweis zur Veröffentlichung:** Die Original-Lizenz-Header (als `/*!...*/`-Kommentar) in den `.js`- und `.css`-Dateien wurden nicht entfernt. Das Projekt darf gemäß den jeweiligen Lizenzbedingungen öffentlich auf GitHub veröffentlicht werden.
