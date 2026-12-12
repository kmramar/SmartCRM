import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import BreakdownTable from '../../components/reports/BreakdownTable';
import CategoryBarChart from '../../components/charts/CategoryBarChart';
import DonutChart from '../../components/charts/DonutChart';
import RecordsTable from '../../components/reports/RecordsTable';
import ReportFilters from '../../components/reports/ReportFilters';
import ReportSummaryCards from '../../components/reports/ReportSummaryCards';
import ReportTabs from '../../components/reports/ReportTabs';
import TrendChart from '../../components/charts/TrendChart';
import { breakdownToBars } from '../../components/charts/chartTheme';
import DashboardHeader from '../../components/dashboard/DashboardHeader';
import DashboardSidebar from '../../components/dashboard/DashboardSidebar';
import Icon from '../../components/dashboard/Icon';
import {
    flattenAmounts,
    formatDate,
    formatDateTime,
    formatMoney,
    formatPercent,
    humanize,
} from '../../components/reports/reportFormat';
import '../../../css/reports.css';

const emptyFilters = {
    preset: 'last30',
    from: '',
    to: '',
    owner_membership_id: '',
    team_id: '',
    pipeline_id: '',
    stage_id: '',
    currency: '',
    lead_status: '',
    lead_source: '',
    task_status: '',
    task_priority: '',
    activity_type: '',
    activity_status: '',
    industry: '',
};

const dealRecordColumns = [
    { key: 'name', label: 'Deal' },
    { key: 'companyName', label: 'Company' },
    { key: 'amount', label: 'Amount', type: 'money', align: 'right' },
    { key: 'stageName', label: 'Stage' },
    { key: 'ownerName', label: 'Owner' },
    { key: 'expectedCloseDate', label: 'Expected close', format: (value) => formatDate(value) },
    { key: 'closedAt', label: 'Closed', format: (value) => formatDateTime(value) },
];

function CurrencyAmountCharts({ rows, labelKey, labelFn, title }) {
    const safeRows = rows ?? [];
    const currencies = [...new Set(safeRows.flatMap((row) => (row.amountsByCurrency ?? []).map((amount) => amount.currency)))].sort();

    if (currencies.length === 0) {
        return null;
    }

    return (
        <div className="reports-section-grid">
            {currencies.map((currency) => (
                <CategoryBarChart
                    key={currency}
                    horizontal
                    title={`${title} (${currency})`}
                    subtitle="Amounts are shown for this currency only; currencies are never combined."
                    valueType="money"
                    currency={currency}
                    data={safeRows.map((row) => ({
                        label: labelFn ? labelFn(row) : (row[labelKey] ?? '—'),
                        value: Number(
                            (row.amountsByCurrency ?? []).find((amount) => amount.currency === currency)?.amount ?? 0,
                        ),
                    }))}
                />
            ))}
        </div>
    );
}

function aggregateCountsByLabel(rows, labelFn, valueKey = 'count') {
    const totals = new Map();

    (rows ?? []).forEach((row) => {
        const label = labelFn(row) ?? '—';
        totals.set(label, (totals.get(label) ?? 0) + Number(row[valueKey] ?? 0));
    });

    return [...totals.entries()].map(([label, value]) => ({ label, value }));
}

function stageFill(stage) {
    if (stage.isWon) {
        return '#37a679';
    }

    if (stage.isLost) {
        return '#b42318';
    }

    return '#3d5af1';
}

function StageAmountsTable({ title, subtitle, stages }) {
    return (
        <BreakdownTable
            title={title}
            subtitle={subtitle}
            columns={[
                { key: 'name', label: 'Stage' },
                { key: 'probability', label: 'Probability', format: (value) => (value === null || value === undefined ? 'Not set' : `${value}%`) },
                { key: 'currency', label: 'Currency' },
                { key: 'count', label: 'Deals', type: 'number', align: 'right' },
                { key: 'amount', label: 'Amount', type: 'money', align: 'right' },
            ]}
            rows={flattenAmounts(stages)}
        />
    );
}

export default function ReportsIndex() {
    const { props } = usePage();
    const {
        activeReport = 'pipeline',
        filters: serverFilters = {},
        options,
        summary,
        report = {},
        timezone,
    } = props;
    const { errors = {} } = props;

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [filters, setFilters] = useState({
        ...emptyFilters,
        preset: serverFilters.preset ?? 'last30',
        from: serverFilters.from ?? '',
        to: serverFilters.to ?? '',
        owner_membership_id: serverFilters.owner_membership_id ? String(serverFilters.owner_membership_id) : '',
        team_id: serverFilters.team_id ? String(serverFilters.team_id) : '',
        pipeline_id: serverFilters.pipeline_id ? String(serverFilters.pipeline_id) : '',
        stage_id: serverFilters.stage_id ? String(serverFilters.stage_id) : '',
        currency: serverFilters.currency ?? '',
        lead_status: serverFilters.lead_status ?? '',
        lead_source: serverFilters.lead_source ?? '',
        task_status: serverFilters.task_status ?? '',
        task_priority: serverFilters.task_priority ?? '',
        activity_type: serverFilters.activity_type ?? '',
        activity_status: serverFilters.activity_status ?? '',
        industry: serverFilters.industry ?? '',
    });

    function filterParams(source = filters) {
        return Object.fromEntries(
            Object.entries(source).filter(([, value]) => value !== '' && value !== null && value !== undefined),
        );
    }

    const filterKey = JSON.stringify(filterParams());
    const serverFilterKey = JSON.stringify(filterParams({
        ...emptyFilters,
        preset: serverFilters.preset ?? 'last30',
        from: serverFilters.from ?? '',
        to: serverFilters.to ?? '',
        owner_membership_id: serverFilters.owner_membership_id ? String(serverFilters.owner_membership_id) : '',
        team_id: serverFilters.team_id ? String(serverFilters.team_id) : '',
        pipeline_id: serverFilters.pipeline_id ? String(serverFilters.pipeline_id) : '',
        stage_id: serverFilters.stage_id ? String(serverFilters.stage_id) : '',
        currency: serverFilters.currency ?? '',
        lead_status: serverFilters.lead_status ?? '',
        lead_source: serverFilters.lead_source ?? '',
        task_status: serverFilters.task_status ?? '',
        task_priority: serverFilters.task_priority ?? '',
        activity_type: serverFilters.activity_type ?? '',
        activity_status: serverFilters.activity_status ?? '',
        industry: serverFilters.industry ?? '',
    }));

    useEffect(() => {
        if (filterKey === serverFilterKey) {
            return undefined;
        }

        const timeout = window.setTimeout(() => {
            router.get('/reports', { ...filterParams(), report: activeReport }, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 300);

        return () => window.clearTimeout(timeout);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [filterKey, serverFilterKey, activeReport]);

    function updateFilter(name, value) {
        setFilters((current) => ({
            ...current,
            [name]: value,
            ...(name === 'pipeline_id' ? { stage_id: '' } : {}),
        }));
    }

    function changeTab(reportKey) {
        router.get('/reports', { ...filterParams(), report: reportKey }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    function changePage(page) {
        router.get('/reports', { ...filterParams(), report: activeReport, page }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    const exportParams = new URLSearchParams({ ...filterParams(), report: activeReport });
    const period = summary?.period ?? {};
    const periodText = period.from && period.to
        ? `${formatDate(period.from)} – ${formatDate(period.to)}`
        : 'All time';

    function renderCategory() {
        if (activeReport === 'revenue') {
            return (
                <>
                    <div className="reports-section-grid">
                        <BreakdownTable
                            title="Won revenue by currency"
                            subtitle={`Won in period: ${report.wonInPeriod ?? 0} · Lost: ${report.lostInPeriod ?? 0} · Win rate: ${formatPercent(report.winRate)}`}
                            columns={[
                                { key: 'currency', label: 'Currency' },
                                { key: 'count', label: 'Won deals', type: 'number', align: 'right' },
                                { key: 'amount', label: 'Won revenue', type: 'money', align: 'right' },
                                { key: 'average', label: 'Average deal', type: 'money', align: 'right' },
                            ]}
                            rows={report.byCurrency ?? []}
                        />
                        <BreakdownTable
                            title="Won revenue by owner"
                            subtitle="Amounts are always separated by currency."
                            columns={[
                                { key: 'ownerName', label: 'Owner' },
                                { key: 'currency', label: 'Currency' },
                                { key: 'count', label: 'Won deals', type: 'number', align: 'right' },
                                { key: 'amount', label: 'Won revenue', type: 'money', align: 'right' },
                            ]}
                            rows={report.byOwner ?? []}
                        />
                    </div>
                    <CategoryBarChart
                        horizontal
                        title="Won deals by owner"
                        subtitle="Won deals in the selected period. Amounts by currency are in the tables above."
                        data={aggregateCountsByLabel(report.byOwner ?? [], (row) => row.ownerName)}
                    />
                    <TrendChart trend={report.trend} title="Revenue trend (won)" valueType="money" />
                    <RecordsTable title="Won deals in period" columns={dealRecordColumns} records={report.records} onPageChange={changePage} />
                </>
            );
        }

        if (activeReport === 'forecast') {
            return (
                <>
                    {report.note && <p className="reports-note">{report.note}</p>}
                    <div className="reports-section-grid">
                        <CategoryBarChart
                            horizontal
                            title="Open deals by closing bucket"
                            subtitle="Open deals grouped by expected close date."
                            data={breakdownToBars(report.buckets ?? [], 'label')}
                        />
                        <CategoryBarChart
                            horizontal
                            title="Open deals by stage"
                            subtitle={report.weightedAvailable ? 'Stages with probabilities are weighted in the table below.' : 'Unweighted forecast (no stage probabilities set).'}
                            data={aggregateCountsByLabel(report.stages ?? [], (row) => row.name)}
                        />
                    </div>
                    <CurrencyAmountCharts rows={report.buckets ?? []} labelKey="label" title="Expected amount by closing bucket" />
                    <div className="reports-section-grid">
                        <BreakdownTable
                            title="Expected amount by closing bucket"
                            subtitle="Open deals by expected close date."
                            columns={[
                                { key: 'label', label: 'Bucket' },
                                { key: 'currency', label: 'Currency' },
                                { key: 'count', label: 'Deals', type: 'number', align: 'right' },
                                { key: 'amount', label: 'Expected amount', type: 'money', align: 'right' },
                            ]}
                            rows={flattenAmounts(report.buckets ?? [])}
                        />
                        <StageAmountsTable
                            title="Stage-wise forecast"
                            subtitle={report.weightedAvailable ? 'Weighted amounts use actual stage probabilities where set.' : 'Unweighted forecast (no stage probabilities set).'}
                            stages={report.stages ?? []}
                        />
                    </div>
                    <RecordsTable title="Open deals" columns={dealRecordColumns} records={report.records} onPageChange={changePage} />
                </>
            );
        }

        if (activeReport === 'leads') {
            return (
                <>
                    <p className="reports-note">
                        Cohort conversion: {report.conversionDefinition ?? 'Leads converted during the selected period / leads created during the selected period.'}
                        {' '}Average time to conversion: {report.avgConversionDays === null || report.avgConversionDays === undefined ? '—' : `${report.avgConversionDays} days`}.
                    </p>
                    <div className="reports-section-grid">
                        <DonutChart
                            title="Leads by status"
                            subtitle="Leads created in the selected period, by current status."
                            data={(report.byStatus ?? []).map((row) => ({ label: humanize(row.status), value: row.count }))}
                        />
                        <CategoryBarChart
                            horizontal
                            title="Leads by source"
                            subtitle="Leads created in the selected period."
                            data={breakdownToBars(report.bySource ?? [], 'source')}
                        />
                        <CategoryBarChart
                            title="Cohort conversion"
                            subtitle="Converted in period compared with created in period."
                            data={[
                                { label: 'Created', value: Number(report.createdInPeriod ?? 0) },
                                { label: 'Converted', value: Number(report.convertedInPeriod ?? 0) },
                            ]}
                            series={[
                                { key: 'value', label: 'Leads' },
                            ]}
                        />
                    </div>
                    <TrendChart trend={report.trend} title="Leads created" />
                    <div className="reports-section-grid">
                        <BreakdownTable
                            title="Leads by status"
                            subtitle="Leads created in the selected period, by current status."
                            columns={[
                                { key: 'status', label: 'Status', type: 'badge', format: humanize },
                                { key: 'count', label: 'Leads', type: 'number', align: 'right' },
                            ]}
                            rows={report.byStatus ?? []}
                        />
                        <BreakdownTable
                            title="Leads by source"
                            columns={[
                                { key: 'source', label: 'Source' },
                                { key: 'count', label: 'Leads', type: 'number', align: 'right' },
                            ]}
                            rows={report.bySource ?? []}
                        />
                        <BreakdownTable
                            title="Leads by owner"
                            columns={[
                                { key: 'ownerName', label: 'Owner' },
                                { key: 'count', label: 'Leads', type: 'number', align: 'right' },
                            ]}
                            rows={report.byOwner ?? []}
                        />
                        <BreakdownTable
                            title="Leads by team"
                            columns={[
                                { key: 'teamName', label: 'Team' },
                                { key: 'count', label: 'Leads', type: 'number', align: 'right' },
                            ]}
                            rows={report.byTeam ?? []}
                        />
                    </div>
                    <RecordsTable
                        title="Leads created in period"
                        columns={[
                            { key: 'name', label: 'Lead' },
                            { key: 'companyName', label: 'Company' },
                            { key: 'status', label: 'Status', type: 'badge', format: humanize },
                            { key: 'source', label: 'Source' },
                            { key: 'ownerName', label: 'Owner' },
                            { key: 'createdAt', label: 'Created', format: (value) => formatDate(value) },
                            { key: 'convertedAt', label: 'Converted', format: (value) => formatDate(value) },
                        ]}
                        records={report.records}
                        onPageChange={changePage}
                    />
                </>
            );
        }

        if (activeReport === 'contacts') {
            return (
                <>
                    <div className="reports-section-grid">
                        <DonutChart
                            title="Contacts by status"
                            subtitle={`New in period: ${report.newContactsInPeriod ?? 0} · With a company: ${report.contactsWithCompany ?? 0} · Without: ${report.contactsWithoutCompany ?? 0}`}
                            data={(report.contactsByStatus ?? []).map((row) => ({ label: humanize(row.status), value: row.count }))}
                        />
                        <DonutChart
                            title="Companies by status"
                            subtitle={`New in period: ${report.newCompaniesInPeriod ?? 0}`}
                            data={(report.companiesByStatus ?? []).map((row) => ({ label: humanize(row.status), value: row.count }))}
                        />
                        <CategoryBarChart
                            horizontal
                            title="Companies by industry"
                            data={breakdownToBars(report.companiesByIndustry ?? [], 'industry')}
                        />
                    </div>
                    <div className="reports-section-grid">
                        <BreakdownTable
                            title="Contacts by status"
                            subtitle={`New in period: ${report.newContactsInPeriod ?? 0} · With a company: ${report.contactsWithCompany ?? 0} · Without: ${report.contactsWithoutCompany ?? 0} · Company links: ${report.companyContactLinks ?? 0}`}
                            columns={[
                                { key: 'status', label: 'Status', type: 'badge', format: humanize },
                                { key: 'count', label: 'Contacts', type: 'number', align: 'right' },
                            ]}
                            rows={report.contactsByStatus ?? []}
                        />
                        <BreakdownTable
                            title="Companies by status"
                            subtitle={`New in period: ${report.newCompaniesInPeriod ?? 0}`}
                            columns={[
                                { key: 'status', label: 'Status', type: 'badge', format: humanize },
                                { key: 'count', label: 'Companies', type: 'number', align: 'right' },
                            ]}
                            rows={report.companiesByStatus ?? []}
                        />
                        <BreakdownTable
                            title="Companies by industry"
                            columns={[
                                { key: 'industry', label: 'Industry' },
                                { key: 'count', label: 'Companies', type: 'number', align: 'right' },
                            ]}
                            rows={report.companiesByIndustry ?? []}
                        />
                    </div>
                    <RecordsTable
                        title="Contacts"
                        columns={[
                            { key: 'name', label: 'Contact' },
                            { key: 'email', label: 'Email' },
                            { key: 'status', label: 'Status', type: 'badge', format: humanize },
                            { key: 'companies', label: 'Companies' },
                            { key: 'ownerName', label: 'Owner' },
                            { key: 'createdAt', label: 'Created', format: (value) => formatDate(value) },
                        ]}
                        records={report.records}
                        onPageChange={changePage}
                    />
                </>
            );
        }

        if (activeReport === 'team') {
            const ownerRows = (report.owners ?? []).flatMap((owner) => (
                (owner.wonAmountsByCurrency ?? []).length > 0
                    ? owner.wonAmountsByCurrency.map((amount) => ({ ...owner, currency: amount.currency, wonAmount: amount.amount }))
                    : [{ ...owner, currency: '—', wonAmount: 0 }]
            ));
            return (
                <>
                    <CategoryBarChart
                        horizontal
                        title="Leads and won deals by owner"
                        subtitle="Leads created and deals won in the selected period. Won amounts stay separated by currency in the table."
                        data={(report.owners ?? []).map((owner) => ({
                            label: owner.ownerName,
                            leads: Number(owner.leadsCreated ?? 0),
                            won: Number(owner.dealsWon ?? 0),
                        }))}
                        series={[
                            { key: 'leads', label: 'Leads created', color: '#3d5af1' },
                            { key: 'won', label: 'Deals won', color: '#37a679' },
                        ]}
                    />
                    <div className="reports-section-grid">
                        <BreakdownTable
                            title="Performance by owner"
                            subtitle="Historical records for inactive members remain included."
                            columns={[
                                { key: 'ownerName', label: 'Owner' },
                                { key: 'leadsCreated', label: 'Leads', type: 'number', align: 'right' },
                                { key: 'dealsWon', label: 'Won', type: 'number', align: 'right' },
                                { key: 'currency', label: 'Currency' },
                                { key: 'wonAmount', label: 'Won amount', type: 'money', align: 'right' },
                                { key: 'openDeals', label: 'Open', type: 'number', align: 'right' },
                                { key: 'tasksCompleted', label: 'Tasks done', type: 'number', align: 'right' },
                                { key: 'tasksOverdue', label: 'Tasks overdue', type: 'number', align: 'right' },
                                { key: 'activitiesCompleted', label: 'Activities', type: 'number', align: 'right' },
                            ]}
                            rows={ownerRows}
                        />
                        <BreakdownTable
                            title="Performance by team"
                            columns={[
                                { key: 'teamName', label: 'Team' },
                                { key: 'leadsCreated', label: 'Leads', type: 'number', align: 'right' },
                                { key: 'dealsCreated', label: 'Deals', type: 'number', align: 'right' },
                                { key: 'dealsWon', label: 'Won', type: 'number', align: 'right' },
                                { key: 'tasksCompleted', label: 'Tasks done', type: 'number', align: 'right' },
                                { key: 'activitiesCompleted', label: 'Activities', type: 'number', align: 'right' },
                            ]}
                            rows={report.teams ?? []}
                        />
                    </div>
                    <RecordsTable title="Won deals in period" columns={dealRecordColumns} records={report.records} onPageChange={changePage} />
                </>
            );
        }

        if (activeReport === 'tasks') {
            const counts = report.counts ?? {};
            return (
                <>
                    <div className="reports-section-grid">
                        <DonutChart
                            title="Tasks by status"
                            subtitle={`Overdue now: ${counts.overdue ?? 0}`}
                            data={[
                                { label: 'Pending', value: Number(counts.pending ?? 0), fill: '#df9a37' },
                                { label: 'In Progress', value: Number(counts.inProgress ?? 0), fill: '#3d5af1' },
                                { label: 'Completed', value: Number(counts.completed ?? 0), fill: '#37a679' },
                                { label: 'Cancelled', value: Number(counts.cancelled ?? 0), fill: '#66738c' },
                            ]}
                        />
                        <CategoryBarChart
                            horizontal
                            title="Tasks by priority"
                            data={(report.byPriority ?? []).map((row) => ({ label: humanize(row.priority), value: Number(row.count ?? 0) }))}
                        />
                    </div>
                    <div className="reports-section-grid">
                        <BreakdownTable
                            title="Tasks by priority"
                            subtitle={`Overdue now: ${counts.overdue ?? 0}`}
                            columns={[
                                { key: 'priority', label: 'Priority', type: 'badge', format: humanize },
                                { key: 'count', label: 'Tasks', type: 'number', align: 'right' },
                            ]}
                            rows={report.byPriority ?? []}
                            emptyTitle="No tasks by priority"
                        />
                        <BreakdownTable
                            title="Tasks by assignee"
                            columns={[
                                { key: 'ownerName', label: 'Assignee' },
                                { key: 'pending', label: 'Pending', type: 'number', align: 'right' },
                                { key: 'inProgress', label: 'In progress', type: 'number', align: 'right' },
                                { key: 'completedInPeriod', label: 'Completed (period)', type: 'number', align: 'right' },
                                { key: 'overdue', label: 'Overdue', type: 'number', align: 'right' },
                            ]}
                            rows={report.byAssignee ?? []}
                        />
                        <BreakdownTable
                            title="Tasks by team"
                            columns={[
                                { key: 'teamName', label: 'Team' },
                                { key: 'count', label: 'Tasks', type: 'number', align: 'right' },
                            ]}
                            rows={report.byTeam ?? []}
                        />
                    </div>
                    <TrendChart trend={report.completedTrend} title="Completed tasks" />
                    <RecordsTable
                        title="Tasks due in period"
                        columns={[
                            { key: 'title', label: 'Task' },
                            { key: 'status', label: 'Status', type: 'badge', format: humanize },
                            { key: 'priority', label: 'Priority', type: 'badge', format: humanize },
                            { key: 'ownerName', label: 'Assignee' },
                            { key: 'dueAt', label: 'Due', format: (value) => formatDateTime(value) },
                            { key: 'completedAt', label: 'Completed', format: (value) => formatDateTime(value) },
                            { key: 'overdue', label: 'Overdue', format: (value) => (value ? 'Yes' : 'No') },
                        ]}
                        records={report.records}
                        onPageChange={changePage}
                    />
                </>
            );
        }

        if (activeReport === 'activities') {
            return (
                <>
                    <p className="reports-note">
                        Completed in period: {report.completedInPeriod ?? 0} · Total duration: {report.totalDurationMinutes ?? 0} min
                        {report.avgDurationMinutes !== null && report.avgDurationMinutes !== undefined ? ` · Average: ${report.avgDurationMinutes} min` : ''}
                        {' '}· With outcome: {formatPercent(report.outcomeRate)}.
                    </p>
                    <div className="reports-section-grid">
                        <CategoryBarChart
                            horizontal
                            stacked
                            title="Activities by type and status"
                            data={(report.byType ?? []).map((row) => ({
                                label: humanize(row.type),
                                completed: Number(row.completed ?? 0),
                                scheduled: Number(row.scheduled ?? 0),
                                cancelled: Number(row.cancelled ?? 0),
                            }))}
                            series={[
                                { key: 'completed', label: 'Completed', color: '#37a679' },
                                { key: 'scheduled', label: 'Scheduled', color: '#3d5af1' },
                                { key: 'cancelled', label: 'Cancelled', color: '#66738c' },
                            ]}
                        />
                        <DonutChart
                            title="Activities by status"
                            data={(report.byStatus ?? []).map((row) => ({ label: humanize(row.status), value: row.count }))}
                        />
                    </div>
                    <div className="reports-section-grid">
                        <BreakdownTable
                            title="Activities by type"
                            columns={[
                                { key: 'type', label: 'Type', type: 'badge', format: humanize },
                                { key: 'completed', label: 'Completed', type: 'number', align: 'right' },
                                { key: 'scheduled', label: 'Scheduled', type: 'number', align: 'right' },
                                { key: 'cancelled', label: 'Cancelled', type: 'number', align: 'right' },
                                { key: 'total', label: 'Total', type: 'number', align: 'right' },
                            ]}
                            rows={report.byType ?? []}
                        />
                        <BreakdownTable
                            title="Activities by status"
                            columns={[
                                { key: 'status', label: 'Status', type: 'badge', format: humanize },
                                { key: 'count', label: 'Activities', type: 'number', align: 'right' },
                            ]}
                            rows={report.byStatus ?? []}
                        />
                        <BreakdownTable
                            title="Completed activities by owner (period)"
                            columns={[
                                { key: 'ownerName', label: 'Owner' },
                                { key: 'count', label: 'Completed', type: 'number', align: 'right' },
                            ]}
                            rows={report.byOwner ?? []}
                        />
                    </div>
                    <TrendChart trend={report.completedTrend} title="Completed activities" />
                    <RecordsTable
                        title="Activities in period"
                        columns={[
                            { key: 'title', label: 'Activity' },
                            { key: 'type', label: 'Type', type: 'badge', format: humanize },
                            { key: 'status', label: 'Status', type: 'badge', format: humanize },
                            { key: 'ownerName', label: 'Owner' },
                            { key: 'scheduledAt', label: 'Scheduled', format: (value) => formatDateTime(value) },
                            { key: 'occurredAt', label: 'Occurred', format: (value) => formatDateTime(value) },
                            { key: 'durationMinutes', label: 'Minutes', type: 'number', align: 'right' },
                            { key: 'outcome', label: 'Outcome' },
                        ]}
                        records={report.records}
                        onPageChange={changePage}
                    />
                </>
            );
        }

        const pipelineStages = report.stages ?? [];
        const pipelineNames = [...new Set(pipelineStages.map((stage) => stage.pipelineName).filter(Boolean))];
        const multiplePipelines = pipelineNames.length > 1;
        const stageLabel = (stage) => (multiplePipelines ? `${stage.pipelineName} · ${stage.name}` : stage.name);

        return (
            <>
                <CategoryBarChart
                    horizontal
                    title="Deal count by stage"
                    subtitle={multiplePipelines
                        ? `Stages are labelled with their pipeline: ${pipelineNames.join(', ')}.`
                        : pipelineNames[0] ? `Pipeline: ${pipelineNames[0]}.` : 'Deal count per pipeline stage, including stages with no deals.'}
                    data={pipelineStages.map((stage) => ({
                        label: stageLabel(stage),
                        value: Number(stage.count ?? 0),
                        fill: stageFill(stage),
                    }))}
                />
                <CurrencyAmountCharts
                    rows={pipelineStages}
                    labelFn={stageLabel}
                    title="Pipeline amount by stage"
                />
                <div className="reports-section-grid">
                    <StageAmountsTable
                        title="Deal count and amount by stage"
                        subtitle={`Won in period: ${report.wonInPeriod ?? 0} · Lost in period: ${report.lostInPeriod ?? 0}. Amounts are separated by currency.`}
                        stages={report.stages ?? []}
                    />
                    <BreakdownTable
                        title="Pipeline distribution"
                        columns={[
                            { key: 'pipelineName', label: 'Pipeline' },
                            { key: 'currency', label: 'Currency' },
                            { key: 'count', label: 'Deals', type: 'number', align: 'right' },
                            { key: 'amount', label: 'Amount', type: 'money', align: 'right' },
                        ]}
                        rows={report.pipelines ?? []}
                    />
                </div>
                <RecordsTable title="Deals" columns={dealRecordColumns} records={report.records} onPageChange={changePage} />
            </>
        );
    }

    return (
        <>
            <Head title="Reports" />
            <div className={`crm-shell${sidebarOpen ? ' sidebar-visible' : ''}`}>
                <DashboardSidebar
                    isOpen={sidebarOpen}
                    onClose={() => setSidebarOpen(false)}
                    activeItem="Reports"
                />
                {sidebarOpen && (
                    <button
                        className="sidebar-backdrop"
                        type="button"
                        aria-label="Close navigation"
                        onClick={() => setSidebarOpen(false)}
                    />
                )}
                <div className="crm-main">
                    <DashboardHeader pageTitle="Reports" onMenuClick={() => setSidebarOpen(true)} />
                    <main className="dashboard-content reports-content">
                        <div className="reports-page-heading">
                            <div>
                                <div className="eyebrow">INSIGHTS</div>
                                <h2>Reports</h2>
                                <p>
                                    Period: {periodText}
                                    {timezone ? ` · Timezone: ${timezone}` : ''}
                                    {' '}· Amounts are grouped by currency and never combined.
                                </p>
                            </div>
                            <a className="reports-export-button" href={`/reports/export?${exportParams.toString()}`}>
                                <Icon name="chart" size={15} />
                                Export CSV
                            </a>
                        </div>

                        <ReportTabs activeReport={activeReport} onChange={changeTab} />

                        <ReportFilters
                            filters={filters}
                            options={options}
                            activeReport={activeReport}
                            errors={errors}
                            onChange={updateFilter}
                            onClear={() => setFilters({ ...emptyFilters, preset: filters.preset })}
                        />

                        <ReportSummaryCards summary={summary} />

                        {renderCategory()}

                        <footer className="dashboard-footer reports-footer">
                            <span>© 2026 SmartCRM</span>
                            <span>Reports exclude deleted records and are scoped to your active workspace.</span>
                        </footer>
                    </main>
                </div>
            </div>
        </>
    );
}
