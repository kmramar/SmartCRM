<?php

namespace App\Http\Requests;

use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Company;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ContactRequest extends FormRequest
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
        $fullNameRules = $this->isMethod('POST')
            ? ['required', 'string', 'max:200']
            : ['sometimes', 'required', 'string', 'max:200'];

        return [
            'full_name' => $fullNameRules,
            'email' => ['sometimes', 'nullable', 'email', 'max:254'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => [
                ...($this->isMethod('POST') ? ['required'] : ['sometimes', 'required']),
                'string',
                Rule::in(['new', 'active', 'inactive']),
            ],
            'company_associations' => ['sometimes', 'array', 'max:100'],
            'company_associations.*' => ['array:company_id,relationship_title,is_primary'],
            'company_associations.*.company_id' => ['required', 'integer', 'distinct'],
            'company_associations.*.relationship_title' => ['nullable', 'string', 'max:120'],
            'company_associations.*.is_primary' => ['required', 'boolean'],
            'organization_id' => ['prohibited'],
            'owner_membership_id' => ['prohibited'],
            'created_by_membership_id' => ['prohibited'],
            'team_id' => ['prohibited'],
            'primary_contact_key' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $associations = $this->input('company_associations');

            if (! is_array($associations)) {
                return;
            }

            $primaryCount = collect($associations)
                ->filter(fn ($association) => filter_var(
                    $association['is_primary'] ?? false,
                    FILTER_VALIDATE_BOOLEAN
                ))
                ->count();

            if ($associations !== [] && $primaryCount !== 1) {
                $validator->errors()->add(
                    'company_associations',
                    'Select exactly one primary company for this contact.'
                );
            }

            $organization = $this->activeOrganization();
            if (! $organization instanceof Organization) {
                return;
            }

            $companyIds = collect($associations)
                ->pluck('company_id')
                ->filter(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) !== false)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if ($companyIds->isEmpty()) {
                return;
            }

            $companies = Company::withTrashed()
                ->where('organization_id', $organization->getKey())
                ->whereIn('id', $companyIds)
                ->get(['id', 'deleted_at'])
                ->keyBy(fn (Company $company) => (int) $company->getKey());

            $contactId = $this->route('contact');
            $previouslyAssociatedArchivedIds = [];

            if ($contactId !== null) {
                $previouslyAssociatedArchivedIds = DB::table('contact_companies')
                    ->join('companies', function ($join): void {
                        $join->on('companies.id', '=', 'contact_companies.company_id')
                            ->on('companies.organization_id', '=', 'contact_companies.organization_id');
                    })
                    ->where('contact_companies.organization_id', $organization->getKey())
                    ->where('contact_companies.contact_id', $contactId)
                    ->whereIn('contact_companies.company_id', $companyIds)
                    ->whereNotNull('companies.deleted_at')
                    ->pluck('contact_companies.company_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            }

            foreach ($associations as $index => $association) {
                $companyId = (int) $association['company_id'];
                $company = $companies->get($companyId);

                if (
                    ! $company
                    || ($company->trashed()
                        && ! in_array($companyId, $previouslyAssociatedArchivedIds, true))
                ) {
                    $validator->errors()->add(
                        "company_associations.{$index}.company_id",
                        'The selected company must be available in this organization.'
                    );
                }
            }
        });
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
