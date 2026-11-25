<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Public byline name per locale ({"en": "…", "ar": "…"}); blank falls back to the account name.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('author_name')->nullable()->after('timezone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('author_name');
        });
    }
};
