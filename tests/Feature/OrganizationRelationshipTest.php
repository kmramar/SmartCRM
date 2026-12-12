<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrganizationRelationshipTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('3307', (string) config('database.connections.mysql.port'));
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_organization_and_invitation_relationships_resolve(): void
    {
        $user = User::factory()->create();
        $accepterUser = User::factory()->create();

        $organization = Organization::query()->create([
            'name' => 'Relationship Test Organization',
            'slug' => 'relationship-test-'.Str::uuid(),
            'status' => 'active',
        ]);

        $anotherOrganization = Organization::query()->create([
            'name' => 'Second Relationship Test Organization',
            'slug' => 'relationship-test-'.Str::uuid(),
            'status' => 'active',
        ]);

        $senderMembership = OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $userSecondMembership = OrganizationMembership::query()->create([
            'organization_id' => $anotherOrganization->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $accepterMembership = OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $accepterUser->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $acceptedInvitation = OrganizationInvitation::query()->create([
            'organization_id' => $organization->id,
            'email' => $accepterUser->email,
            'token_hash' => hash('sha256', Str::uuid()->toString()),
            'invited_by_membership_id' => $senderMembership->id,
            'accepted_by_membership_id' => $accepterMembership->id,
            'status' => 'accepted',
            'expires_at' => now()->addDay(),
            'accepted_at' => now(),
            'revoked_at' => null,
        ]);

        $pendingInvitation = OrganizationInvitation::query()->create([
            'organization_id' => $organization->id,
            'email' => 'pending-'.Str::uuid().'@example.test',
            'token_hash' => hash('sha256', Str::uuid()->toString()),
            'invited_by_membership_id' => $senderMembership->id,
            'accepted_by_membership_id' => null,
            'status' => 'pending',
            'expires_at' => now()->addDay(),
            'accepted_at' => null,
            'revoked_at' => null,
        ]);

        $this->assertCount(2, $user->memberships);
        $this->assertTrue($user->memberships->contains('id', $userSecondMembership->id));
        $this->assertCount(2, $organization->memberships);

        $this->assertCount(2, $organization->invitations);
        $this->assertTrue($organization->invitations->contains('id', $acceptedInvitation->id));
        $this->assertTrue($organization->invitations->contains('id', $pendingInvitation->id));

        $this->assertCount(2, $senderMembership->sentInvitations);
        $this->assertCount(1, $accepterMembership->acceptedInvitations);
        $this->assertTrue(
            $accepterMembership->acceptedInvitations->contains('id', $acceptedInvitation->id)
        );

        $this->assertTrue($acceptedInvitation->organization->is($organization));
        $this->assertTrue($acceptedInvitation->inviter->is($senderMembership));
        $this->assertTrue($acceptedInvitation->accepter->is($accepterMembership));
    }
}
