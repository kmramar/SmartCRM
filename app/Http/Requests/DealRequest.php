<?php

namespace App\Http\Requests;

use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Deal;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Team;
use App\Models\TeamMembership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DealRequest extends FormRequest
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

    protected function prepareForValidation(): void
    {
        if ($this->isMethod('POST') && ! $this->exists('currency')) {
            $defaultCurrency = $this->activeOrganization()
                ?->settings()
                ->value('default_currency');

            if (is_string($defaultCurrency) && trim($defaultCurrency) !== '') {
                $this->merge(['currency' => strtoupper(trim($defaultCurrency))]);
            }
        }

        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper(trim($this->input('currency')))]);
        }
    }

    public function rules(): array
    {
        $organization = $this->activeOrganization();
        abort_unless($organization instanceof Organization, 403);
        $organizationId = $organization->getKey();
        $creating = $this->isMethod('POST');
        $required = $creating ? ['required'] : ['sometimes', 'required'];
        $optional = ['sometimes'];

        return [
            'name' => [...$required, 'string', 'max:200'],
            'pipeline_id' => [
                ...$required,
                'integer',
                Rule::exists('pipelines', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'stage_id' => [
                ...$required,
                'integer',
                Rule::exists('pipeline_stages', 'id')
                    ->where('organization_id', $organizationId),
            ],
            'company_id' => [
                ...$required,
                'integer',
                Rule::exists('companies', 'id')
                    ->where('organization_id', $organizationId)
                    ->whereNull('deleted_at'),
            ],
            'primary_contact_id' => [
                ...$required,
                'integer',
                Rule::exists('contacts', 'id')
                    ->where('organization_id', $organizationId)
                    ->whereNull('deleted_at'),
            ],
            'team_id' => [
                ...$optional,
                'nullable',
                'integer',
                Rule::exists('teams', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active')
                    ->whereNull('deleted_at'),
            ],
            'lead_id' => [
                ...$optional,
                'nullable',
                'integer',
                Rule::exists('leads', 'id')
                    ->where('organization_id', $organizationId)
                    ->whereNull('deleted_at'),
            ],
            'owner_membership_id' => [
                ...$required,
                'integer',
                Rule::exists('organization_memberships', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active'),
            ],
            'priority' => [
                'sometimes',
                'required',
                'string',
                Rule::in(['low', 'medium', 'high']),
            ],
            'amount' => [
                ...$required,
                'numeric',
                'min:0',
                'regex:/^\\d{1,15}(?:\\.\\d{1,4})?$/',
            ],
            'currency' => [
                ...$required,
                'string',
                'regex:/^[A-Z]{3}$/',
            ],
            'expected_close_date' => [
                ...$optional,
                'nullable',
                'date',
            ],
            'organization_id' => ['prohibited'],
            'created_by_membership_id' => ['prohibited'],
            'closed_at' => ['prohibited'],
            'deleted_at' => ['prohibited'],
            'id' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $organization = $this->activeOrganization();
        abort_unless($organization instanceof Organization, 403);
        $organizationId = $organization->getKey();
        $deal = null;

        if (! $this->isMethod('POST')) {
            $deal = Deal::query()
                ->where('organization_id', $organizationId)
                ->findOrFail($this->route('deal'));
        }

        $validator->after(function (Validator $validator) use (
            $deal,
            $organizationId
        ): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $pipelineId = $this->input('pipeline_id', $deal?->pipeline_id);
            $stageId = $this->input('stage_id', $deal?->stage_id);
            $companyId = $this->input('company_id', $deal?->company_id);
            $contactId = $this->input('primary_contact_id', $deal?->primary_contact_id);
            $ownerMembershipId = $this->input(
                'owner_membership_id',
                $deal?->owner_membership_id
            );
            $teamId = $this->input('team_id', $deal?->team_id);

            $pipeline = Pipeline::query()
                ->where('organization_id', $organizationId)
                ->where('is_active', true)
                ->find($pipelineId);

            if (! $pipeline) {
                $validator->errors()->add(
                    'pipeline_id',
                    'The selected pipeline must be active in this organization.'
                );

                return;
            }

            $stageExists = PipelineStage::query()
                ->where('organization_id', $organizationId)
                ->where('pipeline_id', $pipeline->getKey())
                ->whereKey($stageId)
                ->exists();

            if (! $stageExists) {
                $validator->errors()->add(
                    'stage_id',
                    'The selected stage must belong to the selected pipeline.'
                );

                return;
            }

            $contactIsAssociated = DB::table('contact_companies')
                ->where('organization_id', $organizationId)
                ->where('contact_id', $contactId)
                ->where('company_id', $companyId)
                ->exists();

            if (! $contactIsAssociated) {
                $validator->errors()->add(
                    'primary_contact_id',
                    'The selected contact must be associated with the selected company.'
                );

                return;
            }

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
