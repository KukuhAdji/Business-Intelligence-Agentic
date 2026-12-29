<?php

namespace App\Http\Requests\Public;

use App\Models\PartnershipInquiry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePartnershipInquiryRequest extends FormRequest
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
        $allowedTypes = array_keys(PartnershipInquiry::PARTNERSHIP_TYPES);

        return [
            'organization_name' => ['required', 'string', 'max:150'],
            'contact_name' => ['required', 'string', 'max:100'],
            'contact_email' => ['required', 'email:rfc', 'max:120'],
            'contact_phone' => ['required', 'string', 'max:40'],
            'company_profile_url' => ['nullable', 'url:http,https', 'max:255'],
            'event_title' => ['required', 'string', 'max:180'],
            'event_type' => ['required', 'string', Rule::in($allowedTypes)],
            'requested_date' => ['nullable', 'date', 'after_or_equal:today'],
            'partnership_duration' => ['nullable', 'string', 'max:120'],
            'budget_idr' => ['nullable', 'integer', 'min:0', 'max:50000000000'],
            'revenue_share_scheme' => ['nullable', 'string', 'max:255'],
            'space_needs' => ['nullable', 'string', 'max:255'],
            'guests_estimate' => ['nullable', 'integer', 'min:1', 'max:500'],

            // Sponsorship fields
            'sponsorship_tier' => ['nullable', 'string', 'max:120'],
            'brand_benefit' => ['nullable', 'string', 'max:500'],
            'target_audience' => ['nullable', 'string', 'max:255'],

            // Supplier fields
            'supply_category' => ['nullable', 'required_if:event_type,supplier', 'string', 'max:150'],
            'moq_and_capacity' => ['nullable', 'string', 'max:255'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:180'],
            'unit_price_range' => ['nullable', 'string', 'max:150'],

            // Investor fields
            'investment_scheme' => ['nullable', 'required_if:event_type,investor', 'string', 'max:150'],
            'expected_roi' => ['nullable', 'string', 'max:150'],
            'investor_background' => ['nullable', 'string', 'max:255'],

            // Open Tenant fields
            'tenant_product_type' => ['nullable', 'required_if:event_type,open_tenant', 'string', 'max:150'],
            'booth_size_needs' => ['nullable', 'string', 'max:150'],
            'operational_hours' => ['nullable', 'string', 'max:120'],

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
            'organization_name.required' => 'Nama perusahaan, brand, atau instansi wajib diisi.',
            'contact_name.required' => 'Nama penanggung jawab (PIC) wajib diisi.',
            'contact_email.required' => 'Email aktif wajib diisi agar notifikasi persetujuan Pemilik dan tombol konfirmasi 2x24 jam dapat dikirim.',
            'contact_email.email' => 'Format alamat email tidak valid.',
            'contact_phone.required' => 'Nomor WhatsApp / telepon wajib diisi.',
            'company_profile_url.url' => 'Tautan website / company profile harus berupa URL yang valid (misal https://...).',
            'event_title.required' => 'Judul proposal kerja sama wajib diisi.',
            'event_type.required' => 'Kategori kerja sama bisnis wajib dipilih.',
            'event_type.in' => 'Kategori kerja sama bisnis yang dipilih tidak valid.',
            'requested_date.after_or_equal' => 'Target tanggal mulai kerja sama minimal hari ini atau setelahnya.',
            'budget_idr.max' => 'Nilai proposal maksimal Rp 50.000.000.000.',
            'supply_category.required_if' => 'Kategori barang / jasa yang dipasok wajib diisi untuk pengajuan Mitra Supplier.',
            'investment_scheme.required_if' => 'Skema investasi (bagi hasil / ekuitas / pinjaman) wajib diisi untuk pengajuan Investor.',
            'tenant_product_type.required_if' => 'Jenis produk / brand tenant wajib diisi untuk pengajuan Open Tenant.',
            'description.required' => 'Ringkasan proposal kerja sama wajib diisi.',
            'description.min' => 'Ringkasan proposal minimal 15 karakter agar tim BRISE dan AI dapat meninjau dengan baik.',
            'proposal_file.mimes' => 'Berkas proposal / pitch deck hanya mendukung format PDF atau TXT.',
            'proposal_file.max' => 'Ukuran berkas proposal maksimal 2 MB.',
        ];
    }
}
