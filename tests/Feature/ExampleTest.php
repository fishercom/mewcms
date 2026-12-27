<?php

use App\Models\CmsPage;
use App\Models\CmsLang;
use App\Models\CmsCustomField;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns a successful response', function (): void {

    $lang = CmsLang::create([
        'name' => 'English',
        'iso' => 'en',
        'active' => 1,
    ]);

    $schema = CmsCustomField::create([
        'name' => 'Home Schema',
        'type' => 'HOME',
        'active' => 1,
        'fields' => [],
    ]);

    CmsPage::create([
        'schema_id' => $schema->id,
        'lang_id' => $lang->id,
        'title' => 'Home Page',
        'slug' => 'home',
        'active' => 1,
        'metadata' => [],
    ]);

    $response = $this->get('/');

    $response->assertStatus(200);
});
