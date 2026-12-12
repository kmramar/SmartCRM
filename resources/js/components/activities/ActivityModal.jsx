import { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Icon from '../dashboard/Icon';
import {
    ACTIVITY_PRIORITIES,
    ACTIVITY_STATUSES,
    ACTIVITY_TYPES,
    TASK_STATUSES,
    TASK_TYPES,
    todayDate,
} from './activityOptions';

const TASK_STATUS_VALUES = {
    Pending: 'pending',
    'In Progress': 'in_progress',
    Completed: 'completed',
    Cancelled: 'cancelled',
};

function initialValues(activity, owners, currentMembershipId, initialKind) {
    const kind = activity?.recordKind ?? initialKind;
    const isTask = kind === 'task';

    return {
        type: activity?.type ?? (isTask ? 'Task' : 'Call'),
        title: activity?.title ?? '',
        description: activity?.description ?? '',
        contactId: activity?.contactId ? String(activity.contactId) : '',
        companyId: activity?.companyId ? String(activity.companyId) : '',
        dealId: activity?.dealId ? String(activity.dealId) : '',
        ownerMembershipId: String(
            activity?.ownerMembershipId ?? currentMembershipId ?? owners[0]?.id ?? '',
        ),
        teamId: activity?.teamId ? String(activity.teamId) : '',
        priority: activity?.priority ?? 'Medium',
        status: activity?.status ?? (isTask ? 'Pending' : 'Scheduled'),
        dueDate: activity?.dueDate ?? todayDate(),
        dueTime: activity?.dueTime ?? '09:00',
        remindDate: activity?.remindDate ?? '',
        remindTime: activity?.remindTime ?? '',
    };
}

export default function ActivityModal({
    mode,
    activity,
    companies = [],
    contacts = [],
    deals = [],
    owners = [],
    teams = [],
    currentMembershipId = null,
    initialKind = 'activity',
    onClose,
    onSaved,
    onEdit,
}) {
    const isView = mode === 'view';
    const form = useForm(initialValues(activity, owners, currentMembershipId, initialKind));

    const isTask = TASK_TYPES.includes(form.data.type);
    const statusOptions = isTask ? TASK_STATUSES : ACTIVITY_STATUSES;
    const selectedTeam = teams.find((team) => String(team.id) === String(form.data.teamId)) ?? null;
    const availableOwners = selectedTeam
        ? owners.filter((owner) => (selectedTeam.ownerMembershipIds ?? []).map(String).includes(String(owner.id)))
        : owners;
    const title = isView
        ? (isTask ? 'Task details' : 'Activity details')
        : `${mode === 'edit' ? 'Edit' : 'Create'} ${isTask ? 'task' : 'activity'}`;

    useEffect(() => {
        function handleKeyDown(event) {
            if (event.key === 'Escape' && !form.processing) {
                onClose();
            }
        }

        document.addEventListener('keydown', handleKeyDown);
        return () => document.addEventListener('keydown', handleKeyDown);
    }, [form.processing, onClose]);

    function updateField(event) {
        const { name, value } = event.target;

        if (name === 'type') {
            const nextIsTask = TASK_TYPES.includes(value);
            const nextStatuses = nextIsTask ? TASK_STATUSES : ACTIVITY_STATUSES;
            form.setData((current) => ({
                ...current,
                type: value,
                status: nextStatuses.includes(current.status)
                    ? current.status
                    : (nextIsTask ? 'Pending' : 'Scheduled'),
            }));
            return;
        }

        if (name === 'teamId') {
            const team = teams.find((item) => String(item.id) === String(value)) ?? null;
            const memberIds = (team?.ownerMembershipIds ?? []).map(String);
            const teamOwners = owners.filter((owner) => memberIds.includes(String(owner.id)));
            const currentOwnerValid = !team || memberIds.includes(String(form.data.ownerMembershipId));
            const fallbackOwner = teamOwners.some(
                (owner) => String(owner.id) === String(currentMembershipId),
            )
                ? String(currentMembershipId)
                : String(teamOwners[0]?.id ?? form.data.ownerMembershipId ?? '');

            form.setData((current) => ({
                ...current,
                teamId: value,
                ownerMembershipId: currentOwnerValid ? current.ownerMembershipId : fallbackOwner,
            }));
            return;
        }

        form.setData(name, value);
    }

    function submit(event) {
        event.preventDefault();
        if (isView || form.processing) {
            return;
        }

        const common = {
            title: form.data.title,
            description: form.data.description || null,
            team_id: form.data.teamId ? Number(form.data.teamId) : null,
            contact_id: form.data.contactId ? Number(form.data.contactId) : null,
            company_id: form.data.companyId ? Number(form.data.companyId) : null,
            deal_id: form.data.dealId ? Number(form.data.dealId) : null,
        };

        let payload;
        let url;
        if (isTask) {
            payload = {
                ...common,
                task_type: form.data.type === 'Follow-up' ? 'follow_up' : 'task',
                status: TASK_STATUS_VALUES[form.data.status] ?? 'pending',
                priority: String(form.data.priority).toLowerCase(),
                due_date: form.data.dueDate,
                due_time: form.data.dueTime,
                remind_date: form.data.remindDate || null,
                remind_time: form.data.remindTime || null,
                assigned_membership_id: Number(form.data.ownerMembershipId),
            };
            url = mode === 'edit' ? `/tasks/${activity.id}` : '/tasks';
        } else {
            payload = {
                ...common,
                type: String(form.data.type).toLowerCase(),
                status: String(form.data.status).toLowerCase(),
                scheduled_date: form.data.dueDate,
                scheduled_time: form.data.dueTime,
                owner_membership_id: Number(form.data.ownerMembershipId),
            };
            url = mode === 'edit' ? `/activities/${activity.id}` : '/activities';
        }

        form.transform(() => payload);
        const options = { preserveScroll: true, onSuccess: onSaved };

        if (mode === 'edit') {
            form.put(url, options);
        } else {
            form.post(url, options);
        }
    }

    function fieldError(name) {
        return form.errors[name]
            ? <small className="activities-field-error" role="alert">{form.errors[name]}</small>
            : null;
    }

    function inputClass(name) {
        return `form-control${form.errors[name] ? ' is-invalid' : ''}`;
    }

    function selectClass(name) {
        return `form-select${form.errors[name] ? ' is-invalid' : ''}`;
    }

    const ownerErrorName = isTask ? 'assigned_membership_id' : 'owner_membership_id';
    const dateErrorName = isTask ? 'due_date' : 'scheduled_date';
    const timeErrorName = isTask ? 'due_time' : 'scheduled_time';

    return (
        <div
            className="activities-modal-backdrop"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget && !form.processing) {
                    onClose();
                }
            }}
        >
            <section className="activities-modal" role="dialog" aria-modal="true" aria-labelledby="activity-modal-title">
                <header className="activities-modal-header">
                    <div>
                        <span className="activities-modal-kicker">TASKS &amp; ACTIVITIES</span>
                        <h2 id="activity-modal-title">{title}</h2>
                        <p>{isView ? 'Review the details.' : 'Add details and keep the next step on track.'}</p>
                    </div>
                    <button
                        type="button"
                        className="activities-modal-close"
                        onClick={onClose}
                        aria-label="Close dialog"
                        disabled={form.processing}
                    >
                        <Icon name="close" size={18} />
                    </button>
                </header>

                <form onSubmit={submit} noValidate>
                    <div className="activities-modal-body">
                        <label className="activities-modal-field activities-modal-field-wide">
                            <span>Title <b>*</b></span>
                            <input
                                className={inputClass('title')}
                                name="title"
                                value={form.data.title}
                                onChange={updateField}
                                placeholder="e.g. Follow up on proposal"
                                maxLength={200}
                                required
                                readOnly={isView}
                            />
                            {fieldError('title')}
                        </label>
                        <label className="activities-modal-field">
                            <span>{isTask ? 'Task type' : 'Activity type'} <b>*</b></span>
                            <select
                                className={selectClass('type')}
                                name="type"
                                value={form.data.type}
                                onChange={updateField}
                                disabled={isView || mode === 'edit'}
                            >
                                {[...TASK_TYPES, ...ACTIVITY_TYPES].map((type) => (
                                    <option value={type} key={type}>{type}</option>
                                ))}
                            </select>
                            {fieldError('task_type')}
                            {fieldError('type')}
                        </label>
                        <label className="activities-modal-field">
                            <span>Status <b>*</b></span>
                            <select className={selectClass('status')} name="status" value={form.data.status} onChange={updateField} disabled={isView}>
                                {statusOptions.map((status) => <option value={status} key={status}>{status}</option>)}
                            </select>
                            {fieldError('status')}
                        </label>
                        <label className="activities-modal-field activities-modal-field-wide">
                            <span>Description</span>
                            <textarea
                                className={inputClass('description')}
                                name="description"
                                value={form.data.description ?? ''}
                                onChange={updateField}
                                placeholder="Add notes or context..."
                                rows="3"
                                readOnly={isView}
                            />
                            {fieldError('description')}
                        </label>
                        <label className="activities-modal-field">
                            <span>Related contact</span>
                            <select className={selectClass('contact_id')} name="contactId" value={form.data.contactId} onChange={updateField} disabled={isView}>
                                <option value="">No contact selected</option>
                                {contacts.map((contact) => <option value={String(contact.id)} key={contact.id}>{contact.name}</option>)}
                            </select>
                            {fieldError('contact_id')}
                        </label>
                        <label className="activities-modal-field">
                            <span>Related company</span>
                            <select className={selectClass('companyId')} name="companyId" value={form.data.companyId} onChange={updateField} disabled={isView}>
                                <option value="">No company selected</option>
                                {companies.map((company) => <option value={String(company.id)} key={company.id}>{company.name}</option>)}
                            </select>
                            {fieldError('company_id')}
                        </label>
                        <label className="activities-modal-field activities-modal-field-wide">
                            <span>Related deal</span>
                            <select className={selectClass('dealId')} name="dealId" value={form.data.dealId} onChange={updateField} disabled={isView}>
                                <option value="">No deal linked</option>
                                {deals.map((deal) => <option value={String(deal.id)} key={deal.id}>{deal.title}</option>)}
                            </select>
                            {fieldError('deal_id')}
                        </label>
                        <label className="activities-modal-field">
                            <span>Assigned owner <b>*</b></span>
                            <select
                                className={selectClass(ownerErrorName)}
                                name="ownerMembershipId"
                                value={form.data.ownerMembershipId}
                                onChange={updateField}
                                disabled={isView}
                                required
                            >
                                {availableOwners.map((owner) => (
                                    <option value={String(owner.id)} key={owner.id}>{owner.name}</option>
                                ))}
                            </select>
                            {fieldError(ownerErrorName)}
                        </label>
                        {teams.length > 0 && (
                            <label className="activities-modal-field">
                                <span>Team</span>
                                <select className={selectClass('team_id')} name="teamId" value={form.data.teamId} onChange={updateField} disabled={isView}>
                                    <option value="">No team</option>
                                    {teams.map((team) => <option value={String(team.id)} key={team.id}>{team.name}</option>)}
                                </select>
                                {fieldError('team_id')}
                            </label>
                        )}
                        {isTask && (
                            <label className="activities-modal-field">
                                <span>Priority <b>*</b></span>
                                <select className={selectClass('priority')} name="priority" value={form.data.priority} onChange={updateField} disabled={isView}>
                                    {ACTIVITY_PRIORITIES.map((priority) => <option value={priority} key={priority}>{priority}</option>)}
                                </select>
                                {fieldError('priority')}
                            </label>
                        )}
                        <label className="activities-modal-field">
                            <span>{isTask ? 'Due date' : 'Scheduled date'} <b>*</b></span>
                            <input
                                className={inputClass(dateErrorName)}
                                name="dueDate"
                                type="date"
                                value={form.data.dueDate}
                                onChange={updateField}
                                required
                                readOnly={isView}
                            />
                            {fieldError(dateErrorName)}
                        </label>
                        <label className="activities-modal-field">
                            <span>{isTask ? 'Due time' : 'Scheduled time'} <b>*</b></span>
                            <input
                                className={inputClass(timeErrorName)}
                                name="dueTime"
                                type="time"
                                value={form.data.dueTime}
                                onChange={updateField}
                                required
                                readOnly={isView}
                            />
                            {fieldError(timeErrorName)}
                        </label>
                        {isTask && (
                            <>
                                <label className="activities-modal-field">
                                    <span>Reminder date</span>
                                    <input
                                        className={inputClass('remind_date')}
                                        name="remindDate"
                                        type="date"
                                        value={form.data.remindDate}
                                        onChange={updateField}
                                        readOnly={isView}
                                    />
                                    {fieldError('remind_date')}
                                </label>
                                <label className="activities-modal-field">
                                    <span>Reminder time</span>
                                    <input
                                        className={inputClass('remind_time')}
                                        name="remindTime"
                                        type="time"
                                        value={form.data.remindTime}
                                        onChange={updateField}
                                        readOnly={isView}
                                    />
                                    {fieldError('remind_time')}
                                </label>
                            </>
                        )}
                    </div>

                    <footer className="activities-modal-footer">
                        {isView ? (
                            <>
                                <button type="button" className="activities-modal-cancel" onClick={onClose}>Close</button>
                                <button type="button" className="btn activities-primary-button" onClick={onEdit}>
                                    <svg className="activities-edit-icon" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="m14 5 5 5M4 20l4.2-.8L20 7.4 16.6 4 4.8 15.8 4 20Z" />
                                    </svg>
                                    Edit {isTask ? 'task' : 'activity'}
                                </button>
                            </>
                        ) : (
                            <>
                                <button type="button" className="activities-modal-cancel" onClick={onClose} disabled={form.processing}>Cancel</button>
                                <button type="submit" className="btn activities-primary-button" disabled={form.processing}>
                                    <Icon name={mode === 'edit' ? 'checkSquare' : 'plus'} size={15} />
                                    {form.processing
                                        ? 'Saving...'
                                        : mode === 'edit'
                                            ? 'Save changes'
                                            : (isTask ? 'Create Task' : 'Create Activity')}
                                </button>
                            </>
                        )}
                    </footer>
                </form>
            </section>
        </div>
    );
}
