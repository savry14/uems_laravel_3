<?php

namespace App\Http\Requests;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => is_string($this->title) ? trim($this->title) : $this->title,
            'description' => is_string($this->description) ? trim($this->description) : $this->description,
            'location' => is_string($this->location) ? trim($this->location) : $this->location,
            'start_time' => $this->normalizeTime($this->start_time),
            'end_time' => $this->normalizeTime($this->end_time),
        ]);
    }

    private function normalizeTime(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^\d{2}:\d{2}$/', trim($value)) === 1) {
            return trim($value).':00';
        }

        return is_string($value) ? trim($value) : $value;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(Event::CATEGORIES)],
            'description' => ['required', 'string'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i:s'],
            'end_time' => ['required', 'date_format:H:i:s', 'after:start_time'],
            'location' => ['required', 'string', 'max:255'],
            'seats' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
