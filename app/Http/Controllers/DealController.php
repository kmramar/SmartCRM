<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Middleware\ResolveActiveOrganization;
use App\Http\Requests\DealRequest;
use App\Http\Requests\DealStageRequest;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Team;
use App\Services\WorkspaceNotifier;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DealController extends Controller
{
    use AuthorizesTenantAccess;

    public function __construct(private readonly WorkspaceNotifier $notifier) {}

    private const DEAL_FIELDS = [
        'name',
        'team_id',
        'pipeline_id',
        'stage_id',
        'company_id',
        'primary_contact_id',
        'lead_id',
        'owner_membership_id',
        'priority',
        'amount',
        'currency',
        'expected_close_date',
    ];

    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'deals.view');

        return Inertia::render('Deals/Index', $this->indexProps($request));
    }

    public function store(DealRequest $request): RedirectResponse
    {
        $this->authorizePermission($request, 'deals.create');
        $this->authorizeAssignment($request, 'deals', $request->validated('owner_membership_id') !== null ? (int) $request->validated('owner_membership_id') : null);
        $organization = $this->activeOrganization($request);
        $membership = $this->activeMembership($request);
        $validated = $request->validated();

        $createdDeal = null;

        DB::transaction(function () use ($validated, $organization, $membership, &$createdDeal): void {
            $stage = PipelineStage::query()
                ->where('organization_id', $organization->getKey())
                ->where('pipeline_id', $validated['pipeline_id'])
                ->findOrFail($validated['stage_id']);

            $fields = array_intersect_key($validated, array_flip(self::DEAL_FIELDS));
            $fields['priority'] ??= 'medium';

            $createdDeal = Deal::query()->create([
                ...$fields,
                'organization_id' => $organization->getKey(),
                'created_by_membership_id' => $membership->getKey(),
                'closed_at' => $this->closedAtForStage($stage),
            ]);
        });

        if ($createdDeal instanceof Deal) {
            $this->notifier->notifyAssignment(
                $membership,
                $createdDeal->owner_membership_id !== null ? (int) $createdDeal->owner_membership_id : null,
                (int) $organization->getKey(),
                'deal_assigned',
                'Deal',
                (string) $createdDeal->name,
                route('deals.show', $createdDeal->getKey()),
            );
        }

        return to_route('deals.index')
            ->with('success', 'Deal created successfully.');
    }

    public function show(Request $request, int $deal): Response
    {
        $this->authorizePermission($request, 'deals.view');
        $record = $this->dealForOrganization($request, $deal);
        $this->ensureRecordAccessible($request, $record);
        $record->load($this->dealRelations($this->activeOrganization($request)->getKey()));

        return Inertia::render('Deals/Index', [
            ...$this->indexProps($request),
            'selectedDeal' => $record,
        ]);
    }

    public function update(DealRequest $request, int $deal): RedirectResponse
    {
        $this->authorizePermission($request, 'deals.edit');
        $this->authorizeAssignment($request, 'deals', $request->validated('owner_membership_id') !== null ? (int) $request->validated('owner_membership_id') : null);
        $organization = $this->activeOrganization($request);
        $validated = $request->validated();
        $updatedDeal = null;
        $previousOwnerId = null;

        DB::transaction(function () use ($request, $validated, $organization, $deal, &$updatedDeal, &$previousOwnerId): void {
            $record = Deal::query()
                ->where('organization_id', $organization->getKey())
                ->lockForUpdate()
                ->findOrFail($deal);

            $this->ensureRecordAccessible($request, $record);
            $previousOwnerId = $record->owner_membership_id !== null ? (int) $record->owner_membership_id : null;

            $fields = array_intersect_key($validated, array_flip(self::DEAL_FIELDS));
            $stageId = $fields['stage_id'] ?? $record->stage_id;
            $pipelineId = $fields['pipeline_id'] ?? $record->pipeline_id;
            $stage = PipelineStage::query()
                ->where('organization_id', $organization->getKey())
                ->where('pipeline_id', $pipelineId)
                ->findOrFail($stageId);

            $closedAt = $this->closedAtForStage($stage, $record);
            $record->fill($fields);
            $record->closed_at = $closedAt;
            $record->save();
            $updatedDeal = $record;
        });

        if ($updatedDeal instanceof Deal) {
            $newOwnerId = $updatedDeal->owner_membership_id !== null ? (int) $updatedDeal->owner_membership_id : null;

            if ($newOwnerId !== $previousOwnerId) {
                $this->notifier->notifyAssignment(
                    $this->activeMembership($request),
                    $newOwnerId,
                    (int) $organization->getKey(),
                    'deal_assigned',
                    'Deal',
                    (string) $updatedDeal->name,
                    route('deals.show', $updatedDeal->getKey()),
                );
            }
        }

        return to_route('deals.index')
            ->with('success', 'Deal updated successfully.');
    }

    public function destroy(Request $request, int $deal): RedirectResponse
    {
        $this->authorizePermission($request, 'deals.delete');
        $record = $this->dealForOrganization($request, $deal);
        $this->ensureRecordAccessible($request, $record);
        $record->delete();

        return to_route('deals.index')
            ->with('success', 'Deal deleted successfully.');
    }

    public function updateStage(
        DealStageRequest $request,
        int $deal
    ): RedirectResponse {
        $this->authorizePermission($request, 'deals.edit');
        $organization = $this->activeOrganization($request);
        $stageId = $request->validated('stage_id');

        DB::transaction(function () use ($request, $organization, $deal, $stageId): void {
            $record = Deal::query()
                ->where('organization_id', $organization->getKey())
                ->lockForUpdate()
                ->findOrFail($deal);

            $this->ensureRecordAccessible($request, $record);

            $stage = PipelineStage::query()
                ->where('organization_id', $organization->getKey())
                ->where('pipeline_id', $record->pipeline_id)
                ->find($stageId);

            if (! $stage) {
                throw ValidationException::withMessages([
                    'stage_id' => 'The selected stage must belong to the deal pipeline.',
                ]);
            }

            $closedAt = $this->closedAtForStage($stage, $record);
            $record->stage_id = $stage->getKey();
            $record->closed_at = $closedAt;
            $record->save();
        });

        return to_route('deals.index')
            ->with('success', 'Deal stage updated successfully.');
    }

    private function dealForOrganization(Request $request, int $deal): Deal
    {
        return Deal::query()
            ->where('organization_id', $this->activeOrganization($request)->getKey())
            ->findOrFail($deal);
    }

    private function indexProps(Request $request): array
    {
        $organization = $this->activeOrganization($request);
        $organizationId = $organization->getKey();
        $validatedFilters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'pipeline_id' => [
                'nullable',
                'integer',
                Rule::exists('pipelines', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'stage_id' => [
                'nullable',
                'integer',
                Rule::exists('pipeline_stages', 'id')
                    ->where('organization_id', $organizationId),
            ],
            'owner_membership_id' => [
                'nullable',
                'integer',
                Rule::exists('organization_memberships', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active'),
            ],
            'priority' => [
                'nullable',
                'string',
                Rule::in(['low', 'medium', 'high']),
            ],
        ]);

        $filters = [
            'search' => $validatedFilters['search'] ?? '',
            'pipeline_id' => isset($validatedFilters['pipeline_id'])
                ? (string) $validatedFilters['pipeline_id']
                : '',
            'stage_id' => isset($validatedFilters['stage_id'])
                ? (string) $validatedFilters['stage_id']
                : '',
            'owner_membership_id' => isset($validatedFilters['owner_membership_id'])
                ? (string) $validatedFilters['owner_membership_id']
                : '',
            'priority' => $validatedFilters['priority'] ?? '',
        ];

        $dealsQuery = $this->scopeTenantQuery(Deal::query()
            ->where('organization_id', $organizationId)
            ->with($this->dealRelations($organizationId)), $request);

        if ($filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $dealsQuery->where(function ($query) use ($search): void {
                $query->where('name', 'like', $search)
                    ->orWhereHas('company', fn ($companyQuery) => $companyQuery
                        ->where('name', 'like', $search))
                    ->orWhereHas('contact', fn ($contactQuery) => $contactQuery
                        ->where('full_name', 'like', $search))
                    ->orWhereHas('ownerMembership.user', fn ($ownerQuery) => $ownerQuery
                        ->where('name', 'like', $search));
            });
        }

        foreach ([
            'pipeline_id' => 'pipeline_id',
            'stage_id' => 'stage_id',
            'owner_membership_id' => 'owner_membership_id',
            'priority' => 'priority',
        ] as $filter => $column) {
            if ($filters[$filter] !== '') {
                $dealsQuery->where($column, $filters[$filter]);
            }
        }

        $summaryQuery = DB::table('deals')
            ->join('pipeline_stages', function ($join): void {
                $join->on('pipeline_stages.organization_id', '=', 'deals.organization_id')
                    ->on('pipeline_stages.pipeline_id', '=', 'deals.pipeline_id')
                    ->on('pipeline_stages.id', '=', 'deals.stage_id');
            })
            ->where('deals.organization_id', $organizationId)
            ->whereNull('deals.deleted_at');

        $membership = $this->tenantMembership($request);
        $authorizer = $this->authorizer();
        $summaryQuery = match ($authorizer->recordScopeFor($membership)) {
            'organization' => $summaryQuery,
            'team' => $summaryQuery->where(function ($query) use ($authorizer, $membership): void {
                $query->whereIn('deals.owner_membership_id', $authorizer->teamMemberIdsFor($membership))
                    ->orWhereIn('deals.team_id', $authorizer->teamIdsFor($membership));
            }),
            'own' => $summaryQuery->where('deals.owner_membership_id', $membership->getKey()),
            default => $summaryQuery->whereRaw('1 = 0'),
        };

        $summary = $summaryQuery
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN pipeline_stages.is_won = 0 AND pipeline_stages.is_lost = 0 THEN 1 ELSE 0 END) AS open')
            ->selectRaw('SUM(CASE WHEN pipeline_stages.is_won = 1 THEN 1 ELSE 0 END) AS won')
            ->selectRaw('SUM(CASE WHEN pipeline_stages.is_lost = 1 THEN 1 ELSE 0 END) AS lost')
            ->first();

        $companies = Company::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'organization_id', 'name', 'industry']);

        $contacts = Contact::query()
            ->where('organization_id', $organizationId)
            ->whereHas('companies', fn ($query) => $query
                ->where('companies.status', 'active'))
            ->with(['companies' => fn ($query) => $query
                ->where('companies.status', 'active')
                ->orderBy('companies.name')])
            ->orderBy('full_name')
            ->get(['id', 'organization_id', 'full_name', 'email'])
            ->map(fn (Contact $contact): array => [
                'id' => $contact->getKey(),
                'name' => $contact->full_name,
                'email' => $contact->email,
                'companies' => $contact->companies->map(fn (Company $company): array => [
                    'id' => $company->getKey(),
                    'name' => $company->name,
                    'relationship_title' => $company->pivot->relationship_title,
                    'is_primary' => (bool) $company->pivot->is_primary,
                ])->values(),
            ])
            ->values();

        $owners = $organization->memberships()
            ->where('status', 'active')
            ->with('user:id,name')
            ->get()
            ->map(fn (OrganizationMembership $membership): array => [
                'id' => $membership->getKey(),
                'name' => $membership->user->name,
            ])
            ->values();

        $teams = Team::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->with([
                'teamMemberships' => fn ($query) => $query
                    ->where('team_memberships.organization_id', $organizationId)
                    ->select([
                        'organization_id',
                        'team_id',
                        'organization_membership_id',
                    ]),
                'teamMemberships.organizationMembership' => fn ($query) => $query
                    ->where('organization_memberships.organization_id', $organizationId)
                    ->select(['id', 'organization_id', 'status']),
            ])
            ->orderBy('name')
            ->get(['id', 'organization_id', 'name'])
            ->map(fn (Team $team): array => [
                'id' => $team->getKey(),
                'name' => $team->name,
                'owner_membership_ids' => $team->teamMemberships
                    ->filter(fn ($teamMembership) => $teamMembership
                        ->organizationMembership?->status === 'active')
                    ->pluck('organization_membership_id')
                    ->values(),
            ])
            ->values();

        return [
            'deals' => $dealsQuery
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString(),
            'pipelines' => Pipeline::query()
                ->where('organization_id', $organizationId)
                ->where('is_active', true)
                ->with(['stages' => fn ($query) => $query
                    ->where('organization_id', $organizationId)
                    ->select([
                        'id',
                        'organization_id',
                        'pipeline_id',
                        'name',
                        'sort_order',
                        'probability',
                        'is_won',
                        'is_lost',
                    ])])
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'organization_id', 'name', 'is_default']),
            'companies' => $companies,
            'contacts' => $contacts,
            'owners' => $owners,
            'teams' => $teams,
            'defaultCurrency' => $organization->settings()->value('default_currency'),
            'filters' => $filters,
            'counts' => [
                'total' => (int) $summary->total,
                'open' => (int) $summary->open,
                'won' => (int) $summary->won,
                'lost' => (int) $summary->lost,
            ],
        ];
    }

    private function dealRelations(int $organizationId): array
    {
        return [
            'stage' => fn ($query) => $query
                ->where('pipeline_stages.organization_id', $organizationId),
            'pipeline' => fn ($query) => $query
                ->where('pipelines.organization_id', $organizationId),
            'company' => fn ($query) => $query
                ->where('companies.organization_id', $organizationId),
            'contact' => fn ($query) => $query
                ->where('contacts.organization_id', $organizationId),
            'ownerMembership' => fn ($query) => $query
                ->where('organization_memberships.organization_id', $organizationId),
            'ownerMembership.user:id,name',
            'team' => fn ($query) => $query
                ->where('teams.organization_id', $organizationId)
                ->select(['id', 'organization_id', 'name']),
        ];
    }

    private function closedAtForStage(
        PipelineStage $stage,
        ?Deal $existingDeal = null
    ): ?CarbonInterface {
        if (! $stage->is_won && ! $stage->is_lost) {
            return null;
        }

        if (
            $existingDeal !== null
            && (int) $existingDeal->stage_id === (int) $stage->getKey()
            && $existingDeal->closed_at !== null
        ) {
            return $existingDeal->closed_at;
        }

        return now();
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
