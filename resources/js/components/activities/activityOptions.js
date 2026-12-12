export const ACTIVITY_TYPES = ['Call', 'Meeting', 'Email', 'Note'];

export const TASK_TYPES = ['Task', 'Follow-up'];

export const ACTIVITY_STATUSES = ['Scheduled', 'Completed', 'Cancelled'];

export const TASK_STATUSES = ['Pending', 'In Progress', 'Completed', 'Cancelled'];

export const ACTIVITY_FILTER_STATUSES = [
    'Scheduled',
    'Completed',
    'Cancelled',
    'Pending',
    'In Progress',
    'Overdue',
];

export const ACTIVITY_PRIORITIES = ['Urgent', 'High', 'Medium', 'Low'];

export const ALL_RECORD_TYPES = [...TASK_TYPES, ...ACTIVITY_TYPES];

export function recordKey(record) {
    return `${record?.recordKind ?? 'record'}-${record?.id ?? 'unknown'}`;
}

export function todayDate(now = new Date()) {
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${now.getFullYear()}-${month}-${day}`;
}

export function activityStatus(activity, now = new Date()) {
    if (activity.recordKind === 'task' && !['Completed', 'Cancelled'].includes(activity.status)) {
        const today = todayDate(now);
        const currentTime = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
        if (typeof activity.dueDate === 'string'
            && /^\d{4}-\d{2}-\d{2}$/.test(activity.dueDate)
            && (activity.dueDate < today || (activity.dueDate === today && activity.dueTime && activity.dueTime < currentTime))) {
            return 'Overdue';
        }
    }

    return activity.status;
}

export function formatActivityDate(value, options = { month: 'short', day: 'numeric', year: 'numeric' }) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return 'Not set';
    }

    const [year, month, day] = value.split('-').map(Number);
    const date = new Date(year, month - 1, day);
    if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) {
        return 'Not set';
    }

    return new Intl.DateTimeFormat('en-US', options).format(date);
}

export function formatActivityTime(value) {
    if (typeof value !== 'string' || !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(value)) {
        return 'Not set';
    }

    const [hours, minutes] = value.split(':').map(Number);
    return new Intl.DateTimeFormat('en-US', {
        hour: 'numeric',
        minute: '2-digit',
    }).format(new Date(2026, 0, 1, hours, minutes));
}

export function initials(value) {
    return String(value ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase();
}
