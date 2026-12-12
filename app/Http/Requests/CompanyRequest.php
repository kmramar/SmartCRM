<?php

namespace App\Http\Requests;

use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyRequest extends FormRequest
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
        return [
            'name' => [
                ...($this->isMethod('POST') ? ['required'] : ['sometimes', 'required']),
                'string',
                'max:200',
            ],
            'industry' => ['sometimes', 'nullable', 'string', 'max:100'],
            'website' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'status' => [
                ...($this->isMethod('POST') ? ['required'] : ['sometimes', 'required']),
                'string',
                Rule::in(['active', 'prospect', 'inactive']),
            ],
            'organization_id' => ['prohibited'],
            'team_id' => ['prohibited'],
            'owner_membership_id' => ['prohibited'],
            'created_by_membership_id' => ['prohibited'],
        ];
    }

    private function activeOrganization(): ?Organization
    {
        $organization = $this->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );

        return $organization instanceof Organization ? $organization : null;
    }

    private function activeMembership(): ?OrganizationMembership
    {
        $membership = $this->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );

        return $membership instanceof OrganizationMembership ? $membership : null;
    }
}
