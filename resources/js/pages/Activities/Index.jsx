import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import ActivityCalendar from '../../components/activities/ActivityCalendar';
import ActivityDeleteDialog from '../../components/activities/ActivityDeleteDialog';
import ActivityFilters from '../../components/activities/ActivityFilters';
import ActivityModal from '../../components/activities/ActivityModal';
import ActivitySummaryCards from '../../components/activities/ActivitySummaryCards';
import ActivityTable from '../../components/activities/ActivityTable';
import ActivityTabs from '../../components/activities/ActivityTabs';
import MyTasksList from '../../components/activities/MyTasksList';
import DashboardHeader from '../../components/dashboard/DashboardHeader';
import DashboardSidebar from '../../components/dashboard/DashboardSidebar';
import Icon from '../../components/dashboard/Icon';
import '../../../css/activities.css';

const emptyFilters = { search: '', type: '', status: '', priority: '', owner: '' };

function kindPath(record) {
    return record?.recordKind === 'task' ? '/tasks' : '/activities';
}

export default function ActivitiesIndex() {
    const { props } = usePage();
    const {
        records: recordsPage = null,
        activities: allActivities = [],
        tasks: allTasks = [],
        calendarRecords = null,
        myTasks = [],
        companies = [],
        contacts = [],
        deals = [],
        owners = [],
        teams = [],
        counts = {},
        filters: serverFilters = emptyFilters,
        pageMode = 'activities',
        selectedRecord = null,
        currentMembershipId = null,
    } = props;

    const basePath = pageMode === 'tasks' ? '/tasks' : '/activities';
    const isTasksPage = pageMode === 'tasks';
    const tableRecords = recordsPage?.data ?? [...allTasks, ...allActivities];
    const calendarData = calendarRecords ?? [...allTasks, ...allActivities];

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [activeTab, setActiveTab] = useState(isTasksPage ? 'tasks' : 'all');
    const [filters, setFilters] = useState({
        search: serverFilters.search ?? '',
        type: serverFilters.type ?? '',
        status: serverFilters.status ?? '',
        priority: serverFilters.priority ?? '',
        owner: serverFilters.owner_membership_id ? String(serverFilters.owner_membership_id) : '',
    });
    const [modal, setModal] = useState(null);
    const [activityToDelete, setActivityToDelete] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const totals = {
        total: counts.activities ?? tableRecords.length,
        pending: counts.pending ?? 0,
        completed: counts.completed ?? 0,
        overdue: counts.overdue ?? 0,
    };

    const filterKey = JSON.stringify(filters);
    const serverFilterKey = JSON.stringify({
        search: serverFilters.search ?? '',
        type: serverFilters.type ?? '',
        status: serverFilters.status ?? '',
        priority: serverFilters.priority ?? '',
        owner: serverFilters.owner_membership_id ? String(serverFilters.owner_membership_id) : '',
    });

    function filterParams() {
        return {
            search: filters.search || undefined,
            type: filters.type || undefined,
            status: filters.status || undefined,
            priority: filters.priority || undefined,
            owner_membership_id: filters.owner || undefined,
        };
    }

    useEffect(() => {
        if (filterKey === serverFilterKey) {
            return undefined;
        }

        const timeout = window.setTimeout(() => {
            router.get(basePath, filterParams(), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 250);

        return () => window.clearTimeout(timeout);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [filterKey, serverFilterKey, basePath]);

    useEffect(() => {
        if (!selectedRecord) {
            setModal((current) => (current?.mode === 'view' ? null : current));
            return;
        }

        setModal((current) => ({
            mode: current?.mode === 'edit' ? 'edit' : (selectedRecord.mode ?? 'view'),
            activity: selectedRecord.record,
            kind: selectedRecord.kind,
        }));
    }, [selectedRecord]);

    function updateFilter(key, value) {
        setFilters((current) => ({ ...current, [key]: value }));
    }

    function closeModal() {
        setModal(null);

        if (selectedRecord) {
            router.get(basePath, {}, {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            });
        }
    }

    function openModal(mode, record = null) {
        setModal({
            mode,
            activity: record,
            kind: record?.recordKind ?? (isTasksPage ? 'task' : 'activity'),
        });

        if (mode !== 'create' && record?.id) {
            router.get(`${kindPath(record)}/${record.id}`, {}, {
                preserveScroll: true,
                replace: true,
            });
        }
    }

    function changePage(page) {
        router.get(basePath, { ...filterParams(), page }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    function markComplete(task) {
        router.patch(`/tasks/${task.id}/complete`, {}, { preserveScroll: true });
    }

    function reopenTask(task) {
        router.patch(`/tasks/${task.id}/reopen`, {}, { preserveScroll: true });
    }

    function confirmDelete() {
        if (!activityToDelete || deleting) {
            return;
        }

        const target = activityToDelete;
        setDeleting(true);
        router.delete(`${kindPath(target)}/${target.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setActivityToDelete(null);

                if (selectedRecord?.record?.id === target.id) {
                    router.get(basePath, {}, {
                        preserveScroll: true,
                        preserveState: true,
                        replace: true,
                    });
                }
            },
            onFinish: () => setDeleting(false),
        });
    }

    return (
        <>
            <Head title={isTasksPage ? 'Tasks' : 'Tasks & Activities'} />
            <div className={`crm-shell${sidebarOpen ? ' sidebar-visible' : ''}`}>
                <DashboardSidebar
                    isOpen={sidebarOpen}
                    onClose={() => setSidebarOpen(false)}
                    activeItem={isTasksPage ? 'Tasks' : 'Activities'}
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
                    <main className="dashboard-content activities-content">
                        <div className="activities-page-heading">
                            <div>
                                <div className="eyebrow">WORK MANAGEMENT</div>
                                <h2>Tasks &amp; Activities</h2>
                                <p>Stay on top of every follow-up and customer conversation.</p>
                            </div>
                            <button type="button" className="btn activities-primary-button" onClick={() => openModal('create')}>
                                <Icon name="plus" size={17} />
                                {isTasksPage ? 'Create Task' : 'Create Activity'}
                            </button>
                        </div>

                        <ActivitySummaryCards totals={totals} />

                        <ActivityTabs
                            activeTab={activeTab}
                            onChange={setActiveTab}
                            counts={{ all: totals.total, tasks: myTasks.length }}
                        />

                        <div
                            id="activities-tab-panel"
                            role="tabpanel"
                            aria-labelledby={`activities-tab-${activeTab}`}
                            className="activities-tab-panel"
                        >
                            {activeTab === 'all' && (
                                <>
                                    <ActivityFilters
                                        filters={filters}
                                        resultCount={recordsPage?.total ?? tableRecords.length}
                                        owners={owners}
                                        onChange={updateFilter}
                                        onClear={() => setFilters({ ...emptyFilters })}
                                    />
                                    <ActivityTable
                                        activities={tableRecords}
                                        companies={companies}
                                        contacts={contacts}
                                        deals={deals}
                                        pagination={recordsPage}
                                        onPageChange={changePage}
                                        onView={(activity) => openModal('view', activity)}
                                        onEdit={(activity) => openModal('edit', activity)}
                                        onDelete={setActivityToDelete}
                                    />
                                </>
                            )}
                            {activeTab === 'tasks' && (
                                <MyTasksList
                                    tasks={{ items: myTasks, companies, deals }}
                                    onView={(activity) => openModal('view', activity)}
                                    onComplete={markComplete}
                                    onReopen={reopenTask}
                                />
                            )}
                            {activeTab === 'calendar' && (
                                <ActivityCalendar
                                    activities={calendarData}
                                    onView={(activity) => openModal('view', activity)}
                                />
                            )}
                        </div>

                        <footer className="dashboard-footer activities-footer">
                            <span>© 2026 SmartCRM</span>
                            <span>Every next step, in one place</span>
                        </footer>
                    </main>
                </div>
            </div>
            {modal && (
                <ActivityModal
                    key={`${modal.mode}-${modal.activity?.id ?? 'new'}-${modal.activity?.recordKind ?? modal.kind ?? 'activity'}`}
                    mode={modal.mode}
                    activity={modal.activity}
                    companies={companies}
                    contacts={contacts}
                    deals={deals}
                    owners={owners}
                    teams={teams}
                    currentMembershipId={currentMembershipId}
                    initialKind={modal.kind ?? (isTasksPage ? 'task' : 'activity')}
                    onClose={closeModal}
                    onSaved={closeModal}
                    onEdit={() => setModal((current) => ({ ...current, mode: 'edit' }))}
                />
            )}
            {activityToDelete && (
                <ActivityDeleteDialog
                    activity={activityToDelete}
                    processing={deleting}
                    onCancel={() => setActivityToDelete(null)}
                    onConfirm={confirmDelete}
                />
            )}
        </>
    );
}
