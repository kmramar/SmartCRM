import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Legend,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import ChartCard from './ChartCard';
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

export default function CategoryBarChart({
    data = [],
    series,
    title,
    subtitle,
    valueType = 'number',
    currency = null,
    stacked = false,
    horizontal = false,
    bare = false,
    height = 260,
    emptyTitle = 'No data yet',
    emptyText = 'Nothing matches the selected filters.',
    emptyClassName = 'reports-empty',
}) {
    const resolvedSeries = series && series.length > 0
        ? series
        : [{ key: 'value', label: 'Value' }];
    const seriesKeys = resolvedSeries.map((item) => item.key);
    const hasData = hasPositiveValues(data, seriesKeys);
    const formatter = makeValueFormatter(valueType, currency);
    const chartHeight = horizontal ? Math.max(height, data.length * 34 + 48) : height;

    const chart = (
        <div className="analytics-chart" role="img" aria-label={title ?? 'Bar chart'} style={{ height: chartHeight }}>
            <ResponsiveContainer width="100%" height="100%">
                <BarChart
                    data={data}
                    layout={horizontal ? 'vertical' : 'horizontal'}
                    margin={horizontal
                        ? { top: 4, right: 16, bottom: 4, left: 8 }
                        : { top: 8, right: 12, bottom: 0, left: 4 }}
                    barCategoryGap="22%"
                >
                    <CartesianGrid strokeDasharray="3 3" horizontal={!horizontal} vertical={horizontal} stroke="#e3e8f2" />
                    {horizontal ? (
                        <>
                            <XAxis
                                type="number"
                                tickLine={false}
                                axisLine={false}
                                tick={{ fontSize: 11, fill: '#66738c' }}
                                tickFormatter={formatAxisNumber}
                            />
                            <YAxis
                                type="category"
                                dataKey="label"
                                tickLine={false}
                                axisLine={{ stroke: '#d7deeb' }}
                                tick={{ fontSize: 11, fill: '#24314d' }}
                                width={132}
                            />
                        </>
                    ) : (
                        <>
                            <XAxis
                                dataKey="label"
                                tickLine={false}
                                axisLine={{ stroke: '#d7deeb' }}
                                tick={{ fontSize: 11, fill: '#66738c' }}
                                interval="preserveStartEnd"
                                minTickGap={12}
                            />
                            <YAxis
                                tickLine={false}
                                axisLine={false}
                                tick={{ fontSize: 11, fill: '#66738c' }}
                                tickFormatter={formatAxisNumber}
                                width={52}
                            />
                        </>
                    )}
                    <Tooltip
                        content={<ChartTooltip formatter={formatter} />}
                        cursor={{ fill: '#3d5af1', fillOpacity: 0.06 }}
                    />
                    {resolvedSeries.length > 1 && <Legend wrapperStyle={{ fontSize: 12 }} />}
                    {resolvedSeries.map((item, index) => (
                        <Bar
                            key={item.key}
                            dataKey={item.key}
                            name={item.label}
                            fill={item.color ?? chartColor(index)}
                            stackId={stacked ? 'stack' : undefined}
                            radius={horizontal ? [0, 4, 4, 0] : [4, 4, 0, 0]}
                            maxBarSize={36}
                        >
                            {resolvedSeries.length === 1 && data.some((row) => row.fill)
                                ? data.map((row) => <Cell key={row.label} fill={row.fill} />)
                                : null}
                        </Bar>
                    ))}
                </BarChart>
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
            title={title ?? 'Breakdown'}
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
