<?php

namespace App\Http\Requests\Mobilizer;

use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateMobilizerRequest extends StoreMobilizerRequest
{
    public function authorize(): bool
    {
        return Gate::allows('mobilizers:update', $this->route('mobilizer'));
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($this->route('mobilizer')?->id)],
            'password' => ['nullable', 'string', 'min:8'],
        ] + parent::rules();
    }
}
