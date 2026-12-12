import Icon from '../dashboard/Icon';
import { formatCurrency, formatDealDate } from './dealOptions';

function initials(name) {
    return name.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
}

export default function DealCard({ deal, companyName, contactName, onView, onEdit, onDragStart, onDragEnd }) {
    return (
        <article
            className="deal-card"
            draggable
            onDragStart={(event) => onDragStart(event, deal.id)}
            onDragEnd={onDragEnd}
            aria-label={`${deal.title}, ${formatCurrency(deal.value, deal.currency)}, ${deal.stage}`}
        >
            <div className="deal-card-heading">
                <h3>{deal.title}</h3>
                <span className={`deal-priority deal-priority-${deal.priority.toLowerCase()}`}>
                    <i />
                    {deal.priority}
                </span>
            </div>
            <div className="deal-card-company">
                <Icon name="building" size={14} />
                <span>{companyName}</span>
            </div>
            <div className="deal-card-contact">
                <Icon name="contacts" size={14} />
                <span>{contactName}</span>
            </div>
            <div className="deal-card-value-row">
                <strong>{formatCurrency(deal.value, deal.currency)}</strong>
                <span><Icon name="calendar" size={13} />{formatDealDate(deal.closeDate)}</span>
            </div>
            <div className="deal-card-owner-row">
                <span className="deal-owner-avatar">{initials(deal.owner)}</span>
                <span>{deal.owner}</span>
            </div>
            <div className="deal-card-actions">
                <button type="button" onClick={() => onView(deal)} aria-label={`View ${deal.title}`}>
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z" />
                        <circle cx="12" cy="12" r="3" />
                    </svg>
                    View
                </button>
                <button type="button" onClick={() => onEdit(deal)} aria-label={`Edit ${deal.title}`}>
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="m14 5 5 5M4 20l4.2-.8L20 7.4 16.6 4 4.8 15.8 4 20Z" />
                    </svg>
                    Edit
                </button>
            </div>
        </article>
    );
}
