import Icon from '../dashboard/Icon';
import {
    activityStatus,
    formatActivityDate,
    formatActivityTime,
    initials,
    recordKey,
} from './activityOptions';

function statusClass(status) {
    return String(status ?? '').toLowerCase().replace(/\s+/g, '-');
}

export default function MyTasksList({ tasks, onView, onComplete, onReopen }) {
    const companyNames = new Map((tasks.companies ?? []).map((company) => [String(company.id), company.name]));
    const dealNames = new Map((tasks.deals ?? []).map((deal) => [String(deal.id), deal.title]));
    const activities = tasks.items ?? [];

    return (
        <section className="my-tasks-panel" aria-label="My tasks">
            <header className="my-tasks-header">
                <div>
                    <span className="activities-section-kicker">ASSIGNED TO YOU</span>
                    <h2>My tasks</h2>
                    <p>Tasks assigned to you</p>
                </div>
                <span className="my-tasks-total">{activities.length} {activities.length === 1 ? 'task' : 'tasks'}</span>
            </header>

            {activities.length > 0 ? (
                <div className="my-tasks-list">
                    {activities.map((activity) => {
                        const status = activityStatus(activity);
                        const isCompleted = status === 'Completed';
                        const isCancelled = status === 'Cancelled';
                        const priority = activity.priority ?? 'Medium';
                        return (
                            <article className={`my-task-row${isCompleted ? ' is-completed' : ''}`} key={recordKey(activity)}>
                                <span className={`my-task-owner my-task-owner-${priority.toLowerCase()}`}>
                                    {initials(activity.owner)}
                                </span>
                                <div className="my-task-main">
                                    <button type="button" className="my-task-title" onClick={() => onView(activity)}>
                                        {activity.title}
                                    </button>
                                    <div className="my-task-related">
                                        <span>{activity.companyName ?? companyNames.get(String(activity.companyId)) ?? 'No company'}</span>
                                        <i />
                                        <span>{activity.dealName ?? dealNames.get(String(activity.dealId)) ?? 'No related deal'}</span>
                                    </div>
                                </div>
                                <div className={`my-task-due${status === 'Overdue' ? ' is-overdue' : ''}`}>
                                    <Icon name="calendar" size={14} />
                                    <span>{formatActivityDate(activity.dueDate, { month: 'short', day: 'numeric' })}</span>
                                    <small>{formatActivityTime(activity.dueTime)}</small>
                                </div>
                                <span className={`activities-priority activities-priority-${priority.toLowerCase()}`}>
                                    <i />
                                    {priority}
                                </span>
                                <span className={`activities-status activities-status-${statusClass(status)}`}>
                                    <i />
                                    {status}
                                </span>
                                {isCompleted ? (
                                    <button
                                        type="button"
                                        className="my-task-complete is-completed"
                                        onClick={() => onReopen?.(activity)}
                                        aria-label={`Reopen ${activity.title}`}
                                    >
                                        <Icon name="checkSquare" size={15} />
                                        Reopen
                                    </button>
                                ) : isCancelled ? null : (
                                    <button
                                        type="button"
                                        className="my-task-complete"
                                        onClick={() => onComplete?.(activity)}
                                        aria-label={`Mark ${activity.title} complete`}
                                    >
                                        <Icon name="checkSquare" size={15} />
                                        Mark complete
                                    </button>
                                )}
                            </article>
                        );
                    })}
                </div>
            ) : (
                <div className="activities-empty-large">
                    <span className="activities-empty-icon"><Icon name="checkSquare" size={22} /></span>
                    <strong>You’re all caught up</strong>
                    <p>No tasks are currently assigned to you.</p>
                </div>
            )}
        </section>
    );
}
