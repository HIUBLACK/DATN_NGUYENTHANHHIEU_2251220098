<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $content = $this->input('content');
        $clientId = $this->input('client_message_id');
        $this->merge([
            'content' => is_string($content) ? trim($content) : $content,
            'client_message_id' => is_string($clientId) ? strtolower($clientId) : $clientId,
        ]);
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:2000', 'regex:/[^\s\p{Z}\p{C}]/u'],
            'client_message_id' => ['required', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'content.required' => 'Hãy nhập nội dung tin nhắn.',
            'content.max' => 'Tin nhắn tối đa 2.000 ký tự.',
            'content.regex' => 'Hãy nhập nội dung tin nhắn.',
        ];
    }
}
