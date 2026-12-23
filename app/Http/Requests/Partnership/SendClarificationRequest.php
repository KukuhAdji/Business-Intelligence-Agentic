<?php

namespace App\Http\Requests\Partnership;

use Illuminate\Foundation\Http\FormRequest;

class SendClarificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'draft_reply' => ['required', 'string', 'min:10', 'max:2500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'draft_reply.required' => 'Isi pesan klarifikasi tidak boleh kosong.',
            'draft_reply.min' => 'Pesan klarifikasi minimal 10 karakter.',
        ];
    }
}
