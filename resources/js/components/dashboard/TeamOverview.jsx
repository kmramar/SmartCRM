import Icon from './Icon';
import { formatMoney, formatNumber } from '../reports/reportFormat';

export default function TeamOverview({ owners = [] }) {
    return (
        <section className="surface-card" aria-labelledby="team-overview-heading">
            <div className="section-heading">
                <div>
                    <div className="eyebrow">TEAM OVERVIEW</div>
                    <h2 id="team-overview-heading">Team performance</h2>
                    <p>Top owners by won deals in the selected period. Amounts stay separated by currency.</p>
                </div>
                <a className="text-link" href="/reports?report=team">View team report <Icon name="arrowUpRight" size={14} /></a>
            </div>
            {owners.length === 0 ? (
                <div className="dashboard-empty">
                    <strong>No team activity yet</strong>
                    <span>Owner performance will appear here once activity is recorded.</span>
                </div>
            ) : (
                <div className="table-responsive">
                    <table className="table align-middle mb-0 dashboard-table">
                        <thead>
                            <tr>
                                <th scope="col">Owner</th>
                                <th scope="col" className="num">Leads</th>
                                <th scope="col" className="num">Won deals</th>
                                <th scope="col">Won amount</th>
                                <th scope="col" className="num">Open deals</th>
                                <th scope="col" className="num">Tasks completed</th>
                                <th scope="col" className="num">Tasks overdue</th>
                                <th scope="col" className="num">Activities completed</th>
                            </tr>
                        </thead>
                        <tbody>
                            {owners.map((owner) => (
                                <tr key={owner.ownerMembershipId}>
                                    <td><strong>{owner.ownerName}</strong></td>
                                    <td className="num">{formatNumber(owner.leadsCreated)}</td>
                                    <td className="num">{formatNumber(owner.dealsWon)}</td>
                                    <td>
                                        {(owner.wonAmountsByCurrency ?? []).length > 0
                                            ? owner.wonAmountsByCurrency.map((amount) => (
                                                <div key={amount.currency}>{formatMoney(amount.amount, amount.currency)}</div>
                                            ))
                                            : '—'}
                                    </td>
                                    <td className="num">{formatNumber(owner.openDeals)}</td>
                                    <td className="num">{formatNumber(owner.tasksCompleted)}</td>
                                    <td className="num">{formatNumber(owner.tasksOverdue)}</td>
                                    <td className="num">{formatNumber(owner.activitiesCompleted)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
