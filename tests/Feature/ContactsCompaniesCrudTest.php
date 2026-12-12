<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class ContactsCompaniesCrudTest extends TestCase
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

    public function test_contacts_page_returns_tenant_scoped_inertia_data_and_server_filters(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipFor($user, $organization);
        $company = $this->createCompany($organization, $membership, [
            'name' => 'Northstar Software',
        ]);
        $contact = $this->createContact($organization, $membership, [
            'full_name' => 'Morgan Searchable',
            'status' => 'active',
        ]);
        $contact->syncCompanyAssociations([
            ['company_id' => $company->id, 'is_primary' => true],
        ]);
        $this->createContact($organization, $membership, [
            'full_name' => 'Other Contact',
            'status' => 'new',
        ]);

        $foreignOrganization = $this->createActiveOrganizationFor(User::factory()->create());
        $foreignMembership = $foreignOrganization->memberships()->firstOrFail();
        $this->createContact($foreignOrganization, $foreignMembership, [
            'full_name' => 'Foreign Morgan',
        ]);

        $this->get(route('contacts.index', [
            'contact_search' => 'Northstar',
            'contact_status' => 'active',
            'contact_company' => $company->id,
        ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Contacts/Index')
                ->where('activeTab', 'contacts')
                ->has('contacts.data', 1)
                ->where('contacts.data.0.id', $contact->id)
                ->where('contacts.data.0.companyAssociations.0.name', 'Northstar Software')
                ->where('contacts.data.0.companyAssociations.0.is_primary', true)
                ->where('contacts.total', 1)
                ->where('contactStats.total', 2)
                ->where('companyStats.total', 1)
                ->where('filters.contacts.search', 'Northstar')
                ->has('companyOptions', 1));
    }

    public function test_contact_crud_uses_active_tenant_and_supports_multiple_primary_company_associations(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipFor($user, $organization);
        $firstCompany = $this->createCompany($organization, $membership, ['name' => 'Primary Company']);
        $secondCompany = $this->createCompany($organization, $membership, ['name' => 'Secondary Company']);
        $thirdCompany = $this->createCompany($organization, $membership, ['name' => 'New Company']);

        $this->post(route('contacts.store'), [
            'full_name' => 'Taylor Contact',
            'email' => 'taylor@example.test',
            'phone' => '+1-555-0101',
            'job_title' => 'Director',
            'status' => 'active',
            'company_associations' => [
                [
                    'company_id' => $firstCompany->id,
                    'relationship_title' => 'Employee',
                    'is_primary' => true,
                ],
                [
                    'company_id' => $secondCompany->id,
                    'relationship_title' => 'Advisor',
                    'is_primary' => false,
                ],
            ],
        ])
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHas('success', 'Contact created successfully.');

        $contact = Contact::query()->where('full_name', 'Taylor Contact')->firstOrFail();
        $this->assertSame($organization->id, $contact->organization_id);
        $this->assertSame($membership->id, $contact->owner_membership_id);
        $this->assertSame($membership->id, $contact->created_by_membership_id);
        $this->assertSame(2, $contact->companyAssociations()->count());
        $this->assertSame($firstCompany->id, (int) $contact->companyAssociations()
            ->where('is_primary', true)
            ->value('company_id'));

        $this->get(route('contacts.show', $contact))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Contacts/Index')
                ->where('selectedContact.id', $contact->id)
                ->has('selectedContact.companyAssociations', 2));

        $this->put(route('contacts.update', $contact), [
            'full_name' => 'Taylor Updated',
            'email' => 'taylor.updated@example.test',
            'phone' => '+1-555-0199',
            'job_title' => 'VP',
            'status' => 'active',
            'company_associations' => [
                [
                    'company_id' => $secondCompany->id,
                    'relationship_title' => 'Primary workplace',
                    'is_primary' => true,
                ],
                [
                    'company_id' => $thirdCompany->id,
                    'relationship_title' => 'Consultant',
                    'is_primary' => false,
                ],
            ],
        ])
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHas('success', 'Contact updated successfully.');

        $contact->refresh();
        $this->assertSame('Taylor Updated', $contact->full_name);
        $this->assertSame($organization->id, $contact->organization_id);
        $this->assertSame($membership->id, $contact->created_by_membership_id);
        $this->assertDatabaseMissing('contact_companies', [
            'contact_id' => $contact->id,
            'company_id' => $firstCompany->id,
        ]);
        $this->assertSame($secondCompany->id, (int) $contact->companyAssociations()
            ->where('is_primary', true)
            ->value('company_id'));

        $this->delete(route('contacts.destroy', $contact))
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHas('success', 'Contact deleted successfully.');
        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);
    }

    public function test_contact_association_validation_rejects_bad_primary_sets_and_foreign_companies(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipFor($user, $organization);
        $company = $this->createCompany($organization, $membership);
        $secondCompany = $this->createCompany($organization, $membership);
        $foreignOrganization = $this->createActiveOrganizationFor(User::factory()->create());
        $foreignCompany = $this->createCompany(
            $foreignOrganization,
            $foreignOrganization->memberships()->firstOrFail()
        );

        $payload = [
            'full_name' => 'Invalid Associations',
            'status' => 'new',
        ];

        $this->from(route('contacts.index'))
            ->post(route('contacts.store'), [
                ...$payload,
                'company_associations' => [
                    ['company_id' => $company->id, 'is_primary' => false],
                    ['company_id' => $secondCompany->id, 'is_primary' => false],
                ],
            ])
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHasErrors('company_associations');

        $this->from(route('contacts.index'))
            ->post(route('contacts.store'), [
                ...$payload,
                'company_associations' => [
                    ['company_id' => $company->id, 'is_primary' => true],
                    ['company_id' => $secondCompany->id, 'is_primary' => true],
                ],
            ])
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHasErrors('company_associations');

        $this->from(route('contacts.index'))
            ->post(route('contacts.store'), [
                ...$payload,
                'company_associations' => [
                    ['company_id' => $foreignCompany->id, 'is_primary' => true],
                ],
            ])
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHasErrors('company_associations.0.company_id');

        $this->assertDatabaseMissing('contacts', ['full_name' => 'Invalid Associations']);
    }

    public function test_contact_and_company_validation_reports_invalid_fields(): void
    {
        $user = User::factory()->create();
        $this->authenticateWithActiveOrganization($user);

        $this->from(route('contacts.index'))
            ->post(route('contacts.store'), [
                'full_name' => '',
                'email' => 'not-an-email',
                'status' => 'prospect',
            ])
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHasErrors(['full_name', 'email', 'status']);

        $this->from(route('companies.index'))
            ->post(route('companies.store'), [
                'name' => '',
                'website' => str_repeat('w', 256),
                'status' => 'suspended',
            ])
            ->assertRedirect(route('companies.index'))
            ->assertSessionHasErrors(['name', 'website', 'status']);
    }

    public function test_company_crud_derives_tenant_and_membership_and_preserves_association_history(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipFor($user, $organization);

        $this->post(route('companies.store'), [
            'name' => 'Company CRUD',
            'industry' => 'Technology',
            'website' => 'company.example.test',
            'phone' => '+1-555-0100',
            'status' => 'prospect',
        ])
            ->assertRedirect(route('companies.index'))
            ->assertSessionHas('success', 'Company created successfully.');

        $company = Company::query()->where('name', 'Company CRUD')->firstOrFail();
        $this->assertSame($organization->id, $company->organization_id);
        $this->assertSame($membership->id, $company->owner_membership_id);
        $this->assertSame($membership->id, $company->created_by_membership_id);

        $contact = $this->createContact($organization, $membership);
        $contact->syncCompanyAssociations([
            ['company_id' => $company->id, 'is_primary' => true],
        ]);

        $this->get(route('companies.show', $company))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Contacts/Index')
                ->where('activeTab', 'companies')
                ->where('selectedCompany.id', $company->id)
                ->where('selectedCompany.contactCount', 1));

        $this->put(route('companies.update', $company), [
            'name' => 'Updated Company',
            'industry' => 'Software',
            'website' => 'https://updated.example.test',
            'phone' => '+1-555-0111',
            'status' => 'active',
        ])
            ->assertRedirect(route('companies.index'))
            ->assertSessionHas('success', 'Company updated successfully.');

        $this->assertSame('Updated Company', $company->fresh()->name);

        $this->delete(route('companies.destroy', $company))
            ->assertRedirect(route('companies.index'))
            ->assertSessionHas('success', 'Company deleted successfully.');

        $this->assertSoftDeleted('companies', ['id' => $company->id]);
        $this->assertDatabaseHas('contact_companies', [
            'organization_id' => $organization->id,
            'contact_id' => $contact->id,
            'company_id' => $company->id,
        ]);
        $this->get(route('companies.show', $company))->assertNotFound();
    }

    public function test_client_cannot_set_tenant_owner_or_creator_fields(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipFor($user, $organization);
        $otherOrganization = $this->createActiveOrganizationFor(User::factory()->create());
        $otherMembership = $otherOrganization->memberships()->firstOrFail();

        $this->from(route('contacts.index'))
            ->post(route('contacts.store'), [
                'full_name' => 'Forged Contact',
                'status' => 'new',
                'organization_id' => $otherOrganization->id,
                'owner_membership_id' => $otherMembership->id,
                'created_by_membership_id' => $otherMembership->id,
                'team_id' => 999,
            ])
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHasErrors([
                'organization_id',
                'owner_membership_id',
                'created_by_membership_id',
                'team_id',
            ]);

        $this->from(route('companies.index'))
            ->post(route('companies.store'), [
                'name' => 'Forged Company',
                'status' => 'active',
                'organization_id' => $otherOrganization->id,
                'owner_membership_id' => $otherMembership->id,
                'created_by_membership_id' => $otherMembership->id,
            ])
            ->assertRedirect(route('companies.index'))
            ->assertSessionHasErrors([
                'organization_id',
                'owner_membership_id',
                'created_by_membership_id',
            ]);

        $this->assertDatabaseMissing('contacts', ['full_name' => 'Forged Contact']);
        $this->assertDatabaseMissing('companies', ['name' => 'Forged Company']);
        $this->assertSame($membership->id, $this->membershipFor($user, $organization)->id);
    }

    public function test_records_from_another_organization_cannot_be_read_updated_or_deleted(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipFor($user, $organization);
        $foreignOrganization = $this->createActiveOrganizationFor(User::factory()->create());
        $foreignMembership = $foreignOrganization->memberships()->firstOrFail();
        $foreignContact = $this->createContact($foreignOrganization, $foreignMembership);
        $foreignCompany = $this->createCompany($foreignOrganization, $foreignMembership);

        $this->get(route('contacts.show', $foreignContact))->assertNotFound();
        $this->put(route('contacts.update', $foreignContact), [
            'full_name' => 'Unauthorized update',
            'status' => 'active',
        ])->assertNotFound();
        $this->delete(route('contacts.destroy', $foreignContact))->assertNotFound();

        $this->get(route('companies.show', $foreignCompany))->assertNotFound();
        $this->put(route('companies.update', $foreignCompany), [
            'name' => 'Unauthorized update',
            'status' => 'active',
        ])->assertNotFound();
        $this->delete(route('companies.destroy', $foreignCompany))->assertNotFound();

        $this->assertDatabaseHas('contacts', [
            'id' => $foreignContact->id,
            'organization_id' => $foreignOrganization->id,
        ]);
        $this->assertDatabaseHas('companies', [
            'id' => $foreignCompany->id,
            'organization_id' => $foreignOrganization->id,
        ]);
        $this->assertDatabaseMissing('contacts', [
            'id' => $foreignContact->id,
            'organization_id' => $organization->id,
        ]);
    }

    public function test_pagination_and_company_search_use_current_organization_data(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipFor($user, $organization);

        for ($index = 1; $index <= 7; $index++) {
            $this->createContact($organization, $membership, [
                'full_name' => 'Contact '.$index,
            ]);
        }

        $this->createCompany($organization, $membership, ['name' => 'Bluebird Systems']);
        $matchingCompany = $this->createCompany($organization, $membership, [
            'name' => 'Searchable Company',
            'industry' => 'Education',
        ]);

        $this->get(route('contacts.index', ['contacts_page' => 2]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('contacts.current_page', 2)
                ->where('contacts.per_page', 5)
                ->where('contacts.total', 7)
                ->has('contacts.data', 2));

        $this->get(route('companies.index', [
            'company_search' => 'Searchable',
            'company_status' => 'active',
        ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('activeTab', 'companies')
                ->has('companies.data', 1)
                ->where('companies.data.0.id', $matchingCompany->id)
                ->where('companies.total', 1)
                ->where('filters.companies.search', 'Searchable'));
    }

    public function test_archived_company_associations_are_preserved_until_explicitly_removed(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipFor($user, $organization);
        $company = $this->createCompany($organization, $membership, ['name' => 'Archived Link']);
        $contact = $this->createContact($organization, $membership);
        $contact->syncCompanyAssociations([
            ['company_id' => $company->id, 'is_primary' => true],
        ]);
        $company->delete();

        $this->put(route('contacts.update', $contact), [
            'full_name' => 'Updated with archived company',
            'status' => 'active',
            'company_associations' => [
                ['company_id' => $company->id, 'is_primary' => true],
            ],
        ])
            ->assertRedirect(route('contacts.index'))
            ->assertSessionHasNoErrors();

        $this->get(route('contacts.show', $contact))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selectedContact.companyAssociations.0.name', 'Archived Link')
                ->where('selectedContact.companyAssociations.0.archived', true));

        $this->put(route('contacts.update', $contact), [
            'full_name' => 'Updated and unlinked',
            'status' => 'active',
            'company_associations' => [],
        ])->assertRedirect(route('contacts.index'));

        $this->assertDatabaseMissing('contact_companies', [
            'contact_id' => $contact->id,
            'company_id' => $company->id,
        ]);
    }

    private function membershipFor(User $user, Organization $organization): OrganizationMembership
    {
        return $user->memberships()
            ->where('organization_id', $organization->getKey())
            ->firstOrFail();
    }

    private function createCompany(
        Organization $organization,
        OrganizationMembership $membership,
        array $attributes = []
    ): Company {
        return Company::query()->create(array_merge([
            'organization_id' => $organization->getKey(),
            'team_id' => null,
            'name' => 'Company '.Str::uuid(),
            'website' => 'https://example.test',
            'industry' => 'Technology',
            'phone' => '+1-555-0100',
            'owner_membership_id' => $membership->getKey(),
            'created_by_membership_id' => $membership->getKey(),
            'status' => 'active',
        ], $attributes));
    }

    private function createContact(
        Organization $organization,
        OrganizationMembership $membership,
        array $attributes = []
    ): Contact {
        return Contact::query()->create(array_merge([
            'organization_id' => $organization->getKey(),
            'team_id' => null,
            'full_name' => 'Contact '.Str::uuid(),
            'email' => null,
            'phone' => null,
            'job_title' => null,
            'owner_membership_id' => $membership->getKey(),
            'created_by_membership_id' => $membership->getKey(),
            'status' => 'new',
        ], $attributes));
    }
}
