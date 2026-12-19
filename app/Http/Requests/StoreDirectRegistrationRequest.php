<?php

namespace App\Http\Requests;

use App\Models\Registration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDirectRegistrationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $major = is_string($this->major) ? trim($this->major) : $this->major;

        $this->merge([
            'full_name' => is_string($this->full_name) ? trim($this->full_name) : $this->full_name,
            'email' => is_string($this->email) ? mb_strtolower(trim($this->email)) : $this->email,
            'phone_number' => is_string($this->phone_number) ? trim($this->phone_number) : $this->phone_number,
            'major' => $major === '' ? null : $major,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'event_id' => ['required', 'integer', 'exists:events,id'],
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone_number' => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s\-()]{8,20}$/'],
            'major' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', Rule::in([
                Registration::STATUS_ACTIVE,
                Registration::STATUS_CANCELLED,
            ])],
        ];
    }
}
