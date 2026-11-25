<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Locale-specific attachments: a null locale is the default image used for every language;
 * a row with a locale (e.g. "ar") replaces the default collection for that language only.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mediables', function (Blueprint $table) {
            $table->string('locale', 10)->nullable()->after('collection');
            $table->unique(['media_id', 'mediable_type', 'mediable_id', 'collection', 'locale'], 'mediables_unique_locale_usage');
            $table->index(['mediable_type', 'mediable_id', 'collection', 'locale'], 'mediables_owner_collection_locale');
        });

        Schema::table('mediables', function (Blueprint $table) {
            $table->dropUnique('mediables_unique_usage');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('mediables')->whereNotNull('locale')->delete();

        Schema::table('mediables', function (Blueprint $table) {
            $table->unique(['media_id', 'mediable_type', 'mediable_id', 'collection'], 'mediables_unique_usage');
        });

        Schema::table('mediables', function (Blueprint $table) {
            $table->dropIndex('mediables_owner_collection_locale');
            $table->dropUnique('mediables_unique_locale_usage');
            $table->dropColumn('locale');
        });
    }
};
