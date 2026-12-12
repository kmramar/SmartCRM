import { useMemo, useState } from 'react';
import Icon from '../dashboard/Icon';
import {
    activityStatus,
    formatActivityDate,
    formatActivityTime,
    recordKey,
    todayDate,
} from './activityOptions';

const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

function dateKey(year, month, day) {
    return `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function getMonthStart(date) {
    return new Date(date.getFullYear(), date.getMonth(), 1);
}

function statusClass(status) {
    return status.toLowerCase().replace(/\s+/g, '-');
}

export default function ActivityCalendar({ activities, onView }) {
    const [month, setMonth] = useState(() => getMonthStart(new Date()));
    const [selectedDate, setSelectedDate] = useState(todayDate());
    const year = month.getFullYear();
    const monthIndex = month.getMonth();
    const datedActivities = activities.filter(
        (activity) => typeof activity.dueDate === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(activity.dueDate),
    );
    const monthActivities = datedActivities.filter((activity) => activity.dueDate.startsWith(`${year}-${String(monthIndex + 1).padStart(2, '0')}`));
    const selectedActivities = datedActivities.filter((activity) => activity.dueDate === selectedDate);

    const calendarCells = useMemo(() => {
        const offset = (new Date(year, monthIndex, 1).getDay() + 6) % 7;
        const dayCount = new Date(year, monthIndex + 1, 0).getDate();
        const cellCount = Math.ceil((offset + dayCount) / 7) * 7;
        return Array.from({ length: cellCount }, (_, index) => {
            const day = index - offset + 1;
            return day < 1 || day > dayCount ? null : day;
        });
    }, [monthIndex, year]);

    function changeMonth(amount) {
        const nextMonth = new Date(year, monthIndex + amount, 1);
        setMonth(nextMonth);
        setSelectedDate(dateKey(nextMonth.getFullYear(), nextMonth.getMonth(), 1));
    }

    const monthLabel = new Intl.DateTimeFormat('en-US', { month: 'long', year: 'numeric' }).format(month);

    return (
        <section className="activity-calendar-layout" aria-label="Activity calendar">
            <div className="activity-calendar-card">
                <header className="activity-calendar-header">
                    <div>
                        <span className="activities-section-kicker">SCHEDULE</span>
                        <h2>{monthLabel}</h2>
                    </div>
                    <div className="activity-calendar-nav">
                        <button type="button" onClick={() => changeMonth(-1)} aria-label="Previous month">
                            <Icon name="chevronDown" size={16} className="activity-calendar-previous" />
                        </button>
                        <button type="button" onClick={() => {
                            const now = new Date();
                            const today = todayDate();
                            setMonth(getMonthStart(now));
                            setSelectedDate(today);
                        }}>Today</button>
                        <button type="button" onClick={() => changeMonth(1)} aria-label="Next month">
                            <Icon name="chevronDown" size={16} className="activity-calendar-next" />
                        </button>
                    </div>
                </header>

                <div className="activity-calendar-scroll">
                    <div className="activity-calendar-grid" role="grid" aria-label={monthLabel}>
                        {weekdays.map((weekday) => (
                            <div className="activity-calendar-weekday" role="columnheader" key={weekday}>{weekday}</div>
                        ))}
                        {calendarCells.map((day, index) => {
                            if (!day) {
                                return <div className="activity-calendar-cell is-outside" role="gridcell" key={`empty-${index}`} />;
                            }

                            const key = dateKey(year, monthIndex, day);
                            const dayActivities = monthActivities.filter((activity) => activity.dueDate === key);
                            const isToday = key === todayDate();
                            const isSelected = key === selectedDate;
                            return (
                                <div
                                    className={`activity-calendar-cell${isToday ? ' is-today' : ''}${isSelected ? ' is-selected' : ''}`}
                                    role="gridcell"
                                    key={key}
                                >
                                    <button
                                        type="button"
                                        className="activity-calendar-day"
                                        onClick={() => setSelectedDate(key)}
                                        aria-label={`${formatActivityDate(key, { month: 'long', day: 'numeric', year: 'numeric' })}, ${dayActivities.length} activities`}
                                        aria-pressed={isSelected}
                                    >
                                        {day}
                                    </button>
                                    <div className="activity-calendar-events">
                                        {dayActivities.slice(0, 2).map((activity) => (
                                            <button
                                                type="button"
                                                className={`activity-calendar-event activity-calendar-event-${activity.type.toLowerCase().replace(/[^a-z]+/g, '-')}`}
                                                key={recordKey(activity)}
                                                title={`${activity.title} · ${formatActivityTime(activity.dueTime)}`}
                                                onClick={() => onView(activity)}
                                            >
                                                <span>{activity.title}</span>
                                            </button>
                                        ))}
                                        {dayActivities.length > 2 && <span className="activity-calendar-more">+{dayActivities.length - 2} more</span>}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>

            <aside className="activity-date-panel" aria-label={`Activities for ${formatActivityDate(selectedDate)}`}>
                <header className="activity-date-header">
                    <div>
                        <span className="activities-section-kicker">SELECTED DAY</span>
                        <h2>{formatActivityDate(selectedDate, { month: 'long', day: 'numeric' })}</h2>
                    </div>
                    <span className="activity-date-count">{selectedActivities.length}</span>
                </header>
                {selectedActivities.length ? (
                    <div className="activity-date-list">
                        {selectedActivities
                            .slice()
                            .sort((left, right) => String(left.dueTime ?? '').localeCompare(String(right.dueTime ?? '')))
                            .map((activity) => {
                                const status = activityStatus(activity);
                                return (
                                    <article className="activity-date-item" key={recordKey(activity)}>
                                        <span className={`activity-date-marker activity-date-marker-${activity.type.toLowerCase().replace(/[^a-z]+/g, '-')}`} />
                                        <div className="activity-date-copy">
                                            <button type="button" onClick={() => onView(activity)}>{activity.title}</button>
                                            <span>{activity.type} · {formatActivityTime(activity.dueTime)}</span>
                                        </div>
                                        <span className={`activities-status activities-status-${statusClass(status)}`}>
                                            <i />
                                            {status}
                                        </span>
                                    </article>
                                );
                            })}
                    </div>
                ) : (
                    <div className="activity-date-empty">
                        <Icon name="calendar" size={22} />
                        <strong>No activities scheduled</strong>
                        <span>Select another day or create an activity.</span>
                    </div>
                )}
            </aside>
        </section>
    );
}
