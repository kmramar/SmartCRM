import Icon from '../dashboard/Icon';

const cards = [
    { key: 'total', label: 'Total leads', icon: 'leads', tone: 'blue', trend: 'All captured prospects' },
    { key: 'new', label: 'New leads', icon: 'sparkles', tone: 'violet', trend: 'Awaiting first contact' },
    { key: 'contacted', label: 'Contacted', icon: 'activity', tone: 'amber', trend: 'Conversation started' },
    { key: 'qualified', label: 'Qualified', icon: 'checkSquare', tone: 'green', trend: 'Ready for next step' },
];

export default function LeadSummaryCards({ counts }) {
    return (
        <section className="leads-summary-grid" aria-label="Lead summary">
            {cards.map((card) => (
                <article className="leads-summary-card" key={card.key}>
                    <div className="leads-summary-top">
                        <span className="leads-summary-label">{card.label}</span>
                        <span className={`leads-summary-icon leads-summary-icon-${card.tone}`}>
                            <Icon name={card.icon} size={18} />
                        </span>
                    </div>
                    <strong className="leads-summary-value">{counts[card.key]}</strong>
                    <span className="leads-summary-note">{card.trend}</span>
                </article>
            ))}
        </section>
    );
}
