import Icon from './Icon';
import TrendChart from '../charts/TrendChart';
import { formatMoney } from '../reports/reportFormat';

export default function SalesOverview({ trend, periodLabel }) {
    const series = trend?.series ?? [];
    const hasData = series.some((item) => (item.data ?? []).some((value) => Number(value) > 0));

    return (
        <section className="surface-card sales-card" aria-labelledby="sales-heading">
            <div className="section-heading sales-heading">
                <div>
                    <div className="eyebrow">PERFORMANCE</div>
                    <h2 id="sales-heading">Revenue trend</h2>
                    <p>Won revenue over time{periodLabel ? ` · ${periodLabel}` : ''}. Amounts are separated by currency.</p>
                </div>
            </div>

            {hasData && series.map((item) => {
                const total = (item.data ?? []).reduce((sum, value) => sum + Number(value || 0), 0);

                return (
                    <div key={item.key} className="sales-summary" style={{ marginBottom: 4 }}>
                        <div>
                            <span className="sales-summary-label">Won revenue · {item.label}</span>
                            <div className="sales-total">{formatMoney(total, item.key)}</div>
                        </div>
                    </div>
                );
            })}

            <TrendChart
                trend={trend}
                valueType="money"
                bare
                height={salesChartHeight(series)}
                emptyTitle="No won revenue yet"
                emptyText="Revenue will appear here once deals are marked as won."
                emptyClassName="dashboard-empty"
            />

            <div className="sales-card-footer">
                <span><Icon name="chart" size={15} /> Detailed breakdowns live in Reports</span>
                <a href="/reports?report=revenue">View revenue report <Icon name="arrowUpRight" size={14} /></a>
            </div>
        </section>
    );
}

function salesChartHeight(series) {
    return series.length > 1 ? 240 : 260;
}
