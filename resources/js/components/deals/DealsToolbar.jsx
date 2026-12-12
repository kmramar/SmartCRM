import Icon from '../dashboard/Icon';
export default function DealsToolbar({
    filters,
    resultCount,
    stageOptions = [],
    ownerOptions = [],
    priorityOptions = [],
    onChange,
    onClear,
}) {
    const hasFilters = Object.values(filters).some(Boolean);

    return (
        <section className="deals-toolbar" aria-label="Search and filter deals">
            <label className="deals-search">
                <Icon name="search" size={17} />
                <input
                    type="search"
                    value={filters.search}
                    onChange={(event) => onChange('search', event.target.value)}
                    placeholder="Search deals, companies, or contacts..."
                    aria-label="Search deals"
                />
                {filters.search && (
                    <button
                        type="button"
                        className="deals-search-clear"
                        onClick={() => onChange('search', '')}
                        aria-label="Clear search"
                    >
                        <Icon name="close" size={14} />
                    </button>
                )}
            </label>

            <label className="visually-hidden" htmlFor="deals-stage-filter">Filter by stage</label>
            <select
                id="deals-stage-filter"
                className="form-select deals-filter-select"
                value={filters.stage}
                onChange={(event) => onChange('stage', event.target.value)}
            >
                <option value="">All stages</option>
                {stageOptions.map((stage) => {
                    const id = typeof stage === 'object' ? String(stage.id) : stage;
                    const name = typeof stage === 'object' ? stage.name : stage;
                    return <option value={id} key={id}>{name}</option>;
                })}
            </select>

            <label className="visually-hidden" htmlFor="deals-owner-filter">Filter by owner</label>
            <select
                id="deals-owner-filter"
                className="form-select deals-filter-select"
                value={filters.owner}
                onChange={(event) => onChange('owner', event.target.value)}
            >
                <option value="">All owners</option>
                {ownerOptions.map((owner) => (
                    <option value={String(owner.id)} key={owner.id}>{owner.name}</option>
                ))}
            </select>

            <label className="visually-hidden" htmlFor="deals-priority-filter">Filter by priority</label>
            <select
                id="deals-priority-filter"
                className="form-select deals-filter-select"
                value={filters.priority}
                onChange={(event) => onChange('priority', event.target.value)}
            >
                <option value="">All priorities</option>
                {priorityOptions.map((priority) => (
                    <option value={priority.toLowerCase()} key={priority}>{priority} priority</option>
                ))}
            </select>

            {hasFilters && (
                <button type="button" className="deals-clear-filters" onClick={onClear}>
                    Clear filters
                </button>
            )}
            <span className="deals-result-count">{resultCount} deals</span>
        </section>
    );
}
