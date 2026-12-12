export default function ActivityActions({ activity, onView, onEdit, onDelete }) {
    return (
        <div className="activities-row-actions">
            <button type="button" onClick={() => onView(activity)} aria-label={`View ${activity.title}`} title="View">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>
                <span>View</span>
            </button>
            <button type="button" onClick={() => onEdit(activity)} aria-label={`Edit ${activity.title}`} title="Edit">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m14 5 5 5M4 20l4.2-.8L20 7.4 16.6 4 4.8 15.8 4 20Z" />
                </svg>
                <span>Edit</span>
            </button>
            <button type="button" onClick={() => onDelete(activity)} aria-label={`Delete ${activity.title}`} title="Delete">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" />
                </svg>
                <span>Delete</span>
            </button>
        </div>
    );
}
