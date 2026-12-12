import Icon from './Icon';
import { formatDate, formatMoney } from '../reports/reportFormat';

export default function RecentDeals({ deals = [] }) {
    return (
        <section className="surface-card" aria-labelledby="recent-deals-heading">
            <div className="section-heading">
                <div>
                    <div className="eyebrow">LATEST ACTIVITY</div>
                    <h2 id="recent-deals-heading">Recent deals</h2>
                    <p>Most recently updated deals in your workspace.</p>
                </div>
                <a className="text-link" href="/deals">View all <Icon name="arrowUpRight" size={14} /></a>
            </div>
            {deals.length === 0 ? (
                <div className="dashboard-empty">
                    <strong>No deals yet</strong>
                    <span>Deals will appear here once they are created.</span>
                </div>
            ) : (
                <div className="table-responsive">
                    <table className="table align-middle mb-0 dashboard-table">
                        <thead>
                            <tr>
                                <th scope="col">Deal</th>
                                <th scope="col">Company</th>
                                <th scope="col">Amount</th>
                                <th scope="col">Stage</th>
                                <th scope="col">Owner</th>
                                <th scope="col">Expected close</th>
                            </tr>
                        </thead>
                        <tbody>
                            {deals.map((deal) => (
                                <tr key={deal.id}>
                                    <td><strong>{deal.name}</strong></td>
                                    <td>{deal.companyName ?? '—'}</td>
                                    <td className="num">{formatMoney(deal.amount, deal.currency)}</td>
                                    <td>{deal.stageName ? <span className="reports-badge">{deal.stageName}</span> : '—'}</td>
                                    <td>{deal.ownerName}</td>
                                    <td>{formatDate(deal.expectedCloseDate)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
