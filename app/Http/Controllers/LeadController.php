<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Middleware\ResolveActiveOrganization;
use App\Http\Requests\LeadRequest;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Services\WorkspaceNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    use AuthorizesTenantAccess;

    public function __construct(private readonly WorkspaceNotifier $notifier) {}

    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'leads.view');

        return Inertia::render('Leads/Index', $this->indexProps($request));
    }

    public function store(LeadRequest $request): RedirectResponse
    {
        $this->authorizePermission($request, 'leads.create');
        $this->authorizeAssignment($request, 'leads', $request->validated('owner_membership_id') !== null ? (int) $request->validated('owner_membership_id') : null);
        $membership = $this->activeMembership($request);

        $lead = Lead::query()->create([
            ...$request->safe()->only([
                'team_id',
                'full_name',
                'email',
                'phone',
                'company_name',
                'source',
                'status',
                'owner_membership_id',
            ]),
            'organization_id' => $membership->organization_id,
            'created_by_membership_id' => $membership->getKey(),
        ]);

        $this->notifier->notifyAssignment(
            $membership,
            $lead->owner_membership_id !== null ? (int) $lead->owner_membership_id : null,
            (int) $membership->organization_id,
            'lead_assigned',
            'Lead',
            (string) $lead->full_name,
            route('leads.show', $lead->getKey()),
        );

        return to_route('leads.index')
            ->with('success', 'Lead created successfully.');
    }

    public function show(Request $request, int $lead): Response
    {
        $this->authorizePermission($request, 'leads.view');
        $lead = $this->leadForOrganization($request, $lead);
        $this->ensureRecordAccessible($request, $lead);

        return Inertia::render('Leads/Index', [
            ...$this->indexProps($request),
            'selectedLead' => $lead->load(['ownerMembership.user:id,name', 'team:id,name']),
        ]);
    }

    public function update(LeadRequest $request, int $lead): RedirectResponse
    {
        $this->authorizePermission($request, 'leads.edit');
        $lead = $this->leadForOrganization($request, $lead);
        $this->ensureRecordAccessible($request, $lead);
        $this->authorizeAssignment($request, 'leads', $request->validated('owner_membership_id') !== null ? (int) $request->validated('owner_membership_id') : null);
        $previousOwnerId = $lead->owner_membership_id !== null ? (int) $lead->owner_membership_id : null;
        $lead->fill($request->safe()->only([
            'team_id',
            'full_name',
            'email',
            'phone',
            'company_name',
            'source',
            'status',
            'owner_membership_id',
        ]));
        $lead->save();

        $newOwnerId = $lead->owner_membership_id !== null ? (int) $lead->owner_membership_id : null;

        if ($newOwnerId !== $previousOwnerId) {
            $this->notifier->notifyAssignment(
                $this->activeMembership($request),
                $newOwnerId,
                (int) $this->activeOrganization($request)->getKey(),
                'lead_assigned',
                'Lead',
                (string) $lead->full_name,
                route('leads.show', $lead->getKey()),
            );
        }

        return to_route('leads.index')
            ->with('success', 'Lead updated successfully.');
    }

    public function destroy(Request $request, int $lead): RedirectResponse
    {
        $this->authorizePermission($request, 'leads.delete');
        $record = $this->leadForOrganization($request, $lead);
        $this->ensureRecordAccessible($request, $record);
        $record->delete();

        return to_route('leads.index')
            ->with('success', 'Lead deleted successfully.');
    }

    private function leadForOrganization(Request $request, int $leadId): Lead
    {
        return Lead::query()
            ->where('organization_id', $this->activeOrganization($request)->getKey())
            ->findOrFail($leadId);
    }

    private function indexProps(Request $request): array
    {
        $organization = $this->activeOrganization($request);
        $organizationId = $organization->getKey();
        $validatedFilters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'status' => [
                'nullable',
                'string',
                Rule::in(['new', 'contacted', 'qualified', 'unqualified', 'converted']),
            ],
            'source' => ['nullable', 'string', 'max:80'],
            'owner' => [
                'nullable',
                'integer',
                Rule::exists('organization_memberships', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active'),
            ],
        ]);

        $filters = [
            'search' => $validatedFilters['search'] ?? '',
            'status' => $validatedFilters['status'] ?? '',
            'source' => $validatedFilters['source'] ?? '',
            'owner' => isset($validatedFilters['owner'])
                ? (string) $validatedFilters['owner']
                : '',
        ];

        $leads = $this->scopeTenantQuery(Lead::query()
            ->where('organization_id', $organizationId)
            ->with(['ownerMembership.user:id,name', 'team:id,name']), $request);

        if ($filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $leads->where(function ($query) use ($search): void {
                $query->where('full_name', 'like', $search)
                    ->orWhere('company_name', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('phone', 'like', $search)
                    ->orWhere('source', 'like', $search)
                    ->orWhereHas('ownerMembership.user', fn ($ownerQuery) => $ownerQuery
                        ->where('name', 'like', $search));
            });
        }

        if ($filters['status'] !== '') {
            $leads->where('status', $filters['status']);
        }

        if ($filters['source'] !== '') {
            $leads->where('source', $filters['source']);
        }

        if ($filters['owner'] !== '') {
            $leads->where('owner_membership_id', $filters['owner']);
        }

        $counts = $this->scopeTenantQuery(Lead::query()
            ->where('organization_id', $organizationId), $request)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) AS new")
            ->selectRaw("SUM(CASE WHEN status = 'contacted' THEN 1 ELSE 0 END) AS contacted")
            ->selectRaw("SUM(CASE WHEN status = 'qualified' THEN 1 ELSE 0 END) AS qualified")
            ->first();

        return [
            'leads' => $leads
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString(),
            'counts' => [
                'total' => (int) $counts->total,
                'new' => (int) $counts->new,
                'contacted' => (int) $counts->contacted,
                'qualified' => (int) $counts->qualified,
            ],
            'filters' => $filters,
            'sources' => $this->scopeTenantQuery(Lead::query()
                ->where('organization_id', $organizationId), $request)
                ->whereNotNull('source')
                ->distinct()
                ->orderBy('source')
                ->pluck('source')
                ->values(),
            'owners' => $organization->memberships()
                ->where('status', 'active')
                ->with('user:id,name')
                ->get()
                ->map(fn ($membership) => [
                    'id' => $membership->getKey(),
                    'name' => $membership->user->name,
                ])
                ->values(),
        ];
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
