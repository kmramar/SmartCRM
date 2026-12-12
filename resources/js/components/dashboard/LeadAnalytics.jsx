import Icon from './Icon';
import CategoryBarChart from '../charts/CategoryBarChart';
import DonutChart from '../charts/DonutChart';
import { humanize } from '../reports/reportFormat';

export default function LeadAnalytics({ leadAnalytics = {}, periodLabel }) {
    const byStatus = (leadAnalytics.byStatus ?? []).map((row) => ({
        label: humanize(row.status),
        value: Number(row.count ?? 0),
    }));
    const bySource = (leadAnalytics.bySource ?? []).map((row) => ({
        label: row.source ?? 'Unknown',
        value: Number(row.count ?? 0),
    }));

    return (
        <section className="surface-card dashboard-panel-card" aria-labelledby="lead-analytics-heading">
            <div className="section-heading">
                <div>
                    <div className="eyebrow">LEAD ANALYTICS</div>
                    <h2 id="lead-analytics-heading">Leads by status &amp; source</h2>
                    <p>Leads created in the selected period{periodLabel ? ` · ${periodLabel}` : ''}.</p>
                </div>
                <a className="text-link" href="/reports?report=leads">View leads report <Icon name="arrowUpRight" size={14} /></a>
            </div>
            <div className="dashboard-lead-analytics-grid">
                <div>
                    <h3 className="dashboard-pipeline-chart-title">By status</h3>
                    <DonutChart
                        bare
                        data={byStatus}
                        height={190}
                        totalLabel="Leads"
                        emptyTitle="No leads in period"
                        emptyText="Lead status distribution will appear once leads are created."
                        emptyClassName="dashboard-empty"
                    />
                </div>
                <div>
                    <h3 className="dashboard-pipeline-chart-title">By source</h3>
                    <CategoryBarChart
                        bare
                        horizontal
                        data={bySource}
                        height={Math.max(150, bySource.length * 32 + 24)}
                        emptyTitle="No leads in period"
                        emptyText="Lead sources will appear once leads are created."
                        emptyClassName="dashboard-empty"
                    />
                </div>
            </div>
        </section>
    );
}
