<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Notifications\CrmNotification;

/**
 * Sends CRM notifications for assignment and invitation events.
 * Notifications are never sent to the actor themselves, and the
 * target membership is always re-validated against the
 * organization before resolving its user.
 */
class WorkspaceNotifier
{
    public function notifyAssignment(
        OrganizationMembership $actor,
        ?int $targetMembershipId,
        int $organizationId,
        string $type,
        string $moduleLabel,
        string $recordTitle,
        string $url,
    ): void {
        if ($targetMembershipId === null || (int) $targetMembershipId === (int) $actor->getKey()) {
            return;
        }

        $target = OrganizationMembership::query()
            ->where('organization_id', $organizationId)
            ->whereKey($targetMembershipId)
            ->with('user')
            ->first();

        $user = $target?->user;

        if (! $user instanceof User) {
            return;
        }

        $actorName = $actor->user?->name ?? 'Someone';

        $user->notify(new CrmNotification(
            type: $type,
            title: "{$moduleLabel} assigned to you",
            message: "{$actorName} assigned you to {$moduleLabel}: {$recordTitle}",
            url: $url,
            organizationId: $organizationId,
        ));
    }

    public function notifyInvitation(
        Organization $organization,
        OrganizationMembership $actor,
        string $email,
    ): void {
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])
            ->first();

        if (! $user instanceof User || (int) $user->getKey() === (int) $actor->user_id) {
            return;
        }

        $inviterName = $actor->user?->name ?? 'Someone';

        $user->notify(new CrmNotification(
            type: 'organization_invitation',
            title: 'Organization invitation',
            message: "{$inviterName} invited you to join {$organization->name}.",
            url: null,
            organizationId: (int) $organization->getKey(),
        ));
    }
}
