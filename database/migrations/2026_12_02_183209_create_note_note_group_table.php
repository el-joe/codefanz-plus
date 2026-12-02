<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A note may belong to many of its owner's groups: moves every existing notes.note_group_id into the pivot,
     * then drops the column. Deleting a note or a group removes its pivot rows; the notes themselves stay.
     */
    public function up(): void
    {
        Schema::create('note_note_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('note_group_id')->index()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['note_id', 'note_group_id']);
        });

        DB::table('note_note_group')->insertUsing(
            ['note_id', 'note_group_id', 'created_at', 'updated_at'],
            DB::table('notes')
                ->whereNotNull('note_group_id')
                ->select(['id', 'note_group_id'])
                ->selectRaw('CURRENT_TIMESTAMP')
                ->selectRaw('CURRENT_TIMESTAMP'),
        );

        Schema::table('notes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('note_group_id');
        });
    }

    /**
     * Restores the single-group column; each note keeps its first group (by position, name, id) and loses the rest.
     */
    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->foreignId('note_group_id')->nullable()->after('user_id')->index()->constrained()->nullOnDelete();
        });

        DB::table('notes')->update([
            'note_group_id' => DB::table('note_note_group')
                ->join('note_groups', 'note_groups.id', '=', 'note_note_group.note_group_id')
                ->whereColumn('note_note_group.note_id', 'notes.id')
                ->orderBy('note_groups.position')
                ->orderBy('note_groups.name')
                ->orderBy('note_groups.id')
                ->limit(1)
                ->select('note_note_group.note_group_id'),
        ]);

        Schema::dropIfExists('note_note_group');
    }
};
