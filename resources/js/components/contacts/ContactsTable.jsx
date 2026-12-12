import RecordActions from './RecordActions';

function initials(name) {
    return name.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
}

function statusLabel(status) {
    return status.charAt(0).toUpperCase() + status.slice(1);
}

function statusSlug(status) {
    return status.toLowerCase();
}

export default function ContactsTable({ contacts, onView, onEdit, onDelete, deleting }) {
    return (
        <div className="table-responsive contacts-table-scroll">
            <table className="table align-middle mb-0 contacts-table">
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Email</th>
                        <th scope="col">Phone</th>
                        <th scope="col">Company</th>
                        <th scope="col">Job title</th>
                        <th scope="col">Status</th>
                        <th scope="col">Created date</th>
                        <th scope="col"><span className="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    {contacts.length > 0 ? contacts.map((contact) => (
                        <tr key={contact.id}>
                            <td>
                                <span className={`contacts-person-avatar contacts-avatar-${contact.avatarTone}`}>
                                    {initials(contact.name ?? '')}
                                </span>
                                <strong className="contacts-person-name">{contact.name}</strong>
                            </td>
                            <td className="contacts-muted-cell">{contact.email}</td>
                            <td className="contacts-muted-cell">{contact.phone}</td>
                            <td className="contacts-company-name">
                                {contact.companyAssociations.length > 0
                                    ? contact.companyAssociations.map((company) => (
                                        <span key={company.id} className="contacts-associated-company">
                                            {company.name}
                                            {company.is_primary && <b>Primary</b>}
                                            {company.archived && <i>Archived</i>}
                                        </span>
                                    ))
                                    : 'Unassigned'}
                            </td>
                            <td className="contacts-muted-cell">{contact.jobTitle}</td>
                            <td>
                                <span className={`contacts-status contacts-status-${statusSlug(contact.status)}`}>
                                    <i />
                                    {statusLabel(contact.status)}
                                </span>
                            </td>
                            <td className="contacts-muted-cell">{contact.createdAt}</td>
                            <td>
                                <RecordActions
                                    label={contact.name}
                                    onView={() => onView(contact)}
                                    onEdit={() => onEdit(contact)}
                                    onDelete={() => onDelete(contact)}
                                    disabled={deleting}
                                />
                            </td>
                        </tr>
                    )) : (
                        <tr>
                            <td className="contacts-empty-state" colSpan="8">
                                <strong>No contacts found</strong>
                                <span>Try changing your search or filters.</span>
                            </td>
                        </tr>
                    )}
                </tbody>
            </table>
        </div>
    );
}
