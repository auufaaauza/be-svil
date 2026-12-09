<?php

namespace App\Http\Requests;

use App\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->user();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => Str::lower(trim($this->input('username')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9][a-z0-9._-]*$/', 'unique:users,username'],
            'password' => [...PasswordPolicy::rules(), 'confirmed'],
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'classroom_id' => ['required', 'integer', Rule::exists('classrooms', 'id')->where('school_id', $this->input('school_id'))->whereNull('archived_at')],
        ];
    }

    public function messages(): array
    {
        return ['classroom_id.exists' => 'Kelas tidak tersedia pada sekolah yang dipilih.', 'username.unique' => 'Username sudah digunakan. Pilih username lain.'];
    }
}
