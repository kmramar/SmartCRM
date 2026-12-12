import ActivityActions from './ActivityActions';
import { activityStatus, formatActivityDate, formatActivityTime, recordKey } from './activityOptions';

function statusClass(status) {
    return String(status ?? '').toLowerCase().replace(/\s+/g, '-');
}

export default function ActivityTable({
    activities,
    companies = [],
    contacts = [],
    deals = [],
    pagination = null,
    onPageChange,
    onView,
    onEdit,
    onDelete,
}) {
    const companyNames = new Map(companies.map((company) => [String(company.id), company.name]));
    const contactNames = new Map(contacts.map((contact) => [String(contact.id), contact.name]));
    const dealNames = new Map(deals.map((deal) => [String(deal.id), deal.title]));
    const total = pagination?.total ?? activities.length;
    const currentPage = pagination?.current_page ?? 1;
    const lastPage = pagination?.last_page ?? 1;

    return (
        <section className="activities-table-card" aria-label="All activities">
            <div className="table-responsive activities-table-scroll">
                <table className="table align-middle mb-0 activities-table">
                    <thead>
                        <tr>
                            <th scope="col">Activity</th>
                            <th scope="col">Contact</th>
                            <th scope="col">Company</th>
                            <th scope="col">Related deal</th>
                            <th scope="col">Owner</th>
                            <th scope="col">Due date</th>
                            <th scope="col">Priority</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span className="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {activities.length > 0 ? activities.map((activity) => {
                            const status = activityStatus(activity);
                            const priority = activity.priority ?? 'Medium';
                            return (
                                <tr key={recordKey(activity)}>
                                    <td>
                                        <div className="activities-title-cell">
                                            <strong>{activity.title}</strong>
                                            <span className={`activities-type activities-type-${String(activity.type ?? '').toLowerCase().replace(/[^a-z]+/g, '-')}`}>
                                                {activity.type}
                                            </span>
                                        </div>
                                    </td>
                                    <td>{activity.contactName ?? contactNames.get(String(activity.contactId)) ?? '—'}</td>
                                    <td>{activity.companyName ?? companyNames.get(String(activity.companyId)) ?? '—'}</td>
                                    <td className="activities-muted-cell">{activity.dealName ?? dealNames.get(String(activity.dealId)) ?? '—'}</td>
                                    <td>{activity.owner}</td>
                                    <td>
                                        <span className={`activities-due-date${status === 'Overdue' ? ' is-overdue' : ''}`}>
                                            {formatActivityDate(activity.dueDate, { month: 'short', day: 'numeric' })}
                                            <small>{formatActivityTime(activity.dueTime)}</small>
                                        </span>
                                    </td>
                                    <td>
                                        <span className={`activities-priority activities-priority-${priority.toLowerCase()}`}>
                                            <i />
                                            {priority}
                                        </span>
                                    </td>
                                    <td>
                                        <span className={`activities-status activities-status-${statusClass(status)}`}>
                                            <i />
                                            {status}
                                        </span>
                                    </td>
                                    <td>
                                        <ActivityActions activity={activity} onView={onView} onEdit={onEdit} onDelete={onDelete} />
                                    </td>
                                </tr>
                            );
                        }) : (
                            <tr>
                                <td className="activities-empty-state" colSpan="9">
                                    <strong>No activities found</strong>
                                    <span>Try changing your search or filters.</span>
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <footer className="activities-table-footer activities-table-pagination">
                <span>
                    Showing <strong>{activities.length}</strong> of <strong>{total}</strong>{' '}
                    {total === 1 ? 'activity' : 'activities'}
                </span>
                {pagination && lastPage > 1 && (
                    <span className="activities-pagination-controls">
                        <button
                            type="button"
                            onClick={() => onPageChange?.(currentPage - 1)}
                            disabled={currentPage <= 1}
                        >
                            Previous
                        </button>
                        <span>Page {currentPage} of {lastPage}</span>
                        <button
                            type="button"
                            onClick={() => onPageChange?.(currentPage + 1)}
                            disabled={currentPage >= lastPage}
                        >
                            Next
                        </button>
                    </span>
                )}
            </footer>
        </section>
    );
}
