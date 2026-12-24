<p align="center">
  <h1 align="center">🐾 MewCMS</h1>
  <p align="center">
    <strong>The Modern, Type-Safe Open-Source CMS for High-Performance Websites</strong>
  </p>
  <p align="center">
    <a href="https://mewcms.com"><strong>mewcms.com</strong></a> &bull;
    <a href="https://deepsoft.lat"><strong>deepsoft.lat</strong></a> &bull;
    <a href="#-quick-start--installation"><strong>Quick Start</strong></a> &bull;
    <a href="#-system-architecture"><strong>Architecture</strong></a> &bull;
    <a href="#-core-workflows"><strong>System Flows</strong></a> &bull;
    <a href="https://discord.gg/cW73D226a"><strong>Discord</strong></a>
  </p>
  <p align="center">
    <img src="https://img.shields.io/badge/License-AGPL%20v3-blue.svg" alt="License: AGPL v3" />
    <img src="https://img.shields.io/badge/PHP-8.3%2B-777bb4.svg" alt="PHP Version" />
    <img src="https://img.shields.io/badge/Laravel-12.x-ff2d20.svg" alt="Laravel 12" />
    <img src="https://img.shields.io/badge/Inertia.js-2.0-9553e9.svg" alt="Inertia.js 2.0" />
    <img src="https://img.shields.io/badge/React-19.x-61dafb.svg" alt="React 19" />
    <img src="https://img.shields.io/badge/TypeScript-5.x-3178c6.svg" alt="TypeScript" />
    <img src="https://img.shields.io/badge/TailwindCSS-4.x-38bdf8.svg" alt="Tailwind CSS 4" />
  </p>
</p>

---

## 🌟 About MewCMS

**MewCMS** is an open-source, hybrid headless & monolithic Content Management System designed to give developers, agencies, and content creators the best possible experience when building and publishing modern websites. 

Combining the rock-solid foundation of **Laravel 12** with the reactivity and speed of **Inertia.js v2**, **React 19**, and **Tailwind CSS v4**, MewCMS eliminates traditional CMS clunkiness. You get instant Single-Page Application (SPA) navigation, full server-driven data integrity, custom schema generation, and a fluid admin interface without managing decoupled REST/GraphQL boilerplate.

> 🤝 **Collaboration & Community**:  
> MewCMS is an open CMS built for collaboration. We believe in creating a welcoming ecosystem where the community can share themes, custom post types, schemas, and improvements.  
> 
> This project is proudly developed in collaboration with [**deepsoft.lat**](https://deepsoft.lat). Explore our official portal at [**mewcms.com**](https://mewcms.com).

---

## ⚡ Key Features

- 🧩 **Dynamic Schema Engine (`CmsSchema`)**: Create custom content schemas with dynamic fields (text, textarea, repeater, images) without altering database tables or writing backend migrations.
- 📝 **Flexible Content System**: Full support for hierarchical Pages (`CmsArticle`, each with an optional parent for breadcrumbs), Custom Post Types (`CmsPostType`), and blog posts (`CmsPost`). Each post type chooses how its public listing is paged and sorted, and a post's page gets up to six related posts that share a tag.
- 📚 **Listing pages found from the content**: the published page that shows a *Lista de posts* of a kind of entry (in a block, inside columns, or in a field of its template) is that kind's listing page. Its entries take their banner, breadcrumb and back link from it, with nothing to set up. When several pages list the same kind, the editor lets you pick the main one, and *Tipos de contenido* shows the page it found.
- 🧱 **Block Editor**: Pages are built from CMS blocks, blocks a theme brings, and reusable blocks. Previews are drawn in a frame with the site's own theme stylesheet and web fonts, and blocks with a slider or a list of posts show what the public page will get.
- 🤖 **AI Writing Assistant** (*Asistente IA*): Drafts outlines, pages and metadata, improves single blocks and suggests translations. Each theme chooses which block types the assistant may draft with (`ai_blocks`). Its settings (budget, tone, audience) are for super admins.
- 🎞️ **Sliders**: Slides can carry an image for phones, a video, a secondary image (a cut-out, icon or logo), a button text and a *dark text* option. A page gets every slider its fields name, so one template can show several. The admin lists sliders by name.
- 🏷️ **Tags**: Tags with slug generation and public listings at `/tag/{slug}` (`CmsTag`). Old `/category/{slug}` addresses redirect to the matching tag.
- 🖼️ **TipTap WYSIWYG & Media Drawer**: Rich-text editing powered by TipTap, paired with the `QuickMediaDrawer` slide-out panel for fast folder navigation, drag-and-drop file uploads, and image insertion via Laravel Filemanager.
- 🗂️ **Visual Menu Builder**: Drag-and-drop structural editor with nested parent-child items, custom URLs, and automatic target article resolution.
- 📬 **Dynamic Form & Lead Engine**: Build custom contact forms (`CmsForm`), accept submissions via public JSON API (`/api/forms/submit`), store leads (`CmsRegister`), and trigger notifications (`CmsNotify`).
- 📊 **Executive Admin Dashboard**: Real-time operational widgets, interactive SVG trend charts (Articles vs. Leads, activity logs), quick action consoles, and complete audit trails (`AdmLog`).
- 🌐 **Multi-Site & Multi-Language**: One install and one build serve several sites, each picked by its domain (`CmsSite`), with its own pages, posts, menus, forms, sliders, redirects and layout settings. Built-in multi-language translation management (`CmsLang`, `CmsTranslation`).
- 🎨 **Themes**: Each site chooses a theme from `resources/themes/<theme>`: its own pages, stylesheet and assets, falling back to the default theme for any page it does not change.
- 🔍 **Native SEO & Discovery**: Automated dynamic XML sitemaps (`/sitemap.xml`), configurable `robots.txt`, and full OpenGraph social metadata out of the box.
- 🔐 **Granular Access Control**: Role-based permissions across profiles (Super Admin, Admin, Webmaster) mapped to individual modules and actions.
- 🏢 **Client Branding** (*Marca del panel*): Super admins can replace MewCMS's logo in the admin sidebar, the login screen and the footer with the client's name, subtitle, wide logo (with an optional dark version) and square icon. A name alone is enough: its initial becomes the icon. Uploaded SVG logos are cleaned to an allow-list of drawing elements. MewCMS's own logo files (horizontal, stacked and wordmark, in light, dark and one colour) are in [`public/brand`](public/brand).

---

## 🏗️ System Architecture

MewCMS uses an Inertia-powered monolithic architecture: Laravel handles business logic, security, and persistence, while React 19 and Tailwind CSS render the UI seamlessly through Inertia adapters.

```mermaid
flowchart TB
    subgraph ClientLayer ["Client Layer (Browser)"]
        PublicUser["Public Visitor"]
        AdminUser["Content Editor / Admin"]
    end

    subgraph AppLayer ["Laravel 12 Application Layer"]
        Router["HTTP Kernel & Router (routes/web.php, routes/admin.php)"]
        AuthMiddleware["Authentication & Role Middleware (ACL)"]
        
        subgraph Controllers ["Controllers"]
            FrontCtrl["FrontController<br/>(Catch-all Dynamic Slug Resolver)"]
            AdminCtrl["Admin Controllers<br/>(Articles, Schemas, Taxonomies, Menus, Media)"]
            FormCtrl["Form API Controller<br/>(Lead Capture & Validation)"]
        end

        subgraph Services ["Core Engines & Models"]
            SchemaEngine["Schema Engine (CmsSchema)<br/>Dynamic Fields & Repeaters"]
            ContentEngine["Content Models (CmsArticle, CmsPost, CmsMenu)"]
            TaxonomyEngine["Tags (CmsTag)"]
            MediaEngine["Media & File Manager (LFM & QuickMediaDrawer)"]
        end
    end

    subgraph PresentationLayer ["Inertia.js + React 19 Frontend"]
        InertiaBridge["HandleInertiaRequests (Global Menus, Auth State, Flash)"]
        PublicViews["Public Templates (Home, Page, Post, Taxonomy, Search)"]
        AdminUI["Admin UI (TipTap Editor, Visual Menu Builder, Analytics Charts)"]
    end

    subgraph DataLayer ["Data & Storage Layer"]
        DB[("Database (SQLite / MySQL / PostgreSQL)")]
        StorageDisk["Public Storage Disk (storage/app/public)"]
    end

    PublicUser -->|"GET Request (/slug)"| Router
    AdminUser -->|"Admin Dashboard Actions"| Router

    Router --> AuthMiddleware
    Router --> FrontCtrl
    Router --> FormCtrl
    AuthMiddleware --> AdminCtrl

    FrontCtrl --> SchemaEngine
    FrontCtrl --> ContentEngine
    FrontCtrl --> TaxonomyEngine
    AdminCtrl --> MediaEngine
    AdminCtrl --> SchemaEngine

    FrontCtrl --> InertiaBridge
    AdminCtrl --> InertiaBridge

    InertiaBridge --> PublicViews
    InertiaBridge --> AdminUI

    SchemaEngine --> DB
    ContentEngine --> DB
    TaxonomyEngine --> DB
    FormCtrl --> DB
    MediaEngine --> StorageDisk
```

---

## 🔄 Core Workflows

### 1. Dynamic Public Page Resolution Flow

When a visitor navigates to any URL, `FrontController` resolves the hierarchy and dynamic schemas automatically:

```mermaid
sequenceDiagram
    autonumber
    actor Visitor as Public Visitor
    participant Router as Laravel Router
    participant Front as FrontController
    participant DB as Eloquent Models (Article / CPT)
    participant Inertia as Inertia Response
    participant React as React Template (Page / Home / Post)

    Visitor->>Router: GET /about-us or /blog/first-post
    Router->>Front: show(request, slug)
    alt Matches Custom Post Type
        Front->>DB: Query CmsPostType & CmsPost by slug
    else Standard CMS Page
        Front->>DB: Query CmsArticle with Schema & Taxonomies
    end
    DB-->>Front: Content Record & Dynamic Fields
    Front->>DB: Fetch Active Menus (Header/Footer) & Sidebar Data
    DB-->>Front: Navigation & Taxonomy Tree
    Front->>Inertia: Render mapped front_view template
    Inertia-->>React: Hydrate React Props (Article, Schema Data, Menus)
    React-->>Visitor: Rendered Fast SPA Page
```

---

### Multisite & Themes

- **Sites** (Admin → Sites) have a name, domains (one per line), a site URL, a main language, a theme (picked from preview cards, with the colours and font the theme lets each site change), and their own browser title, default description and favicon. A request is matched to the site whose domain it uses; an unknown domain (for example a preview URL) gets the default site. With no sites configured nothing is scoped.
- **Content per site**: pages, posts, menus, sliders, forms (and their submissions), redirects and the layout settings belong to one site. Slugs, page addresses, form aliases and slider keys only have to be unique within their site. Tags, media, post types, schemas and languages are shared by all sites. A setting with no site applies to every site until a site saves its own.
- **Admin**: the site switcher in the header picks the site you work on; every list and editor then shows that site's content.
- **Themes** carry each site's whole design. Built themes live in `resources/themes/<theme>` (`theme.json`, `screenshot.png`, `css/theme.css`, `front/` pages, `assets/`) and are built in the same `npm run build`; only the site's theme stylesheet is loaded. Uploaded themes are a .zip with `theme.json`, stylesheets, scripts, images and fonts (Admin → Sites → Themes) that use the pages of a built theme, with no build. Each site has its own head and body scripts for Google Analytics and the like. See [`resources/themes/README.md`](resources/themes/README.md) to make one.
- **Themes in their own repository**: a site's theme (and its starting content) can live in a repository of its own. Link or copy it into `resources/themes/<theme>` before building (`ln -s ../../../my-site/theme resources/themes/my-site`): Vite follows the link, and git ignores every theme folder that does not ship with MewCMS, so this repository stays clean.
- **What a theme can declare** in `theme.json`: `"dark_mode": false` keeps its public pages light whatever the visitor's system says; `"ai_blocks"` lists the blocks the AI assistant may draft with; `"layout_fields"` adds the theme's own settings to *Personalizar Layout* (a *Parámetros* tab, saved per site, with any other `layout_*` setting of the site under *Otros parámetros*). A theme can also bring its own block types (`blocks/<key>.json` and `front/blocks/<key>.tsx`), restyle a CMS block, and draw a public form with the `useFrontForm` hook.
- **Bundled themes**: `default` (light and modern with a violet accent and a dark mode, the theme every other theme falls back to), and the two demo themes `velvet` (Velvet Paw Boutique) and `journal` (Velvet Paw Journal).
- **Starting content**: a theme may ship `content/content.json` with its pages, posts, post types, menus, forms, sliders, settings and media. It is optional and only loaded when asked: `php artisan cms:content-import <theme>` (see [Starting content](resources/themes/README.md#starting-content)). `--if-changed` skips the import when the file has not changed since the last one. The file can also hold reusable blocks, rich slides, listing pages and a favicon that points to one of its media files.
- **Deploying**: point every site's domain at the same app, and add each domain to the site in the admin. No separate builds are needed.

---

### Admin Panel

- **Site switcher**: switching sites from a record's editor lands on that module's list, since the record belongs to the previous site.
- **Personalizar Layout** holds the site's layout settings, including the ones its theme declares. The footer credit field accepts `{year}`, replaced by the current year.
- **Settings → Sistema** (user menu, super admins only) holds *Marca del panel*. The routes check the super admin flag too, so module permissions are not enough.
- **Removed modules**: the old *Parámetros* module and the generic *Configuración* editor (`/admin/configs`) are gone. Every setting has its own screen (*Personalizar Layout*, *Asistente IA*, *Marca del panel*), and the `cms_configs` table and its settings stay. Migrations remove their menu entries and permissions; the `cms_parameters` tables are dropped only when empty.
- **Footer**: one credit line, "© 2026 MewCMS · AGPL v3 License", or "© 2026 Client · Powered by MewCMS" with a client brand, plus the CMS version on the right.

### Versioning

The [`VERSION`](VERSION) file holds `major.minor.build`, where the build is the number of the pull request that last changed the CMS (for example `1.0.75`). The admin footer shows it as "MewCMS v1.0.75". Sites built on MewCMS get the file with each upstream merge, so the footer tells which CMS build they run.

---

### 2. Lead Capture & Form Submission Flow

Public forms generate dynamic validation and store records securely:

```mermaid
sequenceDiagram
    autonumber
    actor Visitor as Public Visitor
    participant Form as React Contact Form
    participant API as POST /api/forms/submit
    participant DB as CmsRegister & CmsRegisterField
    participant Mail as Mail Service (CmsNotify)
    actor Admin as Admin Dashboard

    Visitor->>Form: Fills out form and submits
    Form->>API: Send form payload (form_id, fields)
    API->>DB: Validate schema & store submission
    DB-->>API: Registration ID
    API->>Mail: Trigger notification emails to site admins
    API-->>Form: HTTP 200 (Success response)
    Form-->>Visitor: Display success notification
    Admin->>DB: View submission under "Mensajes recibidos"
```

---

### 3. Content Authoring & Publishing Flow

Editors create rich content using schemas, drag-and-drop media, and taxonomies:

```mermaid
flowchart LR
    A["Admin Editor"] -->|"1. Create / Edit"| B["Article / Post"]
    B -->|"2. Select Schema"| C["Dynamic Fields & Repeaters"]
    B -->|"3. Open QuickMediaDrawer"| D["Browse & Upload Images"]
    D -->|"Insert into"| E["TipTap WYSIWYG"]
    B -->|"4. Assign"| F["Tags"]
    B -->|"5. Save & Publish"| G[("Database")]
    G -->|"Cache Update"| H["Live Public Website"]
```

---

## 🚀 Quick Start & Installation

Follow this step-by-step guide to run MewCMS on your local development machine.

### Prerequisites

Ensure your environment meets the following requirements:
- **PHP**: `>= 8.3` (with `pdo_sqlite` or `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `exif`, `gd`)
- **Composer**: `>= 2.2`
- **Node.js**: `>= 20.x` & **npm** `>= 10.x`
- **Database**: SQLite (default for quickstart), MySQL 8.0+, or PostgreSQL

---

### Step 1: Clone the Repository

```bash
git clone https://github.com/mewcms/mewcms.git
cd mewcms
```

---

### Step 2: Install PHP & JavaScript Dependencies

```bash
# Install backend composer packages
composer install

# Install frontend npm dependencies
npm install
```

---

### Step 3: Configure Environment Variables

Duplicate the example environment configuration file:

```bash
cp .env.example .env
php artisan key:generate
```

---

### Step 4: Configure the Database

#### Option A: Quickstart with SQLite (Default)
Create the local database file if it doesn't already exist:

```bash
touch database/database.sqlite
```

Ensure your `.env` contains:
```env
DB_CONNECTION=sqlite
```

#### Option B: MySQL / MariaDB
Update `.env` with your database credentials:
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mewcms
DB_USERNAME=your_username
DB_PASSWORD=your_password
```

---

### Step 5: Run Database Migrations & Seeders

Create the tables and what the admin needs to work: languages, a default site, profiles, the administrator, the admin modules and permissions, and an empty field group for each page template. The seeder adds no site content:

```bash
php artisan migrate --seed
```

> **Default Administrator Credentials:**
> - **Username**: `admincms` (or email: `adminc@mewcms.com`)
> - **Password**: `pwdMewCMS+77`
>
> *(Remember to change these credentials immediately in production!)*

Optionally, load a theme's starting content into the default site. The default theme ships a home page that presents MewCMS, two sliders, the main and footer menus and a contact form:

```bash
php artisan cms:content-import default
```

`php artisan cms:demo-sites` instead builds the two demo sites (a pet boutique with the `velvet` theme and its journal with the `journal` theme) from the starting content of those themes. It replaces all the content, so use it on a fresh install.

`php artisan cms:export` writes a site's content and media to a `.zip`, to move it to another installation or to MewCMS .NET (see [Site export format](docs/export-format.md)).

#### Access control & security settings

- **Profiles and permissions are enforced.** Each admin module has a *Listar* (read) and *Administrar* (create/edit/delete) permission. Assign them to profiles under *Perfiles*; the sidebar only shows modules the user can open. Profiles flagged as super admin bypass these checks.
- **Public registration is off by default.** Set `CMS_ALLOW_REGISTRATION=true` to enable `/register`. Self-registered users get no profile, so they cannot open the admin until an administrator assigns one.
- **The template file editor is limited.** Writing `.tsx` templates from the browser is only allowed for super admins, and only when `CMS_TEMPLATE_EDITOR=true` (enabled by default only when `APP_ENV=local`).
- Page and post HTML is sanitized on save, link fields only accept relative, `http(s)`, `mailto` and `tel` URLs, public form submissions are rate limited, and admin changes and logins are recorded in the audit log (*Logs*).

---

### Step 6: Create the Storage Symlink

Enable public access to uploaded files and media:

```bash
php artisan storage:link
```

---

### Step 7: Launch the Development Servers

You can start both Laravel backend and Vite frontend concurrently using Composer:

```bash
composer dev
```

Or start them in separate terminal windows:

```bash
# Terminal 1: Laravel Backend
php artisan serve

# Terminal 2: Vite Dev Server
npm run dev
```

Visit the application in your browser:
- **Public Website**: [http://localhost:8000](http://localhost:8000)
- **Admin Control Panel**: [http://localhost:8000/admin](http://localhost:8000/admin)

---

## 🛠️ Code Quality, Linting & Testing

MewCMS enforces strict code standards across both PHP and TypeScript.

```bash
# Run automated feature & unit test suite (Pest)
php artisan test

# Verify TypeScript types
npm run types

# Run ESLint check & automatic fixes
npm run lint

# Format frontend resources with Prettier
npm run format

# Compile production assets with Vite
npm run build
```

---

## 🐳 Production Deployment & Docker

MewCMS includes a production-ready, multi-stage `Dockerfile` and automated deployment scripts.

### Docker Multi-Stage Build

Build and run the production container locally:

```bash
# Build the Docker image
docker build -t mewcms:latest .

# Run container on port 8080
docker run -d \
  -p 8080:8080 \
  -e APP_KEY="base64:yourGeneratedKeyHere=" \
  -e RUN_SEED="true" \
  --name mewcms-app \
  mewcms:latest
```

The container automatically:
1. Generates `APP_KEY` if not set.
2. Creates the storage symlink.
3. Executes database migrations (`php artisan migrate --force`).
4. Seeds the database on first boot if `RUN_SEED=true`.
5. With `DEMO_CONTENT=<theme>` (a public demo), reloads that theme's `content/content.json` into the default site whenever the file changes, replacing its pages, posts, menus, forms and sliders. Leave it unset on real sites.
6. Caches routes, configurations, and views (`config:cache`, `route:cache`, `view:cache`).
7. Starts the high-performance runtime server.

### Deploying to Render or VPS

A ready-to-use [`render.yaml`](render.yaml) configuration is included in the project for zero-friction cloud deployment.

#### Server-Side Rendering & Caching

Public pages are server-rendered with Inertia SSR so search engines and social previews get the full HTML (titles, headings, Open Graph tags). The admin panel and account settings stay client-rendered.

- The build runs `npm run build:ssr`, which writes the client assets to `public/build` and the SSR bundle to `bootstrap/ssr`. Dependencies are bundled in, so production only needs Node, not `node_modules`.
- Set `INERTIA_SSR_ENABLED=true`. The Docker image, `start-render.sh` and `nixpacks.toml` then start `php artisan inertia:start-ssr` next to the web server. If the SSR server is down, pages fall back to client-side rendering.
- Navigation, taxonomies, menus, layout settings and the sitemap are cached for an hour and flushed automatically whenever content changes in the admin.

---

## 🤝 Contributing & Community

We are building MewCMS to be the most developer-friendly, flexible open CMS in the ecosystem, and we warmly welcome your contributions!

### Join the Community
- 💬 **[Discord](https://discord.gg/cW73D226a)**: ask questions in `#help`, share what you built in `#showcase`, and meet other contributors.
- 📸 **[Instagram @mewcms](https://www.instagram.com/mewcms)**: short videos of new features.
- ✉️ **support@mewcms.com** for private questions. Please report security issues to this address instead of opening a public issue.

### How You Can Help:
1. **Star & Fork** the repository.
2. **Report Bugs or Suggest Features** via [GitHub Issues](https://github.com/fishercom/mewcms/issues).
3. **Submit Pull Requests**: Ensure tests pass (`php artisan test`) and code is linted (`npm run lint`, `npm run types`).
4. **Build Custom Schemas & Themes**: Share your dynamic templates with the community.

Please review our contribution guidelines and code of conduct before opening pull requests.

---

## 🏢 Credits & Acknowledgments

- **Developed in collaboration with**: [**DeepSoft** (deepsoft.lat)](https://deepsoft.lat)
- **Official Website**: [**mewcms.com**](https://mewcms.com)
- **Core Technology Partners**: [Laravel](https://laravel.com), [Inertia.js](https://inertiajs.com), [React](https://react.dev), [Tailwind CSS](https://tailwindcss.com), [TipTap](https://tiptap.dev).

---

## 📄 License

MewCMS is free software licensed under the **[GNU Affero General Public License v3.0](LICENSE)** (AGPL-3.0-only).

- You can use it to build commercial or non-commercial websites, and you can modify and redistribute it.
- If you modify MewCMS and run it on a server that people use over a network (a website, a hosted CMS, a SaaS), you must offer those users the source code of your modified version under the same license.
