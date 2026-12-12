<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Middleware\ResolveActiveOrganization;
use App\Http\Requests\ContactRequest;
use App\Models\Contact;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Services\ContactDirectoryData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class ContactController extends Controller
{
    use AuthorizesTenantAccess;

    public function index(Request $request, ContactDirectoryData $directory): Response
    {
        $this->authorizePermission($request, 'contacts.view');

        return Inertia::render(
            'Contacts/Index',
            $directory->forRequest($request, 'contacts')
        );
    }

    public function store(ContactRequest $request): RedirectResponse
    {
        $this->authorizePermission($request, 'contacts.create');
        $organization = $this->activeOrganization($request);
        $membership = $this->activeMembership($request);
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $organization, $membership): void {
            $contact = Contact::query()->create([
                ...$this->contactFields($validated),
                'organization_id' => $organization->getKey(),
                'team_id' => null,
                'owner_membership_id' => $membership->getKey(),
                'created_by_membership_id' => $membership->getKey(),
            ]);

            if (array_key_exists('company_associations', $validated)) {
                $this->syncAssociations($contact, $validated['company_associations']);
            }
        });

        return to_route('contacts.index')
            ->with('success', 'Contact created successfully.');
    }

    public function show(
        Request $request,
        int $contact,
        ContactDirectoryData $directory
    ): Response {
        $this->authorizePermission($request, 'contacts.view');
        $record = $this->contactForOrganization($request, $contact);
        $this->ensureRecordAccessible($request, $record);
        $record->load(['companyAssociations.company' => fn ($query) => $query->withTrashed()]);

        return Inertia::render('Contacts/Index', [
            ...$directory->forRequest($request, 'contacts'),
            'selectedContact' => ContactDirectoryData::contact($record),
        ]);
    }

    public function update(ContactRequest $request, int $contact): RedirectResponse
    {
        $this->authorizePermission($request, 'contacts.edit');
        $organization = $this->activeOrganization($request);
        $validated = $request->validated();

        DB::transaction(function () use ($request, $validated, $organization, $contact): void {
            $record = Contact::query()
                ->where('organization_id', $organization->getKey())
                ->whereKey($contact)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureRecordAccessible($request, $record);
            $record->fill($this->contactFields($validated));
            $record->save();

            if (array_key_exists('company_associations', $validated)) {
                $this->syncAssociations($record, $validated['company_associations']);
            }
        });

        return to_route('contacts.index')
            ->with('success', 'Contact updated successfully.');
    }

    public function destroy(Request $request, int $contact): RedirectResponse
    {
        $this->authorizePermission($request, 'contacts.delete');
        $record = $this->contactForOrganization($request, $contact);
        $this->ensureRecordAccessible($request, $record);
        $record->delete();

        return to_route('contacts.index')
            ->with('success', 'Contact deleted successfully.');
    }

    private function contactForOrganization(Request $request, int $contact): Contact
    {
        return Contact::query()
            ->where('organization_id', $this->activeOrganization($request)->getKey())
            ->findOrFail($contact);
    }

    private function contactFields(array $validated): array
    {
        return array_intersect_key($validated, array_flip([
            'full_name',
            'email',
            'phone',
            'job_title',
            'status',
        ]));
    }

    private function syncAssociations(Contact $contact, array $associations): void
    {
        try {
            $contact->syncCompanyAssociations($associations);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'company_associations' => $exception->getMessage(),
            ]);
        }
    }

    private function activeOrganization(Request $request): Organization
    {
        $organization = $request->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );
        abort_unless($organization instanceof Organization, 403);

        return $organization;
    }

    private function activeMembership(Request $request): OrganizationMembership
    {
        $membership = $request->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );
        abort_unless($membership instanceof OrganizationMembership, 403);

        return $membership;
    }
}
