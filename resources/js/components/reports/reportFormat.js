export const REPORT_TABS = [
    { key: 'pipeline', label: 'Sales Pipeline' },
    { key: 'revenue', label: 'Revenue' },
    { key: 'forecast', label: 'Forecast' },
    { key: 'leads', label: 'Leads' },
    { key: 'contacts', label: 'Contacts & Companies' },
    { key: 'team', label: 'Team Performance' },
    { key: 'tasks', label: 'Tasks' },
    { key: 'activities', label: 'Activities' },
];

export const PRESET_OPTIONS = [
    { value: 'today', label: 'Today' },
    { value: 'last7', label: 'Last 7 days' },
    { value: 'last30', label: 'Last 30 days' },
    { value: 'this_month', label: 'This month' },
    { value: 'this_quarter', label: 'This quarter' },
    { value: 'this_year', label: 'This year' },
    { value: 'all', label: 'All time' },
    { value: 'custom', label: 'Custom range' },
];

export function formatNumber(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return '—';
    }

    return new Intl.NumberFormat(undefined, { maximumFractionDigits: 0 }).format(Number(value));
}

export function formatMoney(amount, currency) {
    if (amount === null || amount === undefined || Number.isNaN(Number(amount))) {
        return '—';
    }

    const code = typeof currency === 'string' && /^[A-Z]{3}$/.test(currency) ? currency : null;

    try {
        return new Intl.NumberFormat(undefined, {
            style: code ? 'currency' : 'decimal',
            currency: code ?? undefined,
            maximumFractionDigits: 2,
            ...(code ? {} : { minimumFractionDigits: 2 }),
        }).format(Number(amount));
    } catch {
        return `${Number(amount).toLocaleString(undefined, { maximumFractionDigits: 2 })}${code ? ` ${code}` : ''}`;
    }
}

export function formatPercent(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return '—';
    }

    return `${Number(value).toLocaleString(undefined, { maximumFractionDigits: 1 })}%`;
}

export function formatCompact(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return '—';
    }

    return new Intl.NumberFormat(undefined, {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(Number(value));
}

export function formatDate(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}/.test(value)) {
        return '—';
    }

    const date = new Date(`${value.slice(0, 10)}T00:00:00`);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', year: 'numeric' }).format(date);
}

export function formatDateTime(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}/.test(value)) {
        return '—';
    }

    const date = new Date(value.replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }).format(date);
}

export function humanize(value) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    const text = String(value).replace(/_/g, ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
}

export function flattenAmounts(rows, { withStage = false } = {}) {
    const flattened = [];

    (rows ?? []).forEach((row) => {
        if ((row.amountsByCurrency ?? []).length === 0) {
            flattened.push({
                ...row,
                currency: '—',
                amount: 0,
                count: row.count ?? 0,
            });
            return;
        }

        (row.amountsByCurrency ?? []).forEach((amount) => {
            flattened.push({
                ...row,
                currency: amount.currency,
                amount: amount.amount,
                count: amount.count ?? row.count ?? 0,
            });
        });
    });

    void withStage;
    return flattened;
}
