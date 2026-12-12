import Icon from './Icon';
import DonutChart from '../charts/DonutChart';

const STATUS_ROWS = [
    { key: 'pending', label: 'Pending', fill: '#df9a37' },
    { key: 'inProgress', label: 'In Progress', fill: '#3d5af1' },
    { key: 'completed', label: 'Completed', fill: '#37a679' },
    { key: 'cancelled', label: 'Cancelled', fill: '#66738c' },
];

export default function TaskOverview({ taskOverview = {} }) {
    const data = STATUS_ROWS.map((row) => ({
        label: row.label,
        value: Number(taskOverview[row.key] ?? 0),
        fill: row.fill,
    }));

    return (
        <section className="surface-card dashboard-panel-card" aria-labelledby="task-overview-heading">
            <div className="section-heading">
                <div>
                    <div className="eyebrow">WORKLOAD</div>
                    <h2 id="task-overview-heading">Task overview</h2>
                    <p>All tasks in your workspace by current status.</p>
                </div>
                <a className="text-link" href="/tasks">View all <Icon name="arrowUpRight" size={14} /></a>
            </div>
            <DonutChart
                bare
                data={data}
                height={210}
                totalLabel="Tasks"
                emptyTitle="No tasks yet"
                emptyText="Task status distribution will appear once tasks are created."
                emptyClassName="dashboard-empty"
            />
        </section>
    );
}
