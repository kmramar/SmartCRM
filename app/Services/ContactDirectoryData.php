<?php

namespace App\Services;

use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactCompany;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContactDirectoryData
{
    private const PAGE_SIZE = 5;

    public function forRequest(Request $request, string $activeTab): array
    {
        $organization = $request->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );
        abort_unless($organization instanceof Organization, 403);
        $organizationId = $organization->getKey();

        $membership = $request->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );
        abort_unless($membership instanceof OrganizationMembership, 403);
        $authorizer = app(AuthorizationService::class);

        $validated = $request->validate([
            'contact_search' => ['nullable', 'string', 'max:200'],
            'contact_status' => ['nullable', Rule::in(['new', 'active', 'inactive'])],
            'contact_company' => [
                'nullable',
                'integer',
                Rule::exists('companies', 'id')
                    ->where('organization_id', $organizationId)
                    ->whereNull('deleted_at'),
            ],
            'contacts_page' => ['nullable', 'integer', 'min:1'],
            'company_search' => ['nullable', 'string', 'max:200'],
            'company_status' => ['nullable', Rule::in(['active', 'prospect', 'inactive'])],
            'companies_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $filters = [
            'contacts' => [
                'search' => $validated['contact_search'] ?? '',
                'status' => $validated['contact_status'] ?? '',
                'company' => isset($validated['contact_company'])
                    ? (string) $validated['contact_company']
                    : '',
            ],
            'companies' => [
                'search' => $validated['company_search'] ?? '',
                'status' => $validated['company_status'] ?? '',
            ],
        ];

        $contactQuery = $authorizer->scopeQuery(Contact::query()
            ->where('organization_id', $organizationId)
            ->with(['companyAssociations.company' => fn ($query) => $query->withTrashed()]), $membership);

        if ($filters['contacts']['search'] !== '') {
            $search = '%'.$filters['contacts']['search'].'%';
            $contactQuery->where(function ($query) use ($search): void {
                $query->where('full_name', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('phone', 'like', $search)
                    ->orWhere('job_title', 'like', $search)
                    ->orWhereHas('companies', fn ($companyQuery) => $companyQuery
                        ->where('companies.name', 'like', $search));
            });
        }

        if ($filters['contacts']['status'] !== '') {
            $contactQuery->where('status', $filters['contacts']['status']);
        }

        if ($filters['contacts']['company'] !== '') {
            $contactQuery->whereHas(
                'companies',
                fn ($query) => $query->where('companies.id', $filters['contacts']['company'])
            );
        }

        $companyQuery = $authorizer->scopeQuery(Company::query()
            ->where('organization_id', $organizationId)
            ->withCount('contacts'), $membership);

        if ($filters['companies']['search'] !== '') {
            $search = '%'.$filters['companies']['search'].'%';
            $companyQuery->where(function ($query) use ($search): void {
                $query->where('name', 'like', $search)
                    ->orWhere('industry', 'like', $search)
                    ->orWhere('website', 'like', $search)
                    ->orWhere('phone', 'like', $search);
            });
        }

        if ($filters['companies']['status'] !== '') {
            $companyQuery->where('status', $filters['companies']['status']);
        }

        $now = now();
        $contactCounts = $authorizer->scopeQuery(Contact::query()
            ->where('organization_id', $organizationId), $membership)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active")
            ->selectRaw(
                'SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END) AS new_this_month',
                [$now->copy()->startOfMonth(), $now->copy()->addMonthNoOverflow()->startOfMonth()]
            )
            ->first();

        $companyCounts = $authorizer->scopeQuery(Company::query()
            ->where('organization_id', $organizationId), $membership)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active")
            ->selectRaw(
                'SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END) AS new_this_month',
                [$now->copy()->startOfMonth(), $now->copy()->addMonthNoOverflow()->startOfMonth()]
            )
            ->first();

        return [
            'activeTab' => $activeTab,
            'contacts' => $contactQuery
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(self::PAGE_SIZE, ['*'], 'contacts_page')
                ->withQueryString()
                ->through(fn (Contact $contact) => self::contact($contact)),
            'companies' => $companyQuery
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(self::PAGE_SIZE, ['*'], 'companies_page')
                ->withQueryString()
                ->through(fn (Company $company) => self::company($company)),
            'companyOptions' => $authorizer->scopeQuery(Company::query()
                ->where('organization_id', $organizationId), $membership)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Company $company) => [
                    'id' => $company->getKey(),
                    'name' => $company->name,
                ])
                ->values(),
            'filters' => $filters,
            'contactStats' => [
                'total' => (int) $contactCounts->total,
                'active' => (int) $contactCounts->active,
                'newThisMonth' => (int) $contactCounts->new_this_month,
                'linkedCompanies' => ContactCompany::query()
                    ->where('organization_id', $organizationId)
                    ->whereHas('contact')
                    ->whereHas('company')
                    ->distinct()
                    ->count('company_id'),
            ],
            'companyStats' => [
                'total' => (int) $companyCounts->total,
                'active' => (int) $companyCounts->active,
                'contacts' => (int) $contactCounts->total,
                'newThisMonth' => (int) $companyCounts->new_this_month,
            ],
        ];
    }

    public static function contact(Contact $contact): array
    {
        $contact->loadMissing([
            'companyAssociations.company' => fn ($query) => $query->withTrashed(),
        ]);

        $associations = $contact->companyAssociations
            ->filter(fn ($association) => $association->company !== null)
            ->map(fn ($association) => [
                'id' => $association->company->getKey(),
                'name' => $association->company->name,
                'is_primary' => (bool) $association->is_primary,
                'relationship_title' => $association->relationship_title,
                'archived' => $association->company->trashed(),
            ])
            ->values()
            ->all();

        return [
            'id' => $contact->getKey(),
            'name' => $contact->full_name,
            'email' => $contact->email ?? '',
            'phone' => $contact->phone ?? '',
            'jobTitle' => $contact->job_title ?? '',
            'status' => $contact->status,
            'createdAt' => $contact->created_at?->format('Y-m-d') ?? '',
            'avatarTone' => self::avatarTone($contact->getKey()),
            'companyAssociations' => $associations,
            'companyIds' => array_column($associations, 'id'),
        ];
    }

    public static function company(Company $company): array
    {
        return [
            'id' => $company->getKey(),
            'name' => $company->name,
            'industry' => $company->industry ?? '',
            'website' => $company->website ?? '',
            'phone' => $company->phone ?? '',
            'status' => $company->status,
            'createdAt' => $company->created_at?->format('Y-m-d') ?? '',
            'avatarTone' => self::avatarTone($company->getKey()),
            'contactCount' => (int) ($company->contacts_count ?? 0),
        ];
    }

    private static function avatarTone(int|string $id): string
    {
        $tones = ['blue', 'violet', 'amber', 'green', 'pink'];

        return $tones[((int) $id - 1) % count($tones)];
    }
}
