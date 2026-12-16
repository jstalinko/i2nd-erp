<?php

namespace App\Http\Requests\Identity;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $target */
        $target = $this->route('user');

        return $target !== null && ($this->user()?->can('update', $target) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge([
                'email' => Str::lower(trim((string) $this->input('email'))),
            ]);
        }

        if ($this->has('username')) {
            $rawUsername = Str::lower(trim((string) $this->input('username')));
            $this->merge([
                'username' => $rawUsername === '' ? null : $rawUsername,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($target->id),
            ],
            'username' => [
                'nullable',
                'string',
                'min:3',
                'max:50',
                'regex:/^[a-z0-9._-]+$/',
                Rule::unique('users', 'username')->ignore($target->id),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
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

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf kecil, angka, titik (.), garis bawah (_), atau tanda hubung (-).',
            'username.unique' => 'Username tersebut sudah digunakan oleh akun lain.',
        ];
    }
}
