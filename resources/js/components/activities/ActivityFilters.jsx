import Icon from '../dashboard/Icon';
import {
    ACTIVITY_FILTER_STATUSES,
    ACTIVITY_PRIORITIES,
    ALL_RECORD_TYPES,
} from './activityOptions';

export default function ActivityFilters({ filters, resultCount, owners = [], onChange, onClear }) {
    const hasFilters = Object.values(filters).some(Boolean);

    return (
        <section className="activities-toolbar" aria-label="Search and filter activities">
            <label className="activities-search">
                <Icon name="search" size={17} />
                <input
                    type="search"
                    value={filters.search}
                    onChange={(event) => onChange('search', event.target.value)}
                    placeholder="Search title, contact, or company..."
                    aria-label="Search activities"
                />
                {filters.search && (
                    <button
                        type="button"
                        className="activities-search-clear"
                        onClick={() => onChange('search', '')}
                        aria-label="Clear search"
                    >
                        <Icon name="close" size={14} />
                    </button>
                )}
            </label>

            <label className="visually-hidden" htmlFor="activities-type-filter">Filter by activity type</label>
            <select
                id="activities-type-filter"
                className="form-select activities-filter-select"
                value={filters.type}
                onChange={(event) => onChange('type', event.target.value)}
            >
                <option value="">All types</option>
                {ALL_RECORD_TYPES.map((type) => <option value={type} key={type}>{type}</option>)}
            </select>

            <label className="visually-hidden" htmlFor="activities-status-filter">Filter by status</label>
            <select
                id="activities-status-filter"
                className="form-select activities-filter-select"
                value={filters.status}
                onChange={(event) => onChange('status', event.target.value)}
            >
                <option value="">All statuses</option>
                {ACTIVITY_FILTER_STATUSES.map((status) => <option value={status} key={status}>{status}</option>)}
            </select>

            <label className="visually-hidden" htmlFor="activities-priority-filter">Filter by priority</label>
            <select
                id="activities-priority-filter"
                className="form-select activities-filter-select"
                value={filters.priority}
                onChange={(event) => onChange('priority', event.target.value)}
            >
                <option value="">All priorities</option>
                {ACTIVITY_PRIORITIES.map((priority) => <option value={priority} key={priority}>{priority}</option>)}
            </select>

            <label className="visually-hidden" htmlFor="activities-owner-filter">Filter by owner</label>
            <select
                id="activities-owner-filter"
                className="form-select activities-filter-select"
                value={filters.owner}
                onChange={(event) => onChange('owner', event.target.value)}
            >
                <option value="">All owners</option>
                {owners.map((owner) => (
                    <option value={String(owner.id)} key={owner.id}>{owner.name}</option>
                ))}
            </select>

            {hasFilters && (
                <button type="button" className="activities-clear-filters" onClick={onClear}>
                    Clear filters
                </button>
            )}
            <span className="activities-result-count">{resultCount} activities</span>
        </section>
    );
}
