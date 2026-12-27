<?php

use App\Models\CmsForm;
use App\Models\CmsLang;
use App\Models\CmsMedia;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\CmsSite;
use App\Models\CmsTag;
use App\Models\User;
use App\Support\SiteExporter;
use App\Support\Themes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
    $this->seed();
    $this->site = CmsSite::where('default', true)->first();
    $this->file = sys_get_temp_dir().'/mewcms-export-'.uniqid().'.zip';
});

afterEach(function (): void {
    @unlink($this->file);
});

function readExport(string $file): array
{
    $zip = new ZipArchive;
    $zip->open($file);
    $data = json_decode($zip->getFromName('export.json'), true);
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $zip->close();

    return [$data, $names];
}

it('exports a site with its content, media files and references by id', function (): void {
    Storage::disk('public')->put('media/2026/12/portada.jpg', 'jpeg bytes');
    $media = CmsMedia::create(['disk' => 'public', 'path' => 'media/2026/12/portada.jpg', 'filename' => 'portada.jpg', 'mime' => 'image/jpeg', 'size' => 10, 'alt' => 'Portada']);
    $tag = CmsTag::create(['name' => 'Noticias', 'slug' => 'noticias']);
    $es = CmsLang::where('iso', 'es')->first();
    $parent = CmsPage::create(['lang_id' => $es->id, 'title' => 'Nosotros', 'slug' => 'nosotros', 'status' => 'published', 'published_at' => now()]);
    $child = CmsPage::create(['lang_id' => $es->id, 'parent_id' => $parent->id, 'title' => 'Equipo', 'slug' => 'equipo', 'status' => 'draft',
        'blocks' => [['id' => 'b1', 'type' => 'rich_text', 'data' => ['html' => '<p><img src="/storage/media/2026/12/portada.jpg"></p>']]]]);
    $child->tags()->sync([$tag->id]);
    $post = CmsPost::create(['user_id' => 1, 'lang_id' => $es->id, 'post_type' => 'post', 'title' => 'Hola', 'slug' => 'hola', 'status' => 'published', 'published_at' => now()]);
    $form = CmsForm::create(['name' => 'Contacto', 'alias' => 'contacto', 'active' => true]);
    $field = $form->fields()->create(['name' => 'Empresa', 'alias' => 'empresa', 'type' => 'text', 'active' => true]);
    $form->fields()->create(['name' => 'Servicio', 'alias' => 'servicio', 'type' => 'select', 'options' => ['Web', 'SEO'], 'active' => true]);
    $lead = DB::table('cms_registers')->insertGetId(['form_id' => $form->id, 'name' => 'Ana', 'email' => 'ana@example.com', 'created_at' => now()]);
    DB::table('cms_register_fields')->insert(['register_id' => $lead, 'field_id' => $field->id, 'value' => 'ACME']);
    DB::table('cms_redirects')->insert(['site_id' => $this->site->id, 'from_path' => 'viejo', 'to_path' => 'nosotros', 'status_code' => 301]);

    $this->artisan('cms:export', ['file' => $this->file])->assertSuccessful();
    [$data, $names] = readExport($this->file);

    expect($data['format'])->toBe('mewcms-export')
        ->and($data['version'])->toBe(2)
        ->and($data['theme'])->toMatchArray(['slug' => $this->site->theme, 'kind' => 'code', 'files' => null])
        ->and($data['site']['language'])->toBe('es')
        ->and($names)->toContain('export.json', 'files/media/2026/12/portada.jpg')
        ->and($data['media'][0])->toMatchArray(['id' => $media->id, 'path' => 'media/2026/12/portada.jpg', 'file' => 'files/media/2026/12/portada.jpg', 'alt' => 'Portada'])
        ->and(collect($data['pages'])->firstWhere('slug', 'equipo'))->toMatchArray([
            'parent_id' => $parent->id, 'language' => 'es', 'status' => 'draft', 'tag_ids' => [$tag->id],
        ])
        ->and(collect($data['pages'])->firstWhere('slug', 'equipo')['blocks'][0]['data']['html'])->toContain('/storage/media/2026/12/portada.jpg')
        ->and($data['posts'][0])->toMatchArray(['id' => $post->id, 'author' => config('cms.admin.email'), 'post_type' => 'post'])
        ->and($data['forms'][0]['fields'][0]['alias'])->toBe('empresa')
        ->and($data['forms'][0]['fields'][1]['options'])->toBe(['Web', 'SEO'])
        ->and($data['leads'][0])->toMatchArray(['form_id' => $form->id, 'email' => 'ana@example.com', 'fields' => ['empresa' => 'ACME']])
        ->and($data['redirects'][0])->toBe(['from' => 'viejo', 'to' => 'nosotros', 'status' => 301])
        ->and($data['users'][0]['email'])->toBe(config('cms.admin.email'))
        ->and($data['users'][0]['role'])->toBe('Super')
        ->and($data['users'][0])->not->toHaveKey('password');
});

it('packs the files of an uploaded theme under theme/', function (): void {
    Themes::$uploadRoot = sys_get_temp_dir().'/mewcms-themes-'.uniqid();
    File::ensureDirectoryExists(Themes::uploadPath('aurora', 'css'));
    File::put(Themes::uploadPath('aurora', 'theme.json'), json_encode(['name' => 'Aurora', 'version' => '1.2.0', 'layout' => 'journal']));
    File::put(Themes::uploadPath('aurora', 'css/main.css'), 'body{color:red}');
    Themes::flush();
    $this->site->update(['theme' => 'aurora']);

    try {
        $this->artisan('cms:export', ['file' => $this->file])->assertSuccessful();
        [$data, $names] = readExport($this->file);

        expect($data['theme'])->toBe(['slug' => 'aurora', 'name' => 'Aurora', 'version' => '1.2.0', 'kind' => 'uploaded', 'layout' => 'journal', 'files' => 'theme/'])
            ->and($names)->toContain('theme/theme.json', 'theme/css/main.css');
    } finally {
        File::deleteDirectory(Themes::uploadPath());
        Themes::$uploadRoot = null;
        Themes::flush();
    }
});

it('leaves out other sites, leads and users when asked', function (): void {
    $other = CmsSite::create(['name' => 'Otro', 'domains' => ['otro.test'], 'theme' => 'default', 'lang_id' => $this->site->lang_id, 'active' => true]);
    (new CmsPage)->forceFill(['site_id' => $other->id, 'lang_id' => $this->site->lang_id, 'title' => 'Ajena', 'slug' => 'ajena', 'status' => 'published'])->save();
    $form = CmsForm::create(['name' => 'Contacto', 'alias' => 'contacto', 'active' => true]);
    DB::table('cms_registers')->insert(['form_id' => $form->id, 'email' => 'ana@example.com']);

    $this->artisan('cms:export', ['file' => $this->file, '--without-leads' => true, '--without-users' => true])->assertSuccessful();
    [$data] = readExport($this->file);

    expect($data['pages'])->toBe([])
        ->and($data['forms'])->toHaveCount(1)
        ->and($data['leads'])->toBe([])
        ->and($data['users'])->toBe([]);
});

it('reports media whose file is missing and exports the rest', function (): void {
    CmsMedia::create(['disk' => 'public', 'path' => 'media/perdida.jpg', 'filename' => 'perdida.jpg', 'mime' => 'image/jpeg', 'size' => 1]);

    $this->artisan('cms:export', ['file' => $this->file])
        ->expectsOutputToContain('Missing file, exported without it: media/perdida.jpg')
        ->assertSuccessful();
    [$data, $names] = readExport($this->file);

    expect($data['media'][0]['file'])->toBeNull()
        ->and($names)->toBe(['export.json']);
});

it('also exports files the content points at that are not in the media library', function (): void {
    Storage::disk('public')->put('photos/1/foto.jpg', 'jpeg bytes');
    CmsPage::create(['lang_id' => $this->site->lang_id, 'title' => 'Vieja', 'slug' => 'vieja', 'status' => 'published',
        'content' => '<p><img src="http://localhost/storage/photos/1/foto.jpg"><img src="/storage/photos/1/no-existe.jpg"></p>']);

    $this->artisan('cms:export', ['file' => $this->file])->assertSuccessful();
    [$data, $names] = readExport($this->file);

    expect($names)->toContain('files/photos/1/foto.jpg')
        ->and($data['media'])->toHaveCount(1)
        ->and($data['media'][0])->toMatchArray(['id' => null, 'path' => 'photos/1/foto.jpg', 'file' => 'files/photos/1/foto.jpg']);
});

it('writes the same data the exporter returns', function (): void {
    $data = (new SiteExporter($this->site))->data();

    expect(array_keys($data))->toBe([
        'format', 'version', 'exported_at', 'source', 'site', 'theme', 'languages', 'settings', 'translations', 'media', 'tags', 'post_types',
        'custom_fields', 'patterns', 'forms', 'leads', 'sliders', 'pages', 'posts', 'menus', 'redirects', 'users',
    ]);
});

it('downloads the site export from the admin', function (): void {
    $admin = User::where('username', 'admincms')->first();
    $response = $this->actingAs($admin)->get("/admin/sites/{$this->site->id}/export");

    $response->assertOk()->assertDownload();
    copy($response->baseResponse->getFile()->getPathname(), $this->file);
    [$data] = readExport($this->file);
    expect($data['format'])->toBe('mewcms-export')->and($data['site']['name'])->toBe($this->site->name);
});

it('does not export a site to a guest or non-super-admin', function (): void {
    $this->get("/admin/sites/{$this->site->id}/export")->assertRedirect();

    $editor = User::factory()->create();
    grantPermissions($editor, ['sites' => 'administrar']);
    $this->actingAs($editor)->get("/admin/sites/{$this->site->id}/export")->assertForbidden();
});
