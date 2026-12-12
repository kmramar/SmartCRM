import Icon from '../dashboard/Icon';

export default function ContactToolbar({ tab, filters, companies, resultCount, onChange }) {
    const isContacts = tab === 'contacts';

    return (
        <section className="contacts-toolbar" aria-label={`Search and filter ${tab}`}>
            <label className="contacts-search">
                <Icon name="search" size={17} />
                <input
                    type="search"
                    value={filters.search}
                    onChange={(event) => onChange('search', event.target.value)}
                    placeholder={isContacts ? 'Search contacts...' : 'Search companies...'}
                    aria-label={`Search ${tab}`}
                />
                {filters.search && (
                    <button
                        type="button"
                        className="contacts-search-clear"
                        onClick={() => onChange('search', '')}
                        aria-label="Clear search"
                    >
                        <Icon name="close" size={14} />
                    </button>
                )}
            </label>

            <label className="visually-hidden" htmlFor={`${tab}-status-filter`}>Filter by status</label>
            <select
                id={`${tab}-status-filter`}
                className="form-select contacts-filter-select"
                value={filters.status}
                onChange={(event) => onChange('status', event.target.value)}
            >
                <option value="">All statuses</option>
                {isContacts ? (
                    <>
                        <option value="active">Active</option>
                        <option value="new">New</option>
                        <option value="inactive">Inactive</option>
                    </>
                ) : (
                    <>
                        <option value="active">Active</option>
                        <option value="prospect">Prospect</option>
                        <option value="inactive">Inactive</option>
                    </>
                )}
            </select>

            {isContacts && (
                <>
                    <label className="visually-hidden" htmlFor="contacts-company-filter">Filter by company</label>
                    <select
                        id="contacts-company-filter"
                        className="form-select contacts-filter-select"
                        value={filters.company}
                        onChange={(event) => onChange('company', event.target.value)}
                    >
                        <option value="">All companies</option>
                        {companies.map((company) => (
                            <option value={String(company.id)} key={company.id}>{company.name}</option>
                        ))}
                    </select>
                </>
            )}

            <span className="contacts-result-count">{resultCount} {isContacts ? 'contacts' : 'companies'}</span>
        </section>
    );
}
