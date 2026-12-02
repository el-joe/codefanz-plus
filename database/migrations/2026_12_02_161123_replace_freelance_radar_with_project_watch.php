<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Replaces the Freelance Radar (Freelancer / Upwork APIs, alert-email parsers, Telegram alerts) with the Mostaql
     * watch: projects pushed by the Python watcher in tools/mostaql-watcher. The radar tables are dropped; values that
     * other tables keep (lead source, permissions, AI usage feature, kill switches, prompt purpose, AI caps and
     * routing settings, n8n subscriptions) are renamed to the new module so history stays readable.
     */
    public function up(): void
    {
        Schema::create('watched_projects', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20)->default('mostaql');
            // The project id on Mostaql (from /project/<id>-<slug>).
            $table->unsignedBigInteger('external_id');
            $table->string('url', 500);
            $table->string('title', 255);
            $table->text('brief')->nullable();
            $table->mediumText('description')->nullable();
            $table->string('client_name', 120)->nullable();
            $table->string('category', 120)->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->unsignedSmallInteger('bids_count')->nullable();
            $table->unsignedInteger('budget_min')->nullable();
            $table->unsignedInteger('budget_max')->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('duration', 60)->nullable();
            $table->json('skills')->nullable();
            // new | seen | shortlisted | applied | ignored | won | lost
            $table->string('status', 20)->default('new')->index();
            $table->unsignedTinyInteger('keyword_score')->default(0)->index();
            $table->json('keyword_matches')->nullable();
            $table->boolean('is_excluded')->default(false);
            $table->unsignedTinyInteger('ai_score')->nullable()->index();
            // apply | maybe | skip
            $table->string('ai_verdict', 10)->nullable()->index();
            $table->text('ai_summary')->nullable();
            $table->json('ai_reasons')->nullable();
            $table->json('ai_risks')->nullable();
            $table->unsignedInteger('ai_suggested_bid')->nullable();
            $table->unsignedSmallInteger('ai_estimated_days')->nullable();
            $table->string('ai_model', 100)->nullable();
            $table->string('ai_error', 255)->nullable();
            $table->timestamp('ai_analyzed_at')->nullable();
            $table->mediumText('proposal')->nullable();
            $table->string('proposal_locale', 5)->nullable();
            $table->json('proposal_flags')->nullable();
            $table->timestamp('proposal_updated_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('status_changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_id']);
        });

        Schema::dropIfExists('radar_proposals');
        Schema::dropIfExists('radar_alerts');
        Schema::dropIfExists('radar_filters');
        Schema::dropIfExists('radar_evaluations');
        Schema::dropIfExists('radar_projects');
        Schema::dropIfExists('radar_platforms');

        $this->renameValues([
            ['leads', 'source', 'radar', 'project_watch'],
            ['ai_usage_logs', 'feature', 'radar', 'project_watch'],
            ['kill_switches', 'key', 'ai_radar', 'ai_project_watch'],
            ['kill_switches', 'key', 'radar_collection', 'project_watch_ingest'],
            ['prompt_templates', 'purpose', 'radar_proposal', 'project_watch_proposal'],
            ['prompt_templates', 'key', 'radar-proposal', 'project-watch-proposal'],
            ['permissions', 'name', 'radar.view', 'project_watch.view'],
            ['permissions', 'name', 'radar.manage', 'project_watch.manage'],
        ]);

        if (Schema::hasTable('prompt_templates')) {
            DB::table('prompt_templates')->where('key', 'project-watch-proposal')
                ->update(['description' => 'Proposal draft for a Mostaql project (never submitted)']);
        }

        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('group', 'ai')->where('key', 'radar_monthly_tokens')->update(['key' => 'project_watch_monthly_tokens']);
            DB::table('settings')->where('group', 'ai_routing')->where('key', 'feature.radar')->update(['key' => 'feature.project_watch']);
            DB::table('settings')->whereIn('group', ['radar', 'radar_scoring'])->delete();
        }

        if (Schema::hasTable('automation_workflows')) {
            // The "import a platform alert email" inbound action no longer exists (its runs cascade).
            DB::table('automation_workflows')->where('action', 'radar_email')->delete();

            DB::table('automation_workflows')->whereNotNull('events')->orderBy('id')->each(function (object $workflow): void {
                $events = json_decode((string) $workflow->events, true);

                if (is_array($events) && in_array('radar.project_scored', $events, true)) {
                    $events = array_values(array_unique(array_map(fn (string $event): string => $event === 'radar.project_scored' ? 'project_watch.new_project' : $event, $events)));
                    DB::table('automation_workflows')->where('id', $workflow->id)->update(['events' => json_encode($events)]);
                }
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('watched_projects');

        $this->renameValues([
            ['leads', 'source', 'project_watch', 'radar'],
            ['ai_usage_logs', 'feature', 'project_watch', 'radar'],
            ['kill_switches', 'key', 'ai_project_watch', 'ai_radar'],
            ['kill_switches', 'key', 'project_watch_ingest', 'radar_collection'],
            ['prompt_templates', 'purpose', 'project_watch_proposal', 'radar_proposal'],
            ['prompt_templates', 'key', 'project-watch-proposal', 'radar-proposal'],
            ['permissions', 'name', 'project_watch.view', 'radar.view'],
            ['permissions', 'name', 'project_watch.manage', 'radar.manage'],
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // The radar tables themselves are not recreated: roll back to before 2026_11_13_130000 for that.
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $renames  table, column, from, to
     */
    private function renameValues(array $renames): void
    {
        foreach ($renames as [$table, $column, $from, $to]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                DB::table($table)->where($column, $from)->update([$column => $to]);
            }
        }
    }
};
