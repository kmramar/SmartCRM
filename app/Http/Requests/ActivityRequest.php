<?php

namespace App\Http\Requests;

use App\Http\Middleware\ResolveActiveOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $organizationId = $this->activeOrganizationId();

        return [
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(['call', 'email', 'meeting', 'note'])],
            'description' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['scheduled', 'completed', 'cancelled'])],
            'scheduled_date' => [
                'nullable',
                'required_if:status,scheduled,cancelled',
                'date_format:Y-m-d',
            ],
            'scheduled_time' => [
                'nullable',
                'required_if:status,scheduled,cancelled',
                'date_format:H:i',
            ],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'outcome' => ['nullable', 'string', 'max:200'],
            'owner_membership_id' => [
                'required',
                'integer',
                Rule::exists('organization_memberships', 'id')
                    ->where(fn ($query) => $query
                        ->where('organization_id', $organizationId)
                        ->where('status', 'active')),
            ],
            'team_id' => [
                'nullable',
                'integer',
                Rule::exists('teams', 'id')
                    ->where(fn ($query) => $query
                        ->where('organization_id', $organizationId)
                        ->where('status', 'active')
                        ->whereNull('deleted_at')),
            ],
            'contact_id' => [
                'nullable',
                'integer',
                Rule::exists('contacts', 'id')
                    ->where(fn ($query) => $query
                        ->where('organization_id', $organizationId)
                        ->whereNull('deleted_at')),
            ],
            'company_id' => [
                'nullable',
                'integer',
                Rule::exists('companies', 'id')
                    ->where(fn ($query) => $query
                        ->where('organization_id', $organizationId)
                        ->whereNull('deleted_at')),
            ],
            'deal_id' => [
                'nullable',
                'integer',
                Rule::exists('deals', 'id')
                    ->where(fn ($query) => $query
                        ->where('organization_id', $organizationId)
                        ->whereNull('deleted_at')),
            ],
            'organization_id' => ['prohibited'],
            'created_by_membership_id' => ['prohibited'],
            'scheduled_at' => ['prohibited'],
            'occurred_at' => ['prohibited'],
            'cancelled_at' => ['prohibited'],
            'deleted_at' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->input('team_id') === null) {
                return;
            }

            $isTeamMember = DB::table('team_memberships')
                ->join('organization_memberships', function ($join): void {
                    $join->on(
                        'organization_memberships.organization_id',
                        '=',
                        'team_memberships.organization_id'
                    )->on(
                        'organization_memberships.id',
                        '=',
                        'team_memberships.organization_membership_id'
                    );
                })
                ->where('team_memberships.organization_id', $this->activeOrganizationId())
                ->where('team_memberships.team_id', $this->input('team_id'))
                ->where('team_memberships.organization_membership_id', $this->input('owner_membership_id'))
                ->where('organization_memberships.status', 'active')
                ->exists();

            if (! $isTeamMember) {
                $validator->errors()->add(
                    'owner_membership_id',
                    'The activity owner must be an active member of the selected team.'
                );
            }
        });
    }

    private function activeOrganizationId(): int
    {
        return (int) $this->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        )?->getKey();
    }
}
