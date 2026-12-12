<?php

namespace App\Http\Requests;

use App\Http\Middleware\ResolveActiveOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TaskRequest extends FormRequest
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
            'task_type' => ['required', Rule::in(['task', 'follow_up'])],
            'description' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['pending', 'in_progress', 'completed', 'cancelled'])],
            'priority' => ['required', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'due_time' => ['required', 'date_format:H:i'],
            'remind_date' => ['nullable', 'required_with:remind_time', 'date_format:Y-m-d'],
            'remind_time' => ['nullable', 'required_with:remind_date', 'date_format:H:i'],
            'assigned_membership_id' => [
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
            'due_at' => ['prohibited'],
            'remind_at' => ['prohibited'],
            'completed_at' => ['prohibited'],
            'deleted_at' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $remindDate = $this->input('remind_date');
            $remindTime = $this->input('remind_time');
            if ($remindDate && $remindTime
                && "{$remindDate} {$remindTime}" > "{$this->input('due_date')} {$this->input('due_time')}") {
                $validator->errors()->add('remind_date', 'The reminder must be at or before the due date and time.');
            }

            $teamId = $this->input('team_id');
            if ($teamId === null) {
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
                ->where('team_memberships.team_id', $teamId)
                ->where('team_memberships.organization_membership_id', $this->input('assigned_membership_id'))
                ->where('organization_memberships.status', 'active')
                ->exists();

            if (! $isTeamMember) {
                $validator->errors()->add(
                    'assigned_membership_id',
                    'The assigned member must be an active member of the selected team.'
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
