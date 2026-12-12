<?php

namespace App\Http\Requests;

use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Deal;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PipelineStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DealStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = $this->activeOrganization();
        $membership = $this->activeMembership();

        return $this->user() !== null
            && $organization instanceof Organization
            && $membership instanceof OrganizationMembership
            && $membership->status === 'active'
            && (int) $membership->organization_id === (int) $organization->getKey()
            && (int) $membership->user_id === (int) $this->user()->getAuthIdentifier();
    }

    public function rules(): array
    {
        $organization = $this->activeOrganization();
        abort_unless($organization instanceof Organization, 403);

        return [
            'stage_id' => [
                'required',
                'integer',
                Rule::exists('pipeline_stages', 'id')
                    ->where('organization_id', $organization->getKey()),
            ],
            'organization_id' => ['prohibited'],
            'closed_at' => ['prohibited'],
            'created_by_membership_id' => ['prohibited'],
            'owner_membership_id' => ['prohibited'],
            'deleted_at' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $organization = $this->activeOrganization();
        abort_unless($organization instanceof Organization, 403);

        $deal = Deal::query()
            ->where('organization_id', $organization->getKey())
            ->findOrFail($this->route('deal'));

        $validator->after(function (Validator $validator) use ($deal): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $stageExists = PipelineStage::query()
                ->where('organization_id', $deal->organization_id)
                ->where('pipeline_id', $deal->pipeline_id)
                ->whereKey($this->input('stage_id'))
                ->exists();

            if (! $stageExists) {
                $validator->errors()->add(
                    'stage_id',
                    'The selected stage must belong to the deal pipeline.'
                );
            }
        });
    }

    public function activeOrganization(): ?Organization
    {
        $organization = $this->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );

        return $organization instanceof Organization ? $organization : null;
    }

    public function activeMembership(): ?OrganizationMembership
    {
        $membership = $this->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );

        return $membership instanceof OrganizationMembership ? $membership : null;
    }
}
