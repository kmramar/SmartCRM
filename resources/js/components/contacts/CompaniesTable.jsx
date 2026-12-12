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

function websiteHref(website) {
    return website.startsWith('http') ? website : `https://${website}`;
}

export default function CompaniesTable({ companies, onView, onEdit, onDelete, deleting }) {
    return (
        <div className="table-responsive contacts-table-scroll">
            <table className="table align-middle mb-0 contacts-table companies-table">
                <thead>
                    <tr>
                        <th scope="col">Company name</th>
                        <th scope="col">Industry</th>
                        <th scope="col">Website</th>
                        <th scope="col">Phone</th>
                        <th scope="col">Contacts</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span className="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    {companies.length > 0 ? companies.map((company) => (
                        <tr key={company.id}>
                            <td>
                                <span className={`contacts-company-avatar contacts-avatar-${company.avatarTone}`}>
                                    {initials(company.name ?? '')}
                                </span>
                                <strong className="contacts-person-name">{company.name}</strong>
                            </td>
                            <td className="contacts-muted-cell">{company.industry}</td>
                            <td>
                                {company.website ? (
                                    <a className="contacts-website" href={websiteHref(company.website)} target="_blank" rel="noreferrer">
                                        {company.website}
                                    </a>
                                ) : <span className="contacts-muted-cell">-</span>}
                            </td>
                            <td className="contacts-muted-cell">{company.phone}</td>
                            <td><span className="contacts-count-pill">{company.contactCount}</span></td>
                            <td>
                                <span className={`contacts-status contacts-status-${statusSlug(company.status)}`}>
                                    <i />
                                    {statusLabel(company.status)}
                                </span>
                            </td>
                            <td>
                                <RecordActions
                                    label={company.name}
                                    onView={() => onView(company)}
                                    onEdit={() => onEdit(company)}
                                    onDelete={() => onDelete(company)}
                                    disabled={deleting}
                                />
                            </td>
                        </tr>
                    )) : (
                        <tr>
                            <td className="contacts-empty-state" colSpan="7">
                                <strong>No companies found</strong>
                                <span>Try changing your search or filters.</span>
                            </td>
                        </tr>
                    )}
                </tbody>
            </table>
        </div>
    );
}
