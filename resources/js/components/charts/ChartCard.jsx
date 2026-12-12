export default function ChartCard({
    title,
    subtitle,
    hasData = true,
    emptyTitle = 'No data yet',
    emptyText = 'Nothing matches the selected filters.',
    emptyClassName = 'reports-empty',
    children,
}) {
    return (
        <section className="reports-card chart-card" aria-label={title}>
            <h3>{title}</h3>
            {subtitle && <p className="reports-card-sub">{subtitle}</p>}
            {hasData ? children : (
                <div className={emptyClassName}>
                    <strong>{emptyTitle}</strong>
                    {emptyText}
                </div>
            )}
        </section>
    );
}
