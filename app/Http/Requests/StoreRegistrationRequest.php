<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('full_name')) {
            $merge['full_name'] = is_string($this->full_name) ? trim($this->full_name) : $this->full_name;
        }
        if ($this->has('email')) {
            $merge['email'] = is_string($this->email) ? mb_strtolower(trim($this->email)) : $this->email;
        }
        if ($this->has('phone_number')) {
            $merge['phone_number'] = is_string($this->phone_number) ? trim($this->phone_number) : $this->phone_number;
        }
        if ($this->has('major')) {
            $major = is_string($this->major) ? trim($this->major) : $this->major;
            $merge['major'] = $major === '' ? null : $major;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255'],
            'phone_number' => ['sometimes', 'required', 'string', 'max:30'],
            'major' => ['nullable', 'string', 'max:255'],
        ];
    }
}
