# na freilich Blog (NfBlog)

Blog- und Magazin-Plugin für **Shopware 6.7**, entwickelt von der na freilich GmbH – [www.na-freilich.de](https://www.na-freilich.de).

## Funktionen

**Inhalte**
- Beiträge mit Titel, URL-Slug, Teaser, Inhalt (HTML), Zusatzinhalt, Titel- und Vorschaubild
- Zusätzliche Abschnitte (Titel, Text, Bild) in frei wählbarer Reihenfolge
- Bildergalerie mit Lightbox (ohne externe Bibliothek)
- Kategorien (Haupt- und Zusatzkategorien), Autoren mit Avatar, Position, Bio und Website, Shopware-Tags
- Zeitsteuerung (sichtbar ab/bis), Aktiv-Schalter, „oben anheften“ (sticky)
- Produkte zuordnen: manuell oder über eine dynamische Produktgruppe (max. 24, nur im Verkaufskanal verfügbare Produkte)
- Zusatzfelder für Beiträge, Kategorien und Autoren, alle Texte übersetzbar

**Sichtbarkeit (je Hauptkategorie)**
- Verkaufskanal, Kundengruppe, „nur für eingeloggte Kunden“, Aufnahme in den RSS-Feed

**Storefront**
- Erlebniswelten-Element **Blog: Beitragsliste** mit den Layouts Raster, News-Karten, Magazin-Karten, Liste, Slider (CSS Scroll-Snap) und eigenem Twig-Template, Vorfilter (Kategorie, Autor, Tags, manuelle Auswahl), Besucherfilter (Kategorie/Tag/Autor als Links, ohne JavaScript), Paginierung
- Erlebniswelten-Element **Blog: Beitragsteil** zum freien Aufbau der Detailseite (Titel, Bild, Meta, Inhalt, Zusatzinhalt, Abschnitte, Galerie, Produkte, Autor, Teilen, weitere Beiträge)
- Eingebaute Detailseite in vier Varianten (Hero, Container, geteilt, Editorial: Text links / Bild rechts), falls kein Erlebniswelt-Layout gewählt ist
- Lesezeit, Teilen-Links ohne Tracking, „Weitere Beiträge“ (gleiche Kategorie oder Tags)
- Tab „Blog“ auf der Produktseite, Blog-Treffer auf der Suchergebnisseite und im Such-Vorschlag

**SEO & Technik**
- SEO-URLs (Standard `blog/{{ post.translated.slug }}`, anpassbar unter Einstellungen › SEO, Route `frontend.nf_blog.post`)
- Meta-Titel/-Beschreibung, Canonical-URL, noindex, Open Graph, JSON-LD `BlogPosting`
- XML-Sitemap, RSS-Feed unter `/nf-blog/feed.xml`
- HTTP-Cache mit eigenem Cache-Tag `nf-blog`; ein Scheduled Task leert ihn, sobald geplante Beiträge sichtbar werden oder ablaufen
- Store-API: `GET|POST /store-api/nf-blog/posts`, `GET|POST /store-api/nf-blog/post/{postId}`
- Admin-Rechte (Betrachter/Bearbeiter/Ersteller/Löscher), eigener Medienordner „Blog“, Schutz der Blog-Bilder bei `media:delete-unused`
- Elasticsearch-Adminsuche (nur wenn das Elasticsearch-Bundle installiert ist)

## Installation

1. Ordner `NfBlog` nach `custom/plugins/` kopieren (oder ZIP über die Administration hochladen).
2. Administration und Storefront bauen – das Plugin liefert die Admin-Quellen ungebaut aus:
   ```bash
   bin/build-administration.sh
   bin/build-storefront.sh
   ```
   Alternativ ohne vollständigen Shop: `shopware-cli extension build custom/plugins/NfBlog`, danach liegt das Admin-Bundle unter `src/Resources/public/administration/`.
3. Plugin installieren und aktivieren:
   ```bash
   bin/console plugin:refresh
   bin/console plugin:install --activate NfBlog
   bin/console cache:clear
   ```
4. Optional bestehende SEO-URLs erzeugen: `bin/console dal:refresh:index --only=nf_blog_post.indexer`

Das Storefront-JavaScript liegt bereits fertig unter `src/Resources/app/storefront/dist/` und funktioniert auch ohne Storefront-Build. Die Styles kommen mit dem Theme-Kompilieren (`bin/console theme:compile`).

## Einrichtung

1. **Inhalte › Blog**: Kategorien und Autoren anlegen, dann Beiträge.
2. **Inhalte › Erlebniswelten**: eine Seite mit dem Block „Blog: Beitragsliste“ anlegen und einer Shop-Kategorie zuweisen.
3. Optional ein Layout für die Detailseite aus Blöcken „Blog: Beitragsteil“ bauen und in der Plugin-Konfiguration (oder je Blog-Kategorie) hinterlegen.
4. Plugin-Konfiguration: Breadcrumb-Kategorie, Anzeigeoptionen, Feed, Sitemap, Suche.

### Eigenes Listing-Template
Layout „Eigenes Template“ wählen und einen Twig-Pfad angeben, z. B. `@MeinTheme/storefront/nf-blog/card.html.twig`. Das Template bekommt `post` und `element` übergeben und wird pro Beitrag eingebunden.

## Migration von NetzpBlog6

Beiträge, Kategorien und Autoren aus NetzpBlog6 (Netzperfekt „Blog Premium“) lassen sich übernehmen, inklusive Abschnitten, Galerie, Produkten, Tags, Zusatzfeldern, SEO-URLs und Erlebniswelt-Elementen (Liste und Beitragsteil).

1. Datenbank sichern: der Import ändert SEO-URLs.
2. **Inhalte › Blog › Migration** öffnen. Der Tab zeigt, was in der Quelle liegt und was bereits importiert ist.
3. **Importieren** klicken. Das Ergebnis mit allen Hinweisen bleibt im Tab sichtbar; **Aktualisieren** prüft, ob es Neues zu importieren gibt.
4. Beiträge im Shop prüfen, danach NetzpBlog6 deaktivieren. Solange es aktiv ist, holt es sich beim Speichern eines Beitrags die SEO-URLs zurück.

Auf der Kommandozeile:

```bash
bin/console nf-blog:migrate                          # Quellen auflisten
bin/console nf-blog:migrate netzp_blog6 --dry-run    # nur anzeigen
bin/console nf-blog:migrate netzp_blog6              # importieren
bin/console nf-blog:migrate netzp_blog6 --with=overwrite --without=seoUrls
```

Nicht übernommen werden Theme-Elemente, die NetzpBlog6 nutzen (z. B. `single-blog`), und die Plugin-Einstellungen von NetzpBlog6.

## Lizenz
Proprietär – © na freilich GmbH
