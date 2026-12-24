<?php

use App\Models\CmsLang;
use App\Models\CmsPage;
use App\Models\CmsSite;
use App\Models\User;
use App\Support\Sites;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('public');
    Http::fake(['*' => Http::response('', 404)]);
    $this->seed();
    $this->admin = User::where('username', 'admincms')->first();
    $this->lang = CmsLang::where('iso', 'es')->first();
});

it('offers the theme content once after creating a site', function (): void {
    $this->actingAs($this->admin)->post('/admin/sites', ['name' => 'Nuevo', 'theme' => 'default', 'lang_id' => $this->lang->id])
        ->assertRedirect();
    $site = CmsSite::where('name', 'Nuevo')->firstOrFail();

    $this->actingAs($this->admin)->get("/admin/sites/{$site->id}/edit")
        ->assertInertia(fn ($page) => $page->where('offerThemeContent.hasContent', false)->has('offerThemeContent.theme'));
    $this->actingAs($this->admin)->get("/admin/sites/{$site->id}/edit")
        ->assertInertia(fn ($page) => $page->where('offerThemeContent', null));
});

it('loads the theme content into an empty site and keeps its name', function (): void {
    $site = CmsSite::create(['name' => 'Mi sitio', 'theme' => 'default', 'lang_id' => $this->lang->id, 'active' => true]);

    $this->actingAs($this->admin)->post("/admin/sites/{$site->id}/theme-content")->assertRedirect('admin/sites');

    expect($site->fresh()->name)->toBe('Mi sitio')
        ->and(Sites::as($site, fn () => CmsPage::count()))->toBeGreaterThan(0);
});

it('replaces content only when asked', function (): void {
    $site = CmsSite::create(['name' => 'Con contenido', 'theme' => 'default', 'lang_id' => $this->lang->id, 'active' => true]);
    Sites::as($site, fn () => CmsPage::create(['lang_id' => $this->lang->id, 'title' => 'Mía', 'slug' => 'mia', 'status' => 'published', 'published_at' => now()]));

    $this->actingAs($this->admin)->post("/admin/sites/{$site->id}/theme-content")->assertSessionHasErrors('error');
    expect(Sites::as($site, fn () => CmsPage::where('slug', 'mia')->exists()))->toBeTrue();

    $this->actingAs($this->admin)->post("/admin/sites/{$site->id}/theme-content", ['replace' => true])->assertRedirect('admin/sites');
    expect(Sites::as($site, fn () => CmsPage::where('slug', 'mia')->exists()))->toBeFalse()
        ->and(Sites::as($site, fn () => CmsPage::count()))->toBeGreaterThan(0);
});
