import Icon from './Icon';

const actions = [
    { label: 'Add a lead', icon: 'leads', tone: 'blue', href: '/leads' },
    { label: 'Create a deal', icon: 'briefcase', tone: 'violet', href: '/deals' },
    { label: 'Schedule a task', icon: 'calendar', tone: 'green', href: '/tasks' },
];

export default function QuickActions() {
    return (
        <section className="quick-actions" aria-label="Quick actions">
            <span className="quick-actions-label">Quick actions</span>
            {actions.map((action) => (
                <a className="quick-action-button" href={action.href} key={action.label}>
                    <span className={`quick-action-icon quick-${action.tone}`}><Icon name={action.icon} size={16} /></span>
                    {action.label}
                    <Icon name="plus" size={15} className="quick-action-plus" />
                </a>
            ))}
        </section>
    );
}
