import { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Icon from '../dashboard/Icon';

const contactStatuses = [
    { value: 'new', label: 'New' },
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];
const companyStatuses = [
    { value: 'active', label: 'Active' },
    { value: 'prospect', label: 'Prospect' },
    { value: 'inactive', label: 'Inactive' },
];

function today() {
    return new Date().toISOString().slice(0, 10);
}

function initialData(type, record) {
    if (type === 'contact') {
        return {
            full_name: record?.name ?? '',
            email: record?.email ?? '',
            phone: record?.phone ?? '',
            job_title: record?.jobTitle ?? '',
            status: record?.status ?? 'new',
            company_associations: (record?.companyAssociations ?? []).map((company) => ({
                company_id: String(company.id),
                relationship_title: company.relationship_title ?? null,
                is_primary: Boolean(company.is_primary),
            })),
        };
    }

    return {
        name: record?.name ?? '',
        industry: record?.industry ?? '',
        website: record?.website ?? '',
        phone: record?.phone ?? '',
        status: record?.status ?? 'active',
    };
}

function resourcePath(type, id = null) {
    const collectionPath = type === 'contact' ? '/contacts' : '/companies';

    return id === null ? collectionPath : `${collectionPath}/${encodeURIComponent(id)}`;
}

export default function RecordModal({
    type,
    mode,
    record,
    companies,
    onClose,
    onSaved,
    onEdit,
    onDelete,
    deleting,
}) {
    const isContact = type === 'contact';
    const isView = mode === 'view';
    const title = isView
        ? `${isContact ? 'Contact' : 'Company'} details`
        : `${mode === 'edit' ? 'Edit' : 'Add'} ${isContact ? 'contact' : 'company'}`;
    const statuses = isContact ? contactStatuses : companyStatuses;
    const form = useForm(initialData(type, record));

    useEffect(() => {
        const handleKeyDown = (event) => {
            if (event.key === 'Escape' && !form.processing) {
                onClose();
            }
        };

        document.addEventListener('keydown', handleKeyDown);
        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [form.processing, onClose]);

    const archivedOptions = (record?.companyAssociations ?? [])
        .filter((company) => company.archived)
        .map((company) => ({ id: company.id, name: company.name, archived: true }));
    const companyOptions = [
        ...companies,
        ...archivedOptions.filter((archived) => (
            !companies.some((company) => String(company.id) === String(archived.id))
        )),
    ];
    const associations = form.data.company_associations ?? [];
    const associationErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('company_associations'))
        .map(([, message]) => message);

    function updateField(event) {
        const { name, value } = event.target;
        form.setData(name, value);
    }

    function toggleCompany(companyId, checked) {
        const current = form.data.company_associations ?? [];
        let next;

        if (checked) {
            next = [
                ...current,
                {
                    company_id: String(companyId),
                    relationship_title: null,
                    is_primary: current.length === 0,
                },
            ];
        } else {
            next = current.filter((association) => String(association.company_id) !== String(companyId));
            if (current.some((association) => (
                String(association.company_id) === String(companyId) && association.is_primary
            )) && next.length > 0) {
                next = next.map((association, index) => ({
                    ...association,
                    is_primary: index === 0,
                }));
            }
        }

        form.setData('company_associations', next);
    }

    function setPrimaryCompany(companyId) {
        form.setData(
            'company_associations',
            associations.map((association) => ({
                ...association,
                is_primary: String(association.company_id) === String(companyId),
            })),
        );
    }

    function submit(event) {
        event.preventDefault();
        if (isView || form.processing) {
            return;
        }

        const options = {
            preserveScroll: true,
            onSuccess: onSaved,
        };

        if (isContact) {
            if (mode === 'edit') {
                form.put(resourcePath(type, record.id), options);
            } else {
                form.post(resourcePath(type), options);
            }
        } else if (mode === 'edit') {
            form.put(resourcePath(type, record.id), options);
        } else {
            form.post(resourcePath(type), options);
        }
    }

    function field(name, label, options = {}) {
        const { type: inputType = 'text', required = false, wide = false } = options;

        return (
            <label className={`contacts-modal-field${wide ? ' contacts-modal-field-wide' : ''}`} key={name}>
                <span>{label}{required && <b> *</b>}</span>
                <input
                    className={`form-control${form.errors[name] ? ' is-invalid' : ''}`}
                    name={name}
                    type={inputType}
                    value={form.data[name] ?? ''}
                    onChange={updateField}
                    readOnly={isView}
                    required={required}
                    placeholder={options.placeholder}
                    autoComplete={options.autoComplete}
                    maxLength={options.maxLength}
                    aria-invalid={Boolean(form.errors[name])}
                />
                {form.errors[name] && <span className="contacts-field-error">{form.errors[name]}</span>}
            </label>
        );
    }

    function selectField(name, label, options, wide = false) {
        return (
            <label className={`contacts-modal-field${wide ? ' contacts-modal-field-wide' : ''}`} key={name}>
                <span>{label}</span>
                <select
                    className={`form-select${form.errors[name] ? ' is-invalid' : ''}`}
                    name={name}
                    value={form.data[name] ?? ''}
                    onChange={updateField}
                    disabled={isView || form.processing}
                    aria-invalid={Boolean(form.errors[name])}
                >
                    {options.map((option) => (
                        <option value={option.value} key={option.value}>{option.label}</option>
                    ))}
                </select>
                {form.errors[name] && <span className="contacts-field-error">{form.errors[name]}</span>}
            </label>
        );
    }

    return (
        <div
            className="contacts-modal-backdrop"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget && !form.processing) {
                    onClose();
                }
            }}
        >
            <section className="contacts-modal" role="dialog" aria-modal="true" aria-labelledby="contacts-modal-title">
                <header className="contacts-modal-header">
                    <div>
                        <span className="contacts-modal-kicker">{isContact ? 'PEOPLE DIRECTORY' : 'COMPANY DIRECTORY'}</span>
                        <h2 id="contacts-modal-title">{title}</h2>
                        <p>{isView ? 'Review the saved record details.' : `Complete the details for this ${isContact ? 'contact' : 'company'}.`}</p>
                    </div>
                    <button
                        type="button"
                        className="contacts-modal-close"
                        onClick={onClose}
                        aria-label="Close dialog"
                        disabled={form.processing || deleting}
                    >
                        <Icon name="close" size={18} />
                    </button>
                </header>

                <form onSubmit={submit} noValidate>
                    <div className="contacts-modal-body">
                        {isContact ? (
                            <>
                                {field('full_name', 'Full name', { required: true, maxLength: 200, placeholder: 'e.g. Jamie Parker', autoComplete: 'name' })}
                                {field('job_title', 'Job title', { maxLength: 120, placeholder: 'e.g. Product Manager' })}
                                {field('email', 'Email', { type: 'email', maxLength: 254, placeholder: 'name@company.com', autoComplete: 'email' })}
                                {field('phone', 'Phone', { type: 'tel', maxLength: 40, placeholder: '+1 (555) 000-0000', autoComplete: 'tel' })}
                                <fieldset className="contacts-modal-field contacts-modal-field-wide contacts-associations">
                                    <legend>Associated companies</legend>
                                    {companyOptions.length > 0 ? companyOptions.map((company) => {
                                        const association = associations.find(
                                            (item) => String(item.company_id) === String(company.id),
                                        );
                                        const checkboxId = `contact-company-${company.id}`;
                                        const primaryId = `contact-primary-company-${company.id}`;

                                        return (
                                            <div className="contacts-association-row" key={company.id}>
                                                <label htmlFor={checkboxId}>
                                                    <input
                                                        id={checkboxId}
                                                        type="checkbox"
                                                        checked={Boolean(association)}
                                                        onChange={(event) => toggleCompany(company.id, event.target.checked)}
                                                        disabled={isView || form.processing}
                                                    />
                                                    <span>{company.name}</span>
                                                    {company.archived && <i>Archived</i>}
                                                </label>
                                                {association && (
                                                    <label className="contacts-primary-choice" htmlFor={primaryId}>
                                                        <input
                                                            id={primaryId}
                                                            type="radio"
                                                            name="primary-company"
                                                            checked={Boolean(association.is_primary)}
                                                            onChange={() => setPrimaryCompany(company.id)}
                                                            disabled={isView || form.processing}
                                                        />
                                                        <span>Primary</span>
                                                    </label>
                                                )}
                                            </div>
                                        );
                                    }) : (
                                        <span className="contacts-association-empty">Add a company first to link it to this contact.</span>
                                    )}
                                    {associationErrors.map((message, index) => (
                                        <span className="contacts-field-error" key={`${index}-${message}`}>{message}</span>
                                    ))}
                                </fieldset>
                            </>
                        ) : (
                            <>
                                {field('name', 'Company name', { required: true, maxLength: 200, placeholder: 'e.g. Northstar Labs', autoComplete: 'organization' })}
                                {field('industry', 'Industry', { maxLength: 100, placeholder: 'e.g. Software' })}
                                {field('website', 'Website', { maxLength: 255, placeholder: 'https://company.com' })}
                                {field('phone', 'Phone', { type: 'tel', maxLength: 40, placeholder: '+1 (555) 000-0000' })}
                                {isView && (
                                    <div className="contacts-modal-field contacts-modal-field-wide">
                                        <span>Linked contacts</span>
                                        <strong className="contacts-modal-linked-count">{record.contactCount ?? 0}</strong>
                                    </div>
                                )}
                            </>
                        )}
                        {selectField('status', 'Status', statuses)}
                        <label className="contacts-modal-field">
                            <span>Created date</span>
                            <input className="form-control" value={record?.createdAt ?? today()} readOnly />
                        </label>
                    </div>

                    <footer className="contacts-modal-footer">
                        {isView ? (
                            <>
                                <button
                                    type="button"
                                    className="contacts-modal-cancel"
                                    onClick={onClose}
                                    disabled={deleting}
                                >
                                    Close
                                </button>
                                <button
                                    type="button"
                                    className="contacts-modal-delete"
                                    onClick={onDelete}
                                    disabled={deleting}
                                >
                                    {deleting ? 'Deleting...' : 'Delete'}
                                </button>
                                <button
                                    type="button"
                                    className="btn contacts-primary-button"
                                    onClick={onEdit}
                                    disabled={deleting}
                                >
                                    <Icon name="settings" size={15} />
                                    Edit
                                </button>
                            </>
                        ) : (
                            <>
                                <button
                                    type="button"
                                    className="contacts-modal-cancel"
                                    onClick={onClose}
                                    disabled={form.processing}
                                >
                                    Cancel
                                </button>
                                <button type="submit" className="btn contacts-primary-button" disabled={form.processing}>
                                    {form.processing ? (
                                        <span className="spinner-border spinner-border-sm" role="status" aria-label="Saving" />
                                    ) : <Icon name="plus" size={15} />}
                                    {form.processing
                                        ? 'Saving...'
                                        : mode === 'edit'
                                            ? 'Save changes'
                                            : `Add ${isContact ? 'contact' : 'company'}`}
                                </button>
                            </>
                        )}
                    </footer>
                </form>
            </section>
        </div>
    );
}
