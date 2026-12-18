# 1.0.3
- Listing: neue Erlebniswelt-Layouts „News-Karten“ (Datum, Kategorie, „Weiterlesen“) und „Magazin-Karten“ (abgerundetes Bild, Button)
- Benötigt Shopware >=6.7.3 <6.8.0

# 1.0.2
- Beitragsseite: neues eingebautes Layout „Editorial“ (Text links, Titelbild rechts)

# 1.0.1
- Migration: Neuer Tab „Migration“ im Blog-Modul übernimmt Beiträge, Kategorien und Autoren aus NetzpBlog6 (Netzperfekt Blog), inklusive Abschnitten, Galerie, Produkten, Tags, Zusatzfeldern und SEO-URLs
- Migration: Erlebniswelt-Listen- und Beitragsteil-Elemente von NetzpBlog6 werden auf die passenden Blog-Elemente umgestellt (Theme-Elemente bleiben unverändert)
- Migration: Der Tab zeigt, was in der Quelle liegt, was bereits importiert ist und das Ergebnis des letzten Imports; „Aktualisieren“ prüft, ob es Neues zu importieren gibt
- Migration: Auch auf der Kommandozeile verfügbar mit `bin/console nf-blog:migrate`

# 1.0.0
- Erste Version: Beiträge, Kategorien, Autoren, Tags, Abschnitte, Galerie, Zeitsteuerung, Produktzuordnung (manuell oder dynamische Produktgruppe), Erlebniswelten-Elemente (Listing und Beitragsteile), SEO-URLs, Sitemap, RSS-Feed, strukturierte Daten, Shop-Suche, Produktseiten-Tab, Store-API
