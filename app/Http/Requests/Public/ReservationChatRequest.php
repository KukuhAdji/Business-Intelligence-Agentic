<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

class ReservationChatRequest extends FormRequest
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
            'message' => ['required', 'string', 'max:1000'],
            'action' => ['nullable', 'string', 'in:chat,check_availability,book'],
            'customer_name' => ['nullable', 'required_if:action,book', 'string', 'max:120'],
            'customer_email' => ['nullable', 'required_if:action,book', 'email:rfc', 'max:150'],
            'contact' => ['nullable', 'string', 'max:80'],
            'date' => ['nullable', 'date', 'after_or_equal:today'],
            'time' => ['nullable', 'date_format:H:i'],
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:6'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:100'],
            'preferred_area' => ['nullable', 'string', 'in:indoor,outdoor,meeting_corner'],
            'table_id' => ['nullable', 'integer', 'exists:tables,id'],
            'is_vip' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'preselected_menus' => ['nullable', 'array', 'max:20'],
            'preselected_menus.*.sku' => ['required_with:preselected_menus', 'string', 'max:40'],
            'preselected_menus.*.name' => ['required_with:preselected_menus', 'string', 'max:120'],
            'preselected_menus.*.qty' => ['required_with:preselected_menus', 'integer', 'min:1', 'max:50'],
            'preselected_menus.*.price_idr' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_name.required_if' => 'Nama pemesan wajib diisi untuk mengunci jadwal.',
            'customer_email.required_if' => 'Email aktif wajib diisi agar kode booking dan tombol konfirmasi dapat dikirim.',
            'customer_email.email' => 'Format alamat email tidak valid.',
        ];
    }
}
