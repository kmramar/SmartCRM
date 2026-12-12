import { formatMoney, formatNumber } from '../reports/reportFormat';

export const CHART_COLORS = [
    '#3d5af1',
    '#37a679',
    '#8a70d8',
    '#df9a37',
    '#e56aa0',
    '#3ba7c4',
    '#66738c',
    '#b42318',
];

export function chartColor(index) {
    return CHART_COLORS[Math.abs(index) % CHART_COLORS.length];
}

export function formatAxisNumber(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return '';
    }

    return new Intl.NumberFormat(undefined, {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(Number(value));
}

export function makeValueFormatter(valueType, currency = null) {
    return (value, seriesKey) => {
        if (valueType === 'money') {
            const code = currency ?? (typeof seriesKey === 'string' && /^[A-Z]{3}$/.test(seriesKey) ? seriesKey : null);

            return formatMoney(value, code);
        }

        return formatNumber(value);
    };
}

export function hasPositiveValues(data, seriesKeys) {
    if (!Array.isArray(data) || data.length === 0) {
        return false;
    }

    const keys = seriesKeys && seriesKeys.length > 0 ? seriesKeys : ['value'];

    return data.some((row) => keys.some((key) => Number(row?.[key] ?? 0) > 0));
}

export function breakdownToBars(rows, labelKey, valueKey = 'count') {
    return (rows ?? []).map((row) => ({
        label: row[labelKey] ?? '—',
        value: Number(row[valueKey] ?? 0),
    }));
}
