import Icon from './Icon';
import CategoryBarChart from '../charts/CategoryBarChart';
import { formatMoney, formatNumber } from '../reports/reportFormat';

const STAGE_FILLS = {
    won: '#37a679',
    lost: '#b42318',
    open: '#3d5af1',
};

function stageFill(stage) {
    if (stage.isWon) {
        return STAGE_FILLS.won;
    }

    if (stage.isLost) {
        return STAGE_FILLS.lost;
    }

    return STAGE_FILLS.open;
}

export default function PipelineSnapshot({ pipeline, summary }) {
    const stages = pipeline?.stages ?? [];
    const pipelineNames = [...new Set(stages.map((stage) => stage.pipelineName).filter(Boolean))];
    const multiplePipelines = pipelineNames.length > 1;

    const groups = multiplePipelines
        ? pipelineNames.map((name) => ({
            name,
            stages: stages.filter((stage) => stage.pipelineName === name),
        }))
        : [{ name: pipelineNames[0] ?? null, stages }];

    return (
        <section className="surface-card goal-card" aria-labelledby="pipeline-heading">
            <div className="section-heading">
                <div>
                    <div className="eyebrow">SALES PIPELINE</div>
                    <h2 id="pipeline-heading">Deals by stage</h2>
                    <p>
                        Current pipeline snapshot.
                        {multiplePipelines
                            ? ` Pipelines: ${pipelineNames.join(', ')}.`
                            : pipelineNames[0] ? ` Pipeline: ${pipelineNames[0]}.` : ''}
                        {' '}Won: {formatNumber(pipeline?.wonInPeriod ?? 0)} · Lost: {formatNumber(pipeline?.lostInPeriod ?? 0)} in period.
                    </p>
                </div>
            </div>
            {stages.length > 0 ? (
                <>
                    {groups.map((group) => (
                        <div key={group.name ?? 'pipeline'} className="dashboard-pipeline-chart">
                            {multiplePipelines && <h3 className="dashboard-pipeline-chart-title">{group.name}</h3>}
                            <CategoryBarChart
                                bare
                                horizontal
                                height={Math.max(150, group.stages.length * 32 + 24)}
                                emptyClassName="dashboard-empty"
                                data={group.stages.map((stage) => ({
                                    label: stage.name,
                                    value: Number(stage.count ?? 0),
                                    fill: stageFill(stage),
                                }))}
                                series={[{ key: 'value', label: 'Deals' }]}
                            />
                        </div>
                    ))}
                    <div className="dashboard-stage-list">
                        {stages.map((stage) => (
                            <div className="dashboard-stage-row" key={stage.stageId}>
                                <span className="dashboard-stage-name">
                                    {stage.name}
                                    {stage.isWon && <span className="reports-badge">Won</span>}
                                    {stage.isLost && <span className="reports-badge">Lost</span>}
                                </span>
                                <span className="dashboard-stage-count">{formatNumber(stage.count)}</span>
                                <span className="dashboard-stage-amounts">
                                    {(stage.amountsByCurrency ?? []).map((amount) => (
                                        <span key={amount.currency}>{formatMoney(amount.amount, amount.currency)}</span>
                                    ))}
                                </span>
                            </div>
                        ))}
                    </div>
                </>
            ) : (
                <div className="dashboard-empty">
                    <strong>No deals yet</strong>
                    <span>Deals will appear here by pipeline stage.</span>
                </div>
            )}
            <div className="dashboard-stage-foot">
                <span>Open deals: {formatNumber(summary?.dealsOpen ?? 0)} · Won (all time): {formatNumber(summary?.dealsWonTotal ?? 0)}</span>
                <a href="/reports?report=pipeline">View pipeline report <Icon name="arrowUpRight" size={14} /></a>
            </div>
        </section>
    );
}
