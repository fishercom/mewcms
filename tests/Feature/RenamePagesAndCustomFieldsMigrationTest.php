<?php

use Illuminate\Support\Facades\DB;

it('migrates articles and schemas module rows, revision types, and AI usage keys safely and reversibly', function (): void {
    $migration = require database_path('migrations/2026_12_18_100000_rename_articles_and_schemas_modules.php');

    // Seed legacy production-like rows
    $menuId = DB::table('adm_menus')->insertGetId([
        'name' => 'Test Menu',
        'position' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $articlesModuleId = DB::table('adm_modules')->insertGetId([
        'menu_id' => $menuId,
        'name' => 'Páginas',
        'url' => '/admin/articles',
        'route' => 'articles.index',
        'position' => 1,
        'visible' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $schemasModuleId = DB::table('adm_modules')->insertGetId([
        'menu_id' => $menuId,
        'name' => 'Campos Personalizados',
        'url' => '/admin/schemas',
        'route' => 'schemas.index',
        'position' => 2,
        'visible' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $revisionId = DB::table('cms_revisions')->insertGetId([
        'revisionable_type' => 'App\\Models\\CmsArticle',
        'revisionable_id' => 999,
        'title' => 'Legacy Page',
        'is_autosave' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $aiUsageId = DB::table('cms_ai_usage')->insertGetId([
        'provider' => 'nvidia',
        'model' => 'nvidia/nemotron-3.5-lightning-30b-a3b',
        'action' => 'draft',
        'module' => 'articles',
        'input_tokens' => 100,
        'output_tokens' => 200,
        'cost' => 0,
        'created_at' => now(),
    ]);

    $migration->up();

    expect(DB::table('adm_modules')->where('id', $articlesModuleId)->first(['url', 'route']))
        ->url->toBe('/admin/pages')
        ->route->toBe('pages.index');

    expect(DB::table('adm_modules')->where('id', $schemasModuleId)->first(['url', 'route']))
        ->url->toBe('/admin/custom-fields')
        ->route->toBe('custom-fields.index');

    expect(DB::table('cms_revisions')->where('id', $revisionId)->value('revisionable_type'))
        ->toBe('App\\Models\\CmsPage');

    expect(DB::table('cms_ai_usage')->where('id', $aiUsageId)->value('module'))
        ->toBe('pages');

    // Verify rollback restores original values
    $migration->down();

    expect(DB::table('adm_modules')->where('id', $articlesModuleId)->first(['url', 'route']))
        ->url->toBe('/admin/articles')
        ->route->toBe('articles.index');

    expect(DB::table('adm_modules')->where('id', $schemasModuleId)->first(['url', 'route']))
        ->url->toBe('/admin/schemas')
        ->route->toBe('schemas.index');

    expect(DB::table('cms_revisions')->where('id', $revisionId)->value('revisionable_type'))
        ->toBe('App\\Models\\CmsArticle');

    expect(DB::table('cms_ai_usage')->where('id', $aiUsageId)->value('module'))
        ->toBe('articles');
});
