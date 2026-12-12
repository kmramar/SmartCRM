<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    use AuthorizesTenantAccess;

    private const RESULT_LIMIT = 5;

    private const MIN_QUERY_LENGTH = 2;

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $queryText = trim((string) ($validated['q'] ?? ''));

        $groups = [
            'leads' => [],
            'contacts' => [],
            'companies' => [],
            'deals' => [],
        ];

        if (mb_strlen($queryText) < self::MIN_QUERY_LENGTH) {
            return response()->json(['query' => $queryText, 'groups' => $groups]);
        }

        $organizationId = $this->tenantOrganization($request)->getKey();
        $membership = $this->tenantMembership($request);
        $authorizer = $this->authorizer();
        $pattern = '%'.addcslashes($queryText, '\\%_').'%';

        if ($authorizer->can($membership, 'leads.view')) {
            $groups['leads'] = $this->scopeTenantQuery(
                Lead::query()
                    ->where('organization_id', $organizationId)
                    ->where(function ($query) use ($pattern): void {
                        $query->where('full_name', 'like', $pattern)
                            ->orWhere('company_name', 'like', $pattern)
                            ->orWhere('email', 'like', $pattern)
                            ->orWhere('phone', 'like', $pattern);
                    })
                    ->orderBy('full_name'),
                $request
            )
                ->limit(self::RESULT_LIMIT)
                ->get(['id', 'full_name', 'email', 'company_name', 'status'])
                ->map(fn (Lead $lead): array => [
                    'id' => $lead->getKey(),
                    'title' => $lead->full_name,
                    'secondary' => $lead->email ?: ($lead->company_name ?: $lead->status),
                    'url' => route('leads.show', $lead->getKey()),
                ])
                ->values()
                ->all();
        }

        if ($authorizer->can($membership, 'contacts.view')) {
            $groups['contacts'] = $this->scopeTenantQuery(
                Contact::query()
                    ->where('organization_id', $organizationId)
                    ->where(function ($query) use ($pattern): void {
                        $query->where('full_name', 'like', $pattern)
                            ->orWhere('email', 'like', $pattern)
                            ->orWhere('phone', 'like', $pattern)
                            ->orWhere('job_title', 'like', $pattern);
                    })
                    ->orderBy('full_name'),
                $request
            )
                ->limit(self::RESULT_LIMIT)
                ->get(['id', 'full_name', 'email', 'job_title'])
                ->map(fn (Contact $contact): array => [
                    'id' => $contact->getKey(),
                    'title' => $contact->full_name,
                    'secondary' => $contact->email ?: $contact->job_title,
                    'url' => route('contacts.show', $contact->getKey()),
                ])
                ->values()
                ->all();
        }

        if ($authorizer->can($membership, 'companies.view')) {
            $groups['companies'] = $this->scopeTenantQuery(
                Company::query()
                    ->where('organization_id', $organizationId)
                    ->where(function ($query) use ($pattern): void {
                        $query->where('name', 'like', $pattern)
                            ->orWhere('industry', 'like', $pattern)
                            ->orWhere('email', 'like', $pattern);
                    })
                    ->orderBy('name'),
                $request
            )
                ->limit(self::RESULT_LIMIT)
                ->get(['id', 'name', 'industry', 'email'])
                ->map(fn (Company $company): array => [
                    'id' => $company->getKey(),
                    'title' => $company->name,
                    'secondary' => $company->industry ?: $company->email,
                    'url' => route('companies.show', $company->getKey()),
                ])
                ->values()
                ->all();
        }

        if ($authorizer->can($membership, 'deals.view')) {
            $groups['deals'] = $this->scopeTenantQuery(
                Deal::query()
                    ->where('organization_id', $organizationId)
                    ->where(function ($query) use ($pattern): void {
                        $query->where('name', 'like', $pattern)
                            ->orWhereHas('company', fn ($companyQuery) => $companyQuery
                                ->where('name', 'like', $pattern));
                    })
                    ->with([
                        'stage:id,organization_id,name',
                        'company:id,organization_id,name',
                    ])
                    ->orderBy('name'),
                $request
            )
                ->limit(self::RESULT_LIMIT)
                ->get(['id', 'name', 'amount', 'currency', 'company_id', 'stage_id'])
                ->map(function (Deal $deal): array {
                    $secondaryParts = array_filter([
                        $deal->company?->name,
                        $deal->stage?->name,
                        $deal->amount !== null
                            ? trim(number_format((float) $deal->amount, 2).' '.($deal->currency ?? ''))
                            : null,
                    ]);

                    return [
                        'id' => $deal->getKey(),
                        'title' => $deal->name,
                        'secondary' => implode(' · ', $secondaryParts) ?: null,
                        'url' => route('deals.show', $deal->getKey()),
                    ];
                })
                ->values()
                ->all();
        }

        return response()->json(['query' => $queryText, 'groups' => $groups]);
    }
}
