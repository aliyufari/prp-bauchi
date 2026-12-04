<?php

namespace App\Http\Requests\Mobilization;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Traits\ValidatesLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveActivityRequest extends FormRequest
{
    use ValidatesLocation {
        ValidatesLocation::withValidator as validateLocation;
    }

    public function authorize(): bool
    {
        return $this->user()->checkPermissionTo('activities.manage');
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::enum(ActivityType::class)],
            'status' => ['required', Rule::enum(ActivityStatus::class)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'venue' => ['nullable', 'string', 'max:160'],
            'expected_attendance' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'actual_attendance' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ] + $this->locationRules();
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateLocation($validator);
    }
}
