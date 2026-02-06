<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'property_id' => ['required', 'string'],
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'adults' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'property_id.required' => 'The property_id is required.',
            'check_in.required' => 'The check_in date is required.',
            'check_in.date_format' => 'The check_in date must be in YYYY-MM-DD format.',
            'check_in.after_or_equal' => 'The check_in date must be today or later.',
            'check_out.required' => 'The check_out date is required.',
            'check_out.date_format' => 'The check_out date must be in YYYY-MM-DD format.',
            'check_out.after' => 'The check_out date must be after check_in.',
            'adults.required' => 'The number of adults is required.',
            'adults.integer' => 'The number of adults must be an integer.',
            'adults.min' => 'The number of adults must be at least 1.',
        ];
    }
}
