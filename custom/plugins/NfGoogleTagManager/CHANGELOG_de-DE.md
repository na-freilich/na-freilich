# 1.0.4
- `add_shipping_info` und `add_payment_info` nur noch beim Klick, nicht beim Laden der Bestellübersicht; der Submit wartet auf den dataLayer-Push
- `begin_checkout` einmal pro Warenkorb-Token in sessionStorage: Gäste auf `/checkout/register` (Template `checkout/address`), eingeloggte Kunden auf der Bestellübersicht
- Mengenänderung im Off-Canvas löst `add_to_cart` oder `remove_from_cart` aus, nicht nur `view_cart`

# 1.0.3
- `add_to_cart` feuert auch, wenn ein Theme die Produktkarte oder das Kauf-Formular ersetzt: Marker im Listing, Shopware-`data-product-information`, danach das `view_item`-Payload auf der Produktdetailseite

# 1.0.2
- `select_item` und `remove_from_cart` nutzen Shopware-Standardknoten, ohne Theme-Klassen
- Listen-`item_id` ist die Variante, die die Detailseite öffnet; die Elternnummer steht in `item_group_id`
- GA4-Anleitung und Importdatei `ga4-container.json` in den Plugin-Einstellungen, ohne den Quellcode zu öffnen

# 1.0.1
- Google Tag Manager lädt erst nach dem Statistik-Cookie `nf-gtm-analytics`; die Gruppe wird angelegt, wenn sie leer ist
- `analytics_storage` wird nach der Einwilligung auf granted gesetzt, Werbe-Speicher bleibt denied
- Externes Consent lädt den Container sofort und setzt voraus, dass das externe Tool die Skripte blockiert
- Warenkorbreignisse: `add_to_cart` aus dem Listing, `view_cart` ohne Versandkosten, `remove_from_cart`, `select_item` und Suche
- `begin_checkout` einmal beim Einstieg in den Checkout
- Artikeldaten mit Marke, Kategorie, Variante, Liste, Gutschein und Zugehörigkeit; vier einstellbare Eigenschaftsfelder pro Shop
- Importvorlage und Anleitung für die GA4-Tags im Container, ohne feste Container- oder Property-IDs
