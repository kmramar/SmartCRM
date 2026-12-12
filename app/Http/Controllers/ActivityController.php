<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Middleware\ResolveActiveOrganization;
use App\Http\Requests\ActivityRequest;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Services\WorkManagementPageData;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    use AuthorizesTenantAccess;

    public function __construct(private readonly WorkManagementPageData $pageData) {}

    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'activities.view');

        return $this->page($request);
    }

    public function store(ActivityRequest $request): RedirectResponse
    {
        $this->authorizePermission($request, 'activities.create');
        $this->authorizeAssignment($request, 'activities', $request->validated('owner_membership_id') !== null ? (int) $request->validated('owner_membership_id') : null);
        [$organization, $membership] = $this->context($request);
        $data = $request->validated();
        $scheduledAt = $this->localDateTime(
            $data['scheduled_date'] ?? null,
            $data['scheduled_time'] ?? null,
            $organization
        );
        unset($data['scheduled_date'], $data['scheduled_time']);
        $status = $data['status'];
        $data['scheduled_at'] = $scheduledAt;
        $data['occurred_at'] = $status === 'completed' ? now() : null;
        $data['cancelled_at'] = $status === 'cancelled' ? now() : null;
        $data['organization_id'] = $organization->getKey();
        $data['created_by_membership_id'] = $membership->getKey();

        DB::transaction(fn () => Activity::query()->create($data));

        return redirect()->route('activities.index')->with('success', 'Activity created.');
    }

    public function show(Request $request, int $activity): Response
    {
        $this->authorizePermission($request, 'activities.view');
        [$organization] = $this->context($request);
        $record = Activity::query()
            ->where('organization_id', $organization->getKey())
            ->with(['contact', 'company', 'deal', 'ownerMembership.user', 'team'])
            ->findOrFail($activity);
        $this->ensureRecordAccessible($request, $record, 'owner_membership_id', null);
        $timezone = $organization->settings?->timezone ?? 'UTC';

        return $this->page($request, [
            'kind' => 'activity',
            'mode' => $request->string('intent')->value() === 'edit' ? 'edit' : 'view',
            'record' => $this->pageData->activity($record, $timezone),
        ]);
    }

    public function update(ActivityRequest $request, int $activity): RedirectResponse
    {
        $this->authorizePermission($request, 'activities.edit');
        $this->authorizeAssignment($request, 'activities', $request->validated('owner_membership_id') !== null ? (int) $request->validated('owner_membership_id') : null);
        [$organization] = $this->context($request);
        $record = Activity::query()
            ->where('organization_id', $organization->getKey())
            ->findOrFail($activity);
        $this->ensureRecordAccessible($request, $record, 'owner_membership_id', null);
        $data = $request->validated();
        $scheduledAt = $this->localDateTime(
            $data['scheduled_date'] ?? null,
            $data['scheduled_time'] ?? null,
            $organization
        );
        unset($data['scheduled_date'], $data['scheduled_time']);
        $status = $data['status'];
        $data['scheduled_at'] = $scheduledAt;
        $data['occurred_at'] = $status === 'completed'
            ? ($record->occurred_at ?? now())
            : null;
        $data['cancelled_at'] = $status === 'cancelled'
            ? ($record->cancelled_at ?? now())
            : null;

        DB::transaction(fn () => $record->update($data));

        return redirect()->route('activities.index')->with('success', 'Activity updated.');
    }

    public function destroy(Request $request, int $activity): RedirectResponse
    {
        $this->authorizePermission($request, 'activities.delete');
        [$organization] = $this->context($request);
        $record = Activity::query()
            ->where('organization_id', $organization->getKey())
            ->findOrFail($activity);
        $this->ensureRecordAccessible($request, $record, 'owner_membership_id', null);

        $record->delete();

        return redirect()->route('activities.index')->with('success', 'Activity deleted.');
    }

    private function page(Request $request, ?array $selectedRecord = null): Response
    {
        [$organization, $membership] = $this->context($request);

        return Inertia::render('Activities/Index', $this->pageData->make(
            $organization,
            $membership,
            'activities',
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
