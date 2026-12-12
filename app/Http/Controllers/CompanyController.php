<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Middleware\ResolveActiveOrganization;
use App\Http\Requests\CompanyRequest;
use App\Models\Company;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Services\ContactDirectoryData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    use AuthorizesTenantAccess;

    public function index(Request $request, ContactDirectoryData $directory): Response
    {
        $this->authorizePermission($request, 'companies.view');

        return Inertia::render(
            'Contacts/Index',
            $directory->forRequest($request, 'companies')
        );
    }

    public function store(CompanyRequest $request): RedirectResponse
    {
        $this->authorizePermission($request, 'companies.create');
        $organization = $this->activeOrganization($request);
        $membership = $this->activeMembership($request);
        $validated = $request->validated();

        Company::query()->create([
            ...$this->companyFields($validated),
            'organization_id' => $organization->getKey(),
            'team_id' => null,
            'owner_membership_id' => $membership->getKey(),
            'created_by_membership_id' => $membership->getKey(),
        ]);

        return to_route('companies.index')
            ->with('success', 'Company created successfully.');
    }

    public function show(
        Request $request,
        int $company,
        ContactDirectoryData $directory
    ): Response {
        $this->authorizePermission($request, 'companies.view');
        $record = $this->companyForOrganization($request, $company);
        $this->ensureRecordAccessible($request, $record);
        $record->loadCount('contacts');

        return Inertia::render('Contacts/Index', [
            ...$directory->forRequest($request, 'companies'),
            'selectedCompany' => ContactDirectoryData::company($record),
        ]);
    }

    public function update(CompanyRequest $request, int $company): RedirectResponse
    {
        $this->authorizePermission($request, 'companies.edit');
        $organization = $this->activeOrganization($request);
        $validated = $request->validated();

        DB::transaction(function () use ($request, $validated, $organization, $company): void {
            $record = Company::query()
                ->where('organization_id', $organization->getKey())
                ->whereKey($company)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureRecordAccessible($request, $record);
            $record->fill($this->companyFields($validated));
            $record->save();
        });

        return to_route('companies.index')
            ->with('success', 'Company updated successfully.');
    }

    public function destroy(Request $request, int $company): RedirectResponse
    {
        $this->authorizePermission($request, 'companies.delete');
        $record = $this->companyForOrganization($request, $company);
        $this->ensureRecordAccessible($request, $record);
        $record->delete();

        return to_route('companies.index')
            ->with('success', 'Company deleted successfully.');
    }

    private function companyForOrganization(Request $request, int $company): Company
    {
        return Company::query()
            ->where('organization_id', $this->activeOrganization($request)->getKey())
            ->findOrFail($company);
    }

    private function companyFields(array $validated): array
    {
        return array_intersect_key($validated, array_flip([
            'name',
            'industry',
            'website',
            'phone',
            'status',
        ]));
    }

    private function activeOrganization(Request $request): Organization
    {
        $organization = $request->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );
        abort_unless($organization instanceof Organization, 403);

        return $organization;
    }

    private function activeMembership(Request $request): OrganizationMembership
    {
        $membership = $request->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );
        abort_unless($membership instanceof OrganizationMembership, 403);

        return $membership;
    }
}
