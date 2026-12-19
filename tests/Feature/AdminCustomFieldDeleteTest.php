<?php

use App\Models\CmsPage;
use App\Models\CmsLang;
use App\Models\CmsCustomField;
use App\Models\CmsCustomFieldGroup;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->profile = Profile::create([
        'name' => 'Super Admin',
        'sa' => 1,
        'active' => 1,
    ]);

    $this->user = User::create([
        'username' => 'testadmin',
        'name' => 'Test Admin',
        'email' => 'admin@test.com',
        'password' => bcrypt('password'),
        'profile_id' => $this->profile->id,
        'active' => 1,
    ]);

    $this->group = CmsCustomFieldGroup::create([
        'name' => 'Global Layout Group',
        'active' => 1,
        'layout' => 'front/layout',
        'default' => 0,
    ]);

    $this->lang = CmsLang::create([
        'name' => 'Spanish',
        'code' => 'es',
        'active' => 1,
    ]);
});

it('allows deleting an unassigned schema', function (): void {
    $schema = CmsCustomField::create([
        'name' => 'Unassigned Schema',
        'group_id' => $this->group->id,
        'fields' => [],
        'active' => 1,
    ]);

    $response = $this->actingAs($this->user)->delete("/admin/custom-fields/{$schema->id}");
    $response->assertStatus(302);
    $this->assertDatabaseMissing('cms_custom_fields', ['id' => $schema->id]);
});

it('prevents deleting an assigned schema', function (): void {
    $schema = CmsCustomField::create([
        'name' => 'Assigned Schema',
        'group_id' => $this->group->id,
        'fields' => [],
        'active' => 1,
    ]);

    CmsPage::create([
        'schema_id' => $schema->id,
        'lang_id' => $this->lang->id,
        'title' => 'Assigned Test Article',
        'slug' => 'assigned-test-article',
        'active' => 1,
    ]);

    $response = $this->actingAs($this->user)->delete("/admin/custom-fields/{$schema->id}");
    $response->assertSessionHasErrors(['error']);
    $this->assertDatabaseHas('cms_custom_fields', ['id' => $schema->id]);
});
