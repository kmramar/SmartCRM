<?php

namespace App\Http\Requests;

use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Team;
use App\Models\TeamMembership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = $this->activeOrganization();
        $membership = $this->activeMembership();

        return $this->user() !== null
            && $organization instanceof Organization
            && $membership instanceof OrganizationMembership
            && $membership->status === 'active'
            && (int) $membership->organization_id === (int) $organization->getKey();
    }

    public function rules(): array
    {
        $organization = $this->activeOrganization();
        abort_unless($organization instanceof Organization, 403);
        $organizationId = $organization->getKey();
        $fullNameRules = $this->isMethod('POST')
            ? ['required', 'string', 'max:200']
            : ['sometimes', 'required', 'string', 'max:200'];
        $ownerRules = $this->isMethod('POST')
            ? ['required', 'integer']
            : ['sometimes', 'required', 'integer'];

        return [
            'full_name' => $fullNameRules,
            'email' => ['sometimes', 'nullable', 'email', 'max:254'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'source' => ['sometimes', 'nullable', 'string', 'max:80'],
            'status' => [
                'sometimes',
                'required',
                'string',
                Rule::in(['new', 'contacted', 'qualified', 'unqualified']),
            ],
            'owner_membership_id' => [
                ...$ownerRules,
                Rule::exists('organization_memberships', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active'),
            ],
            'team_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('teams', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active')
                    ->whereNull('deleted_at'),
            ],
            'organization_id' => ['prohibited'],
            'created_by_membership_id' => ['prohibited'],
            'converted_contact_id' => ['prohibited'],
            'converted_company_id' => ['prohibited'],
            'converted_at' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $organization = $this->activeOrganization();
            abort_unless($organization instanceof Organization, 403);
            $organizationId = $organization->getKey();
            $lead = $this->isMethod('POST')
                ? null
                : Lead::query()
                    ->where('organization_id', $organizationId)
                    ->whereKey($this->route('lead'))
                    ->first();

            if (! $this->isMethod('POST') && ! $lead) {
                return;
            }

            $ownerMembershipId = $this->input(
                'owner_membership_id',
                $lead?->owner_membership_id
            );
            $teamId = $this->input('team_id', $lead?->team_id);

            $ownerIsActive = OrganizationMembership::query()
                ->where('organization_id', $organizationId)
                ->whereKey($ownerMembershipId)
                ->where('status', 'active')
                ->exists();

            if (! $ownerIsActive) {
                $validator->errors()->add(
                    'owner_membership_id',
                    'The selected owner must have an active membership in this organization.'
                );

                return;
            }

            if ($teamId === null) {
                return;
            }

            $teamIsActive = Team::query()
                ->where('organization_id', $organizationId)
                ->whereKey($teamId)
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->exists();

            if (! $teamIsActive) {
                $validator->errors()->add(
                    'team_id',
                    'The selected team must be active in this organization.'
                );

                return;
            }

            $ownerBelongsToTeam = TeamMembership::query()
                ->where('organization_id', $organizationId)
                ->where('team_id', $teamId)
                ->where('organization_membership_id', $ownerMembershipId)
                ->exists();

            if (! $ownerBelongsToTeam) {
                $validator->errors()->add(
                    'owner_membership_id',
                    'The selected owner must be a member of the selected team.'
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
