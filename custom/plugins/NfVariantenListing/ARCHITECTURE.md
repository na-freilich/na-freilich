# NfVariantenListing – Architektur & Schnittstellen

Shopware-6.7-Plugin der na freilich GmbH: zeigt Varianten-Optionen (Farbe, Größe, …) direkt in den
Produktboxen von Listing, Suche, Slidern und Cross-Selling, inkl. Schnellkauf. Eigenständige
Implementierung, funktional angelehnt an „Varianten im Listing“ (Maxia/Cosmoshop), aber ohne
übernommenen Code.

- Plugin-Klasse: `NaFreilich\VariantenListing\NfVariantenListing`, Composer `na-freilich/nf-varianten-listing`
- Technischer Name `NfVariantenListing`, Asset-Name `nf-varianten-listing`
- Shopware `~6.7.0`, PHP >= 8.2
- **Kein Build nötig**: Storefront-JS ist Vanilla-JS (identisch in `src/main.js` und `dist/...`),
  SCSS wird beim normalen `theme:compile` übersetzt. Es gibt keinen Administration-Code; alle
  Einstellungen laufen über `config.xml` und Zusatzfelder.

## 1. Datenfluss

1. **Laden** (`Service\VariantListingLoader::load(products, context, LoadOptions)`)
   - Wird aufgerufen von `Subscriber\ListingSubscriber` bei
     `ProductListingResultEvent` (Kategorie-Listing), `ProductSearchResultEvent` (Suche),
     `CmsPageLoadedEvent` (Produkt-Slider, Produkt-Box, Cross-Selling-Element),
     `ProductPageLoadedEvent` (Cross-Selling ohne Erlebniswelt) und vom AJAX-Controller.
   - Hängt an jedes Produkt die Extension `nfVariantenListing` (`Struct\ProductVariantsStruct`).
     Ein bereits geladenes Produkt wird nicht erneut verarbeitet (`isLoaded()`).
2. **Rendern**: Twig-Overrides der Produktbox binden `nf-varianten-listing/configurator.html.twig`
   an der konfigurierten Position ein; `action.html.twig` ersetzt bei Schnellkauf den Kauf-Button.
3. **Umschalten**: Im Schnellkauf-Modus lädt das JS bei Optionswechsel die Box über
   `GET /nf-varianten-listing/box` neu und ersetzt `.card-body`. Ohne Schnellkauf sind Optionen
   normale Links zur Detailseite der passenden Variante.
4. **Popup** („Variante wählen“ / „+N weitere“): dieselbe Route mit `expanded=1` → alle Gruppen,
   alle Optionen, Schnellkauf aktiv; das JS legt die Box als Overlay über die Original-Box.

## 2. Variantenauflösung (ohne Query pro Option)

`Service\VariantIndexLoader` lädt **eine** SQL-Abfrage für alle Väter einer Seite:
`id, parent_id, option_ids, available, available_stock` aller aktiven Varianten sowie die
`variant_listing_config` der Väter (Hauptvariante, „Vater anzeigen“, Auffächern).
`Service\VariantMatcher` findet daraus in PHP:
- `findAvailable(parent, optionIds)` / `findAny(parent, optionIds)` – Variante, die alle Optionen enthält
- `findClosest(parent, wishedOptionId, optionIds, onlyAvailable)` – lässt andere Optionen weg, bis eine passt

Gruppen/Optionen (Sortierung, Medien, Farben) kommen aus Shopwares
`ProductConfiguratorLoader` (für Väter über eine Klon-Variante ohne Optionen).

## 3. Konfiguration

### Plugin-Konfiguration (`NfVariantenListing.config.<key>`)
| Key | Typ | Default |
|---|---|---|
| active | bool | true |
| displayMode | `none`\|`all`\|`first`\|`second`\|`first_second`\|`selected` | all |
| restrictedProperties | property_group ids | [] |
| position | `below_description`\|`below_price`\|`below_image` | below_description |
| showInSearch | bool | true |
| showInSliders | bool | true (Slider, Produkt-Box, Cross-Selling) |
| showDeliveryInfo | bool | false |
| switchImageOnHover | bool | true |
| switchImageOnTouch | bool | true (erster Tap = Bild, zweiter = Link) |
| maxEntries | int | 4 |
| showGroupNames | bool | true |
| hideSoldOut | bool | false (nur bei 1 Gruppe) |
| markSoldOut | bool | true |
| colorCircles | bool | false |
| listShowReferencePrice | bool | true |
| listShowListPrice | bool | true |
| mediaOptionHeight | css | 42px |
| colorOptionHeight | css | 34px |
| alignCenter | bool | false |
| preselectFirstVariant | bool | false |
| avoidSoldOutPreselection | bool | false |
| preferHighStock | bool | false |
| disablePreselection | bool | false |
| disablePreselectionInSearch | bool | false |
| quickBuyActive | bool | false |
| quickBuyDetailLink | bool | true (2. Klick auf gewählte Option → Detailseite) |
| showQuantitySelection | bool | false |
| showDetailLink | bool | false |
| showDeliveryInfoInPopup | bool | true |
| quickBuyForMainProducts | bool | true |
| buyButtonHeight | css | 44px |
| loadAllEntities | bool | false |

### Zusatzfelder (Präfix `nf_vl_`)
| Set | Entity | Felder |
|---|---|---|
| `nf_vl_property` | property_group | `nf_vl_property_display_type` (inherited/media/text/color/list/dropdown), `nf_vl_property_max_entries` (int), `nf_vl_property_show_prices` (bool) |
| `nf_vl_product` | product | `nf_vl_product_display_mode`, `nf_vl_product_restricted_properties`, `nf_vl_product_quick_buy` (inherited/1/0) |
| `nf_vl_category` | category | `nf_vl_category_display_mode`, `nf_vl_category_restricted_properties`, `nf_vl_category_quick_buy` |

Vererbung: Plugin-Konfiguration < Kategorie (aktuelle `navigationId`) < Produkt. `inherited`/leer = erben.

## 4. Route
| Name | Pfad | Parameter |
|---|---|---|
| `frontend.nf_varianten_listing.box` | GET `/nf-varianten-listing/box` (XHR) | `productId`, `parentId`, `options` (JSON groupId→optionId), `switched` (groupId), `expanded` (0/1), `pinned` (JSON optionIds), `layout`, `displayMode`, `nav` |

## 5. Twig-Variablen
- `context.extensions.nfVariantenListing` → `Struct\ListingConfig` (Plugin-Konfiguration)
- `product.extensions.nfVariantenListing` → `Struct\ProductVariantsStruct`:
  `groups` (PropertyGroupCollection, je Gruppe Extension `nfVariantenListing` = `Struct\GroupDisplayConfig`),
  `mappings[optionId]` (`Struct\OptionMapping`: `variantId`, `combinable`, `variant`, `media`),
  `selection`, `quickBuy`, `expanded`, `partial`, `pinnedOptions`, `hasAvailableVariant`
- Storefront-Events (JS, `document`): `nfVariantenListing:beforeLoad`, `nfVariantenListing:loaded`,
  `nfVariantenListing:popupOpen`, `nfVariantenListing:popupClose`

## 6. Bewusst nicht übernommen
Kompatibilitäts-Weichen für Fremd-Plugins (Acris, Cbax, FinSearch, SwpPriceOnRequest, ThemeWare-Sonderstyles),
Einstellungen pro Erlebniswelten-Element (ersetzt durch Kategorie-Zusatzfelder, kein Admin-Build nötig).
