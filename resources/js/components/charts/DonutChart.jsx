import { Cell, Pie, PieChart, ResponsiveContainer, Tooltip } from 'recharts';
import ChartCard from './ChartCard';
import ChartTooltip from './ChartTooltip';
import { chartColor, formatAxisNumber } from './chartTheme';
import { formatNumber } from '../reports/reportFormat';

function EmptyState({ emptyTitle, emptyText, emptyClassName }) {
    return (
        <div className={emptyClassName}>
            <strong>{emptyTitle}</strong>
            {emptyText}
        </div>
    );
}

export default function DonutChart({
    data = [],
    title,
    subtitle,
    bare = false,
    height = 240,
    totalLabel = 'Total',
    emptyTitle = 'No data yet',
    emptyText = 'Nothing matches the selected filters.',
    emptyClassName = 'reports-empty',
}) {
    const rows = (data ?? []).map((row, index) => ({
        label: row.label ?? '—',
        value: Number(row.value ?? 0),
        fill: row.fill ?? chartColor(index),
    }));
    const total = rows.reduce((sum, row) => sum + row.value, 0);
    const hasData = total > 0;
    const pieData = rows.filter((row) => row.value > 0);

    const chart = (
        <div className="analytics-donut">
            <div className="analytics-donut-chart" role="img" aria-label={title ?? 'Donut chart'} style={{ height }}>
                <ResponsiveContainer width="100%" height="100%">
                    <PieChart>
                        <Tooltip
                            content={(
                                <ChartTooltip
                                    formatter={(value) => formatNumber(value)}
                                />
                            )}
                        />
                        <Pie
                            data={pieData}
                            dataKey="value"
                            nameKey="label"
                            innerRadius="62%"
                            outerRadius="88%"
                            paddingAngle={pieData.length > 1 ? 2 : 0}
                            stroke="#fff"
                            strokeWidth={2}
                        >
                            {pieData.map((row) => (
                                <Cell key={row.label} fill={row.fill} />
                            ))}
                        </Pie>
                    </PieChart>
                </ResponsiveContainer>
                <div className="analytics-donut-center" aria-hidden="true">
                    <span>{totalLabel}</span>
                    <strong>{formatNumber(total)}</strong>
                </div>
            </div>
            <ul className="analytics-chart-legend">
                {rows.map((row) => (
                    <li key={row.label}>
                        <span className="analytics-chart-legend-dot" style={{ background: row.fill }} />
                        <span className="analytics-chart-legend-label">{row.label}</span>
                        <strong>{formatNumber(row.value)}</strong>
                        <span className="analytics-chart-legend-pct">
                            {total > 0 ? `${formatAxisNumber((row.value / total) * 100)}%` : '0%'}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );

    if (bare) {
        return hasData ? chart : (
            <EmptyState emptyTitle={emptyTitle} emptyText={emptyText} emptyClassName={emptyClassName} />
        );
    }

    return (
        <ChartCard
            title={title ?? 'Distribution'}
            subtitle={subtitle}
            hasData={hasData}
            emptyTitle={emptyTitle}
            emptyText={emptyText}
            emptyClassName={emptyClassName}
        >
            {chart}
        </ChartCard>
    );
}
