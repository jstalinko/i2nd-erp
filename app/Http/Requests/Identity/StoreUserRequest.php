<?php

namespace App\Http\Requests\Identity;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge([
                'email' => Str::lower(trim((string) $this->input('email'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
            'is_active' => ['sometimes', 'boolean'],
            'global_role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'branch_accesses' => ['sometimes', 'array'],
            'branch_accesses.*.branch_id' => ['required', 'integer', 'exists:branches,id'],
            'branch_accesses.*.role_id' => ['required', 'integer', 'exists:roles,id'],
            'branch_accesses.*.warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'branch_accesses.*.is_default' => ['sometimes', 'boolean'],
            'branch_accesses.*.is_active' => ['sometimes', 'boolean'],
        ];
    }
}
