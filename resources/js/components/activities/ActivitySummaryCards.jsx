import Icon from '../dashboard/Icon';

const cards = [
    { key: 'total', label: 'Total activities', icon: 'activity', tone: 'blue', note: 'Across all activity types' },
    { key: 'pending', label: 'Pending tasks', icon: 'clock', tone: 'amber', note: 'Still needing attention' },
    { key: 'completed', label: 'Completed tasks', icon: 'checkSquare', tone: 'green', note: 'Tasks marked complete' },
    { key: 'overdue', label: 'Overdue tasks', icon: 'calendar', tone: 'rose', note: 'Past their due date' },
];

export default function ActivitySummaryCards({ totals }) {
    return (
        <section className="activities-summary-grid" aria-label="Activity summary">
            {cards.map((card) => (
                <article className="activities-summary-card" key={card.key}>
                    <div className="activities-summary-top">
                        <span className="activities-summary-label">{card.label}</span>
                        <span className={`activities-summary-icon activities-summary-icon-${card.tone}`}>
                            <Icon name={card.icon} size={18} />
                        </span>
                    </div>
                    <strong className="activities-summary-value">{totals[card.key]}</strong>
                    <span className="activities-summary-note">{card.note}</span>
                </article>
            ))}
        </section>
    );
}
