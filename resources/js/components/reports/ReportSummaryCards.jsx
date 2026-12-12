import { formatMoney, formatNumber, formatPercent } from './reportFormat';

export default function ReportSummaryCards({ summary }) {
    if (!summary) {
        return null;
    }

    const revenueRows = summary.wonRevenueInPeriod ?? [];

    return (
        <section className="reports-summary-grid" aria-label="Report summary">
            <article className="reports-summary-card">
                <span className="metric-label">Leads</span>
                <div className="reports-summary-value">{formatNumber(summary.leadsTotal)}</div>
                <div className="reports-summary-sub">
                    <div><span>Created in period</span><strong>{formatNumber(summary.leadsCreatedInPeriod)}</strong></div>
                    <div><span>Converted</span><strong>{formatNumber(summary.leadsConvertedInPeriod)}</strong></div>
                    <div><span>Conversion</span><strong>{formatPercent(summary.conversionRate)}</strong></div>
                </div>
            </article>
            <article className="reports-summary-card">
                <span className="metric-label">Deals</span>
                <div className="reports-summary-value">{formatNumber(summary.dealsOpen)}</div>
                <div className="reports-summary-sub">
                    <div><span>Open pipeline</span><strong>{formatNumber(summary.dealsOpen)}</strong></div>
                    <div><span>Won (all time)</span><strong>{formatNumber(summary.dealsWonTotal)}</strong></div>
                </div>
            </article>
            <article className="reports-summary-card">
                <span className="metric-label">Won revenue (period)</span>
                <div className="reports-summary-sub" style={{ marginTop: 8 }}>
                    {revenueRows.length > 0 ? revenueRows.map((row) => (
                        <div key={row.currency}>
                            <span>{row.currency} ({formatNumber(row.count)})</span>
                            <strong>{formatMoney(row.amount, row.currency)}</strong>
                        </div>
                    )) : <div><span>No won revenue in period</span><strong>—</strong></div>}
                </div>
            </article>
            <article className="reports-summary-card">
                <span className="metric-label">Tasks</span>
                <div className="reports-summary-value">{formatNumber(summary.tasksPending)}</div>
                <div className="reports-summary-sub">
                    <div><span>Pending</span><strong>{formatNumber(summary.tasksPending)}</strong></div>
                    <div><span>Completed in period</span><strong>{formatNumber(summary.tasksCompletedInPeriod)}</strong></div>
                    <div><span>Overdue</span><strong>{formatNumber(summary.tasksOverdue)}</strong></div>
                </div>
            </article>
            <article className="reports-summary-card">
                <span className="metric-label">Workspace</span>
                <div className="reports-summary-value">{formatNumber(summary.contactsTotal)}</div>
                <div className="reports-summary-sub">
                    <div><span>Contacts</span><strong>{formatNumber(summary.contactsTotal)}</strong></div>
                    <div><span>Companies</span><strong>{formatNumber(summary.companiesTotal)}</strong></div>
                    <div><span>Upcoming activities</span><strong>{formatNumber(summary.activitiesUpcoming)}</strong></div>
                </div>
            </article>
        </section>
    );
}
