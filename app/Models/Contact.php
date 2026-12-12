<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class Contact extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'team_id',
        'full_name',
        'email',
        'phone',
        'job_title',
        'owner_membership_id',
        'created_by_membership_id',
        'status',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function team(): BelongsTo
    {
        $relationship = $this->belongsTo(Team::class);

        if ($this->organization_id !== null) {
            $relationship->where('teams.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function ownerMembership(): BelongsTo
    {
        $relationship = $this->belongsTo(
            OrganizationMembership::class,
            'owner_membership_id'
        );

        if ($this->organization_id !== null) {
            $relationship->where('organization_memberships.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function creatorMembership(): BelongsTo
    {
        $relationship = $this->belongsTo(
            OrganizationMembership::class,
            'created_by_membership_id'
        );

        if ($this->organization_id !== null) {
            $relationship->where('organization_memberships.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function companyAssociations(): HasMany
    {
        $relationship = $this->hasMany(ContactCompany::class, 'contact_id');

        if ($this->organization_id !== null) {
            $relationship
                ->where('organization_id', $this->organization_id)
                ->withAttributes(['organization_id' => $this->organization_id]);
        }

        return $relationship;
    }

    public function companies(): BelongsToMany
    {
        $relationship = $this->belongsToMany(
            Company::class,
            'contact_companies',
            'contact_id',
            'company_id'
        )
            ->using(ContactCompany::class)
            ->withPivot([
                'organization_id',
                'relationship_title',
                'is_primary',
                'primary_contact_key',
            ])
            ->withTimestamps();

        if ($this->organization_id !== null) {
            $relationship->withPivotValue('organization_id', $this->organization_id);
        }

        return $relationship;
    }

    /**
     * Synchronize a contact's companies with exactly one primary when associations exist.
     *
     * @param  array<int, array{company_id: int|string, relationship_title?: string|null, is_primary?: bool|int|string}>  $associations
     */
    public function syncCompanyAssociations(array $associations): void
    {
        if (! $this->exists || ! $this->getKey()) {
            throw new LogicException('Company associations require a persisted contact.');
        }

        $syncData = [];
        $primaryCount = 0;

        foreach ($associations as $association) {
            $unknownFields = array_diff(
                array_keys($association),
                ['company_id', 'relationship_title', 'is_primary']
            );

            if ($unknownFields !== []) {
                throw new InvalidArgumentException('Unsupported company association fields.');
            }

            $companyId = filter_var($association['company_id'] ?? null, FILTER_VALIDATE_INT);

            if ($companyId === false || $companyId < 1 || array_key_exists($companyId, $syncData)) {
                throw new InvalidArgumentException('Company associations require unique valid company IDs.');
            }

            $isPrimary = filter_var(
                $association['is_primary'] ?? false,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            );

            if ($isPrimary === null) {
                throw new InvalidArgumentException('Primary association status must be boolean.');
            }

            if ($isPrimary) {
                $primaryCount++;
            }

            $syncData[$companyId] = [
                'relationship_title' => $association['relationship_title'] ?? null,
                'is_primary' => $isPrimary,
            ];
        }

        if ($syncData !== [] && $primaryCount !== 1) {
            throw new InvalidArgumentException(
                'A contact with company associations must have exactly one primary company.'
            );
        }

        DB::transaction(function () use ($syncData): void {
            $contact = self::query()
                ->where('organization_id', $this->organization_id)
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $companyIds = array_keys($syncData);

            if ($companyIds !== []) {
                $foundCompanies = Company::withTrashed()
                    ->where('organization_id', $contact->organization_id)
                    ->whereIn('id', $companyIds)
                    ->lockForUpdate()
                    ->get(['id', 'deleted_at']);

                $foundCompanyIds = $foundCompanies
                    ->map(fn (Company $company) => (int) $company->getKey())
                    ->all();
                sort($companyIds);
                sort($foundCompanyIds);

                if ($foundCompanyIds !== $companyIds) {
                    throw new InvalidArgumentException(
                        'Every associated company must belong to the contact organization.'
                    );
                }

                $archivedCompanyIds = $foundCompanies
                    ->filter(fn (Company $company) => $company->trashed())
                    ->map(fn (Company $company) => (int) $company->getKey())
                    ->all();

                if ($archivedCompanyIds !== []) {
                    $existingArchivedCompanyIds = DB::table('contact_companies')
                        ->join('companies', function ($join): void {
                            $join->on('companies.id', '=', 'contact_companies.company_id')
                                ->on('companies.organization_id', '=', 'contact_companies.organization_id');
                        })
                        ->where('contact_companies.organization_id', $contact->organization_id)
                        ->where('contact_companies.contact_id', $contact->id)
                        ->whereIn('contact_companies.company_id', $archivedCompanyIds)
                        ->whereNotNull('companies.deleted_at')
                        ->pluck('contact_companies.company_id')
                        ->map(fn ($id) => (int) $id)
                        ->all();

                    sort($existingArchivedCompanyIds);
                    sort($archivedCompanyIds);

                    if ($existingArchivedCompanyIds !== $archivedCompanyIds) {
                        throw new InvalidArgumentException(
                            'Archived companies can only remain associated with contacts already linked to them.'
                        );
                    }
                }
            }

            DB::table('contact_companies')
                ->where('organization_id', $contact->organization_id)
                ->where('contact_id', $contact->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            $contact->companies()->sync($syncData);
        });
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class, 'primary_contact_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }
}
