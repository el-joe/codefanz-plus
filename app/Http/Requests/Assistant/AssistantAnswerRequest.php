<?php

namespace App\Http\Requests\Assistant;

use App\Enums\BudgetRange;
use App\Enums\ProjectPlatform;
use App\Enums\ProjectTimeline;
use App\Services\Assistant\BriefProgress;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One step of the guided questionnaire (the no-AI fallback). Same enums and limits as the quote form.
 */
class AssistantAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Project types offered as buttons. Picking one needs no description.
     *
     * @return list<string>
     */
    public static function projectChoices(): array
    {
        return [__('An online store'), __('A mobile app'), __('A company website'), __('A management system (ERP / CRM)'), __('A booking system'), __('A marketplace')];
    }

    /**
     * Common features offered as tick boxes.
     *
     * @return list<string>
     */
    public static function featureChoices(): array
    {
        return [__('User accounts'), __('Online payment'), __('Admin dashboard'), __('Notifications'), __('Order and delivery tracking'), __('Bookings'), __('Offers and coupons'), __('Reports'), __('Arabic and English')];
    }

    /**
     * Ticked features and typed ones become one list; a chosen project type doubles as its description.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('step') === 'features' && is_array($this->input('feature_choices'))) {
            $ticked = array_intersect(array_filter($this->input('feature_choices'), 'is_string'), self::featureChoices());
            $typed = is_string($this->input('features')) ? $this->input('features') : '';
            $this->merge(['features' => trim(implode("\n", $ticked)."\n".$typed)]);
        }

        if ($this->input('step') === 'project' && blank($this->input('description')) && in_array($this->input('project_type'), self::projectChoices(), true)) {
            $this->merge(['description' => $this->input('project_type')]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $step = ['step' => ['required', 'string', Rule::in(BriefProgress::GUIDED_STEPS)]];

        return $step + match ($this->input('step')) {
            'project' => [
                'project_type' => ['required', 'string', 'max:120'],
                'description' => ['required', 'string', Rule::when(! in_array($this->input('project_type'), self::projectChoices(), true), ['min:10']), 'max:2000'],
                'services' => ['nullable', 'array', 'max:10'],
                'services.*' => ['integer', Rule::exists('services', 'id')->where('status', 'published')->whereNull('deleted_at')],
            ],
            'platforms' => [
                'platforms' => ['required', 'array', 'min:1'],
                'platforms.*' => ['distinct', Rule::enum(ProjectPlatform::class)],
            ],
            'features' => ['features' => ['required', 'string', 'min:3', 'max:2000']],
            'timeline' => ['timeline' => ['required', Rule::enum(ProjectTimeline::class)]],
            'budget' => ['budget_range' => ['nullable', Rule::enum(BudgetRange::class)]],
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function answers(): array
    {
        return collect($this->validated())->except('step')->all();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'project_type' => __('Project name'),
            'description' => __('Project description'),
            'services' => __('Services'),
            'platforms' => __('Platforms'),
            'platforms.*' => __('Platform'),
            'features' => __('Key features'),
            'timeline' => __('Timeline'),
            'budget_range' => __('Estimated budget'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'platforms.required' => __('Choose at least one platform.'),
            'project_type.required' => __('Choose what you want to build.'),
            'description.required' => __('Tell us a little about your project.'),
            'features.required' => __('Choose at least one feature or write your own.'),
        ];
    }
}
