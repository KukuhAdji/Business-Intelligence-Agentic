<?php

namespace App\Http\Requests\Approval;

use App\Models\AgentActionProposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ApproveProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $proposal = $this->route('proposal');

        return $proposal instanceof AgentActionProposal
            && Gate::forUser($this->user())->allows('approve', $proposal);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
