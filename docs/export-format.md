# Site export format (`cms:export`)

The admin has the same export as a button: Sitios Web → Editar → "Exportar sitio" downloads the .zip of that site (leads and users included).

`php artisan cms:export [file] [--site=ID] [--without-leads] [--without-users]` writes one site to a `.zip`:

- `export.json`: the data below.
- `theme/<path>`: only when the site uses an uploaded theme, its files in the shape a theme .zip is uploaded in
  (`theme.json` at `theme/theme.json`).
- `files/<path>`: every media file of the library (not in the trash), at the path it has on the `public` disk, plus the files
  the content points at (`/storage/...`) that are on that disk but not in the library, such as uploads of the old file manager.

It is meant for moving a site to another installation, of MewCMS or of MewCMS .NET, in either direction: both write and read
this format, so it names nothing that belongs to Laravel or .NET (ids are only references inside the file, dates are ISO 8601,
locales lower case). Data is
read from the tables as stored, without model events or scopes.

## Upgrading an old site first

The exporter reads the current schema. For a site running an older MewCMS:

1. Load its database and its `storage/app/public` folder into an install of the current MewCMS.
2. `php artisan migrate` brings the schema up to date (pages, custom fields, tags, multisite, media...). Tried from the
   September 2026 schema (`cms_articles`, `cms_schemas`, taxonomies).
3. `php artisan cms:export`.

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

Shared data (media, tags, post types, custom field groups, reusable blocks, users) goes with every site.
References use the ids of this export (`parent_id`, `tag_ids`, `custom_field_id`, `page_id`, `form_id`).
Media appear in content as their public address (`/storage/media/...`, sometimes with the site's domain
in front); an importer replaces those addresses with the new ones.
