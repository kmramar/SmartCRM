import Icon from '../dashboard/Icon';

const summaryCards = {
    contacts: [
        { key: 'total', label: 'Total contacts', icon: 'contacts', tone: 'blue', note: 'People in your directory' },
        { key: 'active', label: 'Active contacts', icon: 'checkSquare', tone: 'green', note: 'Currently engaged' },
        { key: 'newThisMonth', label: 'New this month', icon: 'sparkles', tone: 'violet', note: 'Recently added' },
        { key: 'linkedCompanies', label: 'Linked companies', icon: 'building', tone: 'amber', note: 'Companies represented' },
    ],
    companies: [
        { key: 'total', label: 'Total companies', icon: 'building', tone: 'blue', note: 'Organizations in CRM' },
        { key: 'active', label: 'Active companies', icon: 'checkSquare', tone: 'green', note: 'Currently engaged' },
        { key: 'contacts', label: 'Contacts', icon: 'contacts', tone: 'violet', note: 'Across all companies' },
        { key: 'newThisMonth', label: 'New this month', icon: 'sparkles', tone: 'amber', note: 'Recently added' },
    ],
};

export default function ContactSummaryCards({ tab, stats }) {
    return (
        <section className="contacts-summary-grid" aria-label={`${tab} summary`}>
            {summaryCards[tab].map((card) => (
                <article className="contacts-summary-card" key={card.key}>
                    <div className="contacts-summary-top">
                        <span className="contacts-summary-label">{card.label}</span>
                        <span className={`contacts-summary-icon contacts-summary-icon-${card.tone}`}>
                            <Icon name={card.icon} size={18} />
                        </span>
                    </div>
                    <strong className="contacts-summary-value">{stats[card.key]}</strong>
                    <span className="contacts-summary-note">{card.note}</span>
                </article>
            ))}
        </section>
    );
}
