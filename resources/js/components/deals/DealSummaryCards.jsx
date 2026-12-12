import Icon from '../dashboard/Icon';
import { formatCurrency } from './dealOptions';

const cards = [
    { key: 'pipelineValue', label: 'Total pipeline value', icon: 'briefcase', tone: 'blue', note: 'Across open deals' },
    { key: 'weightedForecast', label: 'Weighted forecast', icon: 'chart', tone: 'violet', note: 'Probability-adjusted value' },
    { key: 'wonThisMonth', label: 'Won this month', icon: 'dollar', tone: 'green', note: 'Closed-won revenue' },
    { key: 'openDeals', label: 'Open deals', icon: 'clock', tone: 'amber', note: 'Active opportunities' },
];

export default function DealSummaryCards({ totals }) {
    return (
        <section className="deals-summary-grid" aria-label="Pipeline summary">
            {cards.map((card) => (
                <article className="deals-summary-card" key={card.key}>
                    <div className="deals-summary-top">
                        <span className="deals-summary-label">{card.label}</span>
                        <span className={`deals-summary-icon deals-summary-icon-${card.tone}`}>
                            <Icon name={card.icon} size={18} />
                        </span>
                    </div>
                    <strong className="deals-summary-value">
                        {card.key === 'openDeals' ? totals[card.key] : formatCurrency(totals[card.key])}
                    </strong>
                    <span className="deals-summary-note">{card.note}</span>
                </article>
            ))}
        </section>
    );
}
