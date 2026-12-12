import { useEffect, useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import DealModal from '../../components/deals/DealModal';
import DealStageColumn from '../../components/deals/DealStageColumn';
import DealSummaryCards from '../../components/deals/DealSummaryCards';
import DealsToolbar from '../../components/deals/DealsToolbar';
import DashboardHeader from '../../components/dashboard/DashboardHeader';
import DashboardSidebar from '../../components/dashboard/DashboardSidebar';
import Icon from '../../components/dashboard/Icon';
import { DEAL_PRIORITIES, STAGE_WEIGHTS, todayDate } from '../../components/deals/dealOptions';
import '../../../css/deals.css';

const emptyFilters = { search: '', stage: '', owner: '', priority: '' };

function sumValues(deals) {
    return deals.reduce((total, deal) => total + deal.value, 0);
}

function normalizeDeal(deal) {
    if (!deal) {
        return null;
    }

    const priority = String(deal.priority ?? 'medium');
    const stage = deal.stage?.name ?? '';
    const owner = deal.owner_membership?.user?.name
        ?? deal.ownerMembership?.user?.name
        ?? 'Unassigned';

    return {
        id: deal.id,
        title: deal.name ?? deal.title ?? '',
        name: deal.name ?? deal.title ?? '',
        companyId: String(deal.company_id ?? deal.company?.id ?? ''),
        contactId: String(deal.primary_contact_id ?? deal.contact?.id ?? ''),
        value: Number(deal.amount ?? deal.value ?? 0),
        amount: String(deal.amount ?? deal.value ?? '0'),
        closeDate: deal.expected_close_date ?? deal.closeDate ?? '',
        stage,
        stageId: String(deal.stage_id ?? deal.stage?.id ?? ''),
        pipelineId: String(deal.pipeline_id ?? deal.pipeline?.id ?? ''),
        owner,
        ownerMembershipId: String(deal.owner_membership_id ?? deal.owner_membership?.id ?? ''),
        teamId: deal.team_id ?? deal.team?.id ?? null,
        priority: priority.charAt(0).toUpperCase() + priority.slice(1),
        currency: deal.currency ?? '',
        closedAt: deal.closed_at ?? deal.closedAt ?? null,
    };
}

export default function DealsIndex() {
    const { props } = usePage();
    const {
        deals: dealPagination,
        pipelines = [],
        companies = [],
        contacts = [],
        owners = [],
        teams = [],
        defaultCurrency = null,
        filters: serverFilters = emptyFilters,
        counts = {},
        selectedDeal = null,
    } = props;

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [filters, setFilters] = useState({
        search: serverFilters.search ?? '',
        stage: serverFilters.stage_id ? String(serverFilters.stage_id) : '',
        owner: serverFilters.owner_membership_id ? String(serverFilters.owner_membership_id) : '',
        priority: serverFilters.priority ?? '',
    });
    const [modal, setModal] = useState(null);
    const [dropTargetStage, setDropTargetStage] = useState(null);

    const stageOptions = useMemo(() => {
        const stages = new Map();
        pipelines.forEach((pipeline) => {
            (pipeline.stages ?? []).forEach((stage) => {
                stages.set(String(stage.id), stage);
            });
        });
        return [...stages.values()].sort((a, b) => a.sort_order - b.sort_order);
    }, [pipelines]);
    const stageNames = useMemo(() => [...new Set(stageOptions.map((stage) => stage.name))], [stageOptions]);
    const defaultPipeline = pipelines.find((pipeline) => pipeline.is_default) ?? pipelines[0] ?? null;
    const stageNameById = useMemo(() => new Map(stageOptions.map((stage) => [String(stage.id), stage.name])), [stageOptions]);

    const deals = useMemo(() => (dealPagination?.data ?? []).map(normalizeDeal), [dealPagination]);
    const filteredDeals = deals;
    const currentMonth = todayDate().slice(0, 7);
    const openStages = stageOptions.filter((stage) => !stage.is_won && !stage.is_lost).map((stage) => stage.name);
    const openDeals = deals.filter((deal) => openStages.includes(deal.stage));
    const totals = {
        pipelineValue: sumValues(openDeals),
        weightedForecast: openDeals.reduce((total, deal) => total + deal.value * STAGE_WEIGHTS[deal.stage], 0),
        wonThisMonth: sumValues(deals.filter((deal) => deal.stage === 'Won' && deal.closedAt?.startsWith(currentMonth))),
        openDeals: counts.open ?? openDeals.length,
    };

    const filterKey = JSON.stringify(filters);
    const serverFilterKey = JSON.stringify({
        search: serverFilters.search ?? '',
        stage: serverFilters.stage_id ? String(serverFilters.stage_id) : '',
        owner: serverFilters.owner_membership_id ? String(serverFilters.owner_membership_id) : '',
        priority: serverFilters.priority ?? '',
    });

    useEffect(() => {
        if (filterKey === serverFilterKey) {
            return undefined;
        }

        const timeout = window.setTimeout(() => {
            router.get('/deals', {
                search: filters.search || undefined,
                stage_id: filters.stage || undefined,
                owner_membership_id: filters.owner || undefined,
                priority: filters.priority || undefined,
            }, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 250);

        return () => window.clearTimeout(timeout);
    }, [filterKey, serverFilterKey]);

    useEffect(() => {
        if (!selectedDeal) {
            setModal((current) => current?.mode === 'view' ? null : current);
            return;
        }

        setModal((current) => ({
            mode: current?.mode === 'edit' ? 'edit' : 'view',
            deal: normalizeDeal(selectedDeal),
        }));
    }, [selectedDeal]);

    function updateFilter(key, value) {
        setFilters((current) => ({ ...current, [key]: value }));
    }

    function changeStage(dealId, stage) {
        const stageRecord = stageOptions.find((option) => option.name === stage);
        if (!stageRecord) {
            return;
        }

        router.patch(`/deals/${dealId}/stage`, {
            stage_id: stageRecord.id,
        }, {
            preserveScroll: true,
        });
    }

    function startDrag(event, dealId) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(dealId));
    }

    function dragOverColumn(event, stage) {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        setDropTargetStage(stage);
    }

    function leaveColumn(event) {
        if (!event.currentTarget.contains(event.relatedTarget)) {
            setDropTargetStage(null);
        }
    }

    function dropOnColumn(event, stage) {
        event.preventDefault();
        const dealId = event.dataTransfer.getData('text/plain');
        if (dealId) {
            changeStage(dealId, stage);
        }
        setDropTargetStage(null);
    }

    function closeModal() {
        setModal(null);
        if (selectedDeal) {
            router.get('/deals', {}, {
                preserveScroll: true,
                preserveState: false,
                replace: true,
            });
        }
    }

    function openDealModal(mode, deal = null) {
        const presentedDeal = deal ? normalizeDeal(deal) : null;
        setModal({ mode, deal: presentedDeal });

        if (mode !== 'create' && deal?.id) {
            router.get(`/deals/${deal.id}`, {}, {
                preserveScroll: true,
                preserveState: true,
                replace: false,
            });
        }
    }

    return (
        <>
            <Head title="Deals & Sales Pipeline" />
            <div className={`crm-shell${sidebarOpen ? ' sidebar-visible' : ''}`}>
                <DashboardSidebar
                    isOpen={sidebarOpen}
                    onClose={() => setSidebarOpen(false)}
                    activeItem="Deals"
                />
                {sidebarOpen && (
                    <button
                        className="sidebar-backdrop"
                        type="button"
                        aria-label="Close navigation"
                        onClick={() => setSidebarOpen(false)}
                    />
                )}
                <div className="crm-main">
                    <DashboardHeader onMenuClick={() => setSidebarOpen(true)} />
                    <main className="dashboard-content deals-content">
                        <div className="deals-page-heading">
                            <div>
                                <div className="eyebrow">REVENUE MANAGEMENT</div>
                                <h2>Deals &amp; Sales Pipeline</h2>
                                <p>Keep opportunities moving from first conversation to close.</p>
                            </div>
                            <button type="button" className="btn deals-primary-button" onClick={() => openDealModal('create')}>
                                <Icon name="plus" size={17} />
                                Create Deal
                            </button>
                        </div>

                        <DealSummaryCards totals={totals} />

                        <DealsToolbar
                            filters={filters}
                            resultCount={filteredDeals.length}
                            stageOptions={stageOptions}
                            ownerOptions={owners}
                            priorityOptions={DEAL_PRIORITIES}
                            onChange={updateFilter}
                            onClear={() => setFilters({ ...emptyFilters })}
                        />

                        <div className="deals-board-heading">
                            <div>
                                <h2>Pipeline stages</h2>
                                <p>Drag a deal into another stage to update its progress.</p>
                            </div>
                            <span>{filteredDeals.length} {filteredDeals.length === 1 ? 'deal' : 'deals'} shown</span>
                        </div>

                        <div className="deals-board-scroll">
                            <div className="deals-board">
                                {stageNames.map((stage) => (
                                    <DealStageColumn
                                        key={stage}
                                        stage={stage}
                                        deals={filteredDeals.filter((deal) => deal.stage === stage)}
                                        companies={companies}
                                        contacts={contacts}
                                        hasFilters={Object.values(filters).some(Boolean)}
                                        isDropTarget={dropTargetStage === stage}
                                        onView={(deal) => openDealModal('view', deal)}
                                        onEdit={(deal) => openDealModal('edit', deal)}
                                        onDragStart={startDrag}
                                        onDragEnd={() => {
                                            setDropTargetStage(null);
                                        }}
                                        onDragOver={dragOverColumn}
                                        onDragLeave={leaveColumn}
                                        onDrop={dropOnColumn}
                                    />
                                ))}
                            </div>
                        </div>

                        <footer className="dashboard-footer deals-footer">
                            <span>© 2026 SmartCRM</span>
                            <span>Sales pipeline overview</span>
                        </footer>
                    </main>
                </div>
            </div>
            {modal && (
                <DealModal
                    key={`${modal.mode}-${modal.deal?.id ?? 'new'}`}
                    mode={modal.mode}
                    deal={modal.deal}
                    companies={companies}
                    contacts={contacts}
                    owners={owners}
                    teams={teams}
                    pipelines={pipelines}
                    defaultPipeline={defaultPipeline}
                    stageOptions={stageOptions}
                    defaultCurrency={defaultCurrency}
                    onClose={closeModal}
                    onSaved={closeModal}
                    onEdit={() => setModal((current) => ({ ...current, mode: 'edit' }))}
                />
            )}
        </>
    );
}
