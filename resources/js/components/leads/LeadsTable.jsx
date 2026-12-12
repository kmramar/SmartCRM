import Icon from '../dashboard/Icon';

function initials(name) {
    return String(name || '—').split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
}

function statusSlug(status) {
    return String(status || '').toLowerCase().replace(/\s+/g, '-');
}

function statusLabel(status) {
    return String(status || '')
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function createdDate(value) {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? '—'
        : date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

export default function LeadsTable({
    leads,
    page,
    pageCount,
    pageSize,
    totalCount,
    onPageChange,
    onView,
    onEdit,
    onDelete,
    deletingLeadId,
    hasFilters,
}) {
    const firstItem = totalCount === 0 ? 0 : (page - 1) * pageSize + 1;
    const lastItem = Math.min(page * pageSize, totalCount);

    return (
        <section className="leads-table-card" aria-label="Lead records">
            <div className="table-responsive leads-table-scroll">
                <table className="table align-middle mb-0 leads-table">
                    <thead>
                        <tr>
                            <th scope="col">Lead</th>
                            <th scope="col">Company</th>
                            <th scope="col">Phone</th>
                            <th scope="col">Source</th>
                            <th scope="col">Status</th>
                            <th scope="col">Assigned owner</th>
                            <th scope="col">Created</th>
                            <th scope="col"><span className="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {leads.length > 0 ? leads.map((lead) => (
                            <tr key={lead.id}>
                                <td>
                                    <div className="leads-person">
                                        <span className={`leads-avatar leads-avatar-${lead.avatarTone || 'blue'}`}>
                                            {initials(lead.full_name)}
                                        </span>
                                        <span className="leads-person-copy">
                                            <strong>{lead.full_name}</strong>
                                            <small>{lead.email}</small>
                                        </span>
                                    </div>
                                </td>
                                <td className="leads-company-cell">{lead.company_name || '—'}</td>
                                <td className="leads-muted-cell">{lead.phone || '—'}</td>
                                <td><span className="leads-source-pill">{lead.source || '—'}</span></td>
                                <td>
                                    <span className={`leads-status leads-status-${statusSlug(lead.status)}`}>
                                        <i />
                                        {statusLabel(lead.status)}
                                    </span>
                                </td>
                                <td>
                                    <span className="leads-owner">
                                        <span className="leads-owner-avatar">
                                            {initials(lead.owner_membership?.user?.name)}
                                        </span>
                                        {lead.owner_membership?.user?.name || 'Unassigned'}
                                    </span>
                                </td>
                                <td className="leads-muted-cell">{createdDate(lead.created_at)}</td>
                                <td>
                                    <div className="leads-row-actions">
                                        <button type="button" onClick={() => onView(lead)}>View</button>
                                        <button type="button" onClick={() => onEdit(lead)}>Edit</button>
                                        <button
                                            type="button"
                                            className="leads-delete-action"
                                            onClick={() => onDelete(lead)}
                                            disabled={deletingLeadId === lead.id}
                                        >
                                            {deletingLeadId === lead.id ? 'Deleting...' : 'Delete'}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        )) : (
                            <tr>
                                <td className="leads-empty-state" colSpan="8">
                                    <span>{hasFilters ? 'No leads match these filters.' : 'No leads yet.'}</span>
                                    <small>
                                        {hasFilters
                                            ? 'Try adjusting your search or filter selections.'
                                            : 'Create a lead to start building your pipeline.'}
                                    </small>
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            <footer className="leads-table-footer">
                <span>Showing <strong>{firstItem}-{lastItem}</strong> of <strong>{totalCount}</strong> leads</span>
                <nav className="leads-pagination" aria-label="Lead pagination">
                    <button
                        type="button"
                        className="leads-page-button leads-page-arrow"
                        aria-label="Previous page"
                        disabled={page <= 1}
                        onClick={() => onPageChange(page - 1)}
                    >
                        <Icon name="chevronDown" size={15} className="leads-chevron-previous" />
                    </button>
                    {Array.from({ length: pageCount }, (_, index) => index + 1).map((pageNumber) => (
                        <button
                            type="button"
                            key={pageNumber}
                            className={`leads-page-button${pageNumber === page ? ' is-active' : ''}`}
                            aria-current={pageNumber === page ? 'page' : undefined}
                            onClick={() => onPageChange(pageNumber)}
                        >
                            {pageNumber}
                        </button>
                    ))}
                    <button
                        type="button"
                        className="leads-page-button leads-page-arrow"
                        aria-label="Next page"
                        disabled={page >= pageCount}
                        onClick={() => onPageChange(page + 1)}
                    >
                        <Icon name="chevronDown" size={15} className="leads-chevron-next" />
                    </button>
                </nav>
            </footer>
        </section>
    );
}
