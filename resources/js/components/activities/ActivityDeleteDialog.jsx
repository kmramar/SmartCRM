import Icon from '../dashboard/Icon';

export default function ActivityDeleteDialog({ activity, processing = false, onCancel, onConfirm }) {
    const isTask = activity.recordKind === 'task';

    return (
        <div
            className="activities-modal-backdrop"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget && !processing) {
                    onCancel();
                }
            }}
        >
            <section className="activities-delete-dialog" role="alertdialog" aria-modal="true" aria-labelledby="activity-delete-title">
                <span className="activities-delete-icon"><Icon name="close" size={20} /></span>
                <h2 id="activity-delete-title">Delete {isTask ? 'task' : 'activity'}?</h2>
                <p><strong>{activity.title}</strong> will be removed from this view. This action cannot be undone.</p>
                <div className="activities-delete-actions">
                    <button type="button" className="activities-modal-cancel" onClick={onCancel} disabled={processing}>Cancel</button>
                    <button type="button" className="activities-delete-confirm" onClick={onConfirm} disabled={processing}>
                        {processing ? 'Deleting...' : `Delete ${isTask ? 'task' : 'activity'}`}
                    </button>
                </div>
            </section>
        </div>
    );
}
