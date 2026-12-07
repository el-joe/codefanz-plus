<?php

use App\Actions\ProjectWatch\AnalyzeWatchedProject;
use App\Enums\AiProviderName;
use App\Enums\Role;
use App\Jobs\AnalyzeProjectWithAi;
use App\Models\AiModel;
use App\Models\User;
use App\Models\WatchedProject;
use App\Services\ProjectWatch\ProjectWatchSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->sales = User::factory()->role(Role::SalesManager)->withConfirmedTwoFactor()->create();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function watchSettingsForm(array $overrides = []): array
{
    return [
        'email_locale' => 'ar',
        'notify_mode' => 'keywords',
        'match_score' => 20,
        'ai_threshold' => 20,
        ...$overrides,
    ];
}

test('staff save proposal instructions and past proposals, and clearing the text removes one', function () {
    $this->actingAs($this->sales)->put(route('admin.project-watch.settings.update'), watchSettingsForm([
        'proposal_context' => 'اكتب باختصار ودون مبالغة.',
        'proposal_examples' => [
            ['title' => 'Store', 'body' => 'عرض متجر إلكتروني'],
            ['title' => 'Unused slot', 'body' => ''],
            ['title' => '', 'body' => 'Dashboard proposal'],
        ],
    ]))->assertSessionHasNoErrors();

    expect(app(ProjectWatchSettings::class)->proposalContext())->toBe('اكتب باختصار ودون مبالغة.')
        ->and(app(ProjectWatchSettings::class)->proposalExamples())->toBe([
            ['title' => 'Store', 'body' => 'عرض متجر إلكتروني'],
            ['title' => '', 'body' => 'Dashboard proposal'],
        ]);

    $this->actingAs($this->sales)->get(route('admin.project-watch.settings'))
        ->assertOk()
        ->assertSee('عرض متجر إلكتروني');

    $this->actingAs($this->sales)->put(route('admin.project-watch.settings.update'), watchSettingsForm([
        'proposal_examples' => [['title' => 'Store', 'body' => '']],
    ]))->assertSessionHasNoErrors();

    expect(app(ProjectWatchSettings::class)->proposalExamples())->toBe([])
        ->and(app(ProjectWatchSettings::class)->proposalContext())->toBe('اكتب باختصار ودون مبالغة.');
});

test('long Arabic instructions are saved whole', function () {
    $context = str_repeat('ع', 3999)."\r\n".str_repeat('ر', 4000);

    $this->actingAs($this->sales)->put(route('admin.project-watch.settings.update'), watchSettingsForm(['proposal_context' => $context]))
        ->assertSessionHasNoErrors();

    expect(app(ProjectWatchSettings::class)->proposalContext())->toBe(str_replace("\r\n", "\n", $context));
});

test('too long instructions and past proposals are rejected', function () {
    $this->actingAs($this->sales)->put(route('admin.project-watch.settings.update'), watchSettingsForm([
        'proposal_context' => str_repeat('a', 8001),
        'proposal_examples' => [['body' => str_repeat('a', 3001)]],
    ]))->assertSessionHasErrors(['proposal_context', 'proposal_examples.0.body']);
});

test('the analysis sends the instructions and only the two past proposals closest to the project', function () {
    AiModel::factory()->provider(AiProviderName::Ollama, 'local-model')->create();
    app(ProjectWatchSettings::class)->save([
        'proposal_context' => 'Always ask about the deadline.',
        'proposal_examples' => [
            ['title' => 'Logo', 'body' => 'Logo design offer'],
            ['title' => 'Laravel', 'body' => 'Laravel inventory dashboard offer <b>'],
            ['title' => 'Flutter', 'body' => 'Flutter delivery application offer'],
        ],
    ], $this->sales);
    $project = WatchedProject::factory()->create(['title' => 'Laravel dashboard and Flutter application', 'description' => 'inventory delivery', 'brief' => null]);
    Http::fake(['127.0.0.1:11434/*' => Http::response(['choices' => [['message' => ['content' => '{"score":80,"verdict":"apply"}']]]])]);

    app(AnalyzeWatchedProject::class)->handle($project);

    Http::assertSent(function (Request $request): bool {
        $system = $request['messages'][0]['content'];

        return str_contains($system, 'Always ask about the deadline.')
            && str_contains($system, 'Laravel inventory dashboard offer &lt;b&gt;')
            && str_contains($system, 'Flutter delivery application offer')
            && ! str_contains($system, 'Logo design offer');
    });
});

test('analysing from the project page runs in the background with the chosen model, once', function () {
    Queue::fake();
    AiModel::factory()->provider(AiProviderName::Ollama, 'local-model')->create(['priority' => 10]);
    $second = AiModel::factory()->provider(AiProviderName::Ollama, 'other-model')->create(['priority' => 20]);
    $project = WatchedProject::factory()->create();

    $this->actingAs($this->sales)->post(route('admin.project-watch.projects.analyze', $project), ['model_id' => $second->id])->assertRedirect();
    $this->actingAs($this->sales)->post(route('admin.project-watch.projects.analyze', $project))->assertRedirect();

    Queue::assertPushed(AnalyzeProjectWithAi::class, 1);
    Queue::assertPushed(AnalyzeProjectWithAi::class, fn (AnalyzeProjectWithAi $job): bool => $job->modelId === $second->id);
    $this->actingAs($this->sales)->get(route('admin.project-watch.projects.show', $project))
        ->assertOk()->assertSee(__('The AI is working on this project'));
});

test('the chosen model answers and the project page stops saying the AI is working', function () {
    AiModel::factory()->provider(AiProviderName::Ollama, 'local-model')->create(['priority' => 10]);
    $second = AiModel::factory()->provider(AiProviderName::Ollama, 'other-model')->create(['priority' => 20]);
    $project = WatchedProject::factory()->create();
    Http::fake(['127.0.0.1:11434/*' => Http::response(['model' => 'other-model', 'choices' => [['message' => ['content' => '{"score":80,"verdict":"apply"}']]]])]);

    $this->actingAs($this->sales)->post(route('admin.project-watch.projects.analyze', $project), ['model_id' => $second->id])->assertRedirect();

    Http::assertSent(fn (Request $request): bool => $request['model'] === 'other-model');
    expect($project->fresh()->ai_score)->toBe(80)
        ->and(Cache::has(AnalyzeProjectWithAi::pendingKey($project)))->toBeFalse();
});

test('a disabled model cannot be chosen', function () {
    $disabled = AiModel::factory()->provider(AiProviderName::Ollama, 'off-model')->create(['is_enabled' => false]);

    $this->actingAs($this->sales)->post(route('admin.project-watch.projects.analyze', WatchedProject::factory()->create()), ['model_id' => $disabled->id])
        ->assertSessionHasErrors('model_id');
});
