<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReservationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'property_id' => ['required', 'string'],
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['nullable', 'date_format:Y-m-d', 'after:check_in'],
            'status' => ['nullable', 'string', 'in:inquired,confirmed,started,processed,canceled,cancelled,optional,requested'],
        ];
    }

    public function messages(): array
    {
        return [
            'property_id.required' => 'The property_id is required.',
            'check_in.required' => 'The check_in date is required.',
            'check_in.date_format' => 'The check_in date must be in YYYY-MM-DD format.',
            'check_out.date_format' => 'The check_out date must be in YYYY-MM-DD format.',
            'check_out.after' => 'The check_out date must be after check_in.',
            'status.in' => 'The status must be one of: inquired, confirmed, started, processed, canceled, optional, requested.',
        ];
    }
}
