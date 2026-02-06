<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChatbotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:500'],
            'session_id' => ['nullable', 'string', 'max:255'],
            'property_id' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'message.required' => 'A message is required to interact with the chatbot.',
            'message.max' => 'The message must not exceed 500 characters.',
        ];
    }
}
