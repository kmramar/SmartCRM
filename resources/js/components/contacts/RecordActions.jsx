export default function RecordActions({ label, onView, onEdit, onDelete, disabled = false }) {
    return (
        <div className="contacts-row-actions">
            <button type="button" onClick={onView} aria-label={`View ${label}`} title="View" disabled={disabled}>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>
                <span>View</span>
            </button>
            <button type="button" onClick={onEdit} aria-label={`Edit ${label}`} title="Edit" disabled={disabled}>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m14 5 5 5M4 20l4.2-.8L20 7.4 16.6 4 4.8 15.8 4 20Z" />
                </svg>
                <span>Edit</span>
            </button>
            <button type="button" onClick={onDelete} aria-label={`Delete ${label}`} title="Delete" disabled={disabled}>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M4 7h16M9 7V4h6v3m3 0-.8 13H6.8L6 7m4 4v5m4-5v5" />
                </svg>
                <span>Delete</span>
            </button>
        </div>
    );
}
