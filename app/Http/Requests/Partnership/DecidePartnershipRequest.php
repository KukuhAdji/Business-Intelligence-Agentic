<?php

namespace App\Http\Requests\Partnership;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecidePartnershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $requiresRoomLock = fn (): bool => $this->input('decision') === 'approve' && $this->boolean('lock_room');

        return [
            'decision' => ['required', 'string', 'in:approve,reject'],
            'lock_room' => ['nullable', 'boolean'],
            'table_id' => ['nullable', Rule::requiredIf($requiresRoomLock), 'integer', 'exists:tables,id'],
            'start_hour' => ['nullable', Rule::requiredIf($requiresRoomLock), 'date_format:H:i'],
            'end_hour' => ['nullable', Rule::requiredIf($requiresRoomLock), 'date_format:H:i', 'after:start_hour'],
            'rejection_reason' => ['nullable', 'required_if:decision,reject', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rejection_reason.required_if' => 'Alasan penolakan wajib diisi untuk memori operasional AI.',
            'end_hour.after' => 'Jam selesai penguncian ruang harus setelah jam mulai.',
        ];
    }
}
