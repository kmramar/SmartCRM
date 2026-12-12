<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactCompany;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Task;
use App\Models\Team;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportData
{
    public const REPORTS = [
        'pipeline',
        'revenue',
        'forecast',
        'leads',
        'contacts',
        'team',
        'tasks',
        'activities',
    ];

    public const PRESETS = [
        'today',
        'last7',
        'last30',
        'this_month',
        'this_quarter',
        'this_year',
        'custom',
        'all',
    ];

    private const MAX_RANGE_DAYS = 1827;

    /**
     * Validate and normalize report filters from a query array.
     * Filter IDs are validated against the active organization.
     */
    public function filters(array $query, Organization $organization): array
    {
        $organizationId = $organization->getKey();
        $preset = $query['preset'] ?? 'last30';

        $validated = Validator::make($query, [
            'preset' => ['nullable', Rule::in(self::PRESETS)],
            'from' => ['nullable', 'required_if:preset,custom', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_if:preset,custom', 'date_format:Y-m-d'],
            'owner_membership_id' => [
                'nullable', 'integer',
                Rule::exists('organization_memberships', 'id')->where('organization_id', $organizationId),
            ],
            'team_id' => [
                'nullable', 'integer',
                Rule::exists('teams', 'id')->where('organization_id', $organizationId)->whereNull('deleted_at'),
            ],
            'pipeline_id' => [
                'nullable', 'integer',
                Rule::exists('pipelines', 'id')->where('organization_id', $organizationId)->whereNull('deleted_at'),
            ],
            'stage_id' => [
                'nullable', 'integer',
                Rule::exists('pipeline_stages', 'id')
                    ->where('organization_id', $organizationId)
                    ->when(
                        isset($query['pipeline_id']) && is_numeric($query['pipeline_id']),
                        fn ($rule) => $rule->where('pipeline_id', (int) $query['pipeline_id'])
                    ),
            ],
            'currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'lead_status' => ['nullable', Rule::in(['new', 'contacted', 'qualified', 'unqualified', 'converted'])],
            'lead_source' => ['nullable', 'string', 'max:100'],
            'task_status' => ['nullable', Rule::in(['pending', 'in_progress', 'completed', 'cancelled'])],
            'task_priority' => ['nullable', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'activity_type' => ['nullable', Rule::in(['call', 'meeting', 'email', 'note'])],
            'activity_status' => ['nullable', Rule::in(['scheduled', 'completed', 'cancelled'])],
            'industry' => ['nullable', 'string', 'max:100'],
            'report' => ['nullable', Rule::in(self::REPORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        if (! in_array($preset, self::PRESETS, true)) {
            $preset = 'last30';
        }

        $filters = [
            'preset' => $preset,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'owner_membership_id' => isset($validated['owner_membership_id']) ? (int) $validated['owner_membership_id'] : null,
            'team_id' => isset($validated['team_id']) ? (int) $validated['team_id'] : null,
            'pipeline_id' => isset($validated['pipeline_id']) ? (int) $validated['pipeline_id'] : null,
            'stage_id' => isset($validated['stage_id']) ? (int) $validated['stage_id'] : null,
            'currency' => isset($validated['currency']) ? strtoupper($validated['currency']) : null,
            'lead_status' => $validated['lead_status'] ?? null,
            'lead_source' => $validated['lead_source'] ?? null,
            'task_status' => $validated['task_status'] ?? null,
            'task_priority' => $validated['task_priority'] ?? null,
            'activity_type' => $validated['activity_type'] ?? null,
            'activity_status' => $validated['activity_status'] ?? null,
            'industry' => $validated['industry'] ?? null,
            'report' => $validated['report'] ?? 'pipeline',
            'page' => max(1, (int) ($validated['page'] ?? 1)),
        ];

        if ($preset === 'custom') {
            $from = Carbon::createFromFormat('!Y-m-d', $filters['from']);
            $to = Carbon::createFromFormat('!Y-m-d', $filters['to']);

            if ($from === false || $to === false || $from->gt($to)) {
                throw ValidationException::withMessages([
                    'from' => 'The from date must be on or before the to date.',
                ]);
            }

            if ($from->diffInDays($to) > self::MAX_RANGE_DAYS) {
                throw ValidationException::withMessages([
                    'to' => 'The selected date range is too large. Please choose a period of at most 5 years.',
                ]);
            }
        }

        return $filters;
    }

    public function timezone(Organization $organization): string
    {
        return $this->validatedTimezone($organization->settings?->timezone);
    }

    private function validatedTimezone(mixed $timezone): string
    {
        return is_string($timezone) && in_array($timezone, \DateTimeZone::listIdentifiers(), true)
            ? $timezone
            : 'UTC';
    }

    private function organizationTimezone(int $organizationId): string
    {
        $timezone = Organization::query()->find($organizationId)?->settings?->timezone;

        return $this->validatedTimezone($timezone);
    }

    /**
     * Resolve the selected period to UTC bounds.
     *
     * @return array{startUtc: ?CarbonInterface, endUtc: ?CarbonInterface, startLocal: ?CarbonInterface, endLocal: ?CarbonInterface, granularity: string}
     */
    public function range(array $filters, string $timezone): array
    {
        $today = Carbon::today($timezone);

        [$startLocal, $endLocal] = match ($filters['preset']) {
            'today' => [$today->copy(), $today->copy()->addDay()],
            'last7' => [$today->copy()->subDays(6), $today->copy()->addDay()],
            'last30' => [$today->copy()->subDays(29), $today->copy()->addDay()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()->startOfMonth()->addMonthNoOverflow()],
            'this_quarter' => [
                $today->copy()->startOfQuarter(),
                $today->copy()->startOfQuarter()->addMonthsNoOverflow(3),
            ],
            'this_year' => [$today->copy()->startOfYear(), $today->copy()->startOfYear()->addYear()],
            'custom' => [
                Carbon::createFromFormat('!Y-m-d', $filters['from'], $timezone),
                Carbon::createFromFormat('!Y-m-d', $filters['to'], $timezone)->addDay(),
            ],
            default => [null, null],
        };

        $days = ($startLocal !== null && $endLocal !== null)
            ? (int) $startLocal->diffInDays($endLocal)
            : null;
        $granularity = match (true) {
            $days === null => 'month',
            $days <= 62 => 'day',
            $days <= 400 => 'week',
            default => 'month',
        };

        return [
            'startUtc' => $startLocal?->copy()->setTimezone('UTC'),
            'endUtc' => $endLocal?->copy()->setTimezone('UTC'),
            'startLocal' => $startLocal,
            'endLocal' => $endLocal,
            'granularity' => $granularity,
        ];
    }

    public function options(Organization $organization): array
    {
        $organizationId = $organization->getKey();

        $owners = OrganizationMembership::query()
            ->where('organization_id', $organizationId)
            ->with('user:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (OrganizationMembership $membership): array => [
                'id' => $membership->getKey(),
                'name' => $membership->user?->name ?? 'Organization member',
                'status' => $membership->status,
            ])
            ->values();

        $teams = Team::query()
            ->where('organization_id', $organizationId)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'status'])
            ->map(fn (Team $team): array => [
                'id' => $team->getKey(),
                'name' => $team->name,
                'status' => $team->status,
            ])
            ->values();

        $pipelines = Pipeline::query()
            ->where('organization_id', $organizationId)
            ->whereNull('deleted_at')
            ->with(['stages' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (Pipeline $pipeline): array => [
                'id' => $pipeline->getKey(),
                'name' => $pipeline->name,
                'isDefault' => (bool) $pipeline->is_default,
                'stages' => $pipeline->stages->map(fn ($stage): array => [
                    'id' => $stage->getKey(),
                    'name' => $stage->name,
                    'isWon' => (bool) $stage->is_won,
                    'isLost' => (bool) $stage->is_lost,
                    'probability' => $stage->probability !== null ? (int) $stage->probability : null,
                ])->values(),
            ])
            ->values();

        return [
            'owners' => $owners,
            'teams' => $teams,
            'pipelines' => $pipelines,
            'currencies' => Deal::query()
                ->where('organization_id', $organizationId)
                ->whereNull('deleted_at')
                ->distinct()
                ->orderBy('currency')
                ->pluck('currency')
                ->values(),
            'leadSources' => Lead::query()
                ->where('organization_id', $organizationId)
                ->whereNull('deleted_at')
                ->whereNotNull('source')
                ->distinct()
                ->orderBy('source')
                ->pluck('source')
                ->values(),
            'industries' => Company::query()
                ->where('organization_id', $organizationId)
                ->whereNull('deleted_at')
                ->whereNotNull('industry')
                ->distinct()
                ->orderBy('industry')
                ->pluck('industry')
                ->values(),
        ];
    }

    /**
     * Headline KPIs shared by Dashboard and Reports summary cards.
     * Snapshot metrics ignore the period; period metrics use it.
     */
    public function summary(Organization $organization, array $filters, array $range): array
    {
        $organizationId = $organization->getKey();
        $timezone = $this->timezone($organization);
        $nowLocal = Carbon::now($timezone);

        $leadQuery = $this->applyOwnerTeam(
            Lead::query()->where('organization_id', $organizationId),
            $filters,
            'owner_membership_id'
        );
        $conversion = (clone $leadQuery)
            ->selectRaw('COUNT(*) AS created_count')
            ->selectRaw(self::caseCount('created_at', $range).' AS created_in_period')
            ->selectRaw(self::caseCount('converted_at', $range).' AS converted_in_period')
            ->first();

        $dealBase = $this->dealQuery($organizationId, $filters, withStage: true);
        $wonRevenue = (clone $dealBase)
            ->where('pipeline_stages.is_won', 1)
            ->when($range['startUtc'] !== null, fn ($q) => $q
                ->whereBetween('deals.closed_at', [$range['startUtc'], $range['endUtc']]))
            ->selectRaw('deals.currency AS currency, COUNT(*) AS deal_count, SUM(deals.amount) AS total_amount')
            ->groupBy('deals.currency')
            ->orderBy('deals.currency')
            ->get()
            ->map(fn ($row): array => [
                'currency' => $row->currency,
                'amount' => round((float) ($row->total_amount ?? 0), 2),
                'count' => (int) $row->deal_count,
                'average' => (int) $row->deal_count > 0
                    ? round((float) ($row->total_amount ?? 0) / (int) $row->deal_count, 2)
                    : 0.0,
            ])
            ->values();

        $openByCurrency = (clone $dealBase)
            ->where('pipeline_stages.is_won', 0)
            ->where('pipeline_stages.is_lost', 0)
            ->selectRaw('deals.currency AS currency, COUNT(*) AS deal_count, SUM(deals.amount) AS total_amount')
            ->groupBy('deals.currency')
            ->orderBy('deals.currency')
            ->get()
            ->map(fn ($row): array => [
                'currency' => $row->currency,
                'amount' => round((float) ($row->total_amount ?? 0), 2),
                'count' => (int) $row->deal_count,
            ])
            ->values();

        $taskQuery = $this->applyOwnerTeam(
            Task::query()->where('organization_id', $organizationId),
            $filters,
            'assigned_membership_id'
        );
        $taskCounts = (clone $taskQuery)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending")
            ->selectRaw("SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_total")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled")
            ->selectRaw(self::caseCount('completed_at', $range, "status = 'completed'").' AS completed_in_period')
            ->first();

        $activitiesUpcoming = Activity::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>=', $nowLocal->copy()->setTimezone('UTC'))
            ->when($filters['owner_membership_id'], fn ($q) => $q
                ->where('owner_membership_id', $filters['owner_membership_id']))
            ->when($filters['team_id'], fn ($q) => $q->where('team_id', $filters['team_id']))
            ->count();

        return [
            'timezone' => $timezone,
            'period' => [
                'preset' => $filters['preset'],
                'from' => $range['startLocal']?->toDateString(),
                'to' => $range['endLocal']?->copy()->subDay()->toDateString(),
                'granularity' => $range['granularity'],
            ],
            'leadsTotal' => (int) ($conversion->created_count ?? 0),
            'leadsCreatedInPeriod' => (int) ($conversion->created_in_period ?? 0),
            'leadsConvertedInPeriod' => (int) ($conversion->converted_in_period ?? 0),
            'conversionRate' => (int) ($conversion->created_in_period ?? 0) > 0
                ? round(((int) $conversion->converted_in_period / (int) $conversion->created_in_period) * 100, 1)
                : null,
            'dealsOpen' => (clone $dealBase)
                ->where('pipeline_stages.is_won', 0)
                ->where('pipeline_stages.is_lost', 0)
                ->count(),
            'dealsWonTotal' => (clone $dealBase)->where('pipeline_stages.is_won', 1)->count(),
            'wonRevenueInPeriod' => $wonRevenue,
            'openPipelineByCurrency' => $openByCurrency,
            'tasksPending' => (int) ($taskCounts->pending ?? 0),
            'tasksInProgress' => (int) ($taskCounts->in_progress ?? 0),
            'tasksCompleted' => (int) ($taskCounts->completed_total ?? 0),
            'tasksCancelled' => (int) ($taskCounts->cancelled ?? 0),
            'tasksCompletedInPeriod' => (int) ($taskCounts->completed_in_period ?? 0),
            'tasksOverdue' => (clone $taskQuery)
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->where('due_at', '<', $nowLocal->copy()->setTimezone('UTC'))
                ->count(),
            'activitiesUpcoming' => $activitiesUpcoming,
            'contactsTotal' => Contact::query()
                ->where('organization_id', $organizationId)
                ->when($filters['owner_membership_id'], fn ($q) => $q
                    ->where('owner_membership_id', $filters['owner_membership_id']))
                ->when($filters['team_id'], fn ($q) => $q->where('team_id', $filters['team_id']))
                ->count(),
            'companiesTotal' => Company::query()
                ->where('organization_id', $organizationId)
                ->when($filters['owner_membership_id'], fn ($q) => $q
                    ->where('owner_membership_id', $filters['owner_membership_id']))
                ->when($filters['team_id'], fn ($q) => $q->where('team_id', $filters['team_id']))
                ->count(),
        ];
    }

    public function pipelineReport(Organization $organization, array $filters, array $range, bool $withRecords = true): array
    {
        $organizationId = $organization->getKey();
        $query = $this->dealQuery($organizationId, $filters, withStage: true);

        $stageRows = (clone $query)
            ->with([
                'stage:id,organization_id,pipeline_id,name,sort_order,is_won,is_lost,probability',
                'stage.pipeline:id,organization_id,name',
            ])
            ->selectRaw('deals.stage_id AS stage_id, deals.pipeline_id AS pipeline_id, deals.currency AS currency, COUNT(*) AS deal_count, SUM(deals.amount) AS total_amount')
            ->groupBy('deals.stage_id', 'deals.pipeline_id', 'deals.currency')
            ->orderBy('deals.pipeline_id')
            ->get();

        $stagesById = [];
        foreach ($stageRows as $row) {
            $stage = $row->stage;
            $key = (int) $row->stage_id;
            $stagesById[$key] ??= [
                'stageId' => (int) $row->stage_id,
                'pipelineId' => (int) $row->pipeline_id,
                'pipelineName' => $stage?->pipeline?->name ?? 'Unknown pipeline',
                'sortOrder' => (int) ($stage?->sort_order ?? 0),
                'name' => $stage?->name ?? 'Unknown stage',
                'isWon' => (bool) ($stage?->is_won ?? false),
                'isLost' => (bool) ($stage?->is_lost ?? false),
                'probability' => $stage?->probability !== null ? (int) $stage->probability : null,
                'count' => 0,
                'amountsByCurrency' => [],
            ];
            $stagesById[$key]['count'] += (int) $row->deal_count;
            $stagesById[$key]['amountsByCurrency'][] = [
                'currency' => $row->currency,
                'amount' => round((float) ($row->total_amount ?? 0), 2),
                'count' => (int) $row->deal_count,
            ];
        }

        // Include stages with no deals in the selected scope so charts show
        // the full pipeline shape instead of only populated stages.
        $allStages = PipelineStage::query()
            ->where('organization_id', $organizationId)
            ->when($filters['pipeline_id'] !== null, fn ($q) => $q->where('pipeline_id', $filters['pipeline_id']))
            ->when($filters['stage_id'] !== null, fn ($q) => $q->where('id', $filters['stage_id']))
            ->with('pipeline:id,organization_id,name')
            ->orderBy('pipeline_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($allStages as $stage) {
            $key = (int) $stage->getKey();
            if (isset($stagesById[$key])) {
                continue;
            }

            $stagesById[$key] = [
                'stageId' => $key,
                'pipelineId' => (int) $stage->pipeline_id,
                'pipelineName' => $stage->pipeline?->name ?? 'Unknown pipeline',
                'sortOrder' => (int) $stage->sort_order,
                'name' => $stage->name,
                'isWon' => (bool) $stage->is_won,
                'isLost' => (bool) $stage->is_lost,
                'probability' => $stage->probability !== null ? (int) $stage->probability : null,
                'count' => 0,
                'amountsByCurrency' => [],
            ];
        }

        $stages = collect($stagesById)
            ->sortBy(fn (array $stage): array => [$stage['pipelineId'], $stage['sortOrder'], $stage['stageId']])
            ->values()
            ->all();

        $pipelineRows = (clone $query)
            ->join('pipelines', function ($join) use ($organizationId): void {
                $join->on('pipelines.organization_id', '=', 'deals.organization_id')
                    ->on('pipelines.id', '=', 'deals.pipeline_id')
                    ->where('pipelines.organization_id', $organizationId);
            })
            ->selectRaw('deals.pipeline_id AS pipeline_id, pipelines.name AS pipeline_name, deals.currency AS currency, COUNT(*) AS deal_count, SUM(deals.amount) AS total_amount')
            ->groupBy('deals.pipeline_id', 'pipelines.name', 'deals.currency')
            ->get()
            ->map(fn ($row): array => [
                'pipelineId' => (int) $row->pipeline_id,
                'pipelineName' => $row->pipeline_name,
                'currency' => $row->currency,
                'count' => (int) $row->deal_count,
                'amount' => round((float) ($row->total_amount ?? 0), 2),
            ])
            ->values();

        $closed = (clone $query)
            ->selectRaw(self::caseCount('closed_at', $range, 'pipeline_stages.is_won = 1').' AS won_in_period')
            ->selectRaw(self::caseCount('closed_at', $range, 'pipeline_stages.is_lost = 1').' AS lost_in_period')
            ->first();

        return [
            'stages' => $stages,
            'pipelines' => $pipelineRows,
            'wonInPeriod' => (int) ($closed->won_in_period ?? 0),
            'lostInPeriod' => (int) ($closed->lost_in_period ?? 0),
            'records' => $withRecords
                ? $this->dealRecords($organizationId, $filters, $range, periodColumn: 'updated_at')
                : null,
        ];
    }

    public function revenueReport(Organization $organization, array $filters, array $range, bool $forExport = false): array
    {
        $organizationId = $organization->getKey();
        $query = $this->dealQuery($organizationId, $filters, withStage: true);
        $timezone = $this->timezone($organization);

        $wonRows = (clone $query)
            ->where('pipeline_stages.is_won', 1)
            ->when($range['startUtc'] !== null, fn ($q) => $q
                ->whereBetween('deals.closed_at', [$range['startUtc'], $range['endUtc']]))
            ->selectRaw('deals.currency AS currency, COUNT(*) AS deal_count, SUM(deals.amount) AS total_amount, AVG(deals.amount) AS avg_amount')
            ->groupBy('deals.currency')
            ->orderBy('deals.currency')
            ->get();

        $closed = (clone $query)
            ->selectRaw(self::caseCount('closed_at', $range, 'pipeline_stages.is_won = 1').' AS won_in_period')
            ->selectRaw(self::caseCount('closed_at', $range, 'pipeline_stages.is_lost = 1').' AS lost_in_period')
            ->first();
        $wonCount = (int) ($closed->won_in_period ?? 0);
        $lostCount = (int) ($closed->lost_in_period ?? 0);

        $byOwner = (clone $query)
            ->where('pipeline_stages.is_won', 1)
            ->when($range['startUtc'] !== null, fn ($q) => $q
                ->whereBetween('deals.closed_at', [$range['startUtc'], $range['endUtc']]))
            ->leftJoin('organization_memberships', function ($join) use ($organizationId): void {
                $join->on('organization_memberships.id', '=', 'deals.owner_membership_id')
                    ->where('organization_memberships.organization_id', $organizationId);
            })
            ->leftJoin('users', 'users.id', '=', 'organization_memberships.user_id')
            ->selectRaw('deals.owner_membership_id AS owner_id, users.name AS owner_name, deals.currency AS currency, COUNT(*) AS deal_count, SUM(deals.amount) AS total_amount')
            ->groupBy('deals.owner_membership_id', 'users.name', 'deals.currency')
            ->orderByDesc('total_amount')
            ->get()
            ->map(fn ($row): array => [
                'ownerMembershipId' => (int) $row->owner_id,
                'ownerName' => $row->owner_name ?? 'Organization member',
                'currency' => $row->currency,
                'count' => (int) $row->deal_count,
                'amount' => round((float) ($row->total_amount ?? 0), 2),
            ])
            ->values();

        return [
            'byCurrency' => $wonRows->map(fn ($row): array => [
                'currency' => $row->currency,
                'amount' => round((float) ($row->total_amount ?? 0), 2),
                'count' => (int) $row->deal_count,
                'average' => round((float) ($row->avg_amount ?? 0), 2),
            ])->values(),
            'wonInPeriod' => $wonCount,
            'lostInPeriod' => $lostCount,
            'winRate' => ($wonCount + $lostCount) > 0
                ? round(($wonCount / ($wonCount + $lostCount)) * 100, 1)
                : null,
            'trend' => $this->wonTrend($organizationId, $filters, $range, $timezone),
            'byOwner' => $byOwner,
            'records' => $forExport ? null : $this->dealRecords(
                $organizationId,
                $filters,
                $range,
                periodColumn: 'closed_at',
                onlyWon: true
            ),
        ];
    }

    public function forecastReport(Organization $organization, array $filters, array $range): array
    {
        $organizationId = $organization->getKey();
        $timezone = $this->timezone($organization);
        $today = Carbon::today($timezone)->toDateString();
        $within7 = Carbon::today($timezone)->addDays(7)->toDateString();
        $monthEnd = Carbon::today($timezone)->endOfMonth()->toDateString();

        $openQuery = $this->dealQuery($organizationId, $filters, withStage: true)
            ->where('pipeline_stages.is_won', 0)
            ->where('pipeline_stages.is_lost', 0);

        $bucket = function (string $label, callable $apply) use ($openQuery): array {
            $query = $apply(clone $openQuery);
            $rows = $query
                ->selectRaw('deals.currency AS currency, COUNT(*) AS deal_count, SUM(deals.amount) AS total_amount')
                ->groupBy('deals.currency')
                ->orderBy('deals.currency')
                ->get()
                ->map(fn ($row): array => [
                    'currency' => $row->currency,
                    'amount' => round((float) ($row->total_amount ?? 0), 2),
                    'count' => (int) $row->deal_count,
                ])
                ->values();

            return [
                'label' => $label,
                'count' => (int) $rows->sum('count'),
                'amountsByCurrency' => $rows,
            ];
        };

        $buckets = [
            $bucket('Overdue expected close', fn ($q) => $q->whereNotNull('deals.expected_close_date')->whereDate('deals.expected_close_date', '<', $today)),
            $bucket('Due within 7 days', fn ($q) => $q->whereBetween('deals.expected_close_date', [$today, $within7])),
            $bucket('Due later this month', fn ($q) => $q->whereBetween('deals.expected_close_date', [$within7, $monthEnd])
                ->whereDate('deals.expected_close_date', '>', $within7)),
            $bucket('Due after this month', fn ($q) => $q->whereDate('deals.expected_close_date', '>', $monthEnd)),
            $bucket('No expected close date', fn ($q) => $q->whereNull('deals.expected_close_date')),
        ];

        $stageRows = (clone $openQuery)
            ->with(['stage:id,organization_id,pipeline_id,name,is_won,is_lost,probability'])
            ->selectRaw('deals.stage_id AS stage_id, deals.currency AS currency, COUNT(*) AS deal_count, SUM(deals.amount) AS total_amount')
            ->groupBy('deals.stage_id', 'deals.currency')
            ->get();

        $stagesById = [];
        $weightedByCurrency = [];
        $hasAnyProbability = false;
        foreach ($stageRows as $row) {
            $stage = $row->stage;
            $key = (int) $row->stage_id;
            $probability = $stage?->probability !== null ? (int) $stage->probability : null;
            $hasAnyProbability = $hasAnyProbability || $probability !== null;
            $stagesById[$key] ??= [
                'stageId' => (int) $row->stage_id,
                'name' => $stage?->name ?? 'Unknown stage',
                'probability' => $probability,
                'count' => 0,
                'amountsByCurrency' => [],
                'weightedByCurrency' => [],
            ];
            $stagesById[$key]['count'] += (int) $row->deal_count;
            $stagesById[$key]['amountsByCurrency'][] = [
                'currency' => $row->currency,
                'amount' => round((float) ($row->total_amount ?? 0), 2),
                'count' => (int) $row->deal_count,
            ];
            if ($probability !== null) {
                $weighted = round((float) ($row->total_amount ?? 0) * $probability / 100, 2);
                $stagesById[$key]['weightedByCurrency'][] = [
                    'currency' => $row->currency,
                    'amount' => $weighted,
                ];
                $weightedByCurrency[$row->currency] = ($weightedByCurrency[$row->currency] ?? 0.0) + $weighted;
            }
        }

        return [
            'buckets' => $buckets,
            'stages' => array_values($stagesById),
            'weightedAvailable' => $hasAnyProbability,
            'weightedByCurrency' => collect($weightedByCurrency)
                ->map(fn (float $amount, string $currency): array => [
                    'currency' => $currency,
                    'amount' => round($amount, 2),
                ])
                ->values(),
            'note' => $hasAnyProbability
                ? 'Weighted forecast uses actual stage probabilities where set; deals in stages without probability are excluded from the weighted total.'
                : 'Stage probabilities are not set for this pipeline, so this is an unweighted forecast.',
            'records' => $this->dealRecords($organizationId, $filters, $range, periodColumn: 'expected_close_date', openOnly: true),
        ];
    }

    public function leadsReport(Organization $organization, array $filters, array $range): array
    {
        $organizationId = $organization->getKey();
        $timezone = $this->timezone($organization);
        $base = $this->applyOwnerTeam(
            Lead::query()->where('organization_id', $organizationId),
            $filters,
            'owner_membership_id'
        );
        $filtered = $this->applyLeadFilters(clone $base, $filters);
        $createdInPeriod = $this->applyPeriod(clone $filtered, $range, 'leads.created_at');

        $byStatus = (clone $createdInPeriod)
            ->selectRaw('leads.status AS status, COUNT(*) AS total')
            ->groupBy('leads.status')
            ->orderBy('leads.status')
            ->get()
            ->map(fn ($row): array => ['status' => $row->status, 'count' => (int) $row->total])
            ->values();

        $bySource = (clone $createdInPeriod)
            ->selectRaw('leads.source AS source, COUNT(*) AS total')
            ->groupBy('leads.source')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'source' => $row->source ?? 'Unknown',
                'count' => (int) $row->total,
            ])
            ->values();

        $byOwner = $this->ownerBreakdown(clone $createdInPeriod, 'owner_membership_id', $organizationId);
        $byTeam = $this->teamBreakdown(clone $createdInPeriod, $organizationId);

        $conversionAgg = (clone $filtered)
            ->selectRaw(self::caseCount('created_at', $range).' AS created_count')
            ->selectRaw(self::caseCount('converted_at', $range).' AS converted_count')
            ->selectRaw('AVG(CASE WHEN converted_at IS NOT NULL AND '.self::periodCondition('converted_at', $range).' THEN TIMESTAMPDIFF(SECOND, created_at, converted_at) / 86400 END) AS avg_conversion_days')
            ->first();
        $createdCount = (int) ($conversionAgg->created_count ?? 0);
        $convertedCount = (int) ($conversionAgg->converted_count ?? 0);

        return [
            'byStatus' => $byStatus,
            'bySource' => $bySource,
            'byOwner' => $byOwner,
            'byTeam' => $byTeam,
            'createdInPeriod' => $createdCount,
            'convertedInPeriod' => $convertedCount,
            'conversionRate' => $createdCount > 0 ? round(($convertedCount / $createdCount) * 100, 1) : null,
            'conversionDefinition' => 'Leads converted during the selected period / leads created during the selected period (cohort conversion metric).',
            'avgConversionDays' => $conversionAgg->avg_conversion_days !== null
                ? round((float) $conversionAgg->avg_conversion_days, 1)
                : null,
            'trend' => $this->series(
                $createdInPeriod,
                'created_at',
                $range,
                $timezone,
                fn ($row): array => ['value' => (int) $row->total]
            ),
            'records' => $this->leadRecords($organizationId, $filters, $range),
        ];
    }

    public function contactsReport(Organization $organization, array $filters, array $range): array
    {
        $organizationId = $organization->getKey();

        $contactBase = $this->applyOwnerTeam(
            Contact::query()->where('organization_id', $organizationId),
            $filters,
            'owner_membership_id'
        );
        $companyBase = $this->applyOwnerTeam(
            Company::query()->where('organization_id', $organizationId),
            $filters,
            'owner_membership_id'
        );
        if ($filters['industry'] !== null) {
            $companyBase->where('companies.industry', $filters['industry']);
        }

        $newContacts = (clone $contactBase)
            ->when($range['startUtc'] !== null, fn ($q) => $q
                ->whereBetween('created_at', [$range['startUtc'], $range['endUtc']]))
            ->count();
        $newCompanies = (clone $companyBase)
            ->when($range['startUtc'] !== null, fn ($q) => $q
                ->whereBetween('created_at', [$range['startUtc'], $range['endUtc']]))
            ->count();

        $linkedContactIds = ContactCompany::query()
            ->where('organization_id', $organizationId)
            ->whereHas('contact', fn ($q) => $q
                ->when($filters['owner_membership_id'], fn ($qq) => $qq
                    ->where('contacts.owner_membership_id', $filters['owner_membership_id']))
                ->when($filters['team_id'], fn ($qq) => $qq->where('contacts.team_id', $filters['team_id'])))
            ->distinct()
            ->count('contact_id');

        return [
            'contactsByStatus' => (clone $contactBase)
                ->selectRaw('status, COUNT(*) AS total')
                ->groupBy('status')
                ->orderBy('status')
                ->get()
                ->map(fn ($row): array => ['status' => $row->status, 'count' => (int) $row->total])
                ->values(),
            'companiesByStatus' => (clone $companyBase)
                ->selectRaw('status, COUNT(*) AS total')
                ->groupBy('status')
                ->orderBy('status')
                ->get()
                ->map(fn ($row): array => ['status' => $row->status, 'count' => (int) $row->total])
                ->values(),
            'companiesByIndustry' => (clone $companyBase)
                ->selectRaw('industry, COUNT(*) AS total')
                ->groupBy('industry')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row): array => [
                    'industry' => $row->industry ?? 'Unknown',
                    'count' => (int) $row->total,
                ])
                ->values(),
            'newContactsInPeriod' => $newContacts,
            'newCompaniesInPeriod' => $newCompanies,
            'contactsWithCompany' => $linkedContactIds,
            'contactsWithoutCompany' => max(0, (clone $contactBase)->count() - $linkedContactIds),
            'companyContactLinks' => ContactCompany::query()
                ->where('organization_id', $organizationId)
                ->whereHas('contact')
                ->whereHas('company')
                ->count(),
            'records' => $this->contactRecords($organizationId, $filters, $range),
        ];
    }

    public function teamReport(Organization $organization, array $filters, array $range): array
    {
        $organizationId = $organization->getKey();
        $timezone = $this->timezone($organization);
        $nowUtc = Carbon::now($timezone)->setTimezone('UTC');

        $owners = OrganizationMembership::query()
            ->where('organization_id', $organizationId)
            ->with('user:id,name')
            ->orderBy('id')
            ->get()
            ->map(function (OrganizationMembership $membership) use ($organizationId, $filters, $range, $nowUtc): array {
                $ownerId = $membership->getKey();
                $ownerFilters = [...$filters, 'owner_membership_id' => $ownerId, 'team_id' => null];

                $leads = (int) $this->applyPeriod(
                    $this->applyOwnerTeam(Lead::query()->where('organization_id', $organizationId), $ownerFilters, 'owner_membership_id'),
                    $range,
                    'created_at'
                )->count();

                $dealQuery = $this->dealQuery($organizationId, $ownerFilters, withStage: true);
                $wonInPeriod = (clone $dealQuery)
                    ->where('pipeline_stages.is_won', 1)
                    ->when($range['startUtc'] !== null, fn ($q) => $q
                        ->whereBetween('deals.closed_at', [$range['startUtc'], $range['endUtc']]))
                    ->count();
                $wonAmounts = (clone $dealQuery)
                    ->where('pipeline_stages.is_won', 1)
                    ->when($range['startUtc'] !== null, fn ($q) => $q
                        ->whereBetween('deals.closed_at', [$range['startUtc'], $range['endUtc']]))
                    ->selectRaw('deals.currency AS currency, SUM(deals.amount) AS total_amount')
                    ->groupBy('deals.currency')
                    ->get()
                    ->map(fn ($row): array => [
                        'currency' => $row->currency,
                        'amount' => round((float) ($row->total_amount ?? 0), 2),
                    ])
                    ->values();

                $taskQuery = $this->applyOwnerTeam(
                    Task::query()->where('organization_id', $organizationId),
                    $ownerFilters,
                    'assigned_membership_id'
                );

                return [
                    'ownerMembershipId' => $ownerId,
                    'ownerName' => $membership->user?->name ?? 'Organization member',
                    'membershipStatus' => $membership->status,
                    'leadsCreated' => $leads,
                    'dealsWon' => $wonInPeriod,
                    'wonAmountsByCurrency' => $wonAmounts,
                    'openDeals' => (clone $dealQuery)
                        ->where('pipeline_stages.is_won', 0)
                        ->where('pipeline_stages.is_lost', 0)
                        ->count(),
                    'tasksCompleted' => (clone $taskQuery)
                        ->where('status', 'completed')
                        ->when($range['startUtc'] !== null, fn ($q) => $q
                            ->whereBetween('completed_at', [$range['startUtc'], $range['endUtc']]))
                        ->count(),
                    'tasksOverdue' => (clone $taskQuery)
                        ->whereNotIn('status', ['completed', 'cancelled'])
                        ->where('due_at', '<', $nowUtc)
                        ->count(),
                    'activitiesCompleted' => Activity::query()
                        ->where('organization_id', $organizationId)
                        ->where('owner_membership_id', $ownerId)
                        ->where('status', 'completed')
                        ->when($range['startUtc'] !== null, fn ($q) => $q
                            ->whereBetween('occurred_at', [$range['startUtc'], $range['endUtc']]))
                        ->count(),
                ];
            })
            ->values();

        $teams = Team::query()
            ->where('organization_id', $organizationId)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function (Team $team) use ($organizationId, $filters, $range): array {
                $teamFilters = [...$filters, 'team_id' => $team->getKey(), 'owner_membership_id' => null];
                $dealQuery = $this->dealQuery($organizationId, $teamFilters, withStage: true);

                return [
                    'teamId' => $team->getKey(),
                    'teamName' => $team->name,
                    'leadsCreated' => (int) $this->applyPeriod(
                        $this->applyOwnerTeam(Lead::query()->where('organization_id', $organizationId), $teamFilters, 'owner_membership_id'),
                        $range,
                        'created_at'
                    )->count(),
                    'dealsCreated' => (int) $this->applyPeriod(
                        $this->applyOwnerTeam(Deal::query()->where('organization_id', $organizationId), $teamFilters, 'owner_membership_id'),
                        $range,
                        'deals.created_at'
                    )->count(),
                    'dealsWon' => (clone $dealQuery)
                        ->where('pipeline_stages.is_won', 1)
                        ->when($range['startUtc'] !== null, fn ($q) => $q
                            ->whereBetween('deals.closed_at', [$range['startUtc'], $range['endUtc']]))
                        ->count(),
                    'tasksCompleted' => Task::query()
                        ->where('organization_id', $organizationId)
                        ->where('team_id', $team->getKey())
                        ->where('status', 'completed')
                        ->when($range['startUtc'] !== null, fn ($q) => $q
                            ->whereBetween('completed_at', [$range['startUtc'], $range['endUtc']]))
                        ->count(),
                    'activitiesCompleted' => Activity::query()
                        ->where('organization_id', $organizationId)
                        ->where('team_id', $team->getKey())
                        ->where('status', 'completed')
                        ->when($range['startUtc'] !== null, fn ($q) => $q
                            ->whereBetween('occurred_at', [$range['startUtc'], $range['endUtc']]))
                        ->count(),
                ];
            })
            ->values();

        return [
            'owners' => $owners,
            'teams' => $teams,
            'records' => $this->dealRecords($organizationId, $filters, $range, periodColumn: 'closed_at', onlyWon: true),
        ];
    }

    public function tasksReport(Organization $organization, array $filters, array $range): array
    {
        $organizationId = $organization->getKey();
        $timezone = $this->timezone($organization);
        $nowUtc = Carbon::now($timezone)->setTimezone('UTC');

        $base = $this->applyOwnerTeam(
            Task::query()->where('organization_id', $organizationId),
            $filters,
            'assigned_membership_id'
        );
        $filtered = clone $base;
        if ($filters['task_status'] !== null) {
            $filtered->where('status', $filters['task_status']);
        }
        if ($filters['task_priority'] !== null) {
            $filtered->where('priority', $filters['task_priority']);
        }

        $counts = (clone $filtered)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending")
            ->selectRaw("SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled")
            ->selectRaw(self::caseCount('completed_at', $range, "status = 'completed'").' AS completed_in_period')
            ->first();

        $byAssigneeQuery = clone $filtered;
        $this->qualifyOrganizationWhere($byAssigneeQuery, 'tasks');
        $byAssignee = $byAssigneeQuery
            ->leftJoin('organization_memberships', function ($join) use ($organizationId): void {
                $join->on('organization_memberships.id', '=', 'tasks.assigned_membership_id')
                    ->where('organization_memberships.organization_id', $organizationId);
            })
            ->leftJoin('users', 'users.id', '=', 'organization_memberships.user_id')
            ->selectRaw('tasks.assigned_membership_id AS owner_id, users.name AS owner_name, COUNT(*) AS total')
            ->selectRaw("SUM(CASE WHEN tasks.status = 'pending' THEN 1 ELSE 0 END) AS pending")
            ->selectRaw("SUM(CASE WHEN tasks.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress")
            ->selectRaw(self::caseCount('tasks.completed_at', $range, "tasks.status = 'completed'").' AS completed_in_period')
            ->selectRaw('SUM(CASE WHEN tasks.status NOT IN (\'completed\', \'cancelled\') AND tasks.due_at < ? THEN 1 ELSE 0 END) AS overdue', [$nowUtc])
            ->groupBy('tasks.assigned_membership_id', 'users.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'ownerMembershipId' => (int) $row->owner_id,
                'ownerName' => $row->owner_name ?? 'Organization member',
                'total' => (int) $row->total,
                'pending' => (int) ($row->pending ?? 0),
                'inProgress' => (int) ($row->in_progress ?? 0),
                'completedInPeriod' => (int) ($row->completed_in_period ?? 0),
                'overdue' => (int) ($row->overdue ?? 0),
            ])
            ->values();

        return [
            'counts' => [
                'total' => (int) ($counts->total ?? 0),
                'pending' => (int) ($counts->pending ?? 0),
                'inProgress' => (int) ($counts->in_progress ?? 0),
                'completed' => (int) ($counts->completed ?? 0),
                'cancelled' => (int) ($counts->cancelled ?? 0),
                'completedInPeriod' => (int) ($counts->completed_in_period ?? 0),
                'overdue' => (clone $filtered)
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->where('due_at', '<', $nowUtc)
                    ->count(),
            ],
            'byPriority' => (clone $filtered)
                ->selectRaw('priority, COUNT(*) AS total')
                ->groupBy('priority')
                ->orderBy('priority')
                ->get()
                ->map(fn ($row): array => ['priority' => $row->priority, 'count' => (int) $row->total])
                ->values(),
            'byAssignee' => $byAssignee,
            'byTeam' => $this->teamBreakdown(clone $filtered, $organizationId),
            'completedTrend' => $this->series(
                (clone $filtered)->where('status', 'completed'),
                'completed_at',
                $range,
                $timezone,
                fn ($row): array => ['value' => (int) $row->total]
            ),
            'records' => $this->taskRecords($organizationId, $filters, $range),
        ];
    }

    public function activitiesReport(Organization $organization, array $filters, array $range): array
    {
        $organizationId = $organization->getKey();
        $timezone = $this->timezone($organization);

        $base = $this->applyOwnerTeam(
            Activity::query()->where('organization_id', $organizationId),
            $filters,
            'owner_membership_id'
        );
        $filtered = clone $base;
        if ($filters['activity_type'] !== null) {
            $filtered->where('type', $filters['activity_type']);
        }
        if ($filters['activity_status'] !== null) {
            $filtered->where('status', $filters['activity_status']);
        }

        $completedInPeriod = $this->applyPeriod(
            (clone $filtered)->where('status', 'completed'),
            $range,
            'occurred_at'
        );
        $durationAgg = (clone $completedInPeriod)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(duration_minutes) AS total_minutes')
            ->selectRaw('AVG(duration_minutes) AS avg_minutes')
            ->selectRaw('SUM(CASE WHEN outcome IS NOT NULL AND outcome <> \'\' THEN 1 ELSE 0 END) AS with_outcome')
            ->first();

        return [
            'byType' => (clone $filtered)
                ->selectRaw('type, COUNT(*) AS total')
                ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed")
                ->selectRaw("SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS scheduled")
                ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled")
                ->groupBy('type')
                ->orderBy('type')
                ->get()
                ->map(fn ($row): array => [
                    'type' => $row->type,
                    'total' => (int) $row->total,
                    'completed' => (int) ($row->completed ?? 0),
                    'scheduled' => (int) ($row->scheduled ?? 0),
                    'cancelled' => (int) ($row->cancelled ?? 0),
                ])
                ->values(),
            'byStatus' => (clone $filtered)
                ->selectRaw('status, COUNT(*) AS total')
                ->groupBy('status')
                ->orderBy('status')
                ->get()
                ->map(fn ($row): array => ['status' => $row->status, 'count' => (int) $row->total])
                ->values(),
            'byOwner' => $this->ownerBreakdown(
                $this->applyPeriod(clone $filtered, $range, 'occurred_at'),
                'owner_membership_id',
                $organizationId
            ),
            'completedInPeriod' => (int) ($durationAgg->total ?? 0),
            'totalDurationMinutes' => (int) ($durationAgg->total_minutes ?? 0),
            'avgDurationMinutes' => $durationAgg->avg_minutes !== null
                ? round((float) $durationAgg->avg_minutes, 1)
                : null,
            'withOutcome' => (int) ($durationAgg->with_outcome ?? 0),
            'outcomeRate' => (int) ($durationAgg->total ?? 0) > 0
                ? round(((int) ($durationAgg->with_outcome ?? 0) / (int) $durationAgg->total) * 100, 1)
                : null,
            'completedTrend' => $this->series(
                $completedInPeriod,
                'occurred_at',
                $range,
                $timezone,
                fn ($row): array => ['value' => (int) $row->total]
            ),
            'records' => $this->activityRecords($organizationId, $filters, $range),
        ];
    }

    public function wonTrend(int $organizationId, array $filters, array $range, string $timezone): array
    {
        $query = $this->dealQuery($organizationId, $filters, withStage: true)
            ->where('pipeline_stages.is_won', 1);

        return $this->series(
            $query,
            'deals.closed_at',
            $range,
            $timezone,
            fn ($row): array => [
                'group' => $row->currency,
                'value' => round((float) ($row->total_amount ?? 0), 2),
            ],
            groupedByCurrency: true
        );
    }

    /**
     * Zero-filled time series. $rows are aggregates already grouped by the
     * bucket expression; this merges them onto generated bucket labels.
     */
    private function series(
        Builder $query,
        string $column,
        array $range,
        string $timezone,
        callable $mapper,
        bool $groupedByCurrency = false
    ): array {
        $offset = Carbon::now($timezone)->format('P');
        $granularity = $range['granularity'];
        $parts = explode('.', $column);
        $columnSql = '`'.implode('`.`', array_map(
            fn (string $part): string => str_replace('`', '', $part),
            $parts
        )).'`';

        $localExpr = "CONVERT_TZ({$columnSql}, '+00:00', ?)";
        $bucketExpr = match ($granularity) {
            'day' => "DATE_FORMAT({$localExpr}, '%Y-%m-%d')",
            'week' => "DATE_FORMAT(DATE_SUB({$localExpr}, INTERVAL WEEKDAY({$localExpr}) DAY), '%Y-%m-%d')",
            default => "DATE_FORMAT({$localExpr}, '%Y-%m')",
        };

        $selects = ["{$bucketExpr} AS bucket_key", 'COUNT(*) AS total'];
        if ($groupedByCurrency) {
            $selects[] = 'deals.currency AS currency';
            $selects[] = 'SUM(deals.amount) AS total_amount';
        }

        $scoped = clone $query;
        if ($range['startUtc'] !== null) {
            $scoped->whereBetween($column, [$range['startUtc'], $range['endUtc']]);
        }

        $bindings = match ($granularity) {
            'day' => [$offset],
            'week' => [$offset, $offset],
            default => [$offset],
        };

        // 'all' (or custom) without rows: fall back to data bounds.
        $startLocal = $range['startLocal'];
        $endLocal = $range['endLocal'];
        if ($startLocal === null) {
            $min = (clone $scoped)->min($column);
            $max = (clone $scoped)->max($column);
            if ($min === null) {
                return ['labels' => [], 'series' => []];
            }
            $startLocal = Carbon::parse($min)->setTimezone($timezone)->startOfDay();
            $endLocal = Carbon::parse($max ?? $min)->setTimezone($timezone)->addDay()->startOfDay();
            $days = (int) $startLocal->copy()->setTime(0, 0)->diffInDays($endLocal);
            $granularity = $days <= 62 ? 'day' : ($days <= 620 ? 'week' : 'month');
            $bucketExpr = match ($granularity) {
                'day' => "DATE_FORMAT({$localExpr}, '%Y-%m-%d')",
                'week' => "DATE_FORMAT(DATE_SUB({$localExpr}, INTERVAL WEEKDAY({$localExpr}) DAY), '%Y-%m-%d')",
                default => "DATE_FORMAT({$localExpr}, '%Y-%m')",
            };
            $selects[0] = "{$bucketExpr} AS bucket_key";
            $bindings = $granularity === 'week' ? [$offset, $offset] : [$offset];
        }

        $rows = $scoped
            ->selectRaw(implode(', ', $selects), $bindings)
            ->whereNotNull($column)
            ->groupByRaw('bucket_key'.($groupedByCurrency ? ', currency' : ''))
            ->orderBy('bucket_key')
            ->get();

        $buckets = $this->bucketKeys($startLocal, $endLocal, $granularity);
        $labels = collect($buckets)->map(function (string $key) use ($granularity): array {
            $date = $granularity === 'month'
                ? Carbon::createFromFormat('!Y-m', $key)
                : Carbon::createFromFormat('!Y-m-d', $key);
            $label = match ($granularity) {
                'day' => $date?->format('M j'),
                'week' => $date?->format('M j'),
                default => $date?->format('M Y'),
            };

            return ['key' => $key, 'label' => $label ?? $key];
        })->values();

        if (! $groupedByCurrency) {
            $mapped = $rows->map($mapper)->values();
            $byKey = [];
            foreach ($rows as $index => $row) {
                $byKey[$row->bucket_key] = $mapped[$index]['value'] ?? (int) $row->total;
            }

            return [
                'labels' => $labels,
                'series' => [[
                    'key' => 'total',
                    'label' => 'Total',
                    'data' => collect($buckets)->map(fn (string $key): float => (float) ($byKey[$key] ?? 0))->values(),
                ]],
            ];
        }

        $seriesByCurrency = [];
        foreach ($rows as $row) {
            $mapped = $mapper($row);
            $seriesByCurrency[$row->currency][$row->bucket_key] = $mapped['value'];
        }

        return [
            'labels' => $labels,
            'series' => collect($seriesByCurrency)
                ->map(fn (array $values, string $currency): array => [
                    'key' => $currency,
                    'label' => $currency,
                    'data' => collect($buckets)->map(fn (string $key): float => (float) ($values[$key] ?? 0))->values(),
                ])
                ->values(),
        ];
    }

    private function bucketKeys(CarbonInterface $startLocal, CarbonInterface $endLocal, string $granularity): array
    {
        $keys = [];
        $cursor = $startLocal->copy();

        if ($granularity === 'month') {
            $cursor->startOfMonth();
            while ($cursor->lt($endLocal)) {
                $keys[] = $cursor->format('Y-m');
                $cursor->addMonthNoOverflow();
            }
        } elseif ($granularity === 'week') {
            $cursor->startOfDay();
            while ((int) $cursor->dayOfWeekIso > 1) {
                $cursor->subDay();
            }
            while ($cursor->lt($endLocal)) {
                $keys[] = $cursor->toDateString();
                $cursor->addWeek();
            }
        } else {
            $cursor->startOfDay();
            while ($cursor->lt($endLocal)) {
                $keys[] = $cursor->toDateString();
                $cursor->addDay();
            }
        }

        return $keys;
    }

    private function dealQuery(int $organizationId, array $filters, bool $withStage = false): Builder
    {
        $query = Deal::query()->where('deals.organization_id', $organizationId);

        if ($withStage) {
            $query->join('pipeline_stages', function ($join) use ($organizationId): void {
                $join->on('pipeline_stages.organization_id', '=', 'deals.organization_id')
                    ->on('pipeline_stages.pipeline_id', '=', 'deals.pipeline_id')
                    ->on('pipeline_stages.id', '=', 'deals.stage_id')
                    ->where('pipeline_stages.organization_id', $organizationId);
            });
        }

        $query = $this->applyOwnerTeam($query, $filters, 'owner_membership_id', 'deals');

        if ($filters['pipeline_id'] !== null) {
            $query->where('deals.pipeline_id', $filters['pipeline_id']);
        }
        if ($filters['stage_id'] !== null) {
            $query->where('deals.stage_id', $filters['stage_id']);
        }
        if ($filters['currency'] !== null) {
            $query->where('deals.currency', $filters['currency']);
        }

        return $query;
    }

    private function applyOwnerTeam(Builder $query, array $filters, string $ownerColumn, ?string $table = null): Builder
    {
        $column = $table !== null ? "{$table}.{$ownerColumn}" : $ownerColumn;

        if ($filters['owner_membership_id'] !== null) {
            $query->where($column, $filters['owner_membership_id']);
        }
        if ($filters['team_id'] !== null) {
            $teamColumn = $table !== null ? "{$table}.team_id" : 'team_id';
            $query->where($teamColumn, $filters['team_id']);
        }

        return $query;
    }

    private function applyLeadFilters(Builder $query, array $filters): Builder
    {
        if ($filters['lead_status'] !== null) {
            $query->where('leads.status', $filters['lead_status']);
        }
        if ($filters['lead_source'] !== null) {
            $query->where('leads.source', $filters['lead_source']);
        }

        return $query;
    }

    private function applyPeriod(Builder $query, array $range, string $column): Builder
    {
        if ($range['startUtc'] !== null) {
            $query->whereBetween($column, [$range['startUtc'], $range['endUtc']]);
        }

        return $query;
    }

    private static function caseCount(string $column, array $range, ?string $extraCondition = null): string
    {
        $condition = self::periodCondition($column, $range, $extraCondition);

        return "SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END)";
    }

    private static function periodCondition(string $column, array $range, ?string $extraCondition = null): string
    {
        // Bounds are bound by the query builder caller via selectRaw bindings
        // in a few sensitive spots; here we inline ISO strings produced by
        // Carbon from validated filter input only (no raw user strings).
        $parts = [];
        if ($extraCondition !== null) {
            $parts[] = $extraCondition;
        }
        if ($range['startUtc'] !== null) {
            $parts[] = "{$column} >= '".$range['startUtc']->format('Y-m-d H:i:s.u')."'";
            $parts[] = "{$column} < '".$range['endUtc']->format('Y-m-d H:i:s.u')."'";
        } else {
            $parts[] = "{$column} IS NOT NULL";
        }

        return implode(' AND ', $parts);
    }

    private function ownerBreakdown(Builder $query, string $ownerColumn, int $organizationId): Collection
    {
        $table = str_contains($ownerColumn, '.') ? explode('.', $ownerColumn)[0] : null;
        $ownerCol = $table ? $ownerColumn : "{$this->inferTable($query)}.{$ownerColumn}";
        $this->qualifyOrganizationWhere($query, $this->inferTable($query));

        return $query
            ->leftJoin('organization_memberships', function ($join) use ($organizationId, $ownerCol): void {
                $join->on('organization_memberships.id', '=', $ownerCol)
                    ->where('organization_memberships.organization_id', $organizationId);
            })
            ->leftJoin('users', 'users.id', '=', 'organization_memberships.user_id')
            ->selectRaw("{$ownerCol} AS owner_id, users.name AS owner_name, COUNT(*) AS total")
            ->groupBy($ownerCol, 'users.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'ownerMembershipId' => (int) $row->owner_id,
                'ownerName' => $row->owner_name ?? 'Organization member',
                'count' => (int) $row->total,
            ])
            ->values();
    }

    private function teamBreakdown(Builder $query, int $organizationId): Collection
    {
        $table = $this->inferTable($query);
        $this->qualifyOrganizationWhere($query, $table);

        return $query
            ->leftJoin('teams', function ($join) use ($organizationId, $table): void {
                $join->on('teams.id', '=', "{$table}.team_id")
                    ->where('teams.organization_id', $organizationId);
            })
            ->selectRaw("{$table}.team_id AS team_id, teams.name AS team_name, COUNT(*) AS total")
            ->groupBy("{$table}.team_id", 'teams.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'teamId' => $row->team_id !== null ? (int) $row->team_id : null,
                'teamName' => $row->team_name ?? 'No team',
                'count' => (int) $row->total,
            ])
            ->values();
    }

    private function qualifyOrganizationWhere(Builder $query, string $table): void
    {
        $base = $query->getQuery();
        $rewrite = function (array $wheres) use (&$rewrite, $table): array {
            foreach ($wheres as &$where) {
                if (($where['type'] ?? null) === 'Nested' && isset($where['query'])) {
                    $where['query']->wheres = $rewrite($where['query']->wheres);
                } elseif (($where['type'] ?? null) === 'Basic'
                    && ($where['column'] ?? null) === 'organization_id') {
                    $where['column'] = "{$table}.organization_id";
                }
            }

            return $wheres;
        };
        $base->wheres = $rewrite($base->wheres);
    }

    private function inferTable(Builder $query): string
    {
        return match (true) {
            $query->getModel() instanceof Lead => 'leads',
            $query->getModel() instanceof Task => 'tasks',
            $query->getModel() instanceof Activity => 'activities',
            $query->getModel() instanceof Deal => 'deals',
            default => $query->getModel()->getTable(),
        };
    }

    private function dealRecords(int $organizationId, array $filters, array $range, string $periodColumn, bool $onlyWon = false, bool $openOnly = false)
    {
        $query = $this->dealQuery($organizationId, $filters, withStage: true)
            ->with([
                'company:id,organization_id,name',
                'ownerMembership.user:id,name',
                'stage:id,organization_id,pipeline_id,name,is_won,is_lost',
            ]);

        if ($onlyWon) {
            $query->where('pipeline_stages.is_won', 1);
        }
        if ($openOnly) {
            $query->where('pipeline_stages.is_won', 0)->where('pipeline_stages.is_lost', 0);
        }

        $column = str_contains($periodColumn, '.') ? $periodColumn : "deals.{$periodColumn}";
        if ($range['startUtc'] !== null && $periodColumn !== 'updated_at') {
            $query->whereBetween($column, [$range['startUtc'], $range['endUtc']]);
        }

        $query->orderByDesc('deals.updated_at')->orderByDesc('deals.id');

        $timezone = $this->organizationTimezone($organizationId);

        return $query->paginate(10, ['*'], 'page')
            ->withQueryString()
            ->through(fn (Deal $deal): array => [
                'id' => $deal->getKey(),
                'name' => $deal->name,
                'companyName' => $deal->company?->name,
                'amount' => $deal->amount !== null ? round((float) $deal->amount, 2) : null,
                'currency' => $deal->currency,
                'stageName' => $deal->stage?->name,
                'ownerName' => $deal->ownerMembership?->user?->name ?? 'Organization member',
                'expectedCloseDate' => $deal->expected_close_date?->format('Y-m-d'),
                'closedAt' => $deal->closed_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i'),
                'updatedAt' => $deal->updated_at?->copy()->setTimezone($timezone)->format('Y-m-d'),
            ]);
    }

    private function leadRecords(int $organizationId, array $filters, array $range)
    {
        $query = $this->applyPeriod(
            $this->applyLeadFilters(
                $this->applyOwnerTeam(Lead::query()->where('organization_id', $organizationId), $filters, 'owner_membership_id'),
                $filters
            ),
            $range,
            'leads.created_at'
        )
            ->with('ownerMembership.user:id,name')
            ->orderByDesc('leads.created_at')
            ->orderByDesc('leads.id');

        $timezone = $this->organizationTimezone($organizationId);

        return $query->paginate(10, ['*'], 'page')
            ->withQueryString()
            ->through(fn (Lead $lead): array => [
                'id' => $lead->getKey(),
                'name' => $lead->full_name,
                'companyName' => $lead->company_name,
                'status' => $lead->status,
                'source' => $lead->source,
                'ownerName' => $lead->ownerMembership?->user?->name ?? 'Organization member',
                'createdAt' => $lead->created_at?->copy()->setTimezone($timezone)->format('Y-m-d'),
                'convertedAt' => $lead->converted_at?->copy()->setTimezone($timezone)->format('Y-m-d'),
            ]);
    }

    private function contactRecords(int $organizationId, array $filters, array $range)
    {
        $query = $this->applyOwnerTeam(
            Contact::query()->where('organization_id', $organizationId),
            $filters,
            'owner_membership_id'
        )
            ->with(['ownerMembership.user:id,name', 'companyAssociations.company' => fn ($q) => $q->withTrashed()])
            ->orderByDesc('contacts.created_at')
            ->orderByDesc('contacts.id');

        $timezone = $this->organizationTimezone($organizationId);

        return $query->paginate(10, ['*'], 'page')
            ->withQueryString()
            ->through(function (Contact $contact) use ($timezone): array {
                $companies = $contact->companyAssociations
                    ->filter(fn ($association) => $association->company !== null)
                    ->map(fn ($association) => $association->company->name)
                    ->values();

                return [
                    'id' => $contact->getKey(),
                    'name' => $contact->full_name,
                    'email' => $contact->email,
                    'status' => $contact->status,
                    'companies' => $companies,
                    'ownerName' => $contact->ownerMembership?->user?->name ?? 'Organization member',
                    'createdAt' => $contact->created_at?->copy()->setTimezone($timezone)->format('Y-m-d'),
                ];
            });
    }

    private function taskRecords(int $organizationId, array $filters, array $range)
    {
        $query = $this->applyOwnerTeam(
            Task::query()->where('organization_id', $organizationId),
            $filters,
            'assigned_membership_id'
        );
        if ($filters['task_status'] !== null) {
            $query->where('status', $filters['task_status']);
        }
        if ($filters['task_priority'] !== null) {
            $query->where('priority', $filters['task_priority']);
        }
        $query = $this->applyPeriod($query, $range, 'due_at')
            ->with('assigneeMembership.user:id,name')
            ->orderBy('due_at')
            ->orderBy('id');

        $timezone = $this->organizationTimezone($organizationId);
        $nowUtc = Carbon::now($timezone)->setTimezone('UTC');

        return $query->paginate(10, ['*'], 'page')
            ->withQueryString()
            ->through(fn (Task $task): array => [
                'id' => $task->getKey(),
                'title' => $task->title,
                'status' => $task->status,
                'priority' => $task->priority,
                'ownerName' => $task->assigneeMembership?->user?->name ?? 'Organization member',
                'dueAt' => $task->due_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i'),
                'completedAt' => $task->completed_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i'),
                'overdue' => ! in_array($task->status, ['completed', 'cancelled'], true)
                    && $task->due_at !== null && $task->due_at->lt($nowUtc),
            ]);
    }

    private function activityRecords(int $organizationId, array $filters, array $range)
    {
        $query = $this->applyOwnerTeam(
            Activity::query()->where('organization_id', $organizationId),
            $filters,
            'owner_membership_id'
        );
        if ($filters['activity_type'] !== null) {
            $query->where('type', $filters['activity_type']);
        }
        if ($filters['activity_status'] !== null) {
            $query->where('status', $filters['activity_status']);
        }
        if ($range['startUtc'] !== null) {
            $query->where(function ($q) use ($range): void {
                $q->whereBetween('occurred_at', [$range['startUtc'], $range['endUtc']])
                    ->orWhereBetween('scheduled_at', [$range['startUtc'], $range['endUtc']]);
            });
        }
        $query->with('ownerMembership.user:id,name')
            ->orderByRaw('COALESCE(occurred_at, scheduled_at) DESC')
            ->orderByDesc('id');

        $timezone = $this->organizationTimezone($organizationId);

        return $query->paginate(10, ['*'], 'page')
            ->withQueryString()
            ->through(fn (Activity $activity): array => [
                'id' => $activity->getKey(),
                'title' => $activity->title,
                'type' => $activity->type,
                'status' => $activity->status,
                'ownerName' => $activity->ownerMembership?->user?->name ?? 'Organization member',
                'scheduledAt' => $activity->scheduled_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i'),
                'occurredAt' => $activity->occurred_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i'),
                'durationMinutes' => $activity->duration_minutes,
                'outcome' => $activity->outcome,
            ]);
    }
}
