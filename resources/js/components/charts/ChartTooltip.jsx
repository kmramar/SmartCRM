export default function ChartTooltip({ active, payload, label, formatter }) {
    if (!active || !payload || payload.length === 0) {
        return null;
    }

    return (
        <div className="analytics-chart-tooltip">
            {label !== undefined && label !== null && label !== '' && (
                <div className="analytics-chart-tooltip-title">{label}</div>
            )}
            {payload.map((entry) => (
                <div key={`${entry.dataKey}-${entry.name}`} className="analytics-chart-tooltip-row">
                    <span
                        className="analytics-chart-tooltip-dot"
                        style={{ background: entry.color || entry.payload?.fill || '#3d5af1' }}
                    />
                    <span className="analytics-chart-tooltip-name">{entry.name}</span>
                    <strong>{formatter ? formatter(entry.value, entry.dataKey, entry) : entry.value}</strong>
                </div>
            ))}
        </div>
    );
}
