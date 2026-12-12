import { PRESET_OPTIONS, humanize } from './reportFormat';

const LEAD_STATUSES = ['new', 'contacted', 'qualified', 'unqualified', 'converted'];
const TASK_STATUSES = ['pending', 'in_progress', 'completed', 'cancelled'];
const TASK_PRIORITIES = ['low', 'medium', 'high', 'urgent'];
const ACTIVITY_TYPES = ['call', 'meeting', 'email', 'note'];
const ACTIVITY_STATUSES = ['scheduled', 'completed', 'cancelled'];

export default function ReportFilters({ filters, options, activeReport, errors = {}, onChange, onClear }) {
    const pipelines = options?.pipelines ?? [];
    const selectedPipeline = pipelines.find((pipeline) => String(pipeline.id) === String(filters.pipeline_id));
    const stages = selectedPipeline?.stages ?? [];
    const hasFilters = Object.entries(filters).some(([key, value]) => (
        value !== '' && value !== null && value !== undefined && key !== 'preset'
    ));

    function selectField(label, name, value, children) {
        const isActive = value !== '' && value !== null && value !== undefined;

        return (
            <label className={isActive ? 'filter-active' : undefined}>
                {label}
                <select name={name} value={value ?? ''} onChange={(event) => onChange(name, event.target.value)}>
                    {children}
                </select>
            </label>
        );
    }

    return (
        <section className="reports-filters" aria-label="Report filters">
            {selectField('Period', 'preset', filters.preset, PRESET_OPTIONS.map((preset) => (
                <option key={preset.value} value={preset.value}>{preset.label}</option>
            )))}
            {filters.preset === 'custom' && (
                <>
                    <label>
                        From
                        <input type="date" name="from" value={filters.from ?? ''} onChange={(event) => onChange('from', event.target.value)} aria-label="From date" />
                    </label>
                    <label>
                        To
                        <input type="date" name="to" value={filters.to ?? ''} onChange={(event) => onChange('to', event.target.value)} aria-label="To date" />
                    </label>
                </>
            )}
            {selectField('Owner', 'owner_membership_id', filters.owner_membership_id, (
                <>
                    <option value="">All owners</option>
                    {(options?.owners ?? []).map((owner) => (
                        <option key={owner.id} value={String(owner.id)}>
                            {owner.name}{owner.status !== 'active' ? ` (${humanize(owner.status)})` : ''}
                        </option>
                    ))}
                </>
            ))}
            {selectField('Team', 'team_id', filters.team_id, (
                <>
                    <option value="">All teams</option>
                    {(options?.teams ?? []).map((team) => (
                        <option key={team.id} value={String(team.id)}>{team.name}</option>
                    ))}
                </>
            ))}
            {['pipeline', 'revenue', 'forecast', 'team'].includes(activeReport) && selectField('Pipeline', 'pipeline_id', filters.pipeline_id, (
                <>
                    <option value="">All pipelines</option>
                    {pipelines.map((pipeline) => (
                        <option key={pipeline.id} value={String(pipeline.id)}>{pipeline.name}</option>
                    ))}
                </>
            ))}
            {['pipeline', 'revenue', 'forecast', 'team'].includes(activeReport) && stages.length > 0 && selectField('Stage', 'stage_id', filters.stage_id, (
                <>
                    <option value="">All stages</option>
                    {stages.map((stage) => (
                        <option key={stage.id} value={String(stage.id)}>{stage.name}</option>
                    ))}
                </>
            ))}
            {['pipeline', 'revenue', 'forecast', 'team'].includes(activeReport) && selectField('Currency', 'currency', filters.currency, (
                <>
                    <option value="">All currencies</option>
                    {(options?.currencies ?? []).map((currency) => (
                        <option key={currency} value={currency}>{currency}</option>
                    ))}
                </>
            ))}
            {activeReport === 'leads' && selectField('Lead status', 'lead_status', filters.lead_status, (
                <>
                    <option value="">All statuses</option>
                    {LEAD_STATUSES.map((status) => <option key={status} value={status}>{humanize(status)}</option>)}
                </>
            ))}
            {activeReport === 'leads' && selectField('Lead source', 'lead_source', filters.lead_source, (
                <>
                    <option value="">All sources</option>
                    {(options?.leadSources ?? []).map((source) => <option key={source} value={source}>{source}</option>)}
                </>
            ))}
            {activeReport === 'tasks' && selectField('Task status', 'task_status', filters.task_status, (
                <>
                    <option value="">All statuses</option>
                    {TASK_STATUSES.map((status) => <option key={status} value={status}>{humanize(status)}</option>)}
                </>
            ))}
            {activeReport === 'tasks' && selectField('Task priority', 'task_priority', filters.task_priority, (
                <>
                    <option value="">All priorities</option>
                    {TASK_PRIORITIES.map((priority) => <option key={priority} value={priority}>{humanize(priority)}</option>)}
                </>
            ))}
            {activeReport === 'activities' && selectField('Activity type', 'activity_type', filters.activity_type, (
                <>
                    <option value="">All types</option>
                    {ACTIVITY_TYPES.map((type) => <option key={type} value={type}>{humanize(type)}</option>)}
                </>
            ))}
            {activeReport === 'activities' && selectField('Activity status', 'activity_status', filters.activity_status, (
                <>
                    <option value="">All statuses</option>
                    {ACTIVITY_STATUSES.map((status) => <option key={status} value={status}>{humanize(status)}</option>)}
                </>
            ))}
            {activeReport === 'contacts' && selectField('Industry', 'industry', filters.industry, (
                <>
                    <option value="">All industries</option>
                    {(options?.industries ?? []).map((industry) => <option key={industry} value={industry}>{industry}</option>)}
                </>
            ))}
            {hasFilters && (
                <button type="button" className="reports-clear-filters" onClick={onClear}>
                    Clear filters
                </button>
            )}
            {(errors.from || errors.to) && (
                <p className="reports-filter-error" role="alert">{errors.from || errors.to}</p>
            )}
        </section>
    );
}
