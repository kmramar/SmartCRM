import {
    Area,
    AreaChart,
    CartesianGrid,
    Legend,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import ChartCard from './ChartCard';
import '../../../css/charts.css';
import ChartTooltip from './ChartTooltip';
import { chartColor, formatAxisNumber, hasPositiveValues, makeValueFormatter } from './chartTheme';

function EmptyState({ emptyTitle, emptyText, emptyClassName }) {
    return (
        <div className={emptyClassName}>
            <strong>{emptyTitle}</strong>
            {emptyText}
        </div>
    );
}

export default function TrendChart({
    trend,
    title,
    subtitle = 'Grouped by the selected period in your organization timezone.',
    valueType = 'number',
    currency = null,
    bare = false,
    height = 280,
    emptyTitle = 'No trend data yet',
    emptyText = 'Nothing was recorded in the selected period.',
    emptyClassName = 'reports-empty',
}) {
    const labels = trend?.labels ?? [];
    const series = trend?.series ?? [];
    const data = labels.map((label, index) => {
        const row = { label: label.label };

        series.forEach((item) => {
            row[item.key] = Number(item.data?.[index] ?? 0);
        });

        return row;
    });
    const seriesKeys = series.map((item) => item.key);
    const hasData = labels.length > 0 && hasPositiveValues(data, seriesKeys);
    const formatter = makeValueFormatter(valueType, currency);

    const chart = (
        <div className="analytics-chart" role="img" aria-label={title ?? 'Trend chart'} style={{ height }}>
            <ResponsiveContainer width="100%" height="100%">
                <AreaChart data={data} margin={{ top: 8, right: 12, bottom: 0, left: 4 }}>
                    <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#e3e8f2" />
                    <XAxis
                        dataKey="label"
                        tickLine={false}
                        axisLine={{ stroke: '#d7deeb' }}
                        tick={{ fontSize: 11, fill: '#66738c' }}
                        interval="preserveStartEnd"
                        minTickGap={24}
                    />
                    <YAxis
                        tickLine={false}
                        axisLine={false}
                        tick={{ fontSize: 11, fill: '#66738c' }}
                        tickFormatter={formatAxisNumber}
                        width={52}
                    />
                    <Tooltip content={<ChartTooltip formatter={formatter} />} cursor={{ stroke: '#3d5af1', strokeOpacity: 0.35 }} />
                    {series.length > 1 && <Legend wrapperStyle={{ fontSize: 12 }} />}
                    {series.map((item, index) => {
                        const color = chartColor(index);

                        return (
                            <Area
                                key={item.key}
                                type="monotone"
                                dataKey={item.key}
                                name={item.label}
                                stroke={color}
                                strokeWidth={2}
                                fill={color}
                                fillOpacity={series.length > 1 ? 0.12 : 0.18}
                                activeDot={{ r: 4 }}
                                dot={false}
                            />
                        );
                    })}
                </AreaChart>
            </ResponsiveContainer>
        </div>
    );

    if (bare) {
        return hasData ? chart : (
            <EmptyState emptyTitle={emptyTitle} emptyText={emptyText} emptyClassName={emptyClassName} />
        );
    }

    return (
        <ChartCard
            title={title ?? 'Trend'}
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
