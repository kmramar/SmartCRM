import Icon from './Icon';
import { formatDate, humanize } from '../reports/reportFormat';

const tones = ['blue', 'green', 'amber', 'violet', 'pink'];

function initials(name) {
    return String(name ?? '?').split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part.charAt(0).toUpperCase()).join('') || '?';
}

export default function RecentLeads({ leads = [] }) {
    return (
        <section className="surface-card leads-card" aria-labelledby="leads-heading">
            <div className="section-heading leads-heading">
                <div>
                    <div className="eyebrow">YOUR PIPELINE</div>
                    <h2 id="leads-heading">Recent leads</h2>
                </div>
                <a className="text-link" href="/leads">View all <Icon name="arrowUpRight" size={14} /></a>
            </div>
            {leads.length === 0 ? (
                <div className="dashboard-empty">
                    <strong>No leads yet</strong>
                    <span>New leads will appear here once they are added.</span>
                </div>
            ) : (
                <div className="table-responsive leads-table-wrap">
                    <table className="table leads-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Lead</th>
                                <th scope="col">Company</th>
                                <th scope="col">Status</th>
                                <th scope="col">Assigned to</th>
                                <th scope="col">Date added</th>
                            </tr>
                        </thead>
                        <tbody>
                            {leads.map((lead, index) => (
                                <tr key={lead.id}>
                                    <td>
                                        <div className="lead-person">
                                            <span className={`lead-avatar avatar-${tones[index % tones.length]}`}>{initials(lead.name)}</span>
                                            <span className="lead-identity"><strong>{lead.name}</strong><small>{lead.source ? humanize(lead.source) : '—'}</small></span>
                                        </div>
                                    </td>
                                    <td className="company-cell">{lead.companyName ?? '—'}</td>
                                    <td><span className={`status-badge status-${lead.status}`}>{humanize(lead.status)}</span></td>
                                    <td>
                                        <span className="assignee"><span className="assignee-avatar">{initials(lead.ownerName)}</span>{lead.ownerName}</span>
                                    </td>
                                    <td className="date-cell">{formatDate(lead.createdAt)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
