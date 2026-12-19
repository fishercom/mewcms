<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Simplifies tags by removing the single-row legacy cms_taxonomies parent table,
 * dropping taxonomy_id from cms_taxonomy_terms, enforcing a unique slug index,
 * and renaming cms_taxonomy_terms to cms_tags. All existing tags and pivot links
 * (cms_page_term, cms_post_term) are preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cms_taxonomy_terms')) {
            if (Schema::hasColumn('cms_taxonomy_terms', 'taxonomy_id')) {
                foreach (Schema::getForeignKeys('cms_taxonomy_terms') as $fk) {
                    if ($fk['columns'] === ['taxonomy_id']) {
                        $target = Schema::getConnection()->getDriverName() === 'sqlite' ? ['taxonomy_id'] : $fk['name'];
                        Schema::table('cms_taxonomy_terms', fn (Blueprint $table) => $table->dropForeign($target));
                    }
                }

                foreach (Schema::getIndexes('cms_taxonomy_terms') as $index) {
                    if ($index['columns'] === ['taxonomy_id', 'slug']) {
                        Schema::table('cms_taxonomy_terms', fn (Blueprint $table) => $table->dropUnique($index['name']));
                    }
                }

                Schema::table('cms_taxonomy_terms', function (Blueprint $table): void {
                    $table->dropColumn('taxonomy_id');
                });
            }

            $hasSlugUnique = collect(Schema::getIndexes('cms_taxonomy_terms'))
                ->contains(fn (array $index): bool => $index['columns'] === ['slug'] && ($index['unique'] ?? false));

            if (! $hasSlugUnique) {
                Schema::table('cms_taxonomy_terms', function (Blueprint $table): void {
                    $table->unique('slug');
                });
            }

            if (! Schema::hasTable('cms_tags')) {
                Schema::rename('cms_taxonomy_terms', 'cms_tags');
            }
        }

        Schema::dropIfExists('cms_taxonomies');
    }

    public function down(): void
    {
        if (! Schema::hasTable('cms_taxonomies')) {
            Schema::create('cms_taxonomies', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('description')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        $tagTaxonomyId = DB::table('cms_taxonomies')->where('slug', 'etiquetas')->value('id')
            ?? DB::table('cms_taxonomies')->insertGetId([
                'name' => 'Etiquetas',
                'slug' => 'etiquetas',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        if (Schema::hasTable('cms_tags') && ! Schema::hasTable('cms_taxonomy_terms')) {
            Schema::rename('cms_tags', 'cms_taxonomy_terms');
        }

        if (Schema::hasTable('cms_taxonomy_terms') && ! Schema::hasColumn('cms_taxonomy_terms', 'taxonomy_id')) {
            foreach (Schema::getIndexes('cms_taxonomy_terms') as $index) {
                if ($index['columns'] === ['slug'] && ($index['unique'] ?? false)) {
                    Schema::table('cms_taxonomy_terms', fn (Blueprint $table) => $table->dropUnique($index['name']));
                }
            }

            Schema::table('cms_taxonomy_terms', function (Blueprint $table) use ($tagTaxonomyId): void {
                $table->unsignedBigInteger('taxonomy_id')->default($tagTaxonomyId)->after('id');
                $table->foreign('taxonomy_id')->references('id')->on('cms_taxonomies')->cascadeOnDelete();
                $table->unique(['taxonomy_id', 'slug']);
            });
        }
    }
};
