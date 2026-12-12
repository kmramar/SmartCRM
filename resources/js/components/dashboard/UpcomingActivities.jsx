import Icon from './Icon';
import { formatDateTime, humanize } from '../reports/reportFormat';

const typeIcons = {
    call: 'leads',
    meeting: 'calendar',
    email: 'contacts',
    note: 'chart',
};

const tones = ['violet', 'blue', 'green', 'amber'];

export default function UpcomingActivities({ activities = [] }) {
    return (
        <section className="surface-card activity-card" aria-labelledby="upcoming-heading">
            <div className="section-heading activity-heading">
                <div>
                    <div className="eyebrow">NEXT UP</div>
                    <h2 id="upcoming-heading">Upcoming activities</h2>
                </div>
                <a className="text-link" href="/activities">View all <Icon name="arrowUpRight" size={14} /></a>
            </div>
            {activities.length === 0 ? (
                <div className="dashboard-empty">
                    <strong>Nothing scheduled</strong>
                    <span>Upcoming scheduled activities will appear here.</span>
                </div>
            ) : (
                <div className="activity-list">
                    {activities.map((activity, index) => (
                        <article className="activity-item" key={activity.id}>
                            <span className={`activity-icon activity-${tones[index % tones.length]}`}>
                                <Icon name={typeIcons[activity.type] ?? 'activity'} size={16} />
                            </span>
                            <div className="activity-copy">
                                <strong>{activity.title}</strong>
                                <span>{[humanize(activity.type), activity.companyName].filter(Boolean).join(' · ')}</span>
                                <small>{activity.ownerName} <i /> {formatDateTime(`${activity.scheduledDate}T${activity.scheduledTime ?? '00:00'}`)}</small>
                            </div>
                        </article>
                    ))}
                </div>
            )}
        </section>
    );
}
