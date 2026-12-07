<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ProjectWatch\ChangeWatchedProjectStatus;
use App\Actions\ProjectWatch\ConvertWatchedProjectToLead;
use App\Enums\AiFeature;
use App\Enums\AiVerdict;
use App\Enums\Permission;
use App\Enums\WatchedProjectStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConvertWatchedProjectRequest;
use App\Http\Requests\Admin\GenerateWatchedProjectProposalRequest;
use App\Http\Requests\Admin\UpdateWatchedProjectProposalRequest;
use App\Jobs\AnalyzeProjectWithAi;
use App\Jobs\DraftProjectProposalWithAi;
use App\Models\AiModel;
use App\Models\Language;
use App\Models\WatchedProject;
use App\Services\Ai\AiGateway;
use App\Services\AuditLogger;
use App\Services\ProjectWatch\ProjectWatchSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Mostaql watch inbox and project page: keyword score, AI analysis (re-run), proposal draft (generate / edit / copy),
 * status and convert to lead. Viewing needs project_watch.view; every change needs project_watch.manage.
 */
class ProjectWatchController extends Controller
{
    public function index(Request $request, ProjectWatchSettings $settings): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(WatchedProjectStatus::class)],
            'verdict' => ['nullable', Rule::enum(AiVerdict::class)],
            'min_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $projects = WatchedProject::query()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status), fn ($query) => $query->where('status', '!=', WatchedProjectStatus::Ignored))
            ->when($filters['verdict'] ?? null, fn ($query, $verdict) => $query->where('ai_verdict', $verdict))
            ->when(isset($filters['min_score']), fn ($query) => $query->where(fn ($inner) => $inner->where('keyword_score', '>=', (int) $filters['min_score'])->orWhere('ai_score', '>=', (int) $filters['min_score'])))
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->search($term))
            ->orderByDesc('published_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $today = now()->startOfDay();

        return view('admin.project-watch.index', [
            'projects' => $projects,
            'filters' => $filters,
            'tiles' => [
                'today' => WatchedProject::query()->where('created_at', '>=', $today)->count(),
                'new' => WatchedProject::query()->where('status', WatchedProjectStatus::New)->count(),
                'apply' => WatchedProject::query()->where('ai_verdict', AiVerdict::Apply)->where('created_at', '>=', now()->subDays(7))->count(),
                'applied' => WatchedProject::query()->where('status', WatchedProjectStatus::Applied)->where('updated_at', '>=', now()->startOfMonth())->count(),
            ],
            'health' => $settings->health(),
            'alive' => $settings->watcherIsAlive(),
        ]);
    }

    public function show(Request $request, WatchedProject $project, AiGateway $gateway): View
    {
        $project->load('lead');

        if ($project->status === WatchedProjectStatus::New && $request->user()->can(Permission::ProjectWatchManage->value)) {
            $project->forceFill(['status' => WatchedProjectStatus::Seen])->save();
        }

        return view('admin.project-watch.show', [
            'project' => $project,
            'aiReason' => $gateway->unavailableReason(AiFeature::ProjectWatch, $request->user()->getKey()),
            'aiPending' => Cache::has(AnalyzeProjectWithAi::pendingKey($project)),
            'modelOptions' => ['' => __('Automatic (failover order)')] + collect($gateway->candidates(AiFeature::ProjectWatch))
                ->pluck('model')
                ->filter()
                ->mapWithKeys(fn (AiModel $model): array => [$model->id => $model->provider->label().' · '.$model->displayName()])
                ->all(),
            'statuses' => WatchedProjectStatus::options(),
            'locales' => Language::active()->map(fn (array $language): string => $language['name'])->all(),
            'canConvert' => $request->user()->can(Permission::LeadsManage->value),
            'placeholderEmail' => 'mostaql-'.$project->external_id.'@project-watch.invalid',
        ]);
    }

    public function status(Request $request, WatchedProject $project, ChangeWatchedProjectStatus $change): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::enum(WatchedProjectStatus::class)]]);

        $change->handle($project, WatchedProjectStatus::from($data['status']), $request->user());

        return back()->with('toast', __('Status updated.'));
    }

    public function analyze(Request $request, WatchedProject $project, AiGateway $gateway): RedirectResponse
    {
        $data = $request->validate(['model_id' => ['nullable', 'integer', Rule::exists('ai_models', 'id')->where('is_enabled', true)]]);
        $reason = $gateway->unavailableReason(AiFeature::ProjectWatch, $request->user()->getKey());

        if ($reason !== null) {
            return back()->with('toast', __('AI analysis unavailable: :reason', ['reason' => $reason->label()]));
        }

        $this->markPending($project);
        AnalyzeProjectWithAi::dispatch($project, $request->user(), isset($data['model_id']) ? (int) $data['model_id'] : null);

        return back()->with('toast', __('The AI is working on it. Reload the page in a few minutes.'));
    }

    public function generateProposal(GenerateWatchedProjectProposalRequest $request, WatchedProject $project, AiGateway $gateway): RedirectResponse
    {
        $reason = $gateway->unavailableReason(AiFeature::ProjectWatch, $request->user()->getKey());

        if ($reason !== null) {
            return back()->with('toast', __('AI analysis unavailable: :reason', ['reason' => $reason->label()]));
        }

        $this->markPending($project);
        DraftProjectProposalWithAi::dispatch(
            $project,
            $request->user(),
            $request->validated('locale'),
            $request->validated('facts'),
            $request->validated('price'),
            $request->filled('model_id') ? (int) $request->validated('model_id') : null,
        );

        return redirect()->to(route('admin.project-watch.projects.show', $project).'#proposal')->with('toast', __('The AI is working on it. Reload the page in a few minutes.'));
    }

    public function updateProposal(UpdateWatchedProjectProposalRequest $request, WatchedProject $project, AuditLogger $audit): RedirectResponse
    {
        $project->forceFill([
            'proposal' => trim($request->validated('proposal')),
            'proposal_locale' => $request->validated('proposal_locale'),
            'proposal_updated_at' => now(),
        ])->save();

        $audit->record(operation: 'project_watch.proposal_edited', auditable: $project, user: $request->user());

        return redirect()->to(route('admin.project-watch.projects.show', $project).'#proposal')->with('toast', __('Proposal draft saved.'));
    }

    public function convert(ConvertWatchedProjectRequest $request, WatchedProject $project, ConvertWatchedProjectToLead $convert): RedirectResponse
    {
        $lead = $convert->handle($project, $request->validated(), $request->user());

        return to_route('admin.leads.show', $lead)->with('toast', __('Lead :reference created from the Mostaql project.', ['reference' => $lead->reference]));
    }

    private function markPending(WatchedProject $project): void
    {
        Cache::put(AnalyzeProjectWithAi::pendingKey($project), true, now()->addMinutes(30));
    }
}
