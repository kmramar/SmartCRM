import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import DashboardHeader from '../../components/dashboard/DashboardHeader';
import DashboardSidebar from '../../components/dashboard/DashboardSidebar';
import Icon from '../../components/dashboard/Icon';
import LeadModal from '../../components/leads/LeadModal';
import LeadsTable from '../../components/leads/LeadsTable';
import LeadsToolbar from '../../components/leads/LeadsToolbar';
import LeadSummaryCards from '../../components/leads/LeadSummaryCards';
import '../../../css/leads.css';

const emptyFilters = { search: '', status: '', source: '', owner: '' };

function normalizedFilters(filters = {}) {
    return {
        search: filters.search ?? '',
        status: filters.status ?? '',
        source: filters.source ?? '',
        owner: filters.owner === null || filters.owner === undefined ? '' : String(filters.owner),
    };
}

function queryFilters(filters, page) {
    const query = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== '')
    );

    if (page > 1) {
        query.page = page;
    }

    return query;
}

function leadWithPresentation(lead) {
    return {
        ...lead,
        avatarTone: ['blue', 'green', 'violet', 'amber', 'pink'][Number(lead.id) % 5],
    };
}

export default function LeadsIndex({
    leads: leadPagination = {},
    counts = {},
    filters: serverFilters = emptyFilters,
    sources = [],
    owners = [],
    selectedLead = null,
}) {
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [filters, setFilters] = useState(() => normalizedFilters(serverFilters));
    const [modal, setModal] = useState(null);
    const [deletingLeadId, setDeletingLeadId] = useState(null);
    const { tenantContext } = usePage().props;
    const activeMembershipId = tenantContext?.membership?.id;
    const leads = (leadPagination.data ?? []).map(leadWithPresentation);
    const currentPage = leadPagination.current_page ?? 1;
    const pageCount = Math.max(1, leadPagination.last_page ?? 1);
    const pageSize = leadPagination.per_page ?? 15;
    const totalCount = leadPagination.total ?? 0;
    const filtersKey = JSON.stringify(filters);
    const serverFiltersValue = normalizedFilters(serverFilters);
    const serverFiltersKey = JSON.stringify(serverFiltersValue);
    const hasFilters = Object.values(filters).some(Boolean);

    useEffect(() => {
        if (filtersKey !== serverFiltersKey) {
            setFilters(serverFiltersValue);
        }
    }, [filtersKey, serverFiltersKey]);

    useEffect(() => {
        if (filtersKey === serverFiltersKey) {
            return undefined;
        }

        const timeout = window.setTimeout(() => {
            router.get('/leads', queryFilters(filters, 1), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 250);

        return () => window.clearTimeout(timeout);
    }, [filtersKey, serverFiltersKey]);

    useEffect(() => {
        if (selectedLead) {
            setModal({ mode: 'view', lead: leadWithPresentation(selectedLead) });
        } else {
            setModal((current) => current?.mode === 'view' ? null : current);
        }
    }, [selectedLead]);

    function updateFilter(key, value) {
        setFilters((current) => ({ ...current, [key]: value }));
    }

    function changePage(page) {
        router.get('/leads', queryFilters(filters, page), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    function openView(lead) {
        setModal({ mode: 'view', lead });
        router.get(`/leads/${lead.id}`, queryFilters(filters, currentPage), {
            preserveState: true,
            preserveScroll: true,
        });
    }

    function closeModal() {
        if (modal?.mode === 'view') {
            setModal(null);
            router.get('/leads', queryFilters(filters, currentPage), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });

            return;
        }

        setModal(null);
    }

    function deleteLead(lead) {
        if (deletingLeadId !== null || !window.confirm(`Delete "${lead.full_name}"?`)) {
            return;
        }

        setDeletingLeadId(lead.id);
        router.delete(`/leads/${lead.id}`, {
            preserveScroll: true,
            onFinish: () => setDeletingLeadId(null),
        });
    }

    return (
        <>
            <Head title="Leads" />
            <div className={`crm-shell${sidebarOpen ? ' sidebar-visible' : ''}`}>
                <DashboardSidebar
                    isOpen={sidebarOpen}
                    onClose={() => setSidebarOpen(false)}
                    activeItem="Leads"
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
                    <main className="dashboard-content leads-content">
                        <div className="leads-page-heading">
                            <div>
                                <div className="eyebrow">SALES PIPELINE</div>
                                <h2>Leads</h2>
                                <p>Track prospects and keep your next opportunity moving.</p>
                            </div>
                            <button
                                type="button"
                                className="btn leads-add-button"
                                onClick={() => setModal({ mode: 'create', lead: null })}
                            >
                                <Icon name="plus" size={17} />
                                Add lead
                            </button>
                        </div>

                        <LeadSummaryCards counts={{
                            total: counts.total ?? 0,
                            new: counts.new ?? 0,
                            contacted: counts.contacted ?? 0,
                            qualified: counts.qualified ?? 0,
                        }} />

                        <LeadsToolbar
                            filters={filters}
                            onFilterChange={updateFilter}
                            sources={sources}
                            owners={owners}
                            resultCount={totalCount}
                        />

                        <LeadsTable
                            leads={leads}
                            page={currentPage}
                            pageCount={pageCount}
                            pageSize={pageSize}
                            totalCount={totalCount}
                            onPageChange={changePage}
                            onView={openView}
                            onEdit={(lead) => setModal({ mode: 'edit', lead })}
                            onDelete={deleteLead}
                            deletingLeadId={deletingLeadId}
                            hasFilters={hasFilters}
                        />

                        <footer className="dashboard-footer leads-footer">
                            <span>© 2026 SmartCRM</span>
                            <span>Lead pipeline overview</span>
                        </footer>
                    </main>
                </div>
            </div>
            {modal && (
                <LeadModal
                    key={`${modal.mode}-${modal.lead?.id ?? 'new'}`}
                    mode={modal.mode}
                    lead={modal.lead}
                    onClose={closeModal}
                    onSuccess={() => setModal(null)}
                    sources={sources}
                    owners={owners}
                    defaultOwnerId={activeMembershipId}
                />
            )}
        </>
    );
}
