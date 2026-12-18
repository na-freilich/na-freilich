# NfBlog – Architektur & verbindliche Schnittstellen

Shopware-6.7-Blog-Plugin der na freilich GmbH. Eigenständige Implementierung.
Diese Datei ist der Vertrag zwischen PHP-Kern, Administration und Storefront:
Namen, Felder, Routen und Config-Keys hier gelten exakt so.

- Plugin-Name: `NfBlog`, Namespace `NaFreilich\Blog\`, Composer `na-freilich/nf-blog`
- Technischer Name Storefront/Admin-Bundle: `nf-blog`
- Shopware: `>=6.7.3 <6.8.0`, PHP >= 8.2

## 1. Datenmodell (DAL)

Alle Entities `ApiAware`. Spalten in snake_case, Properties in camelCase.

### nf_blog_post  (`PostEntity`)
| Property | Typ | Hinweis |
|---|---|---|
| id | Id | |
| active | bool | default true |
| publishedAt | DateTime, required | Anzeige-/Sortierdatum |
| visibleFrom | DateTime? | Zeitsteuerung Start |
| visibleUntil | DateTime? | Zeitsteuerung Ende |
| sticky | bool | oben anpinnen |
| noIndex | bool | robots noindex + raus aus Sitemap/Feed |
| canonicalUrl | string? | |
| coverMediaId / cover | media | Hauptbild |
| teaserMediaId / teaserMedia | media | Vorschaubild Listing (Fallback cover) |
| mainCategoryId / mainCategory | nf_blog_category | steuert Sichtbarkeit (Saleschannel/Kundengruppe/Login) |
| categories | M:N nf_blog_category via nf_blog_post_category | weitere Kategorien |
| authorId / author | nf_blog_author | |
| productAssignmentType | string `manual` \| `stream` | default `manual` |
| productStreamId / productStream | product_stream | |
| products | M:N product via nf_blog_post_product | |
| tags | M:N tag via nf_blog_post_tag | |
| sections | 1:N nf_blog_post_section | Zusatz-Abschnitte, Sortierung `position` |
| gallery | 1:N nf_blog_post_media | Galerie, Sortierung `position` |
| title* (required), slug* (required), teaser*, content* (HTML), extraContent* (HTML), metaTitle*, metaDescription*, customFields* | translated | |

### nf_blog_category (`CategoryEntity`)
id, position (int), salesChannelId (→ sales_channel, null = alle), customerGroupId (→ customer_group, null = alle),
onlyLoggedIn (bool), inFeed (bool, default true), cmsPageId (Id, Override Detail-Layout),
navigationCategoryId (Id, Breadcrumb-Kategorie), translated: name* (required), description* (HTML), customFields*.

### nf_blog_author (`AuthorEntity`)
id, avatarMediaId / avatar (media), translated: name* (required), jobTitle*, bio* (HTML), websiteUrl*, customFields*.

### nf_blog_post_section (`SectionEntity`)
id, postId, position (int), mediaId / media, translated: title*, content* (HTML).

### nf_blog_post_media (`PostMediaEntity`)
id, postId, mediaId / media, position (int). Bildunterschrift = media.translated.title bzw. alt.

### Erweiterung
- `product.nfBlogPosts` (M:N → nf_blog_post)

## 2. Sichtbarkeitsregeln (Storefront & Store-API)
Ein Beitrag ist sichtbar, wenn:
1. `active = true`
2. `visibleFrom` leer oder <= jetzt, `visibleUntil` leer oder >= jetzt
3. Hauptkategorie leer ODER (Kategorie.salesChannelId leer/aktueller Kanal) UND (Kategorie.customerGroupId leer/aktuelle Gruppe) UND (nicht onlyLoggedIn ODER Kunde eingeloggt)

Standard-Sortierung: sticky DESC, publishedAt DESC, title ASC.

## 3. Routen
| Name | Pfad | Zweck |
|---|---|---|
| `frontend.nf_blog.post` | GET `/nf-blog/post/{postId}` | Detailseite (SEO-URL Standard: `blog/{{ post.translated.slug }}`) |
| `frontend.nf_blog.feed` | GET `/nf-blog/feed.xml` | RSS 2.0 |
| `store-api.nf-blog.posts` | GET/POST `/store-api/nf-blog/posts` | Listing (Criteria) |
| `store-api.nf-blog.post` | GET/POST `/store-api/nf-blog/post/{postId}` | Einzelbeitrag inkl. Produkte |

Storefront-Links immer: `seoUrl('frontend.nf_blog.post', { postId: post.id })`.

## 4. Plugin-Konfiguration (`NfBlog.config.<key>`)
| Key | Typ | Default |
|---|---|---|
| detailCmsPageId | cms_page id | leer = Standard-Template |
| breadcrumbCategoryId | category id | leer |
| detailLayout | `hero` \| `boxed` \| `split` \| `editorial` | `hero` |
| showMeta | bool | true |
| showReadingTime | bool | true |
| showTags | bool | true |
| showAuthor | bool | true |
| showShare | bool | true |
| showRelated | bool | true |
| relatedLimit | int | 3 |
| showOnProductPage | bool | true |
| includeInSearch | bool | true |
| searchLimit | int | 6 |
| feedEnabled | bool | true |
| feedLimit | int | 30 |
| excludeFromSitemap | bool | false |

Twig: `config('NfBlog.config.showMeta')`.

## 5. Seiten & Template-Variablen

### Detailseite
Controller rendert `@NfBlog/storefront/page/nf-blog/detail.html.twig` mit `page` (`BlogPostPage`):
- `page.post` – PostEntity, Assoziationen geladen: cover, teaserMedia, mainCategory, categories, author.avatar, tags, sections.media (sortiert), gallery.media (sortiert), products (SalesChannelProductCollection, sichtbar im Kanal, inkl. cover)
- `page.cmsPage` – CmsPageEntity|null (wenn Layout gesetzt: CMS rendern, sonst Standard-Layout gemäß `detailLayout`)
- `page.navigationCategory` – Shopware-CategoryEntity|null (Breadcrumb)
- `page.relatedPosts` – PostCollection (nur wenn showRelated)
- `page.metaInformation` – bereits gesetzt (Titel, Description, robots, author)

Template-Blöcke, die überschrieben werden (aus `@Storefront/storefront/layout/meta.html.twig`, 6.7):
`layout_head_canonical`, `layout_head_meta_tags_opengraph`, `layout_head_meta_tags_schema_webpage` (JSON-LD `BlogPosting`).

### RSS
`@NfBlog/storefront/page/nf-blog/feed.xml.twig` mit `posts` (PostCollection, Assoziationen cover, mainCategory, author). Content-Type `application/rss+xml; charset=utf-8`.

### Produktdetailseite
`page.extensions.nfBlogPosts` – PostCollection (sichtbare Beiträge des Produkts bzw. Elternprodukts), nur wenn `showOnProductPage`.
Darstellung als zusätzlicher Tab im Produkt-Tab-Bereich.

### Suche
- Suchseite: `page.extensions.nfBlogSearch` – `EntitySearchResult` von Posts (wenn `includeInSearch`)
- Suggest: `page.extensions.nfBlogSuggest` – `EntitySearchResult` (max. 3)

## 6. CMS

### Blöcke (Kategorie `nf-blog`, Fallback `commerce`)
- `nf-blog-listing` – ein Slot `content` mit Element `nf-blog-listing`
- `nf-blog-post-part` – ein Slot `content` mit Element `nf-blog-post-part`

### Element `nf-blog-listing` – Config (alle `source: static`)
| Key | Werte | Default |
|---|---|---|
| layout | `grid` \| `news` \| `magazine` \| `list` \| `slider` \| `custom` | `grid` |
| customTemplate | Twig-Pfad (z. B. `@MeinTheme/storefront/nf-blog/card.html.twig`), bekommt `post`, `element` | `''` |
| columns | 2 \| 3 \| 4 | 3 |
| limit | int, 0 = alle | 9 |
| pagination | bool | true |
| sorting | `newest` \| `oldest` \| `title` | `newest` |
| categoryId | nf_blog_category id \| null | null |
| authorId | nf_blog_author id \| null | null |
| tagIds | array \| null | null |
| postIds | array \| null (manuelle Auswahl, Reihenfolge wird beibehalten) | null |
| filterCategories | bool | true |
| filterTags | bool | false |
| filterAuthors | bool | false |
| imageDisplay | `cover` \| `contain` \| `none` | `cover` |
| headingLevel | `h2`..`h6` | `h3` |
| showTeaser | bool | true |
| showMeta | bool | true |

`element.data` = `ListingStruct`:
- `posts` – EntitySearchResult<PostEntity>
- `currentPage`, `totalPages`, `total` (int)
- `categories`, `tags`, `authors` – Collections der verfügbaren Filterwerte (leer, wenn Filter aus)
- `activeCategoryIds`, `activeTagIds`, `activeAuthorIds` – string[]
- `pageParam` – Name des Query-Parameters für die Seite (`nfb-p`)

Query-Parameter (GET, kein JS nötig): `nfb-p` (Seite), `nfb-c` (Kategorie-IDs, `|`-getrennt), `nfb-t` (Tag-IDs), `nfb-a` (Autor-IDs).
Seite außerhalb des Bereichs → 404.

### Element `nf-blog-post-part` – Config
| Key | Werte | Default |
|---|---|---|
| part | `title` \| `teaser` \| `image` \| `meta` \| `content` \| `extraContent` \| `sections` \| `gallery` \| `products` \| `author` \| `share` \| `tags` \| `related` | `title` |
| headingLevel | `h1`..`h6` | `h1` |
| imageSource | `cover` \| `teaser` | `cover` |
| imageDisplay | `cover` \| `contain` \| `natural` | `cover` |
| imageMinHeight | int px | 360 |
| metaShowDate / metaShowAuthor / metaShowCategories / metaShowTags / metaShowReadingTime | bool | true |
| authorShowAvatar / authorShowBio | bool | true |
| productBoxLayout | `standard` \| `image` \| `minimal` | `standard` |
| productDisplayMode | `standard` \| `cover` \| `contain` | `standard` |
| productMinWidth | int px | 260 |
| galleryColumns | 2..6 | 4 |
| galleryShowCaptions | bool | true |
| relatedLimit | int | 3 |

`element.data` = `PostPartStruct`: `post` (PostEntity|null, im Admin-Editor null), `related` (PostCollection, nur bei part=related).

## 7. Admin
- Modul `nf-blog` unter „Inhalte“ mit Routen `nf.blog.post.list|detail|create`, `nf.blog.category.list|detail|create`, `nf.blog.author.list|detail|create`
- ACL: Standard-Rollen (viewer/editor/creator/deleter) für `nf_blog_post`, `nf_blog_category`, `nf_blog_author` (+ Mapping-/Aggregat-Entities)
- Zusatzfelder für `nf_blog_post`, `nf_blog_category`, `nf_blog_author`

## 8. Medien
Eigener Standard-Medienordner „Blog“ (Entity `nf_blog_post`). Unbenutzte-Medien-Bereinigung respektiert alle Blog-Medien.

## 9. Snippets
- Storefront: Präfix `nfBlog.` in `src/Resources/snippet/nf-blog.{de-DE,en-GB}.json`
- Admin: Präfix `nf-blog.` (Modul) und `sw-cms.elements.nf-blog-*` / `sw-cms.blocks.nf-blog-*`

## 10. Datenmigration (Import aus anderen Blog-Plugins)
Code unter `src/DataMigration/`, Admin-Tab „Migration“ (Route `nf.blog.migration.list`, Rolle `nf_blog.creator`), CLI `nf-blog:migrate`.

### Quellen
Eine Quelle implementiert `DataMigration\Source\MigrationSourceInterface` und wird mit dem Tag `nf_blog.migration_source` registriert.
Sie liest und konvertiert nur: je Art (`category`, `author`, `post`) liefert sie `SourceRecord`s im DAL-Schreibformat.
Schreiben, ID-Zuordnung, Verlauf und Fehlerbehandlung übernimmt `MigrationService`. Admin und API kennen keine einzelne Quelle,
Name, Verfügbarkeit und Optionen kommen aus der Quelle.

| Quelle | Key | Liest |
|---|---|---|
| NetzpBlog6 | `netzp_blog6` | Tabellen `s_plugin_netzp_blog*` direkt (Plugin darf deaktiviert sein), IDs bleiben erhalten |

Optionen: `overwrite` (immer vorhanden, Standard aus) plus die der Quelle, bei NetzpBlog6 `seoUrls`, `customFieldSets` und `cmsElements` (Standard an).

### Tabellen
- `nf_blog_migration_run` – Verlauf: `source`, `source_version`, `status` (`running` \| `success` \| `partial` \| `failed`), `options`, `result` (Zähler je Art: total/imported/updated/skipped/failed), `warnings`, `user_id` (leer = CLI), `started_at`, `finished_at`
- `nf_blog_migration_mapping` – Zuordnung: `source`, `entity`, `source_id` → `target_id`, `run_id`. „Importiert“ heißt: Zuordnung vorhanden und Zieldatensatz existiert noch.

### Ablauf eines Imports
1. Kategorien, Autoren, Beiträge in dieser Reihenfolge; vorhandene Datensätze werden übersprungen (mit `overwrite` überschrieben, Abschnitte/Galerie/Zuordnungen des Beitrags werden dabei ersetzt).
2. Ein fehlerhafter Datensatz bricht den Import nicht ab, er steht als Fehler in den Hinweisen des Laufs (Status `partial`).
3. `finalize()` der Quelle: NetzpBlog6 weist Zusatzfeld-Sets zu, übernimmt das SEO-URL-Template, hängt die bestehenden SEO-URLs (inkl. Weiterleitungen) auf `frontend.nf_blog.post` um und stellt Erlebniswelt-Slots `netzp-blog6` / `netzp-blog6-detail` auf `nf-blog-listing` / `nf-blog-post-part` um.
4. Beiträge ohne übernommene SEO-URL bekommen eine aus dem Template.

### API (Scope `api`)
| Route | Zweck | Recht |
|---|---|---|
| GET `/api/_action/nf-blog/migration/sources` | Quellen mit letztem Lauf, letzte 10 Läufe | `nf_blog_post:read` |
| POST `/api/_action/nf-blog/migration/{source}/analyze` | Vergleich Quelle/Blog, ändert nichts | `nf_blog_post:read` |
| POST `/api/_action/nf-blog/migration/{source}/run` | Import, Body `{ "options": { ... } }`, liefert den Lauf | `nf_blog_post:create`, `nf_blog_category:create`, `nf_blog_author:create` |

Hinweise haben einen `code`; die Admin übersetzt ihn über `nf-blog.migration.messages.<code>`, `message` ist der englische Fallback.
