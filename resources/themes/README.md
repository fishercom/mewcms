# Themes

Each folder here is a theme for the public site. A site picks its theme in
**Admin → Sites**, so two sites on the same install can look completely different
while sharing one build and one admin.

```
resources/themes/<slug>/
├── theme.json        name, description, version, author (and styles, scripts)
├── screenshot.png    preview shown in Admin → Sites (16:10, about 960×600)
├── css/theme.css     the theme's stylesheet (its own Vite entry)
├── assets/           images and fonts, imported from the pages or the CSS
├── lang/             the theme's fixed texts per language: en.json, es.json, ...
├── content/          optional starting content: content.json and its media files
└── front/            the theme's pages, named like the Inertia components
    ├── layout.tsx
    ├── search.tsx
    ├── tag.tsx
    ├── blog/index.tsx, blog/show.tsx
    ├── components/sidebar.tsx
    └── templates/home.tsx, page.tsx, post.tsx, ...
```

## How a page is chosen

The server renders a component name such as `front/templates/page` (the template
of the page's custom field group). The page comes from `resources/themes/<site theme>/front/templates/page.tsx`
when the theme has that file, and from the **default** theme otherwise. So a theme only
needs the pages it changes.

Two things do not fall back. The template lists in the admin only offer the templates in the
site theme's own `front/templates/`, so a theme should ship its own `home.tsx`, `page.tsx` and
`post.tsx`. And a CMS block looks as the CMS draws it unless the theme has its own
`front/blocks/<key>.tsx`: how the default theme draws it is not inherited.

Every theme is built in the same `npm run build`. Their pages are split into their own
chunks, and only the active theme's stylesheet is loaded on a page.

## Texts and translations

A page never writes a fixed text ("Explore", "Send message", "from $48") straight into
its markup. It writes a **key**, and the theme ships the text of that key in each
language in `lang/<locale>.json` (BCP 47 names: `en.json`, `es.json`, `pt-BR.json`):

```tsx
import { useTexts } from '@/lib/theme-texts';

const { t, choice, price, date } = useTexts();

<h2>{t('footer.explore')}</h2>
<p>{choice('search.results', results.length, { query })}</p>
<span>{t('shop.from_price', { price: price(card.price) })}</span>
<time>{date(post.published_at, { dateStyle: 'long' })}</time>
```

```json
{
    "footer.explore": "Explorar",
    "search.results": "1 resultado para «:query»|:count resultados para «:query»",
    "shop.from_price": "desde :price"
}
```

- **Keys** are lowercase words joined by dots, grouped by section: `nav.*`, `footer.*`,
  `shop.*`. The CMS holds the texts every theme shares (forms, search, tags, galleries), in
  `resources/js/front/lang`; a theme only lists its own keys and those it words differently.
- **A site changes any text** in **Admin → Translations**, without touching the theme.
  A text resolves to: the site's change, then the theme's text in the site's language
  (`es-PE`, then `es`), then in English, then the same in the CMS's shared texts.
- **Values are not text.** Prices, dates and counts go in as `:placeholders`, formatted
  for the site's language: a price is a **Precio** custom field (`{ amount, currency }`,
  the site's currency by default) shown with `price()`; dates with `date()`; plurals with
  `choice()` and `one|other` forms ("zero|one|other" to say something else for none).
- **Check a theme** with `php artisan cms:theme-texts [theme]`: it lists every key a page
  uses without a text in one of the theme's languages, and fails when English lacks one.
  `--write` adds the missing keys, empty, to the theme's files. The test suite runs it on
  every built theme.

Content an editor writes (titles, paragraphs, buttons of a section) stays in the page
editor and its custom fields: theme texts are only the words the design itself needs.

### Sites in several languages

A site has a main language and may add others in **Admin → Sites**. The main language
has no prefix (`/nosotros`); each extra language answers under its code (`/en/about`),
with its own pages and posts (each page is translated from its editor, which links the
versions). For a theme this means:

- **Build addresses with `localePath()`** (`@/lib/locale-path`): `localePath('/blog')` is
  `/en/blog` on an English page. Addresses that come from the server (`article.url`,
  `post.url`, menu links, search results) already carry the prefix; `tagUrl()` adds it.
- **Show `<LanguageSwitcher />`** (`@/components/front-language-switcher`) in the header:
  it links to the page in the site's other languages and shows nothing on a single-language
  site. The `alternates` prop holds the same links, and `site.locale` the page's language.
- The `<html lang>`, the `hreflang` links and the sitemap are written by the CMS.

## Design and scripts

A site's whole look comes from its theme: colours, fonts, images and its own scripts.
The default theme reads `--site-accent`, `--site-accent-dark` and `--site-font`, so a
theme built on it changes those in its stylesheet:

```css
.front-theme {
    --site-accent: #a5462b;
    --site-font: 'Lora', Georgia, serif;
}
```

A theme without a dark version says so in its theme.json with `"dark_mode": false`: its
public pages then stay light even when the visitor's system or saved choice is dark (the
`dark:` classes of the CMS's blocks never apply there). The admin keeps the user's choice.

`"ai_blocks"` lists the block types the AI assistant may draft a page with on the sites
that use the theme, from `hero`, `rich_text`, `features`, `cta`, `pattern` (the site's reusable
blocks) and the theme's own blocks that have text to write. All of them are offered when it is
missing, and a template's allowed blocks narrow it further. The assistant never writes figures,
quotes, forms, sliders, galleries or columns. A theme whose pages already open
with a banner can leave `hero` out, for example `"ai_blocks": ["rich_text", "pattern"]`.
To leave out one block of the theme, put `"ai": false` in its JSON file.

### Settings of the theme in Personalizar Layout

`"layout_fields"` lists the settings the theme's pages read from `layout_settings` (a
WhatsApp number, an address, a banner), so they can be edited in Admin → Personalizar
Layout → Parámetros with no change to the CMS:

```json
"layout_fields": [
    { "alias": "whatsapp", "name": "WhatsApp", "type": "text", "group": "Contacto", "help": "El número con código de país" },
    { "alias": "address", "name": "Dirección", "type": "textarea", "group": "Contacto" },
    { "alias": "footer_badge", "name": "Sello del pie", "type": "image", "group": "Pie de página" },
    { "alias": "shop_url", "name": "Tienda en línea", "type": "url", "group": "Pie de página" }
]
```

- `alias`: saved as the setting `layout_<alias>` (`layout_` is added when missing), and read
  in the pages as `layout_settings.layout_<alias>`. The settings the screen already edits
  (logos, copyright, social links, CSS) cannot be declared.
- `type`: `text` (the default), `textarea`, `url` or `image` (an address or a file of the
  media library). Text is saved without markup; addresses must be safe (`https://`, `/…`).
- `name`, `help`, `placeholder` and `group` (the heading the field is shown under) are optional.

The values are saved per site, so two sites with the same theme keep their own. A setting
needed by one site only does not need the theme either: any other `layout_*` row that site
has in `cms_configs` (not JSON) is shown under «Otros parámetros», with the row's `name`.

Only data for the whole site belongs here. What belongs to a page (its banner, its texts)
goes in the page itself, in the Pages module; an entry's page takes the banner of its
listing page (see `listing` below).

Tracking code that differs per site (Google Analytics, Tag Manager, a pixel) does not go
in the theme: each site has **Scripts** fields in Admin → Sites, printed in `<head>` and at
the end of `<body>` of its public pages.

## Page data from the CMS

Besides `article` (the page, with its `metadata` custom fields, its `parent` page's `title`
and `uri`, and its published `children`), a page template gets:

- `slider`: the slider whose key one of the page's fields holds (a **Slider** field).
- `sliders`: every slider the page's fields name, by key, for a page that shows more than
  one (`sliders[article.metadata.banners]`). Besides `title`, `caption`, `image_url` and
  `link_url`, a slide may have `image_mobile_url` (shown on phones), `video_url` (plays
  instead of the image), `secondary_image_url` (a cut-out, icon or logo over the slide)
  and `button_label` (the text of the button that goes to `link_url`). So a list of cards
  with a picture, a title, a text and a link can be a slider the editor manages in
  **Sliders**, rather than a repeater field.
- `postLists`: for each **Lista de posts** field (`type: "posts"`), the posts it asks for.
  The editor picks a post type (or the blog), an optional tag and how many; the page gets
  `{ id, title, slug, url, excerpt, featured_image, published_at, metadata, tags }` for
  each, sorted as the post type's listing is. Type it with `PostLists` from
  `@/types/models/cms-post`:

    ```tsx
    import type { PostLists } from '@/types/models/cms-post';

    export default function Home({ article, postLists }: { article: CmsArticle; postLists: PostLists }) {
        return postLists.products?.map((product) => <a href={product.url}>{product.title}</a>);
    }
    ```

- A **Video** field (`type: "video"`) picks a video from the media library and saves its URL.

The listing of a post type (`/productos`) is drawn by `front/blog/index` with a `cpt` prop
(branch on `cpt.slug` to draw a catalog differently from a blog). How many posts each page
shows (0 for all) and their order (newest, oldest or by title) are set per post type in
**Admin → Post types**.

A post's page (`front/blog/show`) also gets `related`: up to six posts of the same type that
share a tag with it (those sharing the most first), filled with the type's latest posts, in
the same shape as a `postLists` item.

Both pages, and a blog listing or post, also get `listing`: the page of the site that lists
that kind of entry, as `{ id, title, url, excerpt, featured_image }` in the post's language,
or `null`. Nobody sets it: it is the published page with a **Lista de posts** of that kind,
in a block or in a field of its template. When several pages list it (a catalogue, and a
home with four featured products), the editor of one of them can make it the main one, and
until then the one showing the most posts wins. Draw an entry's banner, breadcrumb and
"back" link from it, so the banner lives in one place: that page. Type it with `ListingPage`
from `@/types/models/cms-post`.

## Theme blocks

A theme may bring its own block types, which the page and post editors offer (under
**Del tema**) on the sites that use the theme. Each is a JSON file in `blocks/`, named after
the block's key (lowercase letters, digits and underscores), with its public rendering in
`front/blocks/<key>.tsx`. A key the CMS already uses (`rich_text`, `image`, `gallery`, `video`,
`form`, `columns`...) keeps the CMS's block, so give theme blocks their own names; a
`front/blocks/<core key>.tsx` only changes how that CMS block looks on the site:

```json
{
    "name": "Línea de tiempo",
    "icon": "history",
    "description": "Los hitos de la empresa, año por año.",
    "fields": [
        { "key": "title", "label": "Título", "type": "text" },
        { "key": "milestones", "label": "Hitos", "type": "slider" },
        { "key": "products", "label": "Productos", "type": "posts", "post_type": "productos" }
    ]
}
```

```tsx
import { blockSlider, type BlockRenderProps } from '@/blocks/types';

export default function Timeline({ data }: BlockRenderProps) {
    const slides = blockSlider(data, 'milestones')?.slides ?? [];
    return (
        <ol>
            {slides.map((slide) => (
                <li key={slide.id}>{slide.title}</li>
            ))}
        </ol>
    );
}
```

- Fields take these custom field types (`text`, `textarea`, `html_editor`, `url`, `image`,
  `video`, `document`, `number`, `select`, `repeater`, `slider`, `posts`). The block keeps
  only its declared fields, cleaned by type, and its texts are searchable.
- A `slider` field gives the renderer that slider with its active slides
  (`blockSlider(data, key)`), and a `posts` field the posts it asks for
  (`blockPosts(data, key)`, the shape of a `postLists` item). So the cards of a block are managed in **Sliders**
  and a product list follows the catalog, rather than typed into the block. The page editor
  shows them too: it asks the server for them (`blocks.preview`), as the public page gets them.
- `"category"` (default `theme`) and `"nestable": false` (a block that can't go inside
  columns) are optional. A key the CMS already uses is ignored.
- `front/blocks/<key>.tsx` with the key of one of the CMS's blocks (`cta`, `form`, `hero`…)
  replaces how that block looks on the theme's sites. A theme's `form` can keep the CMS's
  loading, validation and sending with `useFrontForm(alias)` from `@/components/front-form`.

## Starting content

A theme may ship the content a new site starts with, in `content/content.json`. It is
optional: nothing loads it unless asked, and the site's real content is then written in the
admin. The admin offers it once, right after a site is created or changes theme; if the site has
content, loading it replaces the pages, posts, menus, forms and sliders. From the command line,
load it into the default site (or `--site=<id>`), which also switches the site to the
theme:

```bash
php artisan cms:content-import cliente-abc              # resources/themes/cliente-abc/content/content.json
php artisan cms:content-import ../cliente-abc/content.json --theme=cliente-abc
php artisan cms:content-import cliente-abc --fresh      # delete the site's pages, posts, menus, forms and sliders first (reusable blocks are kept)
```

```json
{
    "site": { "name": "Cliente ABC", "title": "Cliente ABC", "description": "...", "lang": "es", "currency": "PEN" },
    "media": {
        "hero": { "file": "media/hero.jpg", "alt": "Portada del sitio" },
        "logo": { "url": "https://example.com/logo.svg", "alt": "Cliente ABC" }
    },
    "settings": { "layout_header_logo": "@logo", "layout_phone": "(01) 6142000" },
    "custom_fields": {
        "home": {
            "name": "Inicio",
            "type": "HOME",
            "template": "front/templates/home",
            "fields": [
                { "key": "hero_title", "label": "Banner: título", "type": "text" },
                { "key": "hero_image", "label": "Banner: imagen", "type": "image" },
                { "key": "products", "label": "Productos destacados", "type": "posts" }
            ]
        },
        "product": { "name": "Producto", "fields": [{ "key": "weight", "label": "Peso", "type": "text" }] }
    },
    "post_types": [{ "slug": "productos", "name": "Productos", "singular_name": "Producto", "schema": "product", "per_page": 0, "order": "title" }],
    "listing_pages": { "productos": "catalogo" },
    "tags": { "cocina": "Cocina", "parrilla": "Parrilla" },
    "forms": [{ "alias": "contacto", "name": "Contacto", "fields": [{ "name": "Nombre", "alias": "nombre", "type": "text" }] }],
    "sliders": [
        {
            "key": "proceso",
            "name": "Todo comienza en el mar",
            "slides": [
                {
                    "title": "El mar",
                    "caption": "...",
                    "image": "@hero",
                    "image_mobile": "@hero",
                    "video": "@clip",
                    "secondary_image": "@icono",
                    "url": "/productos",
                    "button_label": "Conoce más"
                }
            ]
        }
    ],
    "patterns": {
        "contactanos": { "name": "Contáctanos", "category": "cta", "blocks": [{ "type": "cta", "data": { "title": "¿Tienes una consulta?" } }] }
    },
    "pages": [
        {
            "slug": "home",
            "title": "Inicio",
            "schema": "home",
            "metadata": { "hero_title": "Naturalmente peruana", "hero_image": "@hero", "products": { "post_type": "productos", "limit": 4 } }
        },
        { "slug": "quienes-somos", "title": "Quiénes somos", "body": "<p>...</p>" },
        { "slug": "historia", "title": "Historia", "parent": "quienes-somos" }
    ],
    "posts": [
        {
            "type": "productos",
            "slug": "sal-de-mesa",
            "title": "Sal de mesa",
            "schema": "product",
            "featured_image": "@hero",
            "tags": ["cocina"],
            "metadata": { "weight": "1 kg" }
        }
    ],
    "menus": {
        "main": [{ "title": "Quiénes somos", "page": "quienes-somos", "children": [{ "title": "Historia", "page": "historia" }] }],
        "footer": [{ "title": "Contacto", "url": "/contacto" }]
    }
}
```

- Every key is optional. **site** updates the site's name, title, description, currency,
  favicon and language (`lang`, an installed language code).
- **media** goes into the media library (with its WebP versions): a `file` in the content
  folder, or a `url` downloaded once and kept in `storage/app/private/content-cache`.
  Anywhere in the file, a value `"@key"` becomes that file's address.
- **custom_fields** are field groups (`schemas`, their old name, still works): `type` is `HOME`, `PAGE` or none (posts), `template` the
  page component. They are created in the site being loaded; a group of that site with the same name is
  updated, so loading twice does not repeat it, and shared groups are left alone. Pages, posts and
  post types name their group in `schema`, by key or by the name of one the CMS already has.
- **pages** and **posts** take `body` (HTML, saved as a text block) or `blocks` (the block
  editor's JSON), `excerpt`, `featured_image`, `metadata`, `tags` and `days_ago` (publish date).
  A post's `type` is its post type (`post` for the blog).
- **sliders** take, for each slide, `title`, `caption`, `image`, `image_mobile`, `video`,
  `secondary_image`, `url` and `button_label`.
- **patterns** are reusable blocks (Admin → Bloques reutilizables), shared by all sites and
  found by key, so loading again updates them. They are synced unless `"synced": false`; a
  page shows a synced one with the block `{ "type": "pattern", "data": { "pattern": "contactanos" } }`.
- **menus** link to a page of the file (`page`) or an address (`url`), with `children`.
- `{site}` is replaced with the site's address; more `{name}` values come from
  `--var name=value`. A theme's content is loaded all or nothing: a mistake leaves the site as it was.

The `default`, `velvet` and `journal` themes ship examples (`php artisan cms:demo-sites`
loads the last two into two sites).

## Themes in their own repository

A site's theme does not have to live in this repository. Keep it in its own (with its
`content/` folder) and link or copy it into `resources/themes/<slug>` before building:

```bash
git clone git@github.com:acme/cliente-abc.git ../cliente-abc
ln -s ../../../cliente-abc/theme resources/themes/cliente-abc    # or: cp -r ../cliente-abc/theme resources/themes/cliente-abc
npm run build
```

- Git ignores every folder in `resources/themes` except the themes that ship with MewCMS
  (listed in `.gitignore`), so a linked or copied theme is never committed here.
- Vite keeps the linked path (`preserveSymlinks`), so the theme's imports resolve as if it
  were here: `@/` for the CMS's components, `../../default/front/layout` for the default
  theme, and packages from MewCMS's `node_modules`. A theme can't bring packages of its own.
- In a deploy, check out MewCMS at a fixed version, copy the theme in, then build as usual.

## Uploaded themes

A designer can make a theme without touching the code or running a build: a folder with
stylesheets, scripts, images and fonts, zipped and uploaded in **Admin → Sites → Themes**.
It uses the pages of a built theme and adds its own files on top.

```
aurora.zip
├── theme.json        required
├── screenshot.png    preview in Admin → Sites (16:10)
├── css/main.css
├── js/menu.js
└── assets/           images and fonts, referenced from the CSS with relative paths
```

```json
{
    "name": "Aurora",
    "slug": "aurora",
    "description": "Tema claro con tipografía serif",
    "version": "1.0.0",
    "author": "Estudio X",
    "layout": "default",
    "styles": ["css/main.css", { "href": "css/print.css", "media": "print" }, "https://fonts.bunny.net/css?family=lora:400,700"],
    "scripts": [{ "src": "js/menu.js", "position": "body", "defer": true }]
}
```

- `layout`: the built theme whose pages it uses (`default` when missing or unknown).
- `styles`: loaded in `<head>`, in order, after the layout's compiled stylesheet, so they
  can override it. A path in the theme or an `https://` URL; `media` is optional.
- `scripts`: `position` is `head` or `body` (end of `<body>`); `defer`, `async` and
  `"type": "module"` are optional.
- `dark_mode` and `ai_blocks`: as in [Design and scripts](#design-and-scripts).
- `slug`: the folder name; without it the name of the zipped folder or of the file is
  used. Uploading a theme with the slug of an installed one updates it.

The files are served from `/storage/themes/<slug>/` with a stamp that changes on every
upload, so browsers never keep an old copy. The upload is refused, and nothing is
written, when theme.json is missing or invalid, a file is not a stylesheet, script, image,
font or text file (`.php`, `.html`, `.htaccess` and the like), a path leaves the folder,
or the theme has more than 500 files or 20 MB once unpacked. Super admins can delete any
theme, built or uploaded, that no site uses and that is not the `layout` of an uploaded one, as long
as one theme remains; it asks for the password and the theme's slug. Built themes can list `https://` styles and scripts too; their own files are
bundled by Vite instead.

Uploaded themes live in `storage/app/public/themes`, like the media library: on a host
without a persistent disk they are lost on every deploy, so keep the zip.

## Making a theme

1. Create `resources/themes/<slug>/theme.json` (the slug is lowercase letters, numbers,
   `-` or `_`).
2. Add `css/theme.css`. Start from the default theme:

    ```css
    @import '../../default/css/theme.css';
    @source '../front';

    .front-theme {
        --primary: oklch(0.5 0.2 250);
    }
    ```

    Or write it from scratch (`@import 'tailwindcss' source(none);` plus
    `@import '../../../css/tokens.css';` and `@source` lines for the folders it uses).

3. Copy the pages you want to change from `default/front/` into `<slug>/front/`, with the
   same file names. Imports with `@/` (shared components, types) work the same. A page
   that imports the layout with `../layout` uses the theme's own `front/layout.tsx`, so
   copy the layout too, or import the default one from `../../../default/front/layout`.
4. Put images and fonts in `assets/` and import them (`import logo from '../assets/logo.svg'`)
   so Vite fingerprints and bundles them.
5. Add a `screenshot.png` (a capture of the home page at 1280×800, scaled to 960×600, is
   enough).
6. Run `npm run build`, then choose the theme for a site in Admin → Sites.

New page templates created in Admin → Templates go to the current site's theme.
