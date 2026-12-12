import Icon from '../dashboard/Icon';
import DealCard from './DealCard';
import { formatCurrency } from './dealOptions';

const stageTones = {
    New: 'blue',
    Qualified: 'violet',
    Proposal: 'amber',
    Negotiation: 'orange',
    Won: 'green',
    Lost: 'slate',
};

export default function DealStageColumn({
    stage,
    deals,
    companies,
    contacts,
    hasFilters,
    isDropTarget,
    onView,
    onEdit,
    onDragStart,
    onDragEnd,
    onDragOver,
    onDragLeave,
    onDrop,
}) {
    const companyNames = new Map(companies.map((company) => [String(company.id), company.name]));
    const contactNames = new Map(contacts.map((contact) => [String(contact.id), contact.name]));
    const stageValue = deals.reduce((total, deal) => total + deal.value, 0);
    const stageCurrency = deals.find((deal) => deal.currency)?.currency;

    return (
        <section
            className={`deals-stage-column${isDropTarget ? ' is-drop-target' : ''}`}
            aria-label={`${stage} stage`}
            onDragOver={(event) => onDragOver(event, stage)}
            onDragLeave={onDragLeave}
            onDrop={(event) => onDrop(event, stage)}
        >
            <header className="deals-stage-header">
                <span className={`deals-stage-dot deals-stage-dot-${stageTones[stage]}`} />
                <h2>{stage}</h2>
                <span className="deals-stage-count">{deals.length}</span>
                <strong className="deals-stage-value">{formatCurrency(stageValue, stageCurrency)}</strong>
            </header>
            <div className="deals-stage-cards">
                {deals.length > 0 ? deals.map((deal) => (
                    <DealCard
                        key={deal.id}
                        deal={deal}
                        companyName={companyNames.get(String(deal.companyId)) ?? 'Unknown company'}
                        contactName={contactNames.get(String(deal.contactId)) ?? 'Unassigned'}
                        onView={onView}
                        onEdit={onEdit}
                        onDragStart={onDragStart}
                        onDragEnd={onDragEnd}
                    />
                )) : (
                    <div className="deals-stage-empty">
                        <span>{hasFilters ? 'No matching deals' : 'Drop a deal here'}</span>
                    </div>
                )}
            </div>
        </section>
    );
}
