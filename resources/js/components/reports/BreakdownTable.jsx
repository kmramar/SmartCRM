import { formatMoney, formatNumber, formatPercent } from './reportFormat';

function cellValue(column, row) {
    if (column.type === 'money') {
        return formatMoney(row[column.key], row.currency ?? column.currency);
    }
    if (column.type === 'percent') {
        return formatPercent(row[column.key]);
    }
    if (column.type === 'number') {
        return formatNumber(row[column.key]);
    }
    if (column.type === 'badge') {
        return <span className="reports-badge">{column.format ? column.format(row[column.key]) : row[column.key]}</span>;
    }

    const value = column.key ? row[column.key] : column.render?.(row);
    const formatted = column.format ? column.format(value, row) : (Array.isArray(value) ? value.join(', ') : value);

    return formatted === null || formatted === undefined || formatted === '' ? '—' : formatted;
}

export default function BreakdownTable({ title, subtitle, columns, rows = [], emptyTitle = 'No data yet', emptyText = 'Nothing matches the selected filters.' }) {
    return (
        <section className="reports-card" aria-label={title}>
            <h3>{title}</h3>
            {subtitle && <p className="reports-card-sub">{subtitle}</p>}
            {rows.length > 0 ? (
                <div className="reports-table-wrap">
                    <table className="table reports-table">
                        <thead>
                            <tr>
                                {columns.map((column) => (
                                    <th key={column.key ?? column.label} scope="col" className={column.align === 'right' ? 'num' : undefined}>
                                        {column.label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row, index) => (
                                <tr key={row.id ?? `${row.label ?? row.name ?? 'row'}-${row.currency ?? ''}-${index}`}>
                                    {columns.map((column) => (
                                        <td key={column.key ?? column.label} className={column.align === 'right' ? 'num' : undefined}>
                                            {cellValue(column, row)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <div className="reports-empty">
                    <strong>{emptyTitle}</strong>
                    {emptyText}
                </div>
            )}
        </section>
    );
}
