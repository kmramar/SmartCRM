import { router } from '@inertiajs/react';
import Icon from './Icon';
import { formatDateTime, humanize } from '../reports/reportFormat';

export default function MyTasksPanel({ tasks = [] }) {
    function complete(task) {
        router.patch(`/tasks/${task.id}/complete`, {}, { preserveScroll: true });
    }

    return (
        <section className="surface-card" aria-labelledby="my-tasks-heading">
            <div className="section-heading">
                <div>
                    <div className="eyebrow">ASSIGNED TO YOU</div>
                    <h2 id="my-tasks-heading">My tasks</h2>
                    <p>Your open tasks, soonest due first.</p>
                </div>
                <a className="text-link" href="/tasks">View all <Icon name="arrowUpRight" size={14} /></a>
            </div>
            {tasks.length === 0 ? (
                <div className="dashboard-empty">
                    <strong>You’re all caught up</strong>
                    <span>No open tasks are assigned to you.</span>
                </div>
            ) : (
                <div className="dashboard-task-list">
                    {tasks.map((task) => (
                        <div className="dashboard-task-row" key={task.id}>
                            <div className="dashboard-task-main">
                                <strong>{task.title}</strong>
                                <span>
                                    {formatDateTime(task.dueDate && task.dueTime ? `${task.dueDate}T${task.dueTime}` : task.dueDate)}
                                    {task.overdue ? ' · Overdue' : ''}
                                </span>
                            </div>
                            <span className="reports-badge">{humanize(task.priority)}</span>
                            <span className="reports-badge">{humanize(task.status)}</span>
                            <button
                                type="button"
                                className="dashboard-task-complete"
                                onClick={() => complete(task)}
                                aria-label={`Mark ${task.title} complete`}
                            >
                                <Icon name="checkSquare" size={15} />
                                Complete
                            </button>
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}
