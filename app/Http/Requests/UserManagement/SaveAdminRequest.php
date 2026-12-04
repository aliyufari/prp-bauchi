<?php

namespace App\Http\Requests\UserManagement;

use App\Traits\ValidatesLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A support admin created or edited by a super admin, with the area he works in. */
class SaveAdminRequest extends FormRequest
{
    use ValidatesLocation {
        ValidatesLocation::withValidator as validateLocation;
    }

    public function authorize(): bool
    {
        return $this->user()->checkPermissionTo('users.manage');
    }

    public function rules(): array
    {
        $admin = $this->route('admin');

        return [
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($admin?->id)],
            'password' => [$admin ? 'nullable' : 'required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:20'],
        ] + $this->locationRules();
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateLocation($validator);

        $validator->after(function (Validator $v) {
            if (! $this->filled('state_id') && ! $this->filled('zone_id') && ! $this->filled('lga_id') && ! $this->filled('ward_id')) {
                $v->errors()->add('state_id', 'Choose where this admin works (at least the state).');
            }
            if ($this->filled('pu_id')) {
                $v->errors()->add('pu_id', 'Admins work a state, zone, LGA or ward, not a single polling unit.');
            }
        });
    }
}
