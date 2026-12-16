# na freilich Varianten im Listing (NfVariantenListing)

Shopware-6.7-Plugin der na freilich GmbH – [www.na-freilich.de](https://www.na-freilich.de).
Zeigt Varianten-Optionen direkt in den Produktboxen und erlaubt den Kauf einer Variante ohne Umweg über die Detailseite.

## Funktionen

**Darstellung**
- Optionen in Listing, Suche, Produkt-Slider, Produkt-Box (Erlebniswelten) und Cross-Selling
- Darstellungsarten je Eigenschaft: Bild, Farbe (eckig oder rund), Text, Liste (mit Preis, Streichpreis, Grundpreis) oder Dropdown (optional mit Preis)
- Position in der Box: unter Name/Beschreibung, unter dem Preis oder unter dem Bild
- Anzahl Optionen begrenzbar (global und je Eigenschaft), Rest als „+N“
- Ausverkaufte Optionen kennzeichnen oder (bei nur einer Eigenschaft) ausblenden
- Angezeigte Eigenschaften: alle, keine, erste, zweite, erste + zweite oder ausgewählte – global, je Kategorie und je Produkt
- Produktbild wechselt bei Mouseover auf eine Option; auf Touch-Geräten erster Tipp = Bild, zweiter = Variante
- Optional Lieferzeit in der Box

**Vorauswahl**
- Hauptvariante aus Shopware wird berücksichtigt
- Optional erste Variante vorauswählen, ausverkaufte Vorauswahl vermeiden, Varianten mit hohem Bestand bevorzugen
- Aktive Eigenschaften-Filter und „Auffächern im Listing“ werden respektiert
- Vorauswahl global oder nur in der Suche abschaltbar

**Schnellkauf**
- Optionswechsel lädt die Box für die gewählte Variante neu (Preis, Bild, Lieferbarkeit)
- Warenkorb-Button mit optionaler Mengenauswahl (Mindest-/Maximalmenge und Staffelung)
- „Variante wählen“-Popup, wenn eine Wahl nötig ist (Vaterartikel, ausgeblendete Eigenschaften, „+N“)
- Zweiter Klick auf die gewählte Option öffnet die Detailseite (abschaltbar)
- Optional für Produkte ohne Varianten, optional mit „Details ansehen“-Link
- Je Kategorie und je Produkt an- oder abschaltbar

## Installation

1. ZIP unter *Erweiterungen › Meine Erweiterungen › Erweiterung hochladen* hochladen, installieren und aktivieren
2. Theme kompilieren (passiert beim Aktivieren automatisch, sonst `bin/console theme:compile`)
3. Cache leeren

Es ist **kein JavaScript-Build** nötig: Das Storefront-Script liegt fertig unter
`src/Resources/app/storefront/dist/`, das SCSS übersetzt Shopware beim Theme-Kompilieren.
Einen eigenen Administrationsteil gibt es nicht.

## Einrichtung

- **Plugin-Konfiguration**: alle globalen Einstellungen (Erweiterungen › Meine Erweiterungen › Konfigurieren)
- **Eigenschaften** (Kataloge › Eigenschaften › Zusatzfelder „Varianten im Listing“): Darstellungsart, max. Anzahl Optionen, Preise anzeigen
- **Kategorien** (Kataloge › Kategorien › Zusatzfelder): angezeigte Eigenschaften und Schnellkauf für diese Kategorie
- **Produkte** (Produkt › Spezifikationen › Zusatzfelder): angezeigte Eigenschaften und Schnellkauf für dieses Produkt

Vererbung: Plugin-Konfiguration → Kategorie → Produkt. „Vererbt“ oder leer übernimmt die nächsthöhere Ebene.

## Anpassen

- Alle Templates liegen unter `views/storefront/nf-varianten-listing/` und sind in Twig-Blöcke `nf_vl_*` gegliedert
- JS-Events auf `document`: `nfVariantenListing:beforeLoad`, `:loaded`, `:popupOpen`, `:popupClose`
- `window.NfVariantenListing.switchVariant(box, groupId, optionId)`, `.openPopup(box)`, `.closePopup()`

Technische Details: [ARCHITECTURE.md](ARCHITECTURE.md)
