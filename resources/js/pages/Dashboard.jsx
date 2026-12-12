import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import DashboardHeader from '../components/dashboard/DashboardHeader';
import DashboardSidebar from '../components/dashboard/DashboardSidebar';
import Icon from '../components/dashboard/Icon';
import LeadAnalytics from '../components/dashboard/LeadAnalytics';
import MetricCard from '../components/dashboard/MetricCard';
import MyTasksPanel from '../components/dashboard/MyTasksPanel';
import PipelineSnapshot from '../components/dashboard/PipelineSnapshot';
import QuickActions from '../components/dashboard/QuickActions';
import RecentDeals from '../components/dashboard/RecentDeals';
import RecentLeads from '../components/dashboard/RecentLeads';
import SalesOverview from '../components/dashboard/SalesOverview';
import TaskOverview from '../components/dashboard/TaskOverview';
import TeamOverview from '../components/dashboard/TeamOverview';
import UpcomingActivities from '../components/dashboard/UpcomingActivities';
import { formatDate, formatMoney, formatNumber } from '../components/reports/reportFormat';
import '../../css/dashboard.css';

const PRESETS = [
    { value: 'today', label: 'Today' },
    { value: 'last7', label: 'Last 7 days' },
    { value: 'last30', label: 'Last 30 days' },
    { value: 'this_month', label: 'This month' },
    { value: 'this_quarter', label: 'This quarter' },
    { value: 'this_year', label: 'This year' },
];

export default function Dashboard() {
    const { props } = usePage();
    const {
        summary = {},
        revenueTrend,
        pipeline,
        recentLeads = [],
        recentDeals = [],
        myTasks = [],
        upcomingActivities = [],
        teamOverview = [],
        leadAnalytics = {},
        taskOverview = {},
        filters = {},
    } = props;

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const activePreset = filters.preset ?? 'last30';
    const period = summary.period ?? {};
    const periodLabel = period.from && period.to
        ? `${formatDate(period.from)} – ${formatDate(period.to)}`
        : 'All time';
    const todayLabel = new Intl.DateTimeFormat(undefined, {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    }).format(new Date());
    const wonRevenue = summary.wonRevenueInPeriod ?? [];

    function changePreset(preset) {
        if (preset === activePreset) {
            return;
        }

        router.get('/', { preset }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <>
            <Head title="Dashboard" />
            <div className={`crm-shell${sidebarOpen ? ' sidebar-visible' : ''}`}>
                <DashboardSidebar isOpen={sidebarOpen} onClose={() => setSidebarOpen(false)} activeItem="Dashboard" />
                {sidebarOpen && (
                    <button
                        className="sidebar-backdrop"
                        type="button"
                        aria-label="Close navigation"
                        onClick={() => setSidebarOpen(false)}
                    />
                )}
                <div className="crm-main">
                    <DashboardHeader onMenuClick={() => setSidebarOpen(true)} />
                    <main className="dashboard-content">
                        <div className="dashboard-date-row">
                            <p className="dashboard-date">
                                <span className="live-dot" />
                                Live overview · {todayLabel}
                                {summary.timezone ? ` · ${summary.timezone}` : ''}
                            </p>
                            <QuickActions />
                        </div>

                        <div className="dashboard-period-filters" role="group" aria-label="Dashboard period">
                            <span className="dashboard-period-label">Period metrics:</span>
                            {PRESETS.map((preset) => (
                                <button
                                    key={preset.value}
                                    type="button"
                                    className={`dashboard-period-chip${activePreset === preset.value ? ' active' : ''}`}
                                    aria-pressed={activePreset === preset.value}
                                    onClick={() => changePreset(preset.value)}
                                >
                                    {preset.label}
                                </button>
                            ))}
                        </div>

                        <section className="dashboard-kpis" aria-label="Key metrics">
                            <MetricCard label="Total Leads" value={formatNumber(summary.leadsTotal)} note="Workspace total" icon="leads" tone="blue" />
                            <MetricCard label="New Leads (period)" value={formatNumber(summary.leadsCreatedInPeriod)} note={periodLabel} icon="plus" tone="green" />
                            <MetricCard label="Open Deals" value={formatNumber(summary.dealsOpen)} note="Current pipeline" icon="briefcase" tone="violet" />
                            <MetricCard label="Won Deals" value={formatNumber(summary.dealsWonTotal)} note="All time" icon="checkSquare" tone="green" />
                            <article className="metric-card">
                                <div className="metric-card-top">
                                    <span className="metric-label">Won Revenue (period)</span>
                                    <span className="metric-icon metric-icon-blue"><Icon name="dollar" size={19} /></span>
                                </div>
                                <div className="metric-value-multiline">
                                    {wonRevenue.length > 0
                                        ? wonRevenue.map((row) => (
                                            <div key={row.currency}>{formatMoney(row.amount, row.currency)}</div>
                                        ))
                                        : '—'}
                                </div>
                                <div className="metric-foot"><span>Grouped by currency</span></div>
                            </article>
                            <MetricCard label="Pending Tasks" value={formatNumber(summary.tasksPending)} note={`${formatNumber(summary.tasksInProgress)} in progress`} icon="clock" tone="amber" />
                            <MetricCard label="Completed Tasks" value={formatNumber(summary.tasksCompletedInPeriod)} note="Completed in period" icon="checkSquare" tone="green" />
                            <MetricCard label="Overdue Tasks" value={formatNumber(summary.tasksOverdue)} note="Needs attention" icon="calendar" tone="pink" />
                            <MetricCard label="Upcoming Activities" value={formatNumber(summary.activitiesUpcoming)} note="Scheduled ahead" icon="activity" tone="blue" />
                        </section>

                        <div className="dashboard-primary-grid">
                            <SalesOverview trend={revenueTrend} periodLabel={periodLabel} />
                            <PipelineSnapshot pipeline={pipeline} summary={summary} />
                        </div>

                        <div className="dashboard-secondary-grid">
                            <TaskOverview taskOverview={taskOverview} />
                            <LeadAnalytics leadAnalytics={leadAnalytics} periodLabel={periodLabel} />
                        </div>

                        <div className="dashboard-secondary-grid">
                            <RecentLeads leads={recentLeads} />
                            <UpcomingActivities activities={upcomingActivities} />
                        </div>

                        <div className="dashboard-secondary-grid">
                            <MyTasksPanel tasks={myTasks} />
                            <RecentDeals deals={recentDeals} />
                        </div>

                        <TeamOverview owners={teamOverview} />

                        <footer className="dashboard-footer">
                            <span>© 2026 SmartCRM</span>
                            <span>Snapshot figures reflect current records; period figures use the selected range in your organization timezone.</span>
                        </footer>
                    </main>
                </div>
            </div>
        </>
    );
}
