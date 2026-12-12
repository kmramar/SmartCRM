import { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Icon from '../dashboard/Icon';

function initialValues(deal, defaultPipeline, defaultCurrency, owners, stageOptions) {
    const pipelineId = String(deal?.pipelineId ?? defaultPipeline?.id ?? '');
    const ownerId = String(deal?.ownerMembershipId ?? owners[0]?.id ?? '');
    const pipelineStages = stageOptions.filter(
        (stage) => String(stage.pipeline_id) === pipelineId,
    );
    const stageId = String(
        deal?.stageId
        ?? pipelineStages[0]?.id
        ?? '',
    );

    return {
        name: deal?.name ?? deal?.title ?? '',
        pipeline_id: pipelineId,
        stage_id: stageId,
        company_id: String(deal?.companyId ?? ''),
        primary_contact_id: String(deal?.contactId ?? ''),
        owner_membership_id: ownerId,
        team_id: deal?.teamId ? String(deal.teamId) : '',
        priority: String(deal?.priority ?? 'Medium').toLowerCase(),
        amount: String(deal?.value ?? deal?.amount ?? ''),
        currency: String(deal?.currency ?? defaultCurrency ?? '').toUpperCase(),
        expected_close_date: deal?.closeDate ?? '',
    };
}

export default function DealModal({
    mode,
    deal,
    companies,
    contacts,
    owners,
    teams,
    pipelines,
    defaultPipeline,
    stageOptions,
    defaultCurrency,
    onClose,
    onSaved,
    onEdit,
}) {
    const isView = mode === 'view';
    const form = useForm(initialValues(
        deal,
        defaultPipeline,
        defaultCurrency,
        owners,
        stageOptions,
    ));

    useEffect(() => {
        function handleKeyDown(event) {
            if (event.key === 'Escape' && !form.processing) {
                onClose();
            }
        }

        document.addEventListener('keydown', handleKeyDown);
        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [form.processing, onClose]);

    useEffect(() => {
        if (form.data.pipeline_id || deal?.pipelineId) {
            return;
        }

        if (defaultPipeline?.id) {
            form.setData((current) => ({
                ...current,
                pipeline_id: String(defaultPipeline.id),
            }));
        }
    }, [defaultPipeline]);

    const availableStages = stageOptions.filter(
        (stage) => String(stage.pipeline_id) === String(form.data.pipeline_id),
    );
    const availableContacts = contacts.filter((contact) => (
        (contact.companies ?? []).length === 0
            ? false
            : contact.companies.some((company) => String(company.id) === String(form.data.company_id))
    ));

    function updateField(event) {
        const { name, value } = event.target;

        if (name === 'company_id') {
            const companyContacts = contacts.filter((contact) => (
                (contact.companies ?? []).some((company) => String(company.id) === String(value))
            ));
            form.setData((current) => ({
                ...current,
                company_id: value,
                primary_contact_id: companyContacts.some(
                    (contact) => String(contact.id) === String(current.primary_contact_id),
                )
                    ? current.primary_contact_id
                    : String(companyContacts[0]?.id ?? ''),
            }));
            return;
        }

        if (name === 'pipeline_id') {
            const stages = stageOptions.filter((stage) => String(stage.pipeline_id) === String(value));
            form.setData((current) => ({
                ...current,
                pipeline_id: value,
                stage_id: stages.some((stage) => String(stage.id) === String(current.stage_id))
                    ? current.stage_id
                    : String(stages[0]?.id ?? ''),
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

        form.transform((data) => ({
            name: data.name,
            pipeline_id: Number(data.pipeline_id),
            stage_id: Number(data.stage_id),
            company_id: Number(data.company_id),
            primary_contact_id: Number(data.primary_contact_id),
            owner_membership_id: Number(data.owner_membership_id),
            team_id: data.team_id ? Number(data.team_id) : null,
            priority: data.priority,
            amount: data.amount,
            currency: data.currency.trim().toUpperCase(),
            expected_close_date: data.expected_close_date || null,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: onSaved,
        };

        if (mode === 'edit') {
            form.put(`/deals/${deal.id}`, options);
        } else {
            form.post('/deals', options);
        }
    }

    function fieldError(name) {
        return form.errors[name]
            ? <small className="deals-field-error" role="alert">{form.errors[name]}</small>
            : null;
    }

    const title = isView ? 'Deal details' : `${mode === 'edit' ? 'Edit' : 'Create'} deal`;

    return (
        <div
            className="deals-modal-backdrop"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget && !form.processing) {
                    onClose();
                }
            }}
        >
            <section className="deals-modal" role="dialog" aria-modal="true" aria-labelledby="deals-modal-title">
                <header className="deals-modal-header">
                    <div>
                        <span className="deals-modal-kicker">SALES PIPELINE</span>
                        <h2 id="deals-modal-title">{title}</h2>
                        <p>{isView ? 'Review this opportunity.' : 'Add the opportunity details below.'}</p>
                    </div>
                    <button
                        type="button"
                        className="deals-modal-close"
                        onClick={onClose}
                        aria-label="Close dialog"
                        disabled={form.processing}
                    >
                        <Icon name="close" size={18} />
                    </button>
                </header>

                <form onSubmit={submit} noValidate>
                    <div className="deals-modal-body">
                        <label className="deals-modal-field deals-modal-field-wide">
                            <span>Deal title <b>*</b></span>
                            <input
                                className={`form-control${form.errors.name ? ' is-invalid' : ''}`}
                                name="name"
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.target.value)}
                                placeholder="e.g. Annual platform agreement"
                                required
                                maxLength={200}
                                readOnly={isView}
                            />
                            {fieldError('name')}
                        </label>
                        <label className="deals-modal-field">
                            <span>Company <b>*</b></span>
                            <select
                                className={`form-select${form.errors.company_id ? ' is-invalid' : ''}`}
                                name="company_id"
                                value={form.data.company_id}
                                onChange={updateField}
                                required
                                disabled={isView}
                            >
                                <option value="">Select company</option>
                                {companies.map((company) => (
                                    <option value={String(company.id)} key={company.id}>{company.name}</option>
                                ))}
                            </select>
                            {fieldError('company_id')}
                        </label>
                        <label className="deals-modal-field">
                            <span>Contact person <b>*</b></span>
                            <select
                                className={`form-select${form.errors.primary_contact_id ? ' is-invalid' : ''}`}
                                name="primary_contact_id"
                                value={form.data.primary_contact_id}
                                onChange={(event) => form.setData('primary_contact_id', event.target.value)}
                                required
                                disabled={isView || availableContacts.length === 0}
                            >
                                <option value="">Select contact</option>
                                {availableContacts.map((contact) => (
                                    <option value={String(contact.id)} key={contact.id}>{contact.name}</option>
                                ))}
                            </select>
                            {fieldError('primary_contact_id')}
                        </label>
                        <label className="deals-modal-field">
                            <span>Deal value <b>*</b></span>
                            <div className="deals-value-input">
                                <span>{form.data.currency || '$'}</span>
                                <input
                                    className={`form-control${form.errors.amount ? ' is-invalid' : ''}`}
                                    name="amount"
                                    type="number"
                                    min="0"
                                    step="0.0001"
                                    value={form.data.amount}
                                    onChange={(event) => form.setData('amount', event.target.value)}
                                    placeholder="0"
                                    required
                                    readOnly={isView}
                                />
                            </div>
                            {fieldError('amount')}
                        </label>
                        <label className="deals-modal-field">
                            <span>Currency <b>*</b></span>
                            <input
                                className={`form-control${form.errors.currency ? ' is-invalid' : ''}`}
                                name="currency"
                                value={form.data.currency}
                                onChange={(event) => form.setData('currency', event.target.value.toUpperCase())}
                                placeholder="USD"
                                maxLength={3}
                                required
                                readOnly={isView}
                            />
                            {fieldError('currency')}
                        </label>
                        <label className="deals-modal-field">
                            <span>Expected close date</span>
                            <input
                                className={`form-control${form.errors.expected_close_date ? ' is-invalid' : ''}`}
                                name="expected_close_date"
                                type="date"
                                value={form.data.expected_close_date}
                                onChange={(event) => form.setData('expected_close_date', event.target.value)}
                                readOnly={isView}
                            />
                            {fieldError('expected_close_date')}
                        </label>
                        {pipelines.length > 1 && (
                            <label className="deals-modal-field">
                                <span>Pipeline <b>*</b></span>
                                <select
                                    className={`form-select${form.errors.pipeline_id ? ' is-invalid' : ''}`}
                                    name="pipeline_id"
                                    value={form.data.pipeline_id}
                                    onChange={updateField}
                                    disabled={isView}
                                >
                                    {pipelines.map((pipeline) => (
                                        <option value={String(pipeline.id)} key={pipeline.id}>{pipeline.name}</option>
                                    ))}
                                </select>
                                {fieldError('pipeline_id')}
                            </label>
                        )}
                        <label className="deals-modal-field">
                            <span>Pipeline stage <b>*</b></span>
                            <select
                                className={`form-select${form.errors.stage_id ? ' is-invalid' : ''}`}
                                name="stage_id"
                                value={form.data.stage_id}
                                onChange={(event) => form.setData('stage_id', event.target.value)}
                                disabled={isView}
                                required
                            >
                                {availableStages.map((stage) => (
                                    <option value={String(stage.id)} key={stage.id}>{stage.name}</option>
                                ))}
                            </select>
                            {fieldError('stage_id')}
                        </label>
                        <label className="deals-modal-field">
                            <span>Assigned owner <b>*</b></span>
                            <select
                                className={`form-select${form.errors.owner_membership_id ? ' is-invalid' : ''}`}
                                name="owner_membership_id"
                                value={form.data.owner_membership_id}
                                onChange={(event) => form.setData('owner_membership_id', event.target.value)}
                                disabled={isView}
                                required
                            >
                                {owners.map((owner) => (
                                    <option value={String(owner.id)} key={owner.id}>{owner.name}</option>
                                ))}
                            </select>
                            {fieldError('owner_membership_id')}
                        </label>
                        {teams.length > 0 && (
                            <label className="deals-modal-field">
                                <span>Team</span>
                                <select
                                    className={`form-select${form.errors.team_id ? ' is-invalid' : ''}`}
                                    name="team_id"
                                    value={form.data.team_id}
                                    onChange={(event) => form.setData('team_id', event.target.value)}
                                    disabled={isView}
                                >
                                    <option value="">No team</option>
                                    {teams.map((team) => (
                                        <option value={String(team.id)} key={team.id}>{team.name}</option>
                                    ))}
                                </select>
                                {fieldError('team_id')}
                            </label>
                        )}
                        <label className="deals-modal-field">
                            <span>Priority <b>*</b></span>
                            <select
                                className={`form-select${form.errors.priority ? ' is-invalid' : ''}`}
                                name="priority"
                                value={form.data.priority}
                                onChange={(event) => form.setData('priority', event.target.value)}
                                disabled={isView}
                            >
                                <option value="high">High</option>
                                <option value="medium">Medium</option>
                                <option value="low">Low</option>
                            </select>
                            {fieldError('priority')}
                        </label>
                    </div>

                    <footer className="deals-modal-footer">
                        {isView ? (
                            <>
                                <button type="button" className="deals-modal-cancel" onClick={onClose} disabled={form.processing}>Close</button>
                                <button type="button" className="btn deals-primary-button" onClick={onEdit}>
                                    <svg className="deals-edit-icon" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="m14 5 5 5M4 20l4.2-.8L20 7.4 16.6 4 4.8 15.8 4 20Z" />
                                    </svg>
                                    Edit deal
                                </button>
                            </>
                        ) : (
                            <>
                                <button type="button" className="deals-modal-cancel" onClick={onClose} disabled={form.processing}>Cancel</button>
                                <button type="submit" className="btn deals-primary-button" disabled={form.processing}>
                                    <Icon name={mode === 'edit' ? 'checkSquare' : 'plus'} size={15} />
                                    {form.processing
                                        ? 'Saving...'
                                        : mode === 'edit'
                                            ? 'Save changes'
                                            : 'Create deal'}
                                </button>
                            </>
                        )}
                    </footer>
                </form>
            </section>
        </div>
    );
}
