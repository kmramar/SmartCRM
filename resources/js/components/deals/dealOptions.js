export const DEAL_STAGES = ['New', 'Qualified', 'Proposal', 'Negotiation', 'Won', 'Lost'];

export const DEAL_OWNERS = ['Jordan Miller', 'Sofia Kim', 'Avery Ross'];

export const DEAL_PRIORITIES = ['High', 'Medium', 'Low'];

export const STAGE_WEIGHTS = {
    New: 0.1,
    Qualified: 0.25,
    Proposal: 0.5,
    Negotiation: 0.75,
    Won: 1,
    Lost: 0,
};

export function formatCurrency(value, currency = 'USD') {
    try {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: String(currency || 'USD'),
            maximumFractionDigits: 0,
        }).format(value);
    } catch {
        return `${currency || 'USD'} ${Number(value || 0).toLocaleString('en-US')}`;
    }
}

export function formatDealDate(value) {
    if (typeof value !== 'string' || value.trim() === '') {
        return '—';
    }

    const match = /^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}):(\d{2})(?:\.\d{1,6})?(Z|[+-](?:0\d|1[0-4]):[0-5]\d)?)?$/.exec(value);
    if (!match) {
        return '—';
    }

    const [, yearValue, monthValue, dayValue, hourValue, minuteValue, secondValue, offset] = match;
    const year = Number(yearValue);
    const month = Number(monthValue);
    const day = Number(dayValue);
    const daysInMonth = [
        31,
        year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0) ? 29 : 28,
        31,
        30,
        31,
        30,
        31,
        31,
        30,
        31,
        30,
        31,
    ];

    if (
        year < 1
        || month < 1
        || month > 12
        || day < 1
        || day > daysInMonth[month - 1]
        || (hourValue !== undefined && Number(hourValue) > 23)
        || (minuteValue !== undefined && Number(minuteValue) > 59)
        || (secondValue !== undefined && Number(secondValue) > 59)
        || (offset?.startsWith('+14:') && offset !== '+14:00')
        || (offset?.startsWith('-14:') && offset !== '-14:00')
    ) {
        return '—';
    }

    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    return `${months[month - 1]} ${day}, ${year}`;
}

export function todayDate() {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${now.getFullYear()}-${month}-${day}`;
}
