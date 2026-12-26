<?php

use App\Http\Controllers\Admin\AiController;
use App\Http\Controllers\Admin\BlockPatternController;
use App\Http\Controllers\Admin\BlockPreviewController;
use App\Http\Controllers\Admin\ContentRevisionController;
use App\Http\Controllers\Admin\CustomFieldController;
use App\Http\Controllers\Admin\FormController;
use App\Http\Controllers\Admin\LangController;
use App\Http\Controllers\Admin\LayoutController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\PostTypeController;
use App\Http\Controllers\Admin\RedirectController;
use App\Http\Controllers\Admin\RegisterController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SeoReviewController;
use App\Http\Controllers\Admin\SiteController;
use App\Http\Controllers\Admin\SiteLanguageController;
use App\Http\Controllers\Admin\SliderController;
use App\Http\Controllers\Admin\TagController;
use App\Http\Controllers\Admin\TemplateController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Admin\TranslationController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

// Endpoints any admin user may call from shared editor components
Route::middleware(['auth', 'admin.access'])->prefix('admin')->group(function (): void {
    Route::get('api/sliders', [SliderController::class, 'apiList'])->name('sliders.api_list');
    Route::get('api/post-types', [PostTypeController::class, 'apiList'])->name('post-types.api_list');
    Route::post('api/blocks/preview', BlockPreviewController::class)->name('blocks.preview');
    // Site switcher: every admin user picks the site they work on
    Route::post('sites/{site}/switch', [SiteController::class, 'switch'])->name('sites.switch');
    // Language switcher: the language whose pages, posts and texts the admin edits
    Route::post('sites/language/{lang}', [SiteController::class, 'language'])->whereNumber('lang')->name('sites.language');
    Route::get('themes/{theme}/screenshot', [SiteController::class, 'themeScreenshot'])->where('theme', '[a-z0-9_-]+')->name('themes.screenshot');
});

// Themes belong to the Sites module: same permissions, and listed under /admin/sites
Route::middleware(['auth', 'admin.permission:sites'])->prefix('admin/sites/themes')->name('themes.')->group(function (): void {
    Route::get('/', [ThemeController::class, 'index'])->name('index');
    Route::post('/', [ThemeController::class, 'store'])->name('store');
    Route::get('{theme}/download', [ThemeController::class, 'download'])->where('theme', '[a-z0-9_-]+')->name('download');
    Route::delete('{theme}', [ThemeController::class, 'destroy'])->where('theme', '[a-z0-9_-]+')->name('destroy');
});

Route::middleware(['auth', 'admin.permission'])->prefix('admin')->group(function (): void {

    Route::get('custom-fields/root', [CustomFieldController::class, 'root'])->name('custom-fields.root');
    Route::get('custom-fields/{custom_field}/children', [CustomFieldController::class, 'children'])->name('custom-fields.children');

    Route::resource('roles', RoleController::class);
    Route::delete('users/{user}/two-factor', [UserController::class, 'resetTwoFactor'])->name('users.two-factor');
    Route::resource('users', UserController::class);
    Route::resource('langs', LangController::class);
    Route::resource('logs', LogController::class)->only(['index']);
    // Texts of the site's theme: listed and saved together, removed one by one
    Route::get('translations', [TranslationController::class, 'index'])->name('translations.index');
    Route::put('translations', [TranslationController::class, 'update'])->name('translations.update');
    // Missing texts translated by the AI assistant, as suggestions to review before saving
    Route::post('translations/ai', [TranslationController::class, 'suggest'])->middleware('throttle:ai')->name('translations.ai');
    Route::delete('translations/{translation}', [TranslationController::class, 'destroy'])->name('translations.destroy');

    Route::get('ai', [AiController::class, 'index'])->name('ai.index');
    Route::put('ai', [AiController::class, 'update'])->name('ai.update');
    Route::middleware('throttle:ai')->group(function (): void {
        Route::post('ai/test', [AiController::class, 'test'])->name('ai.test');
        Route::post('ai/metadata', [AiController::class, 'metadata'])->name('ai.metadata');
        Route::post('ai/improve-block', [AiController::class, 'improveBlock'])->name('ai.improve-block');
        Route::post('ai/outline', [AiController::class, 'outline'])->name('ai.outline');
        Route::post('ai/draft', [AiController::class, 'draft'])->name('ai.draft');
    });

    // "Preparar versión en …": a new language of the site built from its main language
    Route::get('sites/{site}/languages/{lang}', [SiteLanguageController::class, 'show'])->whereNumber(['site', 'lang'])->name('sites.languages.show');
    Route::post('sites/{site}/languages/{lang}/step', [SiteLanguageController::class, 'step'])->whereNumber(['site', 'lang'])->name('sites.languages.step');
    Route::post('sites/{site}/languages/{lang}/publish', [SiteLanguageController::class, 'publish'])->whereNumber(['site', 'lang'])->name('sites.languages.publish');
    // After a site is created or changes theme: load the theme's example content (content/content.json)
    Route::post('sites/{site}/theme-content', [SiteController::class, 'themeContent'])->whereNumber('site')->name('sites.theme-content');
    // "Exportar sitio" / "Importar sitio desde .zip": the .zip of php artisan cms:export, shared with MewCMS .NET, both ways
    Route::get('sites/{site}/export', [SiteController::class, 'export'])->whereNumber('site')->name('sites.export');
    Route::post('sites/{site}/import', [SiteController::class, 'import'])->whereNumber('site')->name('sites.import');
    Route::resource('sites', SiteController::class);
    Route::resource('custom-fields', CustomFieldController::class);
    Route::resource('forms', FormController::class);
    Route::resource('registers', RegisterController::class);
    // Revisions, autosave and preview of pages and posts (permissions follow each module)
    foreach (['pages', 'posts'] as $contentModule) {
        Route::prefix($contentModule)->name($contentModule.'.')->group(function () use ($contentModule): void {
            Route::post('preview', [ContentRevisionController::class, 'preview'])->name('preview')->defaults('module', $contentModule);
            Route::post('seo-review', [SeoReviewController::class, 'review'])->name('seo-review')->defaults('module', $contentModule);
            Route::get('{id}/revisions', [ContentRevisionController::class, 'index'])->name('revisions.index')->defaults('module', $contentModule);
            Route::get('{id}/revisions/{revisionId}', [ContentRevisionController::class, 'show'])->name('revisions.show')->defaults('module', $contentModule);
            Route::post('{id}/revisions/{revisionId}/restore', [ContentRevisionController::class, 'restore'])->name('revisions.restore')->defaults('module', $contentModule);
            Route::post('{id}/autosave', [ContentRevisionController::class, 'autosave'])->name('autosave')->defaults('module', $contentModule);
            Route::delete('{id}/autosave', [ContentRevisionController::class, 'discardAutosave'])->name('autosave.destroy')->defaults('module', $contentModule);
        });
    }

    Route::post('pages/bulk', [PageController::class, 'bulk'])->name('pages.bulk');
    Route::post('pages/{page}/translate/{lang}', [PageController::class, 'translate'])->whereNumber(['page', 'lang'])->name('pages.translate');
    Route::post('pages/{page}/listing', [PageController::class, 'listing'])->whereNumber('page')->name('pages.listing');
    Route::resource('pages', PageController::class);
    Route::post('pages/sort', [PageController::class, 'sort'])->name('pages.sort');
    Route::post('tags/quick', [TagController::class, 'quickStore'])->name('tags.quick');
    Route::resource('tags', TagController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::post('menus/{menu}/translate', [MenuController::class, 'translate'])->whereNumber('menu')->name('menus.translate');
    Route::resource('menus', MenuController::class);
    Route::post('menus/{menu}/items', [MenuController::class, 'storeItems'])->name('menus.items.store');
    Route::post('menus/{menu}/items/sort', [MenuController::class, 'sortItems'])->name('menus.items.sort');
    Route::delete('menus/items/{item}', [MenuController::class, 'destroyItem'])->name('menus.items.destroy');

    Route::resource('templates', TemplateController::class)->except(['show']);
    Route::resource('redirects', RedirectController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('media/picker', [MediaController::class, 'picker'])->name('media.picker');
    Route::post('media/bulk', [MediaController::class, 'bulk'])->name('media.bulk');
    Route::resource('media', MediaController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['media' => 'medium']);

    Route::resource('sliders', SliderController::class);

    Route::post('block-patterns/quick', [BlockPatternController::class, 'quickStore'])->name('block-patterns.quick');
    Route::resource('block-patterns', BlockPatternController::class)->except(['show']);

    Route::resource('post-types', PostTypeController::class);
    Route::post('posts/bulk', [PostController::class, 'bulk'])->name('posts.bulk');
    Route::post('posts/{post}/translate/{lang}', [PostController::class, 'translate'])->whereNumber(['post', 'lang'])->name('posts.translate');
    Route::resource('posts', PostController::class);

    Route::get('layout', [LayoutController::class, 'index'])->name('layout.index');
    Route::post('layout', [LayoutController::class, 'update'])->name('layout.update');
});

Route::redirect('dashboard', 'admin')->name('dashboard');
