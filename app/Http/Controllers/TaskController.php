<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Middleware\ResolveActiveOrganization;
use App\Http\Requests\TaskRequest;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Task;
use App\Services\WorkManagementPageData;
use App\Services\WorkspaceNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    use AuthorizesTenantAccess;

    public function __construct(
        private readonly WorkManagementPageData $pageData,
        private readonly WorkspaceNotifier $notifier,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'tasks.view');

        return $this->page($request);
    }

    public function store(TaskRequest $request): RedirectResponse
    {
        $this->authorizePermission($request, 'tasks.create');
        $this->authorizeAssignment($request, 'tasks', $request->validated('assigned_membership_id') !== null ? (int) $request->validated('assigned_membership_id') : null);
        [$organization, $membership] = $this->context($request);
        $data = $request->validated();
        $data['due_at'] = $this->localDateTime(
            $data['due_date'],
            $data['due_time'],
            $organization
        );
        $data['remind_at'] = $this->localDateTime(
            $data['remind_date'] ?? null,
            $data['remind_time'] ?? null,
            $organization
        );
        unset($data['due_date'], $data['due_time'], $data['remind_date'], $data['remind_time']);
        $data['completed_at'] = $data['status'] === 'completed' ? now() : null;
        $data['organization_id'] = $organization->getKey();
        $data['created_by_membership_id'] = $membership->getKey();

        $task = DB::transaction(fn () => Task::query()->create($data));

        $this->notifier->notifyAssignment(
            $membership,
            $task->assigned_membership_id !== null ? (int) $task->assigned_membership_id : null,
            (int) $organization->getKey(),
            'task_assigned',
            'Task',
            (string) $task->title,
            route('tasks.show', $task->getKey()),
        );

        return redirect()->route('tasks.index')->with('success', 'Task created.');
    }

    public function show(Request $request, int $task): Response
    {
        $this->authorizePermission($request, 'tasks.view');
        [$organization] = $this->context($request);
        $record = Task::query()
            ->where('organization_id', $organization->getKey())
            ->with(['contact', 'company', 'deal', 'assigneeMembership.user', 'team'])
            ->findOrFail($task);
        $this->ensureRecordAccessible($request, $record, 'assigned_membership_id');
        $timezone = $organization->settings?->timezone ?? 'UTC';

        return $this->page($request, [
            'kind' => 'task',
            'mode' => $request->string('intent')->value() === 'edit' ? 'edit' : 'view',
            'record' => $this->pageData->task($record, $timezone),
        ]);
    }

    public function update(TaskRequest $request, int $task): RedirectResponse
    {
        $this->authorizePermission($request, 'tasks.edit');
        $this->authorizeAssignment($request, 'tasks', $request->validated('assigned_membership_id') !== null ? (int) $request->validated('assigned_membership_id') : null);
        [$organization] = $this->context($request);
        $record = Task::query()
            ->where('organization_id', $organization->getKey())
            ->findOrFail($task);
        $this->ensureRecordAccessible($request, $record, 'assigned_membership_id');
        $previousAssigneeId = $record->assigned_membership_id !== null ? (int) $record->assigned_membership_id : null;
        $data = $request->validated();
        $data['due_at'] = $this->localDateTime(
            $data['due_date'],
            $data['due_time'],
            $organization
        );
        $data['remind_at'] = $this->localDateTime(
            $data['remind_date'] ?? null,
            $data['remind_time'] ?? null,
            $organization
        );
        unset($data['due_date'], $data['due_time'], $data['remind_date'], $data['remind_time']);
        $data['completed_at'] = $data['status'] === 'completed'
            ? ($record->completed_at ?? now())
            : null;

        DB::transaction(fn () => $record->update($data));

        $newAssigneeId = $record->assigned_membership_id !== null ? (int) $record->assigned_membership_id : null;

        if ($newAssigneeId !== $previousAssigneeId) {
            [, $membership] = $this->context($request);
            $this->notifier->notifyAssignment(
                $membership,
                $newAssigneeId,
                (int) $organization->getKey(),
                'task_assigned',
                'Task',
                (string) $record->title,
                route('tasks.show', $record->getKey()),
            );
        }

        return redirect()->route('tasks.index')->with('success', 'Task updated.');
    }

    public function complete(Request $request, int $task): RedirectResponse
    {
        $this->authorizePermission($request, 'tasks.edit');
        [$organization] = $this->context($request);
        $record = Task::query()
            ->where('organization_id', $organization->getKey())
            ->findOrFail($task);
        $this->ensureRecordAccessible($request, $record, 'assigned_membership_id');

        DB::transaction(function () use ($record): void {
            $record->update([
                'status' => 'completed',
                'completed_at' => $record->completed_at ?? now(),
            ]);
        });

        return redirect()->route('tasks.index')->with('success', 'Task completed.');
    }

    public function reopen(Request $request, int $task): RedirectResponse
    {
        $this->authorizePermission($request, 'tasks.edit');
        [$organization] = $this->context($request);
        $record = Task::query()
            ->where('organization_id', $organization->getKey())
            ->findOrFail($task);
        $this->ensureRecordAccessible($request, $record, 'assigned_membership_id');

        DB::transaction(function () use ($record): void {
            $record->update([
                'status' => 'pending',
                'completed_at' => null,
            ]);
        });

        return redirect()->route('tasks.index')->with('success', 'Task reopened.');
    }

    public function destroy(Request $request, int $task): RedirectResponse
    {
        $this->authorizePermission($request, 'tasks.delete');
        [$organization] = $this->context($request);
        $record = Task::query()
            ->where('organization_id', $organization->getKey())
            ->findOrFail($task);
        $this->ensureRecordAccessible($request, $record, 'assigned_membership_id');

        $record->delete();

        return redirect()->route('tasks.index')->with('success', 'Task deleted.');
    }

    private function page(Request $request, ?array $selectedRecord = null): Response
    {
        [$organization, $membership] = $this->context($request);

        return Inertia::render('Activities/Index', $this->pageData->make(
            $organization,
            $membership,
            'tasks',
            $selectedRecord,
            $request->query()
        ));
    }

    private function context(Request $request): array
    {
        $organization = $request->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );
        $membership = $request->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );

        abort_unless(
            $organization instanceof Organization && $membership instanceof OrganizationMembership,
            404
        );

        return [$organization, $membership];
    }

    private function localDateTime(?string $date, ?string $time, Organization $organization): ?CarbonImmutable
    {
        if ($date === null || $time === null) {
            return null;
        }

        return CarbonImmutable::createFromFormat(
            '!Y-m-d H:i',
            "{$date} {$time}",
            $organization->settings?->timezone ?? 'UTC'
        )->utc();
    }
}
