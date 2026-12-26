# Site export format (`mewcms-export`)

The .zip that **"Exportar sitio"** writes, in MewCMS (Laravel, `php artisan cms:export`) and in MewCMS .NET (Sitios Web → Editar →
"Exportar sitio", `GET admin/sites/{id}/export`, super admins only), and that **"Importar sitio desde .zip"** reads in both
(MewCMS: `php artisan cms:import <file> [--site=ID]`, Sitios Web → Editar → "Importar sitio desde .zip", super admins only and
only while the site is empty; MewCMS .NET: its `docs/modules/importer.md`). One format for both products, so a site moves in any direction: MewCMS → MewCMS .NET,
MewCMS .NET → MewCMS, and from one install of either to another. The same file is kept as `docs/modules/site-export-format.md` in the
MewCMS.NET repo; change both together.

The format names nothing that belongs to Laravel or .NET, so a future version of the CMS on another stack only has to read and write it:
ids are numbers that only link items inside the file (never database keys), dates are ISO 8601 in UTC, locales are lower case, booleans are
JSON booleans, and media are always addressed as `/storage/<path>` (see below), whatever the source serves them at.

- `export.json`: the data below.
- `files/<path>`: every media file of the library (not in the trash). MewCMS also packs files the content points at (`/storage/...`)
  that are not in its library, such as uploads of its old file manager (media without an id).
- `theme/<path>`: only when the site uses an uploaded theme, its files in the shape a theme .zip is uploaded in
  (`theme.json` at `theme/theme.json`). Never server code: both installers accept only files for the browser.

An importer reads every version up to its own; an unknown newer version is refused. Keys it does not know are ignored, so a product
may add keys of its own (marked *extension* below); the other product ignores them and they are lost on that trip.

## Upgrading an old MewCMS site first

The MewCMS exporter reads the current schema. For a site running an older MewCMS:

1. Load its database and its `storage/app/public` folder into an install of the current MewCMS.
2. `php artisan migrate` brings the schema up to date. Tried from the September 2026 schema (`cms_articles`, `cms_schemas`, taxonomies).
3. Export.

Older MewCMS kept each language in a site of its own; `migrate` moves every page and post to its site's language, so export
each of those sites.

## `export.json`

| Key | Contents |
| --- | --- |
| `format`, `version` | `"mewcms-export"`, `2`. A new version means a change that an importer must know about. Version 2 added `theme`; importers still read version 1. |
| `exported_at` | ISO 8601 date. |
| `source` | `app`, `version` (MewCMS `VERSION`), `url` (`APP_URL`), `storage_url` (public address of the `public` disk). |
| `site` | `id`, `name`, `url`, `domains`, `theme`, `language` (main locale), `languages` (all locales of the site), `title`, `description`, `favicon`, `currency`, `head_scripts`, `body_scripts`, `default`, `active`. |
| `theme` | The site's theme: `slug`, `name`, `version`, `kind` and, for an uploaded theme, `layout` (the built theme whose pages it uses) and `files` (`"theme/"`, where its files are). A built theme (`kind` `"code"`) is program code and travels by its slug only: the destination uses its own theme of that slug, or its default theme when it has none (and says so). An uploaded theme (`kind` `"uploaded"`) is installed from `theme/` at the destination, replacing an uploaded theme of the same slug. `null` when the site has no theme. |
| `languages` | Every language of the install: `iso` (lower case), `name`, `active`. |
| `settings` | Layout and other settings by alias (`layout_copyright`, `layout_social_links`...): shared values, overridden by the site's own. JSON settings are decoded. |
| `translations` | Theme texts changed in the admin: `locale`, `key`, `value`. |
| `media` | `id` (`null` for a file found only in the content), `path`, `file` (path in the zip, `null` when the file was missing), `url`, `variants` (paths of the WebP versions), `filename`, `mime`, `size`, `width`, `height`, `title`, `alt`, `caption`, `created_at`. |
| `tags` | `id`, `name`, `slug`, `description`, `active`. |
| `post_types` | `id`, `name`, `singular_name`, `slug`, `icon`, `description`, `default_custom_field_id`, `per_page`, `order`, `active`. |
| `custom_fields` | Field groups: `id`, `name`, `type` (`HOME`, `PAGE` or null), `template` (`front/templates/<name>`), `fields`, `allowed_blocks`, `default_blocks`, `active`. |
| `patterns` | Reusable blocks: `id`, `name`, `key`, `description`, `category`, `blocks`, `synced`, `active`. |
| `forms` | `id`, `name`, `alias`, `info`, `recipients`, `active`, `fields[]` (`id`, `name`, `alias`, `type`, `options` (list of labels), `option_settings` (per option: `image`, `recipients`), `active`). |
| `leads` | Messages received: `id`, `form_id`, `name`, `email`, `phone`, `message`, `acceptance`, `reviewed`, `reviewed_at`, `created_at`, `fields` (extra field alias → value). |
| `sliders` | `id`, `name`, `key`, `description`, `settings`, `slides[]` (`title`, `caption`, `image`, `image_mobile`, `video`, `secondary_image`, `url`, `button_label`, `dark_text`, `active`). |
| `pages` | `id`, `parent_id`, `language`, `translation_group`, `title`, `slug`, `uri`, `position`, `custom_field_id`, `blocks`, `content` (HTML of pages without blocks), `excerpt`, `featured_image`, `metadata` (custom field values), `tag_ids`, `status`, `active`, `published_at`, `created_at`, `updated_at`, `deleted_at` (in the trash). Parents come before their children. |
| `posts` | `id`, `post_type` (slug), `language`, `translation_group`, `author` (user email), `title`, `slug`, `custom_field_id`, `blocks`, `content`, `excerpt`, `featured_image`, `metadata`, `tag_ids`, `status`, `active`, `published_at`, `created_at`, `updated_at`, `deleted_at`. |
| `menus` | `id`, `name`, `slug`, `description`, `language`, `auto_add_pages`, `auto_add_subpages`, `active`, `items[]` (`title`, `page_id`, `url`, `target`, `active`, `children[]`). |
| `redirects` | `from`, `to`, `status`. |
| `users` | `email`, `username`, `name`, `lastname`, `role` (name), `metadata`, `active`, `created_at`. Never passwords or two-step secrets. |

Shared data (media, tags, post types, reusable blocks, users) goes with every site. Custom field groups: the site's own ones
plus the shared ones (groups that belong to no site), with the same fields; the format has no field for the difference.
References use the ids of this export (`parent_id`, `tag_ids`, `custom_field_id`, `page_id`, `form_id`).
Media appear in content as their public address (`/storage/media/...`, sometimes with the site's domain
in front); an importer replaces those addresses with the new ones.


## Extensions written by MewCMS .NET

MewCMS ignores these keys (forms also carry `color`, which MewCMS writes and reads); MewCMS .NET reads them when they are there, so a .NET → .NET move keeps them.

| Where | Key |
| --- | --- |
| `pages[]` | `template` (the page's template; without it the importer uses `page`, or `home` for the home page). |
| `pages[]`, `posts[]` `metadata` | SEO, under MewCMS's own metadata keys `seo_title`, `seo_description`, `seo_keywords`, `seo_og_image`, plus `seo_canonical` and `seo_noindex` (true). The other keys of `metadata` are the custom field values. |
| `tags[]` | `language` (tags are per language in MewCMS .NET). |
| `custom_fields[]` | `post_type` (slug of the post type a .NET group belongs to; `null` for page groups). |
| `forms[]` | `submit_label`, `success_message`, `color`; per field `required` and `placeholder` (MewCMS asks for every active field). |
| `leads[]` | `archived`. |

## Known differences between the products

- Custom field groups: in MewCMS a group belongs to one site or, like every group made before groups could belong to a site, is shared
  by all sites; in MewCMS .NET a group belongs to one site and is for the pages of one template or for one post type. Importing into .NET makes one group per place the content uses it.
- MewCMS's built-in `post` type is `blog` in MewCMS .NET.
- Roles and their permissions don't travel (RBAC differs); users are matched to a role by name and come in inactive, without a password.
- Code themes travel by slug only. Both products ship `default`, `journal` and `velvet`; a site whose code theme is missing at the
  destination gets `default`, and the import report says so.
- Not exported: revisions, AI usage, the activity log.

## Importing into MewCMS

`App\Support\SiteImporter` follows the steps of MewCMS .NET's importer: languages (added to the install and the site), media (same
path, or `-2`... when another file is there; every `/storage/<path>` of the export gets the new address), theme, site data and layout
settings (only what is empty), theme texts, post types, field groups (created in the imported site; one the site already has with the
same name is used as it is), tags and reusable blocks (shared: an existing one with the same name, slug or key is used as it is, never
changed), users (new ones inactive with a random password, role by name), forms with their
leads, sliders, pages (tree, languages, translation groups, trash), posts (an export of MewCMS .NET maps its `blog` type to `post`),
menus and redirects. A failing item is reported and the rest carries on; importing again only adds what is missing.
