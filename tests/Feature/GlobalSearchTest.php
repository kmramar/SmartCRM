<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\DefaultPipelineProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_search_finds_records_across_all_four_modules(): void
    {
        $workspace = $this->createWorkspace();
        $membership = $workspace['membership'];

        $lead = Lead::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => 'Zebra Searchable Lead',
            'email' => 'zebra-lead@example.com',
            'company_name' => 'Zebra Corp',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
        ]);
        $contact = Contact::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => 'Zebra Searchable Contact',
            'email' => 'zebra-contact@example.com',
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);
        $company = Company::query()->create([
            'organization_id' => $workspace['organization']->id,
            'name' => 'Zebra Searchable Company',
            'industry' => 'Robotics',
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);
        $contact->syncCompanyAssociations([[
            'company_id' => $company->id,
            'relationship_title' => null,
            'is_primary' => true,
        ]]);
        $stage = $workspace['pipeline']->stages()->orderBy('sort_order')->firstOrFail();
        $deal = Deal::query()->create([
            'organization_id' => $workspace['organization']->id,
            'name' => 'Zebra Searchable Deal',
            'pipeline_id' => $workspace['pipeline']->id,
            'stage_id' => $stage->id,
            'company_id' => $company->id,
            'primary_contact_id' => $contact->id,
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'amount' => '1500.0000',
            'currency' => 'USD',
        ]);

        $response = $this->getJson('/search?q=Zebra')->assertOk();
        $groups = $response->json('groups');

        $this->assertSame([$lead->id], array_column($groups['leads'], 'id'));
        $this->assertSame(route('leads.show', $lead->id), $groups['leads'][0]['url']);
        $this->assertSame('zebra-lead@example.com', $groups['leads'][0]['secondary']);

        $this->assertSame([$contact->id], array_column($groups['contacts'], 'id'));
        $this->assertSame(route('contacts.show', $contact->id), $groups['contacts'][0]['url']);

        $this->assertSame([$company->id], array_column($groups['companies'], 'id'));
        $this->assertSame('Robotics', $groups['companies'][0]['secondary']);

        $this->assertSame([$deal->id], array_column($groups['deals'], 'id'));
        $this->assertStringContainsString('Zebra Searchable Company', $groups['deals'][0]['secondary']);
        $this->assertStringContainsString('USD', $groups['deals'][0]['secondary']);
    }

    public function test_search_with_no_matches_returns_empty_groups(): void
    {
        $this->createWorkspace();

        $this->getJson('/search?q=NoSuchRecordXyz')
            ->assertOk()
            ->assertJsonPath('groups.leads', [])
            ->assertJsonPath('groups.contacts', [])
            ->assertJsonPath('groups.companies', [])
            ->assertJsonPath('groups.deals', []);
    }

    public function test_search_with_too_short_query_returns_empty_groups(): void
    {
        $workspace = $this->createWorkspace();
        Lead::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => 'Aardvark Lead',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
        ]);

        $this->getJson('/search?q=A')
            ->assertOk()
            ->assertJsonPath('groups.leads', []);
    }

    public function test_search_never_returns_other_organization_records(): void
    {
        $workspace = $this->createWorkspace();
        $foreign = $this->createWorkspace(authenticate: false);

        Lead::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => 'Zebra Own Lead',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
        ]);
        Lead::query()->create([
            'organization_id' => $foreign['organization']->id,
            'full_name' => 'Zebra Foreign Lead',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $foreign['membership']->id,
            'created_by_membership_id' => $foreign['membership']->id,
        ]);

        $titles = array_column($this->getJson('/search?q=Zebra')->json('groups.leads'), 'title');

        $this->assertSame(['Zebra Own Lead'], $titles);
    }

    public function test_search_respects_own_record_scope(): void
    {
        $workspace = $this->createWorkspace();
        $adminMembership = $workspace['membership'];

        $memberUser = User::factory()->create();
        $memberMembership = OrganizationMembership::query()->create([
            'organization_id' => $workspace['organization']->id,
            'user_id' => $memberUser->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $teamMemberRole = Role::query()
            ->where('organization_id', $workspace['organization']->id)
            ->where('slug', 'team-member')
            ->firstOrFail();
        app(AuthorizationService::class)->assignRoles($memberMembership, [$teamMemberRole]);

        Lead::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => 'Quokka Own Lead',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $memberMembership->id,
            'created_by_membership_id' => $memberMembership->id,
        ]);
        Lead::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => 'Quokka Admin Lead',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $adminMembership->id,
            'created_by_membership_id' => $adminMembership->id,
        ]);

        $this->actingAs($memberUser);
        $this->withSession(['active_organization_id' => $workspace['organization']->id]);

        $titles = array_column($this->getJson('/search?q=Quokka')->json('groups.leads'), 'title');

        $this->assertSame(['Quokka Own Lead'], $titles);
    }

    public function test_search_returns_nothing_without_module_permission(): void
    {
        $workspace = $this->createWorkspace();
        $memberUser = User::factory()->create();
        OrganizationMembership::query()->create([
            'organization_id' => $workspace['organization']->id,
            'user_id' => $memberUser->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        Lead::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => 'Wombat Hidden Lead',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
        ]);

        $this->actingAs($memberUser);
        $this->withSession(['active_organization_id' => $workspace['organization']->id]);

        $this->getJson('/search?q=Wombat')
            ->assertOk()
            ->assertJsonPath('groups.leads', [])
            ->assertJsonPath('groups.contacts', [])
            ->assertJsonPath('groups.companies', [])
            ->assertJsonPath('groups.deals', []);
    }

    public function test_guest_cannot_use_global_search(): void
    {
        $this->get('/search?q=Zebra')->assertRedirect('/login');
    }

    private function createWorkspace(bool $authenticate = true): array
    {
        $user = User::factory()->create();
        $organization = $authenticate
            ? $this->authenticateWithActiveOrganization($user)
            : $this->createActiveOrganizationFor($user);
        $membership = $organization->memberships()->firstOrFail();
        $organization->settings()->create([
            'timezone' => 'UTC',
            'default_currency' => 'USD',
        ]);
        $pipeline = app(DefaultPipelineProvisioner::class)->provision($organization, $membership);

        return [
            'user' => $user,
            'organization' => $organization,
            'membership' => $membership,
            'pipeline' => $pipeline,
        ];
    }
}
