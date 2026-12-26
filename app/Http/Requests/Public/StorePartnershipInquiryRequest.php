<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

class StorePartnershipInquiryRequest extends FormRequest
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
            'organization_name' => ['required', 'string', 'max:150'],
            'contact_name' => ['required', 'string', 'max:100'],
            'contact_email' => ['required', 'email:rfc', 'max:120'],
            'contact_phone' => ['required', 'string', 'max:40'],
            'event_title' => ['required', 'string', 'max:180'],
            'event_type' => ['required', 'string', 'in:community_screening,workshop,acoustic_night,pop_up_booth,corporate_meeting,other'],
            'requested_date' => ['required', 'date', 'after_or_equal:today'],
            'guests_estimate' => ['required', 'integer', 'min:2', 'max:200'],
            'budget_idr' => ['nullable', 'integer', 'min:0', 'max:500000000'],
            'space_needs' => ['nullable', 'string', 'max:255'],
            'revenue_share_scheme' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:15', 'max:4000'],
            'proposal_file' => ['nullable', 'file', 'mimes:pdf,txt', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'organization_name.required' => 'Nama organisasi atau komunitas wajib diisi.',
            'contact_name.required' => 'Nama penanggung jawab wajib diisi.',
            'contact_email.required' => 'Email aktif wajib diisi agar notifikasi persetujuan Pemilik dan tombol konfirmasi 2x24 jam dapat dikirim.',
            'contact_email.email' => 'Format alamat email tidak valid.',
            'contact_phone.required' => 'Nomor WhatsApp / telepon wajib diisi.',
            'event_title.required' => 'Judul acara atau kemitraan wajib diisi.',
            'requested_date.after_or_equal' => 'Tanggal acara minimal hari ini atau setelahnya.',
            'guests_estimate.required' => 'Estimasi jumlah peserta wajib diisi.',
            'description.min' => 'Deskripsi acara minimal 15 karakter agar agen dapat mengekstrak kebutuhan ruang.',
            'proposal_file.mimes' => 'Berkas proposal hanya mendukung format PDF atau TXT.',
            'proposal_file.max' => 'Ukuran berkas proposal maksimal 2 MB.',
        ];
    }
}
