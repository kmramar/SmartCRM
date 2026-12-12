import { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Icon from '../dashboard/Icon';

const statuses = [
    { value: 'new', label: 'New' },
    { value: 'contacted', label: 'Contacted' },
    { value: 'qualified', label: 'Qualified' },
    { value: 'unqualified', label: 'Unqualified' },
    { value: 'converted', label: 'Converted' },
];

function initialValues(lead, defaultOwnerId) {
    return {
        full_name: lead?.full_name ?? '',
        company_name: lead?.company_name ?? '',
        email: lead?.email ?? '',
        phone: lead?.phone ?? '',
        source: lead?.source ?? '',
        status: lead?.status ?? 'new',
        owner_membership_id: String(lead?.owner_membership_id ?? defaultOwnerId ?? ''),
    };
}

export default function LeadModal({
    onClose,
    onSuccess,
    sources,
    owners,
    lead = null,
    mode = 'create',
    defaultOwnerId,
}) {
    const viewOnly = mode === 'view';
    const editing = mode === 'edit';
    const form = useForm(initialValues(lead, defaultOwnerId));
    const availableSources = [...new Set([...(sources ?? []), ...(lead?.source ? [lead.source] : [])])];

    useEffect(() => {
        const handleKeyDown = (event) => {
            if (event.key === 'Escape' && !form.processing) {
                onClose();
            }
        };

        document.addEventListener('keydown', handleKeyDown);
        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [form.processing, onClose]);

    function submit(event) {
        event.preventDefault();

        if (form.processing || viewOnly) {
            return;
        }

        form.transform((data) => {
            const payload = { ...data };

            if (lead?.status === 'converted') {
                delete payload.status;
            }

            return payload;
        });

        const options = {
            preserveScroll: true,
            onSuccess,
        };

        if (editing) {
            form.put(`/leads/${lead.id}`, options);
        } else {
            form.post('/leads', options);
        }
    }

    function fieldError(name) {
        return form.errors[name]
            ? <small className="leads-field-error" role="alert">{form.errors[name]}</small>
            : null;
    }

    return (
        <div
            className="leads-modal-backdrop"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget && !form.processing) {
                    onClose();
                }
            }}
        >
            <section className="leads-modal" role="dialog" aria-modal="true" aria-labelledby="lead-modal-title">
                <header className="leads-modal-header">
                    <div>
                        <span className="leads-modal-kicker">LEAD DETAILS</span>
                        <h2 id="lead-modal-title">
                            {viewOnly ? 'View lead' : editing ? 'Edit lead' : 'Add a new lead'}
                        </h2>
                        <p>
                            {viewOnly
                                ? 'Review this prospect in your workspace pipeline.'
                                : editing
                                    ? 'Update this prospect in your workspace pipeline.'
                                    : 'Add a prospect to your workspace pipeline.'}
                        </p>
                    </div>
                    <button
                        type="button"
                        className="leads-modal-close"
                        onClick={onClose}
                        aria-label="Close dialog"
                        disabled={form.processing}
                    >
                        <Icon name="close" size={18} />
                    </button>
                </header>

                <form onSubmit={submit} noValidate>
                    <div className="leads-modal-body">
                        <label className="leads-modal-field">
                            <span>Lead name <b>*</b></span>
                            <input
                                className={`form-control${form.errors.full_name ? ' is-invalid' : ''}`}
                                name="full_name"
                                value={form.data.full_name}
                                onChange={(event) => form.setData('full_name', event.target.value)}
                                placeholder="e.g. Jamie Parker"
                                autoComplete="name"
                                required
                                readOnly={viewOnly}
                            />
                            {fieldError('full_name')}
                        </label>
                        <label className="leads-modal-field">
                            <span>Company</span>
                            <input
                                className={`form-control${form.errors.company_name ? ' is-invalid' : ''}`}
                                name="company_name"
                                value={form.data.company_name}
                                onChange={(event) => form.setData('company_name', event.target.value)}
                                placeholder="Company name"
                                autoComplete="organization"
                                readOnly={viewOnly}
                            />
                            {fieldError('company_name')}
                        </label>
                        <label className="leads-modal-field">
                            <span>Email</span>
                            <input
                                className={`form-control${form.errors.email ? ' is-invalid' : ''}`}
                                name="email"
                                type="email"
                                value={form.data.email}
                                onChange={(event) => form.setData('email', event.target.value)}
                                placeholder="name@company.com"
                                autoComplete="email"
                                readOnly={viewOnly}
                            />
                            {fieldError('email')}
                        </label>
                        <label className="leads-modal-field">
                            <span>Phone</span>
                            <input
                                className={`form-control${form.errors.phone ? ' is-invalid' : ''}`}
                                name="phone"
                                type="tel"
                                value={form.data.phone}
                                onChange={(event) => form.setData('phone', event.target.value)}
                                placeholder="+1 (555) 000-0000"
                                autoComplete="tel"
                                readOnly={viewOnly}
                            />
                            {fieldError('phone')}
                        </label>
                        <label className="leads-modal-field">
                            <span>Source</span>
                            <select
                                className={`form-select${form.errors.source ? ' is-invalid' : ''}`}
                                name="source"
                                value={form.data.source}
                                onChange={(event) => form.setData('source', event.target.value)}
                                disabled={viewOnly}
                            >
                                <option value="">Select source</option>
                                {availableSources.map((source) => (
                                    <option value={source} key={source}>{source}</option>
                                ))}
                            </select>
                            {fieldError('source')}
                        </label>
                        <label className="leads-modal-field">
                            <span>Status</span>
                            <select
                                className={`form-select${form.errors.status ? ' is-invalid' : ''}`}
                                name="status"
                                value={form.data.status}
                                onChange={(event) => form.setData('status', event.target.value)}
                                disabled={viewOnly || lead?.status === 'converted'}
                            >
                                {statuses.map((status) => (
                                    <option
                                        value={status.value}
                                        key={status.value}
                                        disabled={status.value === 'converted' && lead?.status !== 'converted'}
                                    >
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                            {fieldError('status')}
                        </label>
                        <label className="leads-modal-field leads-modal-field-wide">
                            <span>Assigned owner <b>*</b></span>
                            <select
                                className={`form-select${form.errors.owner_membership_id ? ' is-invalid' : ''}`}
                                name="owner_membership_id"
                                value={form.data.owner_membership_id}
                                onChange={(event) => form.setData('owner_membership_id', event.target.value)}
                                disabled={viewOnly || owners.length === 0}
                                required
                            >
                                <option value="">Select an active organization member</option>
                                {owners.map((owner) => (
                                    <option value={owner.id} key={owner.id}>{owner.name}</option>
                                ))}
                            </select>
                            {fieldError('owner_membership_id')}
                            {owners.length === 0 && !viewOnly && (
                                <small className="leads-field-error" role="alert">
                                    No active organization members are available for assignment.
                                </small>
                            )}
                        </label>
                    </div>

                    <footer className="leads-modal-footer">
                        <button
                            type="button"
                            className="leads-modal-cancel"
                            onClick={onClose}
                            disabled={form.processing}
                        >
                            {viewOnly ? 'Close' : 'Cancel'}
                        </button>
                        {!viewOnly && (
                            <button
                                type="submit"
                                className="btn leads-add-button"
                                disabled={form.processing || owners.length === 0}
                            >
                                {form.processing
                                    ? 'Saving...'
                                    : editing
                                        ? 'Save changes'
                                        : <><Icon name="plus" size={16} /> Add lead</>}
                            </button>
                        )}
                    </footer>
                </form>
            </section>
        </div>
    );
}
