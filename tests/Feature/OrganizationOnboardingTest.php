<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Services\DefaultPipelineProvisioner;
use App\Services\OrganizationProvisioner;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class OrganizationOnboardingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue(Schema::hasTable('organization_settings'));
    }

    public function test_guest_cannot_open_organization_creation_page(): void
    {
        $this->get('/organizations/create')
            ->assertRedirect('/login');
    }

    public function test_guest_cannot_create_an_organization(): void
    {
        $this->post('/organizations', ['name' => 'Guest Workspace'])
            ->assertRedirect('/login');

        $this->assertDatabaseCount('organizations', 0);
        $this->assertDatabaseCount('organization_settings', 0);
        $this->assertDatabaseCount('organization_memberships', 0);
    }

    public function test_authenticated_user_can_open_organization_creation_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/organizations/create')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Organizations/Create'));
    }

    public function test_authenticated_user_without_memberships_is_sent_to_organization_creation_from_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect('/organizations/create');
    }

    public function test_authenticated_user_creates_organization_settings_and_active_creator_membership(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/organizations', ['name' => 'Acme Corporation'])
            ->assertRedirect('/')
            ->assertSessionHas('success', 'Your organization has been created successfully.');

        $organization = Organization::query()->where('name', 'Acme Corporation')->firstOrFail();

        $this->assertDatabaseHas('organization_settings', [
            'organization_id' => $organization->id,
            'timezone' => 'UTC',
            'default_currency' => null,
        ]);

        $membership = OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $this->assertSame('active', $membership->status);
        $this->assertNotNull($membership->joined_at);
        $this->assertSame($organization->id, session('active_organization_id'));
        $this->assertTrue($organization->settings->organization->is($organization));

        $pipeline = $organization->pipelines()->firstOrFail();
        $this->assertSame('Sales Pipeline', $pipeline->name);
        $this->assertTrue($pipeline->is_default);
        $this->assertTrue($pipeline->is_active);
        $this->assertSame($membership->id, $pipeline->created_by_membership_id);
        $this->assertSame(
            ['New', 'Qualified', 'Proposal', 'Negotiation', 'Won', 'Lost'],
            $pipeline->stages()->pluck('name')->all()
        );
        $this->assertSame(
            [null, null, null, null, null, null],
            $pipeline->stages()->pluck('probability')->all()
        );
        $this->assertSame(
            [false, false, false, false, true, false],
            $pipeline->stages()->pluck('is_won')->map(fn ($value) => (bool) $value)->all()
        );
        $this->assertSame(
            [false, false, false, false, false, true],
            $pipeline->stages()->pluck('is_lost')->map(fn ($value) => (bool) $value)->all()
        );
    }

    public function test_default_pipeline_provisioning_is_idempotent(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/organizations', ['name' => 'Pipeline Idempotency Workspace'])
            ->assertRedirect('/');

        $organization = Organization::query()
            ->where('name', 'Pipeline Idempotency Workspace')
            ->firstOrFail();
        $membership = $organization->memberships()->firstOrFail();
        $provisioner = app(DefaultPipelineProvisioner::class);

        $first = $provisioner->provision($organization, $membership);
        $second = $provisioner->provision($organization, $membership);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, $organization->pipelines()->count());
        $this->assertSame(6, $first->stages()->count());
    }

    public function test_missing_or_invalid_organization_name_does_not_create_records(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/organizations/create')
            ->post('/organizations', [])
            ->assertRedirect('/organizations/create')
            ->assertSessionHasErrors(['name']);

        $this->from('/organizations/create')
            ->post('/organizations', ['name' => str_repeat('x', 256)])
            ->assertRedirect('/organizations/create')
            ->assertSessionHasErrors(['name']);

        $this->assertDatabaseCount('organizations', 0);
        $this->assertDatabaseCount('organization_settings', 0);
        $this->assertDatabaseCount('organization_memberships', 0);
    }

    public function test_duplicate_submission_does_not_create_a_second_organization(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->from('/organizations/create')
            ->post('/organizations', ['name' => 'Acme Corporation'])
            ->assertRedirect('/');

        $this->from('/organizations/create')
            ->post('/organizations', ['name' => 'Acme Corporation'])
            ->assertRedirect('/organizations/create')
            ->assertSessionHasErrors(['name']);

        $this->assertDatabaseCount('organizations', 1);
        $this->assertDatabaseCount('organization_settings', 1);
        $this->assertDatabaseCount('organization_memberships', 1);
    }

    public function test_failure_after_organization_and_settings_creation_rolls_back_everything(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        app()->instance(OrganizationProvisioner::class, new class extends OrganizationProvisioner
        {
            protected function createCreatorMembership(
                Organization $organization,
                Authenticatable $creator
            ): void {
                throw new RuntimeException('Simulated membership persistence failure.');
            }
        });

        $this->post('/organizations', ['name' => 'Rollback Workspace'])
            ->assertServerError();

        $this->assertDatabaseCount('organizations', 0);
        $this->assertDatabaseCount('organization_settings', 0);
        $this->assertDatabaseCount('organization_memberships', 0);
        $this->assertDatabaseCount('pipelines', 0);
        $this->assertDatabaseCount('pipeline_stages', 0);
    }
}
