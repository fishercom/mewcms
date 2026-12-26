<?php

use App\Models\CmsCustomField;
use App\Models\CmsLang;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\CmsSite;
use App\Models\Role;
use App\Models\User;
use App\Support\SiteExporter;
use App\Support\SiteImporter;
use App\Support\Sites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $role = Role::create(['name' => 'Super Admin', 'sa' => 1, 'active' => 1]);
    $this->user = User::create([
        'username' => 'testadmin',
        'name' => 'Test Admin',
        'email' => 'admin@test.com',
        'password' => bcrypt('password'),
        'role_id' => $role->id,
        'active' => 1,
    ]);
    $this->lang = CmsLang::create(['name' => 'Español', 'iso' => 'es', 'active' => 1]);

    // A group made before groups could belong to a site: no current site, so shared
    $this->shared = CmsCustomField::create(['name' => 'Compartido', 'type' => 'PAGE', 'active' => 1, 'fields' => [], 'front_view' => 'front/templates/page']);

    $this->siteA = CmsSite::create(['name' => 'Site A', 'domains' => ['a.test'], 'theme' => 'default', 'default' => true, 'active' => true]);
    $this->siteB = CmsSite::create(['name' => 'Site B', 'domains' => ['b.test'], 'theme' => 'default', 'active' => true]);

    $this->ownA = Sites::as($this->siteA, fn () => CmsCustomField::create(['name' => 'Solo A', 'type' => 'PAGE', 'active' => 1, 'fields' => []]));

    $this->page = fn (CmsSite $site, CmsCustomField $schema, string $slug) => Sites::as($site, fn () => CmsPage::create([
        'schema_id' => $schema->id,
        'lang_id' => $this->lang->id,
        'title' => $slug,
        'slug' => $slug,
        'active' => 1,
        'metadata' => [],
    ]));
});

it('keeps groups without a current site shared and gives new ones the current site', function (): void {
    expect($this->shared->site_id)->toBeNull()
        ->and($this->shared->isShared())->toBeTrue()
        ->and($this->ownA->site_id)->toBe($this->siteA->id);

    Sites::as($this->siteA, fn () => expect(CmsCustomField::pluck('name')->sort()->values()->all())->toBe(['Compartido', 'Solo A']));
    Sites::as($this->siteB, fn () => expect(CmsCustomField::pluck('name')->all())->toBe(['Compartido']));
});

it('creates a group from the admin in the site being edited', function (): void {
    $this->actingAs($this->user)->post('http://b.test/admin/custom-fields', ['name' => 'Solo B', 'fields' => [], 'active' => true])
        ->assertRedirect();

    expect(CmsCustomField::withoutGlobalScopes()->where('name', 'Solo B')->value('site_id'))->toBe($this->siteB->id);
});

it('does not let a page use another site\'s group', function (): void {
    $this->actingAs($this->user)->post('http://b.test/admin/pages', [
        'schema_id' => $this->ownA->id,
        'lang_id' => $this->lang->id,
        'title' => 'Intruso',
        'slug' => 'intruso',
        'active' => true,
    ])->assertSessionHasErrors('schema_id');
});

it('does not delete a shared group that another site uses, nor one used by posts', function (): void {
    ($this->page)($this->siteB, $this->shared, 'en-b');

    $this->actingAs($this->user)->delete('http://a.test/admin/custom-fields/'.$this->shared->id);
    expect(CmsCustomField::withoutGlobalScopes()->whereKey($this->shared->id)->exists())->toBeTrue();

    $post = Sites::as($this->siteA, fn () => CmsPost::create(['title' => 'Post', 'slug' => 'post', 'lang_id' => $this->lang->id, 'user_id' => $this->user->id, 'schema_id' => $this->ownA->id, 'active' => 1]));
    $this->actingAs($this->user)->delete('http://a.test/admin/custom-fields/'.$this->ownA->id);
    expect(CmsCustomField::withoutGlobalScopes()->whereKey($this->ownA->id)->exists())->toBeTrue();

    $post->forceDelete();
    $this->actingAs($this->user)->delete('http://a.test/admin/custom-fields/'.$this->ownA->id);
    expect(CmsCustomField::withoutGlobalScopes()->whereKey($this->ownA->id)->exists())->toBeFalse();
});

it('removes a site\'s own groups when the site is deleted, not the shared ones', function (): void {
    $this->siteB->update(['default' => false]);
    Sites::as($this->siteB, fn () => CmsCustomField::create(['name' => 'Solo B', 'fields' => [], 'active' => 1]));

    $this->siteB->delete();

    expect(CmsCustomField::withoutGlobalScopes()->pluck('name')->sort()->values()->all())->toBe(['Compartido', 'Solo A']);
});

it('rolls back to shared groups and migrates again without touching pages', function (): void {
    ($this->page)($this->siteA, $this->shared, 'en-a');
    ($this->page)($this->siteB, $this->shared, 'en-b');
    $migration = require database_path('migrations/2026_12_26_100000_add_site_id_to_cms_custom_fields.php');

    $migration->down();
    expect(Schema::hasColumn('cms_custom_fields', 'site_id'))->toBeFalse()
        ->and(DB::table('cms_custom_fields')->count())->toBe(2);

    $migration->up();
    $migration->up(); // safe to run twice
    expect(DB::table('cms_custom_fields')->whereNotNull('site_id')->count())->toBe(0)
        ->and(DB::table('cms_pages')->where('schema_id', $this->shared->id)->count())->toBe(2);
});

it('exports the site\'s own and shared groups only, and imports them into the target site', function (): void {
    Storage::fake('public');
    Sites::as($this->siteB, fn () => CmsCustomField::create(['name' => 'Solo B', 'fields' => [], 'active' => 1]));
    ($this->page)($this->siteA, $this->ownA, 'con-grupo');

    $names = collect((new SiteExporter($this->siteA))->data()['custom_fields'])->pluck('name')->sort()->values()->all();
    expect($names)->toBe(['Compartido', 'Solo A']);

    $target = CmsSite::create(['name' => 'Copia', 'domains' => ['copia.test'], 'theme' => 'default', 'lang_id' => $this->lang->id, 'active' => true]);
    $file = sys_get_temp_dir().'/mewcms-cf-'.uniqid().'.zip';
    (new SiteExporter($this->siteA))->write($file);
    $report = (new SiteImporter($target))->import($file);
    @unlink($file);

    expect($report['errors'])->toBe([]);
    // The copies belong to the new site; the originals are untouched
    expect(CmsCustomField::withoutGlobalScopes()->where('site_id', $target->id)->pluck('name')->sort()->values()->all())->toBe(['Compartido', 'Solo A'])
        ->and(CmsCustomField::withoutGlobalScopes()->whereNull('site_id')->count())->toBe(1);
    $page = CmsPage::withoutGlobalScopes()->where('site_id', $target->id)->where('slug', 'con-grupo')->first();
    expect(CmsCustomField::withoutGlobalScopes()->find($page->schema_id)->site_id)->toBe($target->id);
});
