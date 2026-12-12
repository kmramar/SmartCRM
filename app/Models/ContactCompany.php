<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use InvalidArgumentException;

class ContactCompany extends Pivot
{
    protected $table = 'contact_companies';

    protected static function booted(): void
    {
        static::saving(function (self $association): void {
            if (! $association->contact_id || ! $association->company_id) {
                throw new InvalidArgumentException(
                    'A contact and company are required for an association.'
                );
            }

            $contact = Contact::withTrashed()->findOrFail($association->contact_id);
            $company = Company::withTrashed()->findOrFail($association->company_id);

            if ((int) $contact->organization_id !== (int) $company->organization_id) {
                throw new InvalidArgumentException(
                    'The contact and company must belong to the same organization.'
                );
            }

            if (
                $association->organization_id !== null
                && (int) $association->organization_id !== (int) $contact->organization_id
            ) {
                throw new InvalidArgumentException(
                    'The association organization must match its contact and company.'
                );
            }

            $association->organization_id = $contact->organization_id;
            $association->is_primary ??= false;
        });
    }

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
