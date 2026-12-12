import { REPORT_TABS } from './reportFormat';

export default function ReportTabs({ activeReport, onChange }) {
    return (
        <div className="reports-tabs" role="tablist" aria-label="Report categories">
            {REPORT_TABS.map((tab) => (
                <button
                    key={tab.key}
                    type="button"
                    role="tab"
                    id={`reports-tab-${tab.key}`}
                    aria-selected={activeReport === tab.key}
                    className={activeReport === tab.key ? 'active' : ''}
                    onClick={() => onChange(tab.key)}
                >
                    {tab.label}
                </button>
            ))}
        </div>
    );
}
