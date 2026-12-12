<?php

namespace App\Http\Requests\Settings;

use App\Support\PermissionRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'record_scope' => ['required', 'string', Rule::in(array_keys(PermissionRegistry::recordScopes()))],
            'permissions' => ['present', 'array'],
            'permissions.*' => [
                'string',
                Rule::in(PermissionRegistry::organizationCodes()),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'permissions.*.in' => 'Only registered organization permissions can be assigned to roles.',
        ];
    }
}
