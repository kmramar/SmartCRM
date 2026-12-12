<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Deal;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Task;
use App\Models\Team;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class WorkManagementPageData
{
    private const TYPE_FILTERS = ['Task', 'Follow-up', 'Call', 'Meeting', 'Email', 'Note'];

    private const STATUS_FILTERS = ['Scheduled', 'Completed', 'Cancelled', 'Pending', 'In Progress', 'Overdue'];

    private const PRIORITY_FILTERS = ['Urgent', 'High', 'Medium', 'Low'];

    private const SORTS = ['due_at', 'title', 'created_at'];

    public function make(
        Organization $organization,
        OrganizationMembership $membership,
        string $pageMode = 'activities',
        ?array $selectedRecord = null,
        array $query = []
    ): array {
        $timezone = $organization->settings?->timezone ?? 'UTC';
        $filters = $this->sanitizeFilters($query);
        $organizationId = $organization->getKey();

        $activityRecords = Activity::query()
            ->where('organization_id', $organizationId)
            ->with(['contact', 'company', 'deal', 'ownerMembership.user', 'team'])
            ->latest('created_at')
            ->get();
        $taskRecords = Task::query()
            ->where('organization_id', $organizationId)
            ->with(['contact', 'company', 'deal', 'assigneeMembership.user', 'team'])
            ->orderBy('due_at')
            ->get();

        // Record-scope enforcement: members only see tasks/activities
        // within their own/team/organization scope.
        $authorizer = app(AuthorizationService::class);
        $activityRecords = $activityRecords->filter(fn (Activity $activity): bool => $authorizer->canAccessRecord(
            $membership,
            $activity->owner_membership_id !== null ? (int) $activity->owner_membership_id : null,
            null,
            $activity->created_by_membership_id !== null ? (int) $activity->created_by_membership_id : null
        ));
        $taskRecords = $taskRecords->filter(fn (Task $task): bool => $authorizer->canAccessRecord(
            $membership,
            $task->assigned_membership_id !== null ? (int) $task->assigned_membership_id : null,
            $task->team_id !== null ? (int) $task->team_id : null,
            $task->created_by_membership_id !== null ? (int) $task->created_by_membership_id : null
        ));

        $companies = $organization->companies()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name']);
        $contacts = $organization->contacts()
            ->whereNull('deleted_at')
            ->with('companies:id,name')
            ->orderBy('full_name')
            ->get()
            ->map(function ($contact): array {
                $companies = $contact->companies;
                $primaryCompany = $companies->first(
                    fn ($company) => (bool) $company->pivot->is_primary
                ) ?? $companies->first();

                return [
                    'id' => $contact->getKey(),
                    'name' => $contact->full_name,
                    'companyId' => $primaryCompany?->getKey(),
                    'companyIds' => $companies->pluck('id')->values(),
                ];
            })
            ->values();
        $deals = Deal::query()
            ->where('organization_id', $organizationId)
            ->whereNull('deleted_at')
            ->with('company:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'company_id'])
            ->map(fn (Deal $deal): array => [
                'id' => $deal->getKey(),
                'title' => $deal->name,
                'companyId' => $deal->company_id,
                'companyName' => $deal->company?->name,
            ]);
        $owners = OrganizationMembership::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->with('user:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (OrganizationMembership $owner): array => [
                'id' => $owner->getKey(),
                'name' => $owner->user?->name ?? 'Organization member',
            ]);
        $teams = Team::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->with(['memberships' => fn ($query) => $query
                ->where('organization_memberships.status', 'active')
                ->select('organization_memberships.id')])
            ->orderBy('name')
            ->get()
            ->map(fn (Team $team): array => [
                'id' => $team->getKey(),
                'name' => $team->name,
                'ownerMembershipIds' => $team->memberships->pluck('id')->values(),
            ]);

        $serializedActivities = collect($activityRecords
            ->map(fn (Activity $activity): array => $this->activity($activity, $timezone))
            ->values());
        $serializedTasks = collect($taskRecords
            ->map(fn (Task $task): array => $this->task($task, $timezone))
            ->values());
        $myTasks = $serializedTasks
            ->where('ownerMembershipId', $membership->getKey())
            ->values();
        $now = now($timezone);

        $merged = $serializedTasks
            ->merge($serializedActivities)
            ->values();

        $filtered = $this->applyFilters($merged, $filters, $timezone);
        $sorted = $this->applySorting($filtered, $filters);
        $paginator = new LengthAwarePaginator(
            $sorted->forPage($filters['page'], $filters['per_page'])->values(),
            $sorted->count(),
            $filters['per_page'],
            $filters['page']
        );

        $calendarRecords = $serializedTasks
            ->merge($serializedActivities->filter(
                fn (array $activity): bool => ($activity['dueDate'] ?? null) !== null
            ))
            ->values();

        return [
            'activities' => $serializedActivities,
            'tasks' => $serializedTasks,
            'records' => $paginator,
            'calendarRecords' => $calendarRecords,
            'companies' => $companies,
            'contacts' => $contacts,
            'deals' => $deals,
            'owners' => $owners,
            'teams' => $teams,
            'myTasks' => $myTasks,
            'currentMembershipId' => $membership->getKey(),
            'timezone' => $timezone,
            'pageMode' => $pageMode,
            'selectedRecord' => $selectedRecord,
            'filters' => [
                'search' => $filters['search'],
                'type' => $filters['type'],
                'status' => $filters['status'],
                'priority' => $filters['priority'],
                'owner_membership_id' => $filters['owner_membership_id'],
                'sort' => $filters['sort'],
                'direction' => $filters['direction'],
            ],
            'counts' => [
                'activities' => $merged->count(),
                'tasks' => $serializedTasks->count(),
                'myTasks' => $myTasks->count(),
                'pending' => $serializedTasks
                    ->whereNotIn('status', ['Completed', 'Cancelled'])
                    ->count(),
                'completed' => $serializedTasks
                    ->where('status', 'Completed')
                    ->count(),
                'overdue' => $taskRecords->filter(fn (Task $task): bool => ! in_array($task->status, ['completed', 'cancelled'], true)
                    && $task->due_at !== null
                    && $task->due_at->copy()->setTimezone($timezone)->lt($now)
                )->count(),
            ],
        ];
    }

    public function activity(Activity $activity, string $timezone): array
    {
        [$dueDate, $dueTime] = $this->localParts($activity->scheduled_at, $timezone);

        return [
            'id' => $activity->getKey(),
            'recordKind' => 'activity',
            'title' => $activity->title,
            'type' => ucfirst($activity->type),
            'description' => $activity->description,
            'contactId' => $activity->contact_id,
            'contactName' => $activity->contact?->full_name,
            'companyId' => $activity->company_id,
            'companyName' => $activity->company?->name,
            'dealId' => $activity->deal_id,
            'dealName' => $activity->deal?->name,
            'ownerMembershipId' => $activity->owner_membership_id,
            'owner' => $activity->ownerMembership?->user?->name ?? 'Organization member',
            'teamId' => $activity->team_id,
            'dueDate' => $dueDate,
            'dueTime' => $dueTime,
            'priority' => 'Medium',
            'status' => ucfirst($activity->status),
            'durationMinutes' => $activity->duration_minutes,
            'outcome' => $activity->outcome,
            'createdAt' => $activity->created_at?->copy()->setTimezone($timezone)->toDateTimeString(),
        ];
    }

    public function task(Task $task, string $timezone): array
    {
        [$dueDate, $dueTime] = $this->localParts($task->due_at, $timezone);
        [$remindDate, $remindTime] = $this->localParts($task->remind_at, $timezone);
        $status = match ($task->status) {
            'pending' => 'Pending',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', (string) $task->status)),
        };

        return [
            'id' => $task->getKey(),
            'recordKind' => 'task',
            'title' => $task->title,
            'type' => $task->task_type === 'follow_up' ? 'Follow-up' : 'Task',
            'description' => $task->description,
            'contactId' => $task->contact_id,
            'contactName' => $task->contact?->full_name,
            'companyId' => $task->company_id,
            'companyName' => $task->company?->name,
            'dealId' => $task->deal_id,
            'dealName' => $task->deal?->name,
            'ownerMembershipId' => $task->assigned_membership_id,
            'owner' => $task->assigneeMembership?->user?->name ?? 'Organization member',
            'teamId' => $task->team_id,
            'dueDate' => $dueDate,
            'dueTime' => $dueTime,
            'remindDate' => $remindDate,
            'remindTime' => $remindTime,
            'priority' => ucfirst($task->priority),
            'status' => $status,
            'createdAt' => $task->created_at?->copy()->setTimezone($timezone)->toDateTimeString(),
        ];
    }

    private function sanitizeFilters(array $query): array
    {
        $search = trim((string) ($query['search'] ?? ''));
        $type = $query['type'] ?? null;
        $status = $query['status'] ?? null;
        $priority = $query['priority'] ?? null;
        $ownerId = filter_var($query['owner_membership_id'] ?? null, FILTER_VALIDATE_INT);
        $sort = $query['sort'] ?? 'due_at';
        $direction = strtolower((string) ($query['direction'] ?? 'asc'));
        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
        $perPage = filter_var($query['per_page'] ?? 15, FILTER_VALIDATE_INT) ?: 15;

        return [
            'search' => $search !== '' ? $search : null,
            'type' => in_array($type, self::TYPE_FILTERS, true) ? $type : null,
            'status' => in_array($status, self::STATUS_FILTERS, true) ? $status : null,
            'priority' => in_array($priority, self::PRIORITY_FILTERS, true) ? $priority : null,
            'owner_membership_id' => $ownerId !== false && $ownerId > 0 ? $ownerId : null,
            'sort' => in_array($sort, self::SORTS, true) ? $sort : 'due_at',
            'direction' => $direction === 'desc' ? 'desc' : 'asc',
            'page' => max(1, $page),
            'per_page' => min(100, max(1, $perPage)),
        ];
    }

    private function applyFilters(Collection $records, array $filters, string $timezone): Collection
    {
        $now = now($timezone);

        return $records->filter(function (array $record) use ($filters, $now, $timezone): bool {
            if ($filters['search'] !== null) {
                $term = mb_strtolower($filters['search']);
                $haystacks = [
                    $record['title'] ?? '',
                    $record['description'] ?? '',
                    $record['owner'] ?? '',
                    $record['contactName'] ?? '',
                    $record['companyName'] ?? '',
                    $record['dealName'] ?? '',
                ];

                if (! collect($haystacks)->contains(
                    fn ($value): bool => str_contains(mb_strtolower((string) $value), $term)
                )) {
                    return false;
                }
            }

            if ($filters['type'] !== null && ($record['type'] ?? null) !== $filters['type']) {
                return false;
            }

            if ($filters['status'] !== null) {
                $status = $this->displayStatus($record, $now, $timezone);

                if ($status === null || $status !== $filters['status']) {
                    return false;
                }
            }

            if ($filters['priority'] !== null && ($record['priority'] ?? null) !== $filters['priority']) {
                return false;
            }

            if ($filters['owner_membership_id'] !== null
                && (int) ($record['ownerMembershipId'] ?? 0) !== $filters['owner_membership_id']) {
                return false;
            }

            return true;
        })->values();
    }

    private function displayStatus(array $record, mixed $now, string $timezone): ?string
    {
        $status = $record['status'] ?? null;

        if (($record['recordKind'] ?? null) === 'task'
            && ! in_array($status, ['Completed', 'Cancelled'], true)
            && is_string($record['dueDate'] ?? null)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $record['dueDate']) === 1) {
            $due = $record['dueDate'].($record['dueTime'] ? ' '.$record['dueTime'] : ' 00:00');
            $dueAt = Carbon::createFromFormat('!Y-m-d H:i', $due, $timezone);

            if ($dueAt !== null && $dueAt->lt($now)) {
                return 'Overdue';
            }
        }

        return is_string($status) ? $status : null;
    }

    private function applySorting(Collection $records, array $filters): Collection
    {
        $descending = $filters['direction'] === 'desc';
        $sort = $filters['sort'];

        return $records->sort(function (array $left, array $right) use ($sort, $descending): int {
            $result = match ($sort) {
                'title' => strcasecmp((string) ($left['title'] ?? ''), (string) ($right['title'] ?? '')),
                'created_at' => strcmp((string) ($left['createdAt'] ?? ''), (string) ($right['createdAt'] ?? '')),
                default => $this->compareDueDates($left, $right),
            };

            return $descending ? -$result : $result;
        })->values();
    }

    private function compareDueDates(array $left, array $right): int
    {
        $leftDue = $left['dueDate'] ?? null;
        $rightDue = $right['dueDate'] ?? null;

        if ($leftDue === null && $rightDue === null) {
            return 0;
        }

        if ($leftDue === null) {
            return 1;
        }

        if ($rightDue === null) {
            return -1;
        }

        $result = strcmp(
            $leftDue.' '.($left['dueTime'] ?? '00:00'),
            $rightDue.' '.($right['dueTime'] ?? '00:00')
        );

        return $result !== 0 ? $result : ((int) $left['id'] <=> (int) $right['id']);
    }

    private function localParts(?CarbonInterface $value, string $timezone): array
    {
        if ($value === null) {
            return [null, null];
        }

        $local = $value->copy()->setTimezone($timezone);

        return [$local->format('Y-m-d'), $local->format('H:i')];
    }
}
