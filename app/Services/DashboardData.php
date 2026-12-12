<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardData
{
    public function __construct(private readonly ReportData $reports) {}

    public function forRequest(Request $request, Organization $organization, OrganizationMembership $membership): array
    {
        $organizationId = $organization->getKey();
        $timezone = $this->reports->timezone($organization);
        $filters = $this->reports->filters($request->query(), $organization);
        $range = $this->reports->range($filters, $timezone);
        $nowUtc = Carbon::now($timezone)->setTimezone('UTC');

        $summary = $this->reports->summary($organization, $filters, $range);
        $team = $this->reports->teamReport($organization, $filters, $range);
        $owners = collect($team['owners'])
            ->sortByDesc(fn (array $owner): int => (int) ($owner['dealsWon'] ?? 0))
            ->take(5)
            ->values();

        $recentLeads = Lead::query()
            ->where('organization_id', $organizationId)
            ->with('ownerMembership.user:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Lead $lead): array => [
                'id' => $lead->getKey(),
                'name' => $lead->full_name,
                'companyName' => $lead->company_name,
                'status' => $lead->status,
                'source' => $lead->source,
                'ownerName' => $lead->ownerMembership?->user?->name ?? 'Organization member',
                'createdAt' => $lead->created_at?->copy()->setTimezone($timezone)->format('Y-m-d'),
            ])
            ->values();

        $recentDeals = Deal::query()
            ->where('organization_id', $organizationId)
            ->with([
                'company:id,organization_id,name',
                'ownerMembership.user:id,name',
                'stage:id,organization_id,pipeline_id,name',
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Deal $deal): array => [
                'id' => $deal->getKey(),
                'name' => $deal->name,
                'companyName' => $deal->company?->name,
                'amount' => $deal->amount !== null ? round((float) $deal->amount, 2) : null,
                'currency' => $deal->currency,
                'stageName' => $deal->stage?->name,
                'ownerName' => $deal->ownerMembership?->user?->name ?? 'Organization member',
                'expectedCloseDate' => $deal->expected_close_date?->format('Y-m-d'),
            ])
            ->values();

        $myTasks = Task::query()
            ->where('organization_id', $organizationId)
            ->where('assigned_membership_id', $membership->getKey())
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->orderBy('due_at')
            ->orderBy('id')
            ->limit(5)
            ->get()
            ->map(fn (Task $task): array => [
                'id' => $task->getKey(),
                'title' => $task->title,
                'priority' => $task->priority,
                'status' => $task->status,
                'dueDate' => $task->due_at?->copy()->setTimezone($timezone)->format('Y-m-d'),
                'dueTime' => $task->due_at?->copy()->setTimezone($timezone)->format('H:i'),
                'overdue' => $task->due_at !== null && $task->due_at->lt($nowUtc),
            ])
            ->values();

        $upcomingActivities = Activity::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>=', $nowUtc)
            ->with([
                'ownerMembership.user:id,name',
                'company:id,organization_id,name',
            ])
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->limit(5)
            ->get()
            ->map(fn (Activity $activity): array => [
                'id' => $activity->getKey(),
                'title' => $activity->title,
                'type' => $activity->type,
                'ownerName' => $activity->ownerMembership?->user?->name ?? 'Organization member',
                'companyName' => $activity->company?->name,
                'scheduledDate' => $activity->scheduled_at?->copy()->setTimezone($timezone)->format('Y-m-d'),
                'scheduledTime' => $activity->scheduled_at?->copy()->setTimezone($timezone)->format('H:i'),
            ])
            ->values();

        $leadBase = Lead::query()
            ->where('organization_id', $organizationId)
            ->when($filters['owner_membership_id'] ?? null, fn ($q) => $q
                ->where('owner_membership_id', $filters['owner_membership_id']))
            ->when($filters['team_id'] ?? null, fn ($q) => $q->where('team_id', $filters['team_id']))
            ->when($range['startUtc'] !== null, fn ($q) => $q
                ->whereBetween('leads.created_at', [$range['startUtc'], $range['endUtc']]));

        $leadsByStatus = (clone $leadBase)
            ->selectRaw('leads.status AS status, COUNT(*) AS total')
            ->groupBy('leads.status')
            ->orderBy('leads.status')
            ->get()
            ->map(fn ($row): array => ['status' => $row->status, 'count' => (int) $row->total])
            ->values();

        $leadsBySource = (clone $leadBase)
            ->selectRaw('leads.source AS source, COUNT(*) AS total')
            ->groupBy('leads.source')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'source' => $row->source ?? 'Unknown',
                'count' => (int) $row->total,
            ])
            ->values();

        return [
            'filters' => $filters,
            'summary' => $summary,
            'revenueTrend' => $this->reports->wonTrend($organizationId, $filters, $range, $timezone),
            'pipeline' => $this->reports->pipelineReport($organization, $filters, $range, withRecords: false),
            'leadAnalytics' => [
                'byStatus' => $leadsByStatus,
                'bySource' => $leadsBySource,
            ],
            'taskOverview' => [
                'pending' => (int) ($summary['tasksPending'] ?? 0),
                'inProgress' => (int) ($summary['tasksInProgress'] ?? 0),
                'completed' => (int) ($summary['tasksCompleted'] ?? 0),
                'cancelled' => (int) ($summary['tasksCancelled'] ?? 0),
            ],
            'recentLeads' => $recentLeads,
            'recentDeals' => $recentDeals,
            'myTasks' => $myTasks,
            'myTasksOverdueCount' => Task::query()
                ->where('organization_id', $organizationId)
                ->where('assigned_membership_id', $membership->getKey())
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->where('due_at', '<', $nowUtc)
                ->count(),
            'upcomingActivities' => $upcomingActivities,
            'teamOverview' => $owners,
        ];
    }
}
