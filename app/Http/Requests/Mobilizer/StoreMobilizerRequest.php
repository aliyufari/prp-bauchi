<?php

namespace App\Http\Requests\Mobilizer;

use App\Enums\EducationStatus;
use App\Traits\ValidatesLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMobilizerRequest extends FormRequest
{
    use ValidatesLocation {
        ValidatesLocation::withValidator as validateLocation;
    }

    public function authorize(): bool
    {
        return Gate::allows('mobilizers:create');
    }

    public function rules(): array
    {
        return [
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'occupation' => ['nullable', 'string', 'max:255'],
            'education_status' => ['nullable', Rule::enum(EducationStatus::class)],
            // Personal quota of supporters. 0 = no quota set yet.
            'target' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ] + $this->locationRules();
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateLocation($validator);

        // Mobilizers work a ward or a single polling unit.
        $validator->after(function (Validator $v) {
            if (! $this->filled('ward_id') && ! $this->filled('pu_id')) {
                $v->errors()->add('ward_id', 'Select the ward or polling unit this mobilizer will work.');
            }
        });
    }
}
