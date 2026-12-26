<?php

use App\Models\CmsForm;
use App\Models\CmsLang;
use App\Models\CmsMedia;
use App\Models\CmsMenu;
use App\Models\CmsMenuItem;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\CmsRegister;
use App\Models\CmsSite;
use App\Models\CmsTag;
use App\Models\User;
use App\Support\SiteExporter;
use App\Support\SiteImporter;
use App\Support\Sites;
use App\Support\Themes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Storage::fake('public');
    $this->seed();
    $this->source = CmsSite::where('default', true)->first();
    $this->es = CmsLang::where('iso', 'es')->first();
    $this->target = CmsSite::create(['name' => 'Copia', 'domains' => ['copia.test'], 'theme' => 'journal', 'lang_id' => $this->es->id, 'active' => true]);
    $this->file = sys_get_temp_dir().'/mewcms-import-'.uniqid().'.zip';
});

afterEach(function (): void {
    @unlink($this->file);
});

/** A .zip with $data as export.json and $files (path → contents). */
function exportZip(string $file, array $data, array $files = []): string
{
    $zip = new ZipArchive;
    $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('export.json', json_encode($data));
    foreach ($files as $path => $contents) {
        $zip->addFromString($path, $contents);
    }
    $zip->close();

    return $file;
}

it('moves a site to another site of the install: tree, media, tags, forms with leads, menus and redirects', function (): void {
    Storage::disk('public')->put('media/2026/12/portada.jpg', 'jpeg bytes');
    CmsMedia::create(['disk' => 'public', 'path' => 'media/2026/12/portada.jpg', 'filename' => 'portada.jpg', 'mime' => 'image/jpeg', 'size' => 10, 'alt' => 'Portada']);
    $tag = CmsTag::create(['name' => 'Noticias', 'slug' => 'noticias']);
    Sites::as($this->source, function () use ($tag): void {
        $parent = CmsPage::create(['lang_id' => $this->es->id, 'title' => 'Nosotros', 'slug' => 'nosotros', 'status' => 'published', 'published_at' => now(),
            'metadata' => ['seo_title' => 'Quiénes somos']]);
        $child = CmsPage::create(['lang_id' => $this->es->id, 'parent_id' => $parent->id, 'title' => 'Equipo', 'slug' => 'equipo', 'status' => 'draft',
            'blocks' => [['id' => 'b1', 'type' => 'rich_text', 'data' => ['html' => '<p><img src="/storage/media/2026/12/portada.jpg"></p>']]]]);
        $child->tags()->sync([$tag->id]);
        CmsPost::create(['user_id' => 1, 'lang_id' => $this->es->id, 'post_type' => 'post', 'title' => 'Hola', 'slug' => 'hola', 'status' => 'published', 'published_at' => now()]);
        $form = CmsForm::create(['name' => 'Contacto', 'alias' => 'contacto', 'active' => true]);
        $field = $form->fields()->create(['name' => 'Empresa', 'alias' => 'empresa', 'type' => 'text', 'active' => true]);
        $lead = DB::table('cms_registers')->insertGetId(['form_id' => $form->id, 'name' => 'Ana', 'email' => 'ana@example.com', 'created_at' => now()->subDay()]);
        DB::table('cms_register_fields')->insert(['register_id' => $lead, 'field_id' => $field->id, 'value' => 'ACME']);
        $menu = CmsMenu::create(['lang_id' => $this->es->id, 'name' => 'Principal', 'slug' => 'principal', 'active' => true]);
        CmsMenuItem::create(['menu_id' => $menu->id, 'title' => 'Nosotros', 'article_id' => $parent->id, 'position' => 1, 'active' => true]);
    });
    DB::table('cms_redirects')->insert(['site_id' => $this->source->id, 'from_path' => 'viejo', 'to_path' => 'nosotros', 'status_code' => 301]);
    (new SiteExporter($this->source))->write($this->file);

    $report = (new SiteImporter($this->target))->import($this->file);

    expect($report['errors'])->toBe([]);
    Sites::as($this->target, function () use ($tag): void {
        $equipo = CmsPage::where('uri', 'nosotros/equipo')->first();
        expect(CmsPage::where('uri', 'nosotros')->value('metadata'))->toMatchArray(['seo_title' => 'Quiénes somos'])
            ->and($equipo->status)->toBe('draft')
            ->and($equipo->tags()->pluck('cms_tags.id')->all())->toBe([$tag->id])
            ->and(json_encode($equipo->blocks, JSON_UNESCAPED_SLASHES))->toContain('/storage/media/2026/12/portada')
            ->and(CmsPost::where('slug', 'hola')->value('post_type'))->toBe('post')
            ->and(CmsMenuItem::whereIn('menu_id', CmsMenu::pluck('id'))->value('article_id'))->toBe(CmsPage::where('uri', 'nosotros')->value('id'))
            ->and(DB::table('cms_redirects')->where('site_id', $this->target->id)->value('to_path'))->toBe('nosotros');
        $form = CmsForm::where('alias', 'contacto')->first();
        $lead = CmsRegister::where('form_id', $form->id)->first();
        expect($lead->email)->toBe('ana@example.com')
            ->and(DB::table('cms_register_fields')->where('register_id', $lead->id)->value('value'))->toBe('ACME');
    });
    // The site keeps the theme of the export, which is installed here
    expect($this->target->fresh()->theme)->toBe($this->source->theme);

    // Again: nothing is duplicated
    $again = (new SiteImporter($this->target))->import($this->file);
    expect(collect($again['steps'])->firstWhere('name', 'Páginas')['created'])->toBe(0);
});

it('imports an export of MewCMS .NET: blog posts, SEO metadata, languages and its uploaded theme', function (): void {
    Themes::$uploadRoot = sys_get_temp_dir().'/mewcms-themes-'.uniqid();
    exportZip($this->file, [
        'format' => 'mewcms-export', 'version' => 2, 'source' => ['app' => 'mewcms-net'],
        'site' => ['language' => 'es', 'languages' => ['es', 'en'], 'theme' => 'viajero', 'title' => 'Viajes'],
        'theme' => ['slug' => 'viajero', 'name' => 'Viajero', 'kind' => 'uploaded', 'layout' => 'journal', 'files' => 'theme/'],
        'languages' => [['iso' => 'es', 'name' => 'Español'], ['iso' => 'en', 'name' => 'English']],
        'media' => [['id' => 1, 'path' => '0193/foto.png', 'file' => 'files/0193/foto.png', 'variants' => ['0193/foto-300.webp'], 'mime' => 'image/png', 'alt' => 'Foto']],
        'post_types' => [['id' => 1, 'name' => 'Blog', 'slug' => 'blog']],
        'pages' => [
            ['id' => 1, 'parent_id' => null, 'language' => 'es', 'translation_group' => 'g1', 'title' => 'Inicio', 'slug' => 'home', 'status' => 'published',
                'blocks' => [['id' => 'a', 'type' => 'rich_text', 'data' => ['html' => '<img src="/storage/0193/foto-300.webp">']]], 'metadata' => ['seo_title' => 'Viajes'], 'template' => 'home'],
            ['id' => 2, 'parent_id' => null, 'language' => 'en', 'translation_group' => 'g1', 'title' => 'Home', 'slug' => 'home', 'status' => 'published', 'blocks' => []],
        ],
        'posts' => [['id' => 1, 'post_type' => 'blog', 'language' => 'es', 'title' => 'Lima', 'slug' => 'lima', 'status' => 'published', 'blocks' => [], 'author' => 'nuevo@viajes.test']],
        'users' => [['email' => 'Nuevo@Viajes.test', 'name' => 'Nuevo', 'role' => 'Editor', 'active' => true]],
    ], [
        'files/0193/foto.png' => 'png bytes',
        'theme/theme.json' => json_encode(['name' => 'Viajero', 'layout' => 'journal', 'styles' => ['css/main.css']]),
        'theme/css/main.css' => 'body{color:teal}',
    ]);

    try {
        $report = (new SiteImporter($this->target))->import($this->file);

        expect($report['errors'])->toBe([])
            ->and($this->target->fresh()->theme)->toBe('viajero')
            ->and($this->target->fresh()->title)->toBe('Viajes')
            ->and(Themes::all()['viajero']['uploaded'])->toBeTrue()
            ->and($this->target->langs()->pluck('iso')->all())->toContain('en');
        Sites::as($this->target, function (): void {
            $home = CmsPage::where('lang_id', $this->es->id)->where('uri', 'home')->first();
            $media = CmsMedia::where('path', '0193/foto.png')->first();
            expect($home->metadata['seo_title'])->toBe('Viajes')
                ->and(json_encode($home->blocks, JSON_UNESCAPED_SLASHES))->toContain('/storage/0193/foto.png')
                ->and($media->alt)->toBe('Foto')
                ->and($home->translation_group)->not->toBeNull()
                ->and(CmsPage::where('lang_id', '!=', $this->es->id)->value('translation_group'))->toBe($home->translation_group)
                ->and(CmsPost::where('slug', 'lima')->value('post_type'))->toBe('post');
        });
        $user = User::where('email', 'nuevo@viajes.test')->first();
        expect($user->active)->toBeFalsy()->and(CmsPost::withoutGlobalScopes()->where('slug', 'lima')->value('user_id'))->toBe($user->id);
    } finally {
        File::deleteDirectory(Themes::uploadPath());
        Themes::$uploadRoot = null;
        Themes::flush();
    }
});

it('gives the site the default theme when the built theme of the export is missing here, and says so', function (): void {
    exportZip($this->file, ['format' => 'mewcms-export', 'version' => 1, 'site' => ['language' => 'es', 'theme' => 'emsal']]);

    $report = (new SiteImporter($this->target))->import($this->file);

    expect($this->target->fresh()->theme)->toBe('default')
        ->and($report['errors'][0])->toContain('«emsal»')->toContain('«default»');
});

it('refuses a file that is not a site export', function (): void {
    exportZip($this->file, ['format' => 'mewcms-export', 'version' => 9]);
    expect(fn () => (new SiteImporter($this->target))->import($this->file))->toThrow(ValidationException::class);
});

it('imports from the admin only for super admins and only into an empty site', function (): void {
    exportZip($this->file, ['format' => 'mewcms-export', 'version' => 2, 'site' => ['language' => 'es', 'title' => 'Desde el admin']]);
    $upload = fn () => ['file' => new UploadedFile($this->file, 'sitio.zip', 'application/zip', null, true)];

    $editor = User::factory()->create();
    grantPermissions($editor, ['sites' => 'administrar']);
    $this->actingAs($editor)->post("/admin/sites/{$this->target->id}/import", $upload())->assertForbidden();

    $admin = User::where('username', 'admincms')->first();
    $this->actingAs($admin)->post("/admin/sites/{$this->target->id}/import", $upload())
        ->assertRedirect("/admin/sites/{$this->target->id}/edit")->assertSessionHas('import_report');
    expect($this->target->fresh()->title)->toBe('Desde el admin');

    // A site with content: refused
    Sites::as($this->source, fn () => CmsPage::create(['lang_id' => $this->es->id, 'title' => 'Algo', 'slug' => 'algo', 'status' => 'published']));
    $this->actingAs($admin)->post("/admin/sites/{$this->source->id}/import", $upload())->assertSessionHasErrors('file');
});

/*
 * tests/fixtures/mewcms-net-site.zip is a real export of MewCMS .NET: its integration test imports a MewCMS export (pages in two
 * languages, a tree, SEO, a blog post, a form with a lead, a slider, a menu with a "#" item, a redirect) and exports it again.
 */
it('imports a real export of MewCMS .NET', function (): void {
    $report = (new SiteImporter($this->target))->import(base_path('tests/fixtures/mewcms-net-site.zip'));

    expect($report['errors'])->toBe([])
        ->and($this->target->fresh()->theme)->toBe('journal')
        ->and($this->target->fresh()->title)->toBe('Revista Patitas');
    Sites::as($this->target, function (): void {
        $equipo = CmsPage::where('uri', 'nosotros/equipo')->first();
        $home = CmsPage::where('lang_id', $this->es->id)->where('uri', 'home')->first();
        $media = CmsMedia::where('filename', 'portada.png')->latest('id')->first();
        expect($equipo->status)->toBe('draft')
            ->and(collect($equipo->blocks)->firstWhere('type', 'form')['data']['alias'])->toBe('contacto')
            ->and(json_encode($equipo->blocks, JSON_UNESCAPED_SLASHES))->toContain('/storage/'.$media->path)
            ->and($home->metadata['seo_title'])->toBe('Patitas | Inicio')
            ->and(CmsPage::where('uri', 'home')->where('lang_id', '!=', $this->es->id)->value('translation_group'))->toBe($home->translation_group)
            ->and(CmsPost::where('slug', 'cuidar-a-tu-gato')->value('post_type'))->toBe('post')
            ->and(CmsMenuItem::whereIn('menu_id', CmsMenu::pluck('id'))->whereNull('parent_id')->orderBy('position')->pluck('url')->all())->toBe([null, '#'])
            ->and(CmsRegister::whereIn('form_id', CmsForm::pluck('id'))->count())->toBe(1)
            ->and(DB::table('cms_redirects')->where('site_id', $this->target->id)->value('from_path'))->toBe('/quienes-somos');
    });
});
