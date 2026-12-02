<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A note's colour now comes from its group.
     */
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }

    /**
     * Restores the column; each note takes back its group's colour (or the default).
     */
    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->string('color', 16)->default('default')->after('content');
        });

        DB::table('notes')
            ->whereNotNull('note_group_id')
            ->update(['color' => DB::table('note_groups')->select('color')->whereColumn('note_groups.id', 'notes.note_group_id')]);
    }
};
