<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use AuthorizesTenantAccess;

    public function markRead(Request $request, string $notification): RedirectResponse
    {
        $record = $this->ownNotification($request, $notification);
        $record->markAsRead();

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $organizationId = $this->tenantOrganization($request)->getKey();

        $request->user()->notifications()
            ->whereNull('read_at')
            ->where('data->organization_id', $organizationId)
            ->update(['read_at' => now()]);

        return back();
    }

    /**
     * Resolve a notification owned by the authenticated user within
     * the active organization. Anything else is a safe 404, so
     * notification ids cannot be probed across users or workspaces.
     */
    private function ownNotification(Request $request, string $notification): Model
    {
        $organizationId = $this->tenantOrganization($request)->getKey();

        return $request->user()->notifications()
            ->where('data->organization_id', $organizationId)
            ->whereKey($notification)
            ->firstOrFail();
    }
}
