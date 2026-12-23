<?php

namespace App\Http\Requests\Approval;

use App\Models\AgentActionProposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class EditApproveProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $proposal = $this->route('proposal');

        return $proposal instanceof AgentActionProposal
            && Gate::forUser($this->user())->allows('edit', $proposal);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['integer', 'min:1', 'max:1000000'],
            'bundle_price_idr' => ['nullable', 'integer', 'min:1000'],
            'estimated_margin_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_pct' => ['nullable', 'numeric', 'min:0', 'max:95'],
            'draft_message' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantities.*.integer' => 'Kuantitas item harus berupa bilangan bulat.',
            'quantities.*.min' => 'Kuantitas item minimal 1.',
            'estimated_margin_pct.numeric' => 'Estimasi margin promo harus berupa angka.',
        ];
    }
}
