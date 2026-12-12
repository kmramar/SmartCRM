import Icon from '../dashboard/Icon';

const tabs = [
    { id: 'all', label: 'All Activities', icon: 'activity' },
    { id: 'tasks', label: 'My Tasks', icon: 'checkSquare' },
    { id: 'calendar', label: 'Calendar View', icon: 'calendar' },
];

export default function ActivityTabs({ activeTab, onChange, counts }) {
    return (
        <div className="activities-tabs" role="tablist" aria-label="Tasks and activities views">
            {tabs.map((tab) => (
                <button
                    type="button"
                    role="tab"
                    id={`activities-tab-${tab.id}`}
                    aria-selected={activeTab === tab.id}
                    aria-controls="activities-tab-panel"
                    className={`activities-tab${activeTab === tab.id ? ' is-active' : ''}`}
                    key={tab.id}
                    onClick={() => onChange(tab.id)}
                >
                    <Icon name={tab.icon} size={16} />
                    {tab.label}
                    {counts[tab.id] !== undefined && <span>{counts[tab.id]}</span>}
                </button>
            ))}
        </div>
    );
}
