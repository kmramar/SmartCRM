<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class LeadCrudTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('3307', (string) config('database.connections.mysql.port'));
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_index_and_show_return_only_leads_in_the_active_organization(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $lead = $this->createLead($organization, $membership, ['full_name' => 'Visible Lead']);

        $otherOrganization = $this->createActiveOrganizationFor($user);
        $otherMembership = $user->memberships()
            ->where('organization_id', $otherOrganization->id)
            ->firstOrFail();
        $otherLead = $this->createLead(
            $otherOrganization,
            $otherMembership,
            ['full_name' => 'Other Tenant Lead']
        );

        $this->get(route('leads.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Leads/Index')
                ->has('leads.data', 1)
                ->where('leads.data.0.id', $lead->id)
                ->where('leads.data.0.full_name', 'Visible Lead'));

        $this->get(route('leads.show', $lead))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Leads/Index')
                ->where('selectedLead.id', $lead->id)
                ->where('selectedLead.full_name', 'Visible Lead')
                ->has('leads.data', 1));

        $this->assertDatabaseHas('leads', ['id' => $otherLead->id]);
    }

    public function test_index_filters_in_the_active_organization_and_returns_dynamic_filter_options(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $owner = $this->createMembership($organization);
        $matchingLead = $this->createLead($organization, $owner, [
            'full_name' => 'Morgan Searchable',
            'source' => 'Referral',
            'status' => 'qualified',
        ]);
        $this->createLead($organization, $membership, [
            'full_name' => 'Another Prospect',
            'source' => 'Website',
            'status' => 'new',
        ]);

        $this->get(route('leads.index', [
            'search' => 'Morgan',
            'status' => 'qualified',
            'source' => 'Referral',
            'owner' => $owner->id,
        ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Leads/Index')
                ->has('leads.data', 1)
                ->where('leads.data.0.id', $matchingLead->id)
                ->where('counts.total', 2)
                ->where('counts.new', 1)
                ->where('counts.qualified', 1)
                ->where('filters.search', 'Morgan')
                ->where('filters.owner', (string) $owner->id)
                ->has('sources', 2)
                ->where('owners.0.id', $membership->id));
    }

    public function test_index_pagination_uses_the_server_paginator(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();

        for ($index = 1; $index <= 17; $index++) {
            $this->createLead($organization, $membership);
        }

        $this->get(route('leads.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Leads/Index')
                ->where('leads.current_page', 2)
                ->where('leads.last_page', 2)
                ->where('leads.per_page', 15)
                ->has('leads.data', 2));
    }

    public function test_store_derives_tenant_and_creator_and_accepts_a_valid_team_owner(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $team = $this->createTeam($organization, $membership);
        $owner = $this->createMembership($organization);
        $team->memberships()->attach($membership->id);
        $team->memberships()->attach($owner->id);

        $this->post(route('leads.store'), [
            'full_name' => 'New Prospect',
            'email' => 'prospect@example.test',
            'phone' => '+1-555-0100',
            'company_name' => 'Prospect Company',
            'source' => 'Referral',
            'status' => 'qualified',
            'owner_membership_id' => $owner->id,
            'team_id' => $team->id,
        ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHas('success', 'Lead created successfully.');

        $lead = Lead::query()->where('full_name', 'New Prospect')->firstOrFail();
        $this->assertSame($organization->id, $lead->organization_id);
        $this->assertSame($membership->id, $lead->created_by_membership_id);
        $this->assertSame($owner->id, $lead->owner_membership_id);
        $this->assertSame($team->id, $lead->team_id);
    }

    public function test_store_rejects_client_supplied_tenant_and_creator_ids(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $foreignOrganization = $this->createActiveOrganizationFor(User::factory()->create());
        $foreignMembership = $foreignOrganization->memberships()->firstOrFail();

        $this->from(route('leads.index'))
            ->post(route('leads.store'), [
                'full_name' => 'Forged Lead',
                'owner_membership_id' => $membership->id,
                'organization_id' => $foreignOrganization->id,
                'created_by_membership_id' => $foreignMembership->id,
            ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasErrors(['organization_id', 'created_by_membership_id']);

        $this->assertDatabaseMissing('leads', ['full_name' => 'Forged Lead']);
    }

    public function test_store_validates_required_fields_owner_team_and_team_membership(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $team = $this->createTeam($organization, $membership);
        $foreignOrganization = $this->createActiveOrganizationFor(User::factory()->create());
        $foreignMembership = $foreignOrganization->memberships()->firstOrFail();
        $nonTeamMember = $this->createMembership($organization);
        $inactiveMembership = $this->createMembership($organization);
        $inactiveMembership->update(['status' => 'inactive']);

        $this->from(route('leads.index'))
            ->post(route('leads.store'), [])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasErrors(['full_name', 'owner_membership_id']);

        $this->from(route('leads.index'))
            ->post(route('leads.store'), [
                'full_name' => 'Invalid Owner',
                'email' => 'not-an-email',
                'owner_membership_id' => $foreignMembership->id,
            ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasErrors(['email', 'owner_membership_id']);

        $this->from(route('leads.index'))
            ->post(route('leads.store'), [
                'full_name' => 'Inactive Owner',
                'owner_membership_id' => $inactiveMembership->id,
            ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasErrors(['owner_membership_id']);

        $this->from(route('leads.index'))
            ->post(route('leads.store'), [
                'full_name' => 'Invalid Team',
                'owner_membership_id' => $membership->id,
                'team_id' => $foreignOrganization->teams()->create([
                    'name' => 'Foreign Team',
                    'slug' => 'foreign-'.Str::uuid(),
                    'status' => 'active',
                    'created_by_membership_id' => $foreignMembership->id,
                ])->id,
            ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasErrors(['team_id']);

        $this->from(route('leads.index'))
            ->post(route('leads.store'), [
                'full_name' => 'Owner Not In Team',
                'owner_membership_id' => $nonTeamMember->id,
                'team_id' => $team->id,
            ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasErrors(['owner_membership_id']);

        $this->assertDatabaseMissing('leads', ['full_name' => 'Owner Not In Team']);
    }

    public function test_update_changes_allowed_fields_without_changing_tenant_or_creator(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $lead = $this->createLead($organization, $membership);
        $anotherMember = $this->createMembership($organization);

        $this->patch(route('leads.update', $lead), [
            'full_name' => 'Updated Prospect',
            'owner_membership_id' => $anotherMember->id,
            'status' => 'contacted',
        ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHas('success', 'Lead updated successfully.');

        $lead->refresh();
        $this->assertSame('Updated Prospect', $lead->full_name);
        $this->assertSame('contacted', $lead->status);
        $this->assertSame($anotherMember->id, $lead->owner_membership_id);
        $this->assertSame($organization->id, $lead->organization_id);
        $this->assertSame($membership->id, $lead->created_by_membership_id);

        $this->from(route('leads.index'))
            ->patch(route('leads.update', $lead), [
                'organization_id' => PHP_INT_MAX,
                'created_by_membership_id' => PHP_INT_MAX,
            ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasErrors(['organization_id', 'created_by_membership_id']);

        $this->assertSame($organization->id, $lead->fresh()->organization_id);
        $this->assertSame($membership->id, $lead->fresh()->created_by_membership_id);
    }

    public function test_update_rejects_invalid_owner_team_and_status_values(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $lead = $this->createLead($organization, $membership);
        $foreignOrganization = $this->createActiveOrganizationFor(User::factory()->create());
        $foreignMembership = $foreignOrganization->memberships()->firstOrFail();

        $this->from(route('leads.index'))
            ->patch(route('leads.update', $lead), [
                'owner_membership_id' => $foreignMembership->id,
            ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasErrors(['owner_membership_id']);

        $this->from(route('leads.index'))
            ->patch(route('leads.update', $lead), [
                'status' => 'converted',
            ])
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasErrors(['status']);

        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_foreign_organization_leads_cannot_be_shown_updated_or_deleted(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $foreignOrganization = $this->createActiveOrganizationFor(User::factory()->create());
        $foreignMembership = $foreignOrganization->memberships()->firstOrFail();
        $foreignLead = $this->createLead($foreignOrganization, $foreignMembership);

        $this->get(route('leads.show', $foreignLead))
            ->assertNotFound();

        $this->put(route('leads.update', $foreignLead), ['full_name' => 'Intruder'])
            ->assertNotFound();

        $this->delete(route('leads.destroy', $foreignLead))
            ->assertNotFound();

        $this->assertDatabaseHas('leads', [
            'id' => $foreignLead->id,
            'organization_id' => $foreignOrganization->id,
            'full_name' => $foreignLead->full_name,
        ]);
        $this->assertDatabaseMissing('leads', [
            'id' => $foreignLead->id,
            'organization_id' => $organization->id,
        ]);
    }

    public function test_destroy_soft_deletes_a_lead_in_the_active_organization(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $lead = $this->createLead($organization, $membership);

        $this->delete(route('leads.destroy', $lead))
            ->assertRedirect(route('leads.index'))
            ->assertSessionHas('success', 'Lead deleted successfully.');

        $this->assertSoftDeleted('leads', ['id' => $lead->id]);
    }

    private function createLead(
        Organization $organization,
        OrganizationMembership $membership,
        array $attributes = []
    ): Lead {
        return Lead::query()->create(array_merge([
            'organization_id' => $organization->id,
            'full_name' => 'Lead '.Str::uuid(),
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
        ], $attributes));
    }

    private function createMembership(Organization $organization): OrganizationMembership
    {
        return OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => User::factory()->create()->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
    }

    private function createTeam(
        Organization $organization,
        OrganizationMembership $creator
    ): Team {
        return Team::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Lead Team',
            'slug' => 'lead-team-'.Str::uuid(),
            'status' => 'active',
            'created_by_membership_id' => $creator->id,
        ]);
    }
}
