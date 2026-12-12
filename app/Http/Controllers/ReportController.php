<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Organization;
use App\Services\ReportData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    use AuthorizesTenantAccess;

    public function __construct(private readonly ReportData $reports) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorizePermission($request, 'reports.view');
        $organization = $this->activeOrganization($request);
        $filters = $this->reports->filters($request->query(), $organization);
        $timezone = $this->reports->timezone($organization);
        $range = $this->reports->range($filters, $timezone);
        $report = $filters['report'];

        $data = match ($report) {
            'revenue' => $this->reports->revenueReport($organization, $filters, $range),
            'forecast' => $this->reports->forecastReport($organization, $filters, $range),
            'leads' => $this->reports->leadsReport($organization, $filters, $range),
            'contacts' => $this->reports->contactsReport($organization, $filters, $range),
            'team' => $this->reports->teamReport($organization, $filters, $range),
            'tasks' => $this->reports->tasksReport($organization, $filters, $range),
            'activities' => $this->reports->activitiesReport($organization, $filters, $range),
            default => $this->reports->pipelineReport($organization, $filters, $range),
        };

        return Inertia::render('Reports/Index', [
            'activeReport' => $report,
            'filters' => $filters,
            'options' => $this->reports->options($organization),
            'summary' => $this->reports->summary($organization, $filters, $range),
            'report' => $data,
            'timezone' => $timezone,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorizePermission($request, 'reports.export');
        $organization = $this->activeOrganization($request);
        $filters = $this->reports->filters($request->query(), $organization);
        $timezone = $this->reports->timezone($organization);
        $range = $this->reports->range($filters, $timezone);
        $report = $filters['report'];
        $from = $range['startLocal']?->toDateString() ?? 'all';
        $to = $range['endLocal']?->copy()->subDay()->toDateString() ?? 'all';
        $filename = "smartcrm-{$report}-{$from}-{$to}.csv";

        return Response::streamDownload(function () use ($organization, $filters, $range, $report): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            match ($report) {
                'revenue' => $this->exportRevenue($handle, $organization, $filters, $range),
                'forecast' => $this->exportForecast($handle, $organization, $filters, $range),
                'leads' => $this->exportLeads($handle, $organization, $filters, $range),
                'contacts' => $this->exportContacts($handle, $organization, $filters, $range),
                'team' => $this->exportTeam($handle, $organization, $filters, $range),
                'tasks' => $this->exportTasks($handle, $organization, $filters, $range),
                'activities' => $this->exportActivities($handle, $organization, $filters, $range),
                default => $this->exportPipeline($handle, $organization, $filters, $range),
            };

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function exportPipeline($handle, Organization $organization, array $filters, array $range): void
    {
        $data = $this->reports->pipelineReport($organization, $filters, $range);
        $this->row($handle, ['SmartCRM Sales Pipeline Report']);
        $this->row($handle, ['Stage', 'Pipeline ID', 'Won', 'Lost', 'Probability', 'Currency', 'Deal Count', 'Amount']);
        foreach ($data['stages'] as $stage) {
            if ($stage['amountsByCurrency'] === []) {
                $this->row($handle, [
                    $stage['name'], $stage['pipelineId'],
                    $stage['isWon'] ? 'Yes' : 'No', $stage['isLost'] ? 'Yes' : 'No',
                    $stage['probability'] ?? '',
                    '', $stage['count'], '0',
                ]);

                continue;
            }
            foreach ($stage['amountsByCurrency'] as $amount) {
                $this->row($handle, [
                    $stage['name'], $stage['pipelineId'],
                    $stage['isWon'] ? 'Yes' : 'No', $stage['isLost'] ? 'Yes' : 'No',
                    $stage['probability'] ?? '',
                    $amount['currency'], $amount['count'], $amount['amount'],
                ]);
            }
        }
    }

    private function exportRevenue($handle, Organization $organization, array $filters, array $range): void
    {
        $data = $this->reports->revenueReport($organization, $filters, $range, forExport: true);
        $this->row($handle, ['SmartCRM Revenue Report']);
        $this->row($handle, ['Currency', 'Won Revenue', 'Won Deals', 'Average Deal Size']);
        foreach ($data['byCurrency'] as $row) {
            $this->row($handle, [$row['currency'], $row['amount'], $row['count'], $row['average']]);
        }
        $this->blank($handle);
        $this->row($handle, ['Owner', 'Currency', 'Won Deals', 'Won Revenue']);
        foreach ($data['byOwner'] as $row) {
            $this->row($handle, [$row['ownerName'], $row['currency'], $row['count'], $row['amount']]);
        }
    }

    private function exportForecast($handle, Organization $organization, array $filters, array $range): void
    {
        $data = $this->reports->forecastReport($organization, $filters, $range);
        $this->row($handle, ['SmartCRM Sales Forecast']);
        $this->row($handle, ['Bucket', 'Currency', 'Open Deals', 'Expected Amount']);
        foreach ($data['buckets'] as $bucket) {
            if ($bucket['amountsByCurrency'] === []) {
                $this->row($handle, [$bucket['label'], '', $bucket['count'], '0']);

                continue;
            }
            foreach ($bucket['amountsByCurrency'] as $amount) {
                $this->row($handle, [$bucket['label'], $amount['currency'], $amount['count'], $amount['amount']]);
            }
        }
        $this->blank($handle);
        $this->row($handle, ['Stage', 'Probability', 'Currency', 'Open Deals', 'Expected Amount', 'Weighted Amount']);
        foreach ($data['stages'] as $stage) {
            $weighted = collect($stage['weightedByCurrency'])->keyBy('currency');
            foreach ($stage['amountsByCurrency'] as $amount) {
                $this->row($handle, [
                    $stage['name'], $stage['probability'] ?? '',
                    $amount['currency'], $amount['count'], $amount['amount'],
                    $weighted->get($amount['currency'])['amount'] ?? '',
                ]);
            }
        }
    }

    private function exportLeads($handle, Organization $organization, array $filters, array $range): void
    {
        $data = $this->reports->leadsReport($organization, $filters, $range);
        $this->row($handle, ['SmartCRM Leads Report']);
        $this->row($handle, ['Leads Created In Period', 'Leads Converted In Period', 'Conversion Rate (%)']);
        $this->row($handle, [$data['createdInPeriod'], $data['convertedInPeriod'], $data['conversionRate'] ?? '']);
        $this->blank($handle);
        $this->row($handle, ['Status', 'Count']);
        foreach ($data['byStatus'] as $row) {
            $this->row($handle, [$row['status'], $row['count']]);
        }
        $this->blank($handle);
        $this->row($handle, ['Source', 'Count']);
        foreach ($data['bySource'] as $row) {
            $this->row($handle, [$row['source'], $row['count']]);
        }
        $this->blank($handle);
        $this->row($handle, ['Owner', 'Leads']);
        foreach ($data['byOwner'] as $row) {
            $this->row($handle, [$row['ownerName'], $row['count']]);
        }
    }

    private function exportContacts($handle, Organization $organization, array $filters, array $range): void
    {
        $data = $this->reports->contactsReport($organization, $filters, $range);
        $this->row($handle, ['SmartCRM Contacts & Companies Report']);
        $this->row($handle, ['Contact Status', 'Count']);
        foreach ($data['contactsByStatus'] as $row) {
            $this->row($handle, [$row['status'], $row['count']]);
        }
        $this->blank($handle);
        $this->row($handle, ['Company Status', 'Count']);
        foreach ($data['companiesByStatus'] as $row) {
            $this->row($handle, [$row['status'], $row['count']]);
        }
        $this->blank($handle);
        $this->row($handle, ['Industry', 'Companies']);
        foreach ($data['companiesByIndustry'] as $row) {
            $this->row($handle, [$row['industry'], $row['count']]);
        }
    }

    private function exportTeam($handle, Organization $organization, array $filters, array $range): void
    {
        $data = $this->reports->teamReport($organization, $filters, $range);
        $this->row($handle, ['SmartCRM Team Performance Report']);
        $this->row($handle, ['Owner', 'Membership Status', 'Leads Created', 'Deals Won', 'Currency', 'Won Amount', 'Open Deals', 'Tasks Completed', 'Tasks Overdue', 'Activities Completed']);
        foreach ($data['owners'] as $owner) {
            if ($owner['wonAmountsByCurrency'] === []) {
                $this->row($handle, [
                    $owner['ownerName'], $owner['membershipStatus'], $owner['leadsCreated'],
                    $owner['dealsWon'], '', '', $owner['openDeals'],
                    $owner['tasksCompleted'], $owner['tasksOverdue'], $owner['activitiesCompleted'],
                ]);

                continue;
            }
            foreach ($owner['wonAmountsByCurrency'] as $amount) {
                $this->row($handle, [
                    $owner['ownerName'], $owner['membershipStatus'], $owner['leadsCreated'],
                    $owner['dealsWon'], $amount['currency'], $amount['amount'], $owner['openDeals'],
                    $owner['tasksCompleted'], $owner['tasksOverdue'], $owner['activitiesCompleted'],
                ]);
            }
        }
    }

    private function exportTasks($handle, Organization $organization, array $filters, array $range): void
    {
        $data = $this->reports->tasksReport($organization, $filters, $range);
        $this->row($handle, ['SmartCRM Tasks Report']);
        $this->row($handle, ['Pending', 'In Progress', 'Completed', 'Cancelled', 'Completed In Period', 'Overdue']);
        $counts = $data['counts'];
        $this->row($handle, [
            $counts['pending'], $counts['inProgress'], $counts['completed'],
            $counts['cancelled'], $counts['completedInPeriod'], $counts['overdue'],
        ]);
        $this->blank($handle);
        $this->row($handle, ['Priority', 'Count']);
        foreach ($data['byPriority'] as $row) {
            $this->row($handle, [$row['priority'], $row['count']]);
        }
        $this->blank($handle);
        $this->row($handle, ['Assignee', 'Total', 'Pending', 'In Progress', 'Completed In Period', 'Overdue']);
        foreach ($data['byAssignee'] as $row) {
            $this->row($handle, [
                $row['ownerName'], $row['total'], $row['pending'],
                $row['inProgress'], $row['completedInPeriod'], $row['overdue'],
            ]);
        }
    }

    private function exportActivities($handle, Organization $organization, array $filters, array $range): void
    {
        $data = $this->reports->activitiesReport($organization, $filters, $range);
        $this->row($handle, ['SmartCRM Activities Report']);
        $this->row($handle, ['Type', 'Total', 'Completed', 'Scheduled', 'Cancelled']);
        foreach ($data['byType'] as $row) {
            $this->row($handle, [$row['type'], $row['total'], $row['completed'], $row['scheduled'], $row['cancelled']]);
        }
        $this->blank($handle);
        $this->row($handle, [
            'Completed In Period', 'Total Duration (minutes)', 'Average Duration (minutes)',
            'Completed With Outcome', 'Outcome Rate (%)',
        ]);
        $this->row($handle, [
            $data['completedInPeriod'], $data['totalDurationMinutes'],
            $data['avgDurationMinutes'] ?? '', $data['withOutcome'], $data['outcomeRate'] ?? '',
        ]);
    }

    private function row($handle, array $values): void
    {
        fputcsv($handle, array_map(fn ($value): string => $this->escapeCsvCell($value), $values));
    }

    private function blank($handle): void
    {
        fputcsv($handle, []);
    }

    private function escapeCsvCell(mixed $value): string
    {
        $string = (string) ($value ?? '');

        // Prevent spreadsheet formula injection from untrusted text.
        if ($string !== '' && in_array($string[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'{$string}";
        }

        return $string;
    }

    private function activeOrganization(Request $request): Organization
    {
        $organization = $request->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );

        abort_unless($organization instanceof Organization, 403);

        return $organization;
    }
}
