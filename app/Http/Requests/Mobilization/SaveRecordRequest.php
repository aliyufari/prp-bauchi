<?php

namespace App\Http\Requests\Mobilization;

use App\Enums\AgeGroup;
use App\Enums\PledgeKind;
use App\Models\CampaignActivity;
use App\Models\MobilizationRecord;
use App\Support\Jurisdiction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A supporter recorded by a mobilizer from the portal.
 * The polling unit must be inside the mobilizer's own ward / unit; the same phone number can
 * only be recorded once in the whole state, so nobody is counted twice.
 */
class SaveRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $record = $this->route('my_record');

        if (! $user->checkPermissionTo('mobilization.record')) {
            return false;
        }

        // Once a coordinator has checked a record it is locked for the mobilizer.
        return ! $record || $record->status?->value === 'pledged';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => MobilizationRecord::normalizePhone($this->input('phone')),
            'headcount' => $this->input('kind') === PledgeKind::GROUP->value ? $this->input('headcount') : 1,
        ]);
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(PledgeKind::class)],
            'full_name' => ['required_if:kind,individual', 'nullable', 'string', 'max:120'],
            'phone' => [
                'nullable', 'string', 'regex:/^0\d{10}$/',
                Rule::unique('mobilization_records', 'phone')->ignore($this->route('my_record')?->id),
            ],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'age_group' => ['nullable', Rule::enum(AgeGroup::class)],
            'has_pvc' => ['nullable', 'boolean'],
            'headcount' => ['required', 'integer', 'min:1', 'max:500'],
            'pu_id' => ['required', 'uuid', 'exists:pus,id'],
            'activity_id' => ['nullable', 'uuid'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter an 11-digit Nigerian number, e.g. 08031234567.',
            'phone.unique' => 'This phone number has already been recorded as a supporter.',
            'full_name.required_if' => 'Enter the supporter\'s name.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            if (! Jurisdiction::for($this->user())->covers(['pu_id' => $this->input('pu_id')])) {
                $v->errors()->add('pu_id', 'You can only record supporters in your own ward or polling unit.');
            }

            if ($this->filled('activity_id')
                && ! CampaignActivity::reachableBy($this->user())->whereKey($this->input('activity_id'))->exists()) {
                $v->errors()->add('activity_id', 'Choose an activity in your area.');
            }
        });
    }
}
