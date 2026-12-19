<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remove legacy custom field groups (cms_custom_field_groups) and the group_id column
 * from cms_custom_fields. All existing custom fields and their assignments stay intact.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cms_custom_fields') && Schema::hasColumn('cms_custom_fields', 'group_id')) {
            foreach (Schema::getForeignKeys('cms_custom_fields') as $fk) {
                if ($fk['columns'] === ['group_id']) {
                    $target = Schema::getConnection()->getDriverName() === 'sqlite' ? ['group_id'] : $fk['name'];
                    Schema::table('cms_custom_fields', fn (Blueprint $table) => $table->dropForeign($target));
                }
            }

            Schema::table('cms_custom_fields', fn (Blueprint $table) => $table->dropColumn('group_id'));
        }

        Schema::dropIfExists('cms_custom_field_groups');
    }

    public function down(): void
    {
        if (! Schema::hasTable('cms_custom_field_groups')) {
            Schema::create('cms_custom_field_groups', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name');
                $table->string('layout')->default('front');
                $table->boolean('default')->default(false);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        $groupId = DB::table('cms_custom_field_groups')->orderByDesc('default')->orderBy('id')->value('id')
            ?? DB::table('cms_custom_field_groups')->insertGetId([
                'name' => 'Templates',
                'layout' => 'front',
                'default' => true,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        if (Schema::hasTable('cms_custom_fields') && ! Schema::hasColumn('cms_custom_fields', 'group_id')) {
            Schema::table('cms_custom_fields', function (Blueprint $table): void {
                $table->unsignedInteger('group_id')->nullable()->after('id');
            });

            DB::table('cms_custom_fields')->whereNull('group_id')->update(['group_id' => $groupId]);

            Schema::table('cms_custom_fields', function (Blueprint $table): void {
                $table->foreign('group_id')->references('id')->on('cms_custom_field_groups')->cascadeOnDelete();
            });
        }
    }
};
