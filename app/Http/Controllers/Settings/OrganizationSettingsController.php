<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\OrganizationSettingsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationSettingsController extends Controller
{
    use AuthorizesTenantAccess;

    /**
     * Common timezone shortlist for the picker. The currently saved
     * value is always included even when it is not on this list.
     */
    private const TIMEZONE_SUGGESTIONS = [
        'UTC',
        'Asia/Kolkata',
        'Asia/Dubai',
        'Asia/Singapore',
        'Asia/Tokyo',
        'Europe/London',
        'Europe/Paris',
        'Europe/Berlin',
        'America/New_York',
        'America/Chicago',
        'America/Los_Angeles',
        'America/Sao_Paulo',
        'Australia/Sydney',
        'Pacific/Auckland',
    ];

    public function edit(Request $request): Response
    {
        $this->authorizePermission($request, 'organization.settings.manage');

        $organization = $this->tenantOrganization($request);
        $settings = $organization->settings()->first();
        $timezone = $settings?->timezone ?? 'UTC';

        $timezones = array_values(array_unique([
            ...self::TIMEZONE_SUGGESTIONS,
            $timezone,
        ]));
        sort($timezones);

        return Inertia::render('Settings/Organization', [
            'organization' => [
                'id' => $organization->getKey(),
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'settings' => [
                'timezone' => $timezone,
                'defaultCurrency' => $settings?->default_currency,
            ],
            'timezones' => $timezones,
            'currencies' => OrganizationSettingsRequest::SUPPORTED_CURRENCIES,
        ]);
    }

    public function update(OrganizationSettingsRequest $request): RedirectResponse
    {
        $this->authorizePermission($request, 'organization.settings.manage');

        $organization = $this->tenantOrganization($request);
        $validated = $request->validated();

        DB::transaction(function () use ($organization, $validated): void {
            $organization->forceFill(['name' => $validated['name']])->save();

            $organization->settings()->updateOrCreate(
                ['organization_id' => $organization->getKey()],
                [
                    'timezone' => $validated['timezone'],
                    'default_currency' => $validated['default_currency'] ?? null,
                ]
            );
        });

        return redirect()->route('settings.organization')
            ->with('success', 'Organization settings saved.');
    }
}
