# Winson

## Project idea

A bilingual (Uzbek/Russian, **no English**) public catalog/lead-gen site for
Winson barcode scanners and smart terminals, plus a small self-service CMS so
a non-technical small team (<5 people) can run it without a developer:

- **Public site**: home (hero/about/cta), a real product catalog
  (categories → items, each item with a name, description, technical
  parameters, an image gallery, and automatic "similar items"), and a News/blog
  section (auto-ID and barcode-technology articles). It's informational, not
  transactional — every product funnels into a "contact us for pricing"
  CTA (email/WhatsApp/Telegram). The only "cart" is a quote cart (a list of
  models + qty sent as a price request) — no checkout, no payment, and no
  price field anywhere in the schema.
- **Admin CMS** at `/admin` (single hardcoded admin login, no roles): full
  CRUD for categories, products (incl. parameters, image gallery, related
  items), and news articles, plus an editor for the homepage's hero/about/cta
  text blocks and a Settings page for Google Analytics / Yandex Metrica /
  Google Search Console / Yandex Webmaster fields. Hand-built Blade + plain
  server-rendered forms (small vanilla-JS repeaters where needed) — no
  Filament, no Livewire pulled in just for this; see "Admin CMS" below.
- **SEO**: the site is meant to actually rank for uz/ru searches, so it needs
  locale-prefixed URLs (`/uz/...`, `/ru/...`) with proper `hreflang`, per-page
  titles/descriptions, Open Graph/JSON-LD, and a sitemap — see "SEO" below for
  what's agreed vs. already built.
- Visual identity and structural inspiration come from the real
  winsonchina.com (see `.claude/winsonchina-reference.md`), but the actual
  theme/colors are original, derived from the real Winson logo, not copied
  from that site's (generic Shopify-style) design.

This section is the durable "what are we building" reference — the sections
below are the current implementation detail and may describe things still
in progress; check git history / actual files for exact current state.

## Team & scope

Maintained solo / by a small team (<5 people). No enforced testing or style
conventions yet (default PHPUnit + Pint are present but not mandated) — keep
changes simple and match existing patterns rather than introducing new
tooling or process unprompted.

**Migrations (dev stage):** one `create_*` migration per table holding its
full current schema (Telegram tables are ordered by foreign keys: clients →
leads → conversations → messages). Schema changes edit the existing create
migration — don't add `add_*`/`alter_*`/data-fix migrations; seeders must
produce the final data. Apply with `php artisan migrate:fresh --seed` (wipes
the DB). Switch to normal additive migrations once production holds real data.

## Stack

- Laravel 13, PHP 8.3+
- Blade views, with Livewire intended for interactive pieces (not yet installed
  — add it when a feature actually needs it, don't pre-install)
- Vite for asset building (see `vite.config.js`, `resources/js`, `resources/css`)
- Tailwind CSS v4, custom theme tokens (colors/fonts) in `resources/css/app.css`
  — deep blue + cyan palette sampled directly from `public/images/logo/winson-logo.png`'s
  gradient (see the file's header comment), not a copy of winsonchina.com's
  actual (generic Shopify-style) visual design. Re-derive from the logo again
  if the logo ever changes.
- SQLite/whatever `.env` currently points at for local dev

## Localization — uz/ru only, no English

The site ships Uzbek and Russian only; there is no English locale.
- `config('app.supported_locales')` = `['uz', 'ru']`; default locale `uz`,
  fallback `ru` (`config/app.php`, `.env`).
- Public URLs are locale-prefixed: `/uz/…`, `/ru/…` (route group `{locale}` in
  `routes/web.php`). `App\Http\Middleware\SetLocale` takes the locale from the
  URL, **removes the `locale` route parameter** (so controller methods never
  receive it — don't add a `$locale` argument) and sets
  `URL::defaults(['locale' => …])`, so `route('catalog.index')` works without
  passing it. `/` 302s to the visitor's language; old unprefixed
  `/catalog/…`, `/news/…`, old section names `/katalog`/`/category` (any locale)
  and pre-rename category slugs 301 (LocaleController). The catalog section is
  `catalog` in every language — never `katalog`.
- Use `config('app.default_locale')` (fixed `uz`) for "the site's default
  language" — `config('app.locale')` is overwritten by `App::setLocale()`.
- `/admin` is NOT prefixed; its UI language is the session (`/til/{lang}`).
- Admin-entered site links (menu, banners, hero buttons) are stored without a
  prefix (`/catalog`, `/#about`); `SafeUrl::href()` adds the current locale.
- All copy lives in `lang/uz/site.php` and `lang/ru/site.php` (dot-notation
  keys, e.g. `site.hero.title`). Never hardcode English (or any) UI strings
  directly in Blade — add a key to both files and use `__('site....')`.

## Images

Static images live under `public/images/`, split by purpose:
- `public/images/logo/` — brand/logo assets (`winson-logo.png` is the real
  logo pulled from winsonchina.com's CDN, background keyed to transparent via
  PHP GD since the source PNG had opaque-white baked in — reuse it, don't redraw it)
- `public/images/products/` — category/product illustrations. 8 hand-drawn
  120×120 SVG device illustrations (one per category slug, e.g.
  `handheld.svg`): dark gradient housings, cyan scan windows/beams, light
  `#e8eff8` tile background. They double as the product-image fallback, so
  they must read well both at 64px and large (item page). Placeholders until
  real product photos exist
- `public/images/news/` — News article cover SVGs (one per article slug)
- `public/images/misc/` — everything else (icons, backgrounds, etc.)

Reference them with `asset('images/...')`.

## Catalog (Categories & Products)

Real Eloquent-backed catalog, not static Blade:
- Models `App\Models\Category` / `App\Models\Product` (migrations:
  `create_categories_table`, `create_products_table`). Both have `name_uz`/
  `name_ru` (and Product has `description_uz`/`description_ru`) columns plus
  a `name`/`description` accessor that resolves to the current locale —
  no translation package needed since it's only two locales.
- Routes (`routes/web.php`): `catalog.index` (`/{locale}/catalog`), `catalog.category`
  (`/{locale}/catalog/{category:slug}`), `catalog.item` (`/{locale}/catalog/{category:slug}/{product:slug}`)
  — `CatalogController`, views under `resources/views/catalog/`.
- `database/seeders/CatalogSeeder.php` seeds 8 categories × 2 products each.
  The homepage products grid and `/catalog` both render DB categories via the
  shared `partials/category-card.blade.php` (lang `categories` keys are now
  only used by the footer links). Product names are real Winson model names pulled from
  winsonchina.com listings; descriptions are original placeholder copy.
- No price field anywhere — stay consistent with the "contact for pricing"
  model from `.claude/winsonchina-reference.md`.

## Catalog: parameters, gallery, similar items

Beyond the base `name`/`description` per product:
- **Structured characteristics** (the main spec system): `features`
  (definitions: code, group, type select|multi|boolean|number|text, uz/ru name +
  unit, is_filterable), `feature_options`, `feature_values` (product_id,
  feature_id, feature_option_id | value_number; boolean = 1/0). Models
  `Feature`/`FeatureOption`/`FeatureValue`, `Product::featureValues()`.
  `FeatureSeeder` holds the full barcode-scanner parameter catalog (39
  params); `ProductFeatureSeeder` fills ONLY facts stated in the demo
  descriptions — real values must come from Winson datasheets, never guessed.
  Admin: /admin/features (CRUD; type is locked once created) and a grouped
  card on the product form. `App\Support\FeatureTable::for($product)` gives
  grouped display rows (item spec table, JSON-LD additionalProperty).
- Catalog filters: `App\Support\ProductFilter` (in-memory faceting on the
  category page; `?f[code][]=option`, `?f[code]=1`, `?f[code][min|max]=`).
  OR within a feature, AND across; facet counts exclude the feature's own
  selection. Filtered URLs are `noindex`. The old `products.sensor_type`
  column is gone — sensor is the `sensor` feature.
- One spec system only (the old free-form `product_attributes` table was
  removed). One-off details use a **text** feature: `feature_values.value_text_uz/ru`
  (admin: UZ+RU inputs, a missing language falls back to the other), never
  filterable (forced off in FeatureController, skipped by ProductFilter), shown
  in the spec table/JSON-LD, searchable. MCP: `features: {code: {uz, ru}}`.
- `product_images` (product_id, path, sort_order) — gallery beyond the single
  `products.image` cover. `Product::images()` orders by `sort_order`.
- Similar models are automatic, not curated (no `product_related` table):
  `Product::similar()` = same category first, topped up from other categories
  to 4, shuffled with an md5 seed of product id + today's date (varied, but
  stable for a day so crawlers don't see links change on every visit).
- Category/Product/Article all expose an `image_url` accessor that resolves
  either a static `public/images/...` path (the seeded SVG placeholders) or
  an admin-uploaded file under the `public` disk (`storage/app/public/...`,
  served via the `/storage` symlink — run `php artisan storage:link` after a
  fresh clone). Always use `->image_url` in views, never build the URL by hand.

## News

DB-backed (`articles` table), not static PHP — admin-managed via `/admin`:
- `App\Models\Article`: `title_uz/ru`, `excerpt_uz/ru`, `body_uz/ru` (HTML from
  the admin rich-text editor), `image` (cover, removable), `published_at`,
  `read_minutes`, plus the same locale accessors (`title`, `excerpt`, `body`)
  and `image_url` pattern as Category/Product.
- Rich text: Quill 2 (`resources/js/admin-editor.js`, its own Vite entry,
  loaded only on the article form). Every body is run through
  `App\Support\RichText::clean()` on save (tag/attribute whitelist, SafeUrl
  links, images only from `/storage/articles/inline` or `/images`), so the
  public view prints it with `{!! !!}` — never store unsanitized HTML there.
  Editor images upload to `admin.article-images.store`; images removed from
  the text are deleted on save, and `articles:prune-images` (scheduled daily —
  needs the scheduler cron) removes uploads no article uses.
- Routes: `news.index` (`/news`), `news.show` (`/news/{slug}`) —
  `NewsController`, views under `resources/views/news/`.
- `app/Support/Articles.php` (the original 7 hand-written uz/ru articles) is
  kept only as the seed source for `ArticleSeeder` — don't read it at
  request-time; the DB is the source of truth once seeded.

## Admin CMS (`/admin`)

- Auth: existing `users` table, Laravel's built-in `Auth`/`auth` guard, no
  roles/permissions — any row in `users` is an admin. Login at
  `admin.login` (outside auth middleware), everything else under `/admin`
  behind the `admin.auth` middleware (redirects guests to `admin.login`
  instead of the default `login` route name, since there's no public login).
  The admin user is created by `AdminUserSeeder` from `ADMIN_NAME`/`ADMIN_EMAIL`/
  `ADMIN_PASSWORD` in `.env` (via `config/admin.php`; skipped if unset) —
  never hardcode credentials in the seeder.
- `HomeContent` (single row, id=1, `HomeContent::current()`) holds the
  homepage's editable hero/about/cta text, uz+ru columns per field (e.g.
  `hero_title_uz`/`hero_title_ru`). Read it in Blade via `->t('hero_title')`
  (resolves current locale). Edited from one admin form
  (`admin.page-content.edit`/`update`), not a list-style resource.
- `Setting` is a generic key/value table (`Setting::get('key')`,
  `Setting::set('key', $value)`) for site-wide, non-translatable technical
  config: `google_analytics_id`, `yandex_metrica_id`,
  `google_site_verification`, `yandex_site_verification`. The layout head
  should read these and emit the verification `<meta>` tags / analytics
  snippets only when set (never hardcode a real tracking ID in source).
- Resource CRUD (`Route::resource`, `except(['show'])`) for categories,
  products, articles under `admin.*` route names. Product's edit form is the
  complex one: name/description fields, characteristics (features), cover image, gallery
  upload (multiple files) — see "Catalog: parameters, gallery, similar items"
  above for the underlying schema.
- Product slug is never typed (disabled field): a new product gets
  `Str::slug(name_uz)` (live JS preview, unique -2/-3 suffix); an existing one
  keeps its URL until the admin presses ↻ (`regenerate_slug=1`) —
  `ProductController::uniqueSlug`.
- "✨ AI" button in the product SEO card (`seo-fields` partial, `$aiUrl`): posts the
  whole unsaved form to `admin.products.seo-suggest` (throttle `ai-seo` 10/min) →
  `AiAssistant::seoMeta()` (same AI_* provider as the bot) → fills meta title/
  description uz+ru, with undo; never saves by itself. Enabled only when
  `AiAssistant::seoAvailable()` (base URL + model + AI_API_KEY); otherwise the
  button is disabled with a hint. Prompt forbids invented prices/specs.
- Product order = drag-and-drop on the admin list (`admin.products.reorder`, ids
  of ONE category → sort_order 1…n; pointer events on the document so touch
  works, ↑/↓ on the focused handle). No sort_order field on the form: new
  products / ones moved to another category go to the end.
- No Livewire/Filament dependency added for this — plain Blade forms, normal
  multipart POSTs, minimal vanilla JS for repeater rows. Keep it that way
  unless a specific piece of admin UX genuinely can't work without real-time
  reactivity; don't reach for Livewire by default just because it's
  mentioned elsewhere in this file as the plan for the *public* site.

## Banners, menu, contacts

- `banners` (`App\Models\Banner`, admin `admin.banners.*`): homepage slider
  above the hero (`partials/banner-slider.blade.php`, vanilla JS, pauses on
  hover/focus, honours reduced motion). Image required, all text optional;
  hidden entirely when no banner is active. Read text via `->t('title')`.
- `menu_items` (`App\Models\MenuItem`, admin `admin.menu.edit`/`update`): the
  public header nav, edited as one list and saved wholesale (row order =
  `sort_order`). Seeded from the old hard-coded links by `MenuSeeder`. Header
  uses `MenuItem::header()`. The "Narx so'rash" button is not a menu item.
- Contact details (email/phone/WhatsApp/Telegram/address uz+ru) are `Setting`
  keys edited on the Settings page; read them only through
  `App\Support\Contacts` (`all()`, `primaryUrl($subject)`), which builds the
  mailto/tel/wa.me/t.me links.

## Security notes

- Admin-entered link targets (banner link, menu URL) must pass
  `App\Support\SafeUrl` — validate with `'regex:'.SafeUrl::PATTERN` and render
  via `SafeUrl::href()`. Blocks `javascript:`/`data:` and `//host` links.
- Uploads: jpg/jpeg/png/webp only — **no SVG** (an uploaded SVG served from
  `/storage` can run script on our origin).
- Never `return back()` from a public route without checking the host —
  it trusts the Referer header (see `/til/{locale}`).
- `SecurityHeaders` middleware adds nosniff / SAMEORIGIN / Referrer-Policy
  (+ noindex, no-store on `/admin`). Files under `/storage` bypass Laravel:
  set the same headers in the web server config.
- Production: `APP_DEBUG=false`, `APP_ENV=production`, HTTPS with
  `SESSION_SECURE_COOKIE=true`, real `APP_URL`, strong `ADMIN_PASSWORD`.
- Login is throttled (10/min); lang/{uz,ru}/validation.php holds the
  validation messages + field names — add new form fields to `attributes`.

## Telegram bot, Mini App, AI assistant

- Config only in `.env` → `config/services.php` (`telegram.*`, `ai.*`). Never
  hardcode tokens. After changing them: `php artisan config:cache` and
  `php artisan telegram:setup` (webhook + menu button + commands; needs public
  HTTPS `APP_URL`).
- Mini App: `/tg` (entry, picks uz/ru) and `/tg/{locale}/…` (`TelegramAppController`,
  views `resources/views/tg/*`, Telegram theme CSS vars, native Back/Main
  buttons). No in-app lead form: the product page's MainButton "Go to store"
  opens `settings.tg_store_url` (admin → Settings → Telegram Web App; https only,
  scheme auto-added; t.me links via openTelegramLink, others openLink; hidden if
  empty). `Telegram::validateInitData()` (HMAC, 24h TTL) stays available for
  any future signed Mini App request. CSRF is exempted only for the webhook.
  `/tg*` may be framed by telegram.org.
- Registration is 4 steps, in `TelegramWebhookController::registration()`:
  1 language (reply keyboard → `telegram_clients.lang`), 2 own phone
  (`request_contact`; someone else's contact is rejected), 3 name, 4 surname
  (`registration_step` = name|surname; `TelegramClient::validName`: letters,
  2–50; Telegram profile names offered as one-tap suggestions). Sets
  `registered_at`. /start or random text mid-registration re-asks the current
  step. `/lang` changes the language any time; `lang` beats auto-detection for
  bot texts, but AI answers still follow the language the client writes in.
- Registration gate: nothing catalog-related before registration is complete. The
  global menu button is "commands" (`telegram:setup`); the "Katalog" Mini App
  button is set PER CHAT (`Telegram::setCatalogMenuButton`) on registration and
  on /start of registered clients. The Mini App checks `POST /tg/session`
  (signed initData → registered?) and shows a "register first" screen if not.
- Message log: every incoming update and bot message is a `telegram_messages`
  row with `type` (text, command, contact, photo, voice, video, document,
  sticker, location, button, guide, other) and role user|assistant|bot.
  Outgoing sendMessage calls are logged centrally in `Telegram::api()` (pass
  `log: false` for AI answers, which are stored as role assistant). Only
  rows with `telegram_conversation_id` are AI context. Admin client card has
  tabs: conversations | all messages (type filter).
- Website → bot links: `Telegram::botUrl($start)` from TELEGRAM_BOT_USERNAME
  (floating button `partials/telegram-float`, product CTA `?start=p-{slug}`,
  footer); all hidden when the username is empty.
- Bot webhook `TelegramWebhookController` (secret header required): /start →
  client saved (`telegram_clients`) and taken through registration (above);
  text → `App\Support\AiAssistant` (after-response) — scanners/Winson only, reply in
  the client's language, plain text, daily limit `AI_DAILY_LIMIT`. Non-text →
  "text only". Conversation kept in `telegram_messages` (context + admin view).
- Conversations (`telegram_conversations`, `App\Support\BotConversations`): start
  with a registered client's first question (or after the previous ended /
  idle > `AI_CONVERSATION_TIMEOUT` min); AI context = that conversation + the
  previous one's summary. End by client (persistent "✅ end" button, /end) →
  closed at once, AI summary + interest (high/medium/low) after response,
  inline [contact yes/no] → `requestContact()` creates a `bot` lead + alerts
  managers, then ⭐1–5 rating (callback_data `c:{id}:{0|1}`, `r:{id}:{n}`;
  only the conversation's own client may answer). End by inactivity →
  `telegram:close-idle` (scheduled every 5 min, needs the scheduler cron):
  summary, managers alerted for high interest, client not messaged.
- Chatbot training (/admin → "Chatbotni o'qitish"): `bot_knowledge` (+ products
  pivot, `bot_knowledge_images`). kind `guide` = scanner setting steps +
  programming-barcode images, delivered VERBATIM: the AI only emits
  `[[guide:ID]]` (protocol text is in `AiAssistant::knowledgeSection()`, not
  the editable .md), `AiAssistant::parseReply()` drops unknown ids, and
  `Telegram::sendGuide()` sends the stored text + images (multipart upload,
  albums ≤10). The AI must never write setting steps/barcodes itself. kind
  `faq` = facts the AI may use in its own words. Instructions can be edited in
  the admin → saved to `storage/app/ai/telegram-assistant.md` (overrides the
  repo default; "reset" deletes it). Test chat = same `answer()` with an
  unsaved client.
- Seeders: `BotKnowledgeSeeder` (5 active generic FAQ facts; 8 setting guides
  INACTIVE with watermarked SAMPLE placeholder barcodes — real codes come from
  the Winson manual; company FAQ = inactive [fill in] templates; never
  overwrites existing entries). `DemoBotActivitySeeder` = fake clients/
  conversations/leads, run by DatabaseSeeder only when APP_ENV=local
  (telegram_user_id ≥ 900000000).
- AI provider: any OpenAI-compatible API (`AI_BASE_URL/AI_API_KEY/AI_MODEL`;
  free options listed in config/services.php). The assistant's instructions
  live in **`resources/ai/telegram-assistant.md`** (edited by the owner, incl.
  a "Practice notes" section) — keep rules there, not in PHP. The live
  catalog/categories/contacts are appended in code.
- Quote cart + "Narx so'rash" modal (owner's flow):
  - "Savatga / В корзину" toggles (`partials/cart-button`) on category product
    cards (`catalog/_product-card`: `<article>` + stretched title link, since a
    button can't sit inside an `<a>`) and the item page. Cart = localStorage
    `winson-quote-cart` [{id,name,url,image,qty}] in `resources/js/cart.js`
    (per browser; names are stored in the language they were added in).
  - Header + homepage CTA buttons have `data-quote data-quote-cart`: inactive
    (`aria-disabled`, hint in `title`) while the cart is empty, otherwise they
    open the modal; they carry a `[data-cart-count]` badge. Item page "ask price"
    (`data-quote` + `data-cart-*`) adds that product, then opens the modal.
    Search no-results box: `data-quote-model` (free-text model field).
  - `partials/quote-dialog` + `resources/js/quote.js`: the cart as a table
    (#, model, qty stepper, remove) built with DOM APIs, name/phone/comment;
    POST JSON to `quote.store` (`/{locale}/quote`, `QuoteController`, throttle
    `quote` 5/min, honeypot `website`, `items.*.id|qty` validated) → `Lead`
    source `site` with `items` JSON (names snapshotted) → cart cleared →
    `Telegram::notifyLead($lead, $page)` lists every model × qty to
    TELEGRAM_ADMIN_CHAT_ID after the response. Admin leads show the items table.
    Client-side errors use our uz/ru strings, never the browser's validationMessage.
- Admin: /admin/leads (status new/in_progress/done; sources site|bot|telegram), /admin/telegram-clients
  (phone, conversation, block), Settings → Telegram status card.
- Rate limits are NAMED (`search`, `quote`, `tg-session`, `admin-login`, `uploads`, `mcp`
  in AppServiceProvider) — plain `throttle:N,1` is shared per IP across routes.
  The webhook has no limiter (Telegram IPs carry all bot traffic).

## MCP server (AI access)

- `laravel/mcp`; endpoint `POST /mcp` in `routes/ai.php` (outside the web
  group — no session/CSRF). Server `App\Mcp\Servers\WinsonServer`, tools in
  `app/Mcp/Tools` (snake_case `#[Name]`s), prompt `write_article`.
- Auth: `McpTokenAuth` — `Authorization: Bearer wsn_…`; only the SHA-256
  hash is stored (`settings.mcp_token_hash`). Tokens are generated/revoked
  in /admin → Settings → AI / MCP (shown once). The middleware also sets the
  default locale + `URL::defaults`, since SetLocale doesn't run there.
- Read tools always; write tools (`create_*`/`update_*` for categories,
  products, articles) only when `settings.mcp_write_enabled = 1` (the
  `WritesContent` trait's `shouldRegister`). No delete tools, no uploads.
- All writes go through `App\Mcp\Support\ContentWriter`: same validation as
  the admin, RichText sanitizing, partial updates, features by code, and
  `warnings` for anything skipped. `Presenter` shapes responses (uz+ru, URLs).
- `defaultPaginationLength = 50` so every tool is on the first tools/list page.

## Site search

- `App\Support\SiteSearch`: in-memory search over categories, products,
  articles (fine for a catalog of tens/hundreds of items — switch to a real
  index only if it grows a lot). Both languages searched on every page;
  model numbers match without dashes; Uzbek apostrophe variants and ё/е
  normalized; product characteristics (feature option labels) and extra
  specs are searchable; every query word must match (AND), ranked by field.
- UI: header button / `/` / Ctrl⌘+K opens `partials/search-dialog` (native
  `<dialog>`, ARIA combobox+listbox) driven by `resources/js/search.js`
  (debounced fetch of `search.suggest` JSON, results built with DOM APIs —
  never innerHTML from data; recent searches in localStorage). Full page:
  `search.index` (`/{locale}/search?q=`), `noindex`, helpful no-results state.
  `SiteSearch::highlight()` is the only safe way to mark matches in Blade.
- Searches from the results page are logged to `search_queries` (not bots,
  not logged-in admins); /admin/statistics shows top and zero-result queries.
- WebSite JSON-LD carries a `SearchAction` pointing at `search.index`.

## Visit statistics

- Self-hosted, no external service: `App\Http\Middleware\TrackPageView` (web
  group, runs in `terminate()` so it never slows responses) writes one
  `page_views` row per public GET 200 page view — path, route name, the
  viewed Product/Category/Article (morph `subject`, short names via the morph
  map in `AppServiceProvider`), locale, external referrer host, and a salted
  daily `visitor_hash` (no raw IPs stored). Skips `/admin`, logged-in admins,
  bots, prefetches, non-200s.
- Admin page `admin.statistics` (`/admin/statistics?days=1|7|30|90|0`):
  totals, daily bar chart, top URLs, top products/articles/categories,
  referrers. Product/article admin lists show a 30-day views column.
- Stores by raw path, so once locale-prefixed URLs land, `/uz/x` and `/ru/x`
  are separate rows (per-item stats are unaffected — they key on `subject`).

## SEO

Implemented (audit by the searchfit-seo auditor, 2026-09-30):
- `App\Support\Seo` (request-scoped): page views set it at the top of the
  template — `Seo::page()->title()->description()->image()->crumb()->node()` —
  and `partials/seo-head.blade.php` renders `<title>`, description, canonical,
  hreflang (uz/ru/x-default), Open Graph/Twitter, favicons and one JSON-LD
  `@graph` (Organization + WebSite sitewide, BreadcrumbList, plus page nodes
  from `App\Support\SchemaOrg`: Product without offers — never invent prices —
  BlogPosting, CollectionPage/ItemList). `partials/breadcrumbs` shows the same
  crumbs visibly. New public pages must set Seo, not `@section('title')`.
- SVG images are skipped for og:image; fallback `public/images/og-default.png`.
  Favicons: `public/favicon.svg|ico|-32.png`, `apple-touch-icon.png`.
- Admin SEO tools: `admin.partials.seo-fields` (UZ/RU title + description,
  counters, Google preview) on categories, products, articles
  (`meta_title_*`, `meta_description_*`, trait `HasSeoFields`) and the hero page
  (homepage `home_contents.seo_*`). Categories have an intro text
  (`description_uz/ru`). Settings → SEO: indexing switch (off = robots.txt
  `Disallow: /`), catalog/news listing titles+descriptions
  (`Setting::localized()`), social profile URLs (`seo_same_as` → sameAs).
- `/robots.txt` and `/sitemap.xml` are routes (`SeoController`); the sitemap is
  cached and cleared on Category/Product/Article save/delete and settings save.
  Don't add static `public/robots.txt` / `sitemap.xml` — they would shadow them.
- Still open (content/owner work): real contacts, longer product/category
  copy + real photos + specs, longer articles; Figtree/Space Mono have no
  Cyrillic (Russian renders in a fallback font); production `APP_URL`;
  submit the sitemap to Google Search Console + Yandex Webmaster.

## Working notes

- Dark navy sections (home hero, home CTA box, footer) use the honeycomb
  "scan grid" backdrop `partials/hex-grid.blade.php` — pass a unique `id`
  per include (SVG ids must not clash on one page) and optional `lit`/`pulse`
  cells. No scanline/sweeping-laser animations anywhere (removed on request).

- Homepage (`resources/views/home.blade.php`) is a themed teaser that links
  out to the real `/catalog` and `/news` pages — keep those links working
  when editing either.
- Prefer server-rendered Blade + Livewire over adding a JS framework/SPA layer.
- Since this is a small, low-traffic informational site, favor straightforward
  Eloquent/Blade solutions over premature abstraction (no need for
  API layers, queues, or multi-tenancy).
- See `.claude/winsonchina-reference.md` for the structure/content model this
  site is based on (winsonchina.com) — content/structure reference only, not
  a visual design reference.

## Agents & skills

Custom subagents live in `.claude/agents/`: `laravel-builder` (feature work),
`content-importer` (turning raw product data into seeders), `ui-checker`
(visual verification in Chrome). Prefer them for their respective jobs over
doing the work inline.

Favor these skills on this project: `laravel-expert` for architecture/best
practices, `frontend-design` before writing any Blade/Tailwind markup so
pages don't look generic, and `run` / `claude-in-chrome` to actually launch
the app and check pages visually rather than trusting that code compiles.
