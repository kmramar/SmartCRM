import Icon from './Icon';

export default function MetricCard({ label, value, change, note, icon, tone }) {
    return (
        <article className="metric-card">
            <div className="metric-card-top">
                <span className="metric-label">{label}</span>
                <span className={`metric-icon metric-icon-${tone}`}><Icon name={icon} size={19} /></span>
            </div>
            <div className="metric-value">{value}</div>
            <div className="metric-foot">
                {change && <span className="metric-change"><Icon name="arrowUpRight" size={14} />{change}</span>}
                <span>{note}</span>
            </div>
        </article>
    );
}
