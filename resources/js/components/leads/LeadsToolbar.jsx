import Icon from '../dashboard/Icon';

export default function LeadsToolbar({ filters, onFilterChange, sources, owners, resultCount }) {
    return (
        <section className="leads-toolbar" aria-label="Search and filter leads">
            <label className="leads-search">
                <Icon name="search" size={17} />
                <input
                    type="search"
                    value={filters.search}
                    onChange={(event) => onFilterChange('search', event.target.value)}
                    placeholder="Search leads..."
                    aria-label="Search leads"
                />
                {filters.search && (
                    <button
                        type="button"
                        className="leads-search-clear"
                        onClick={() => onFilterChange('search', '')}
                        aria-label="Clear search"
                    >
                        <Icon name="close" size={14} />
                    </button>
                )}
            </label>

            <label className="visually-hidden" htmlFor="lead-status-filter">Filter by status</label>
            <select
                id="lead-status-filter"
                className="form-select leads-filter-select"
                value={filters.status}
                onChange={(event) => onFilterChange('status', event.target.value)}
            >
                <option value="">All statuses</option>
                <option value="new">New</option>
                <option value="contacted">Contacted</option>
                <option value="qualified">Qualified</option>
                <option value="unqualified">Unqualified</option>
                <option value="converted">Converted</option>
            </select>

            <label className="visually-hidden" htmlFor="lead-source-filter">Filter by source</label>
            <select
                id="lead-source-filter"
                className="form-select leads-filter-select"
                value={filters.source}
                onChange={(event) => onFilterChange('source', event.target.value)}
            >
                <option value="">All sources</option>
                {sources.map((source) => <option value={source} key={source}>{source}</option>)}
            </select>

            <label className="visually-hidden" htmlFor="lead-owner-filter">Filter by assigned owner</label>
            <select
                id="lead-owner-filter"
                className="form-select leads-filter-select"
                value={filters.owner}
                onChange={(event) => onFilterChange('owner', event.target.value)}
            >
                <option value="">All owners</option>
                {owners.map((owner) => (
                    <option value={owner.id} key={owner.id}>{owner.name}</option>
                ))}
            </select>

            <span className="leads-result-count">{resultCount} leads</span>
        </section>
    );
}
