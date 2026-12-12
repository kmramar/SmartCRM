import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import CompaniesTable from '../../components/contacts/CompaniesTable';
import ContactSummaryCards from '../../components/contacts/ContactSummaryCards';
import ContactToolbar from '../../components/contacts/ContactToolbar';
import ContactsPagination from '../../components/contacts/ContactsPagination';
import ContactsTable from '../../components/contacts/ContactsTable';
import RecordModal from '../../components/contacts/RecordModal';
import DashboardHeader from '../../components/dashboard/DashboardHeader';
import DashboardSidebar from '../../components/dashboard/DashboardSidebar';
import Icon from '../../components/dashboard/Icon';
import '../../../css/contacts.css';

const EMPTY_FILTERS = {
    contacts: { search: '', status: '', company: '' },
    companies: { search: '', status: '' },
};

function sameFilters(left, right) {
    return ['contacts', 'companies'].every((tab) => (
        Object.keys(EMPTY_FILTERS[tab]).every((key) => left?.[tab]?.[key] === right?.[tab]?.[key])
    ));
}

function filtersToQuery(filters, contactPage, companyPage) {
    return {
        contact_search: filters.contacts.search,
        contact_status: filters.contacts.status,
        contact_company: filters.contacts.company,
        contacts_page: contactPage,
        company_search: filters.companies.search,
        company_status: filters.companies.status,
        companies_page: companyPage,
    };
}

function resourcePath(type, id = null) {
    const collectionPath = type === 'contact' ? '/contacts' : '/companies';

    return id === null ? collectionPath : `${collectionPath}/${encodeURIComponent(id)}`;
}

export default function ContactsIndex() {
    const { props } = usePage();
    const {
        activeTab: serverTab = 'contacts',
        contacts,
        companies,
        companyOptions,
        contactStats,
        companyStats,
        filters: serverFilters = EMPTY_FILTERS,
        selectedContact,
        selectedCompany,
    } = props;
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [activeTab, setActiveTab] = useState(serverTab);
    const [filters, setFilters] = useState(serverFilters);
    const [deleting, setDeleting] = useState(false);
    const [modal, setModal] = useState(() => {
        if (selectedContact) {
            return { type: 'contact', mode: 'view', record: selectedContact };
        }

        return selectedCompany
            ? { type: 'company', mode: 'view', record: selectedCompany }
            : null;
    });
    const searchTimer = useRef(null);
    const deletingRef = useRef(false);

    useEffect(() => {
        setActiveTab(serverTab);
    }, [serverTab]);

    useEffect(() => {
        setFilters((current) => sameFilters(current, serverFilters) ? current : serverFilters);
    }, [
        serverFilters.contacts?.search,
        serverFilters.contacts?.status,
        serverFilters.contacts?.company,
        serverFilters.companies?.search,
        serverFilters.companies?.status,
    ]);

    useEffect(() => {
        if (selectedContact) {
            setModal({ type: 'contact', mode: 'view', record: selectedContact });
        } else if (selectedCompany) {
            setModal({ type: 'company', mode: 'view', record: selectedCompany });
        } else {
            setModal((current) => current?.mode === 'view' ? null : current);
        }
    }, [selectedContact, selectedCompany]);

    useEffect(() => () => window.clearTimeout(searchTimer.current), []);

    const contactPage = contacts.current_page;
    const companyPage = companies.current_page;

    function clearSearchTimer() {
        window.clearTimeout(searchTimer.current);
    }

    function navigate(tab, nextFilters = filters, nextContactPage = contactPage, nextCompanyPage = companyPage) {
        clearSearchTimer();
        router.get(
            resourcePath(tab === 'contacts' ? 'contact' : 'company'),
            filtersToQuery(nextFilters, nextContactPage, nextCompanyPage),
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }

    function updateFilter(tab, key, value) {
        const nextFilters = {
            ...filters,
            [tab]: { ...filters[tab], [key]: value },
        };
        setFilters(nextFilters);

        const nextContactPage = tab === 'contacts' ? 1 : contactPage;
        const nextCompanyPage = tab === 'companies' ? 1 : companyPage;

        if (key === 'search') {
            clearSearchTimer();
            searchTimer.current = window.setTimeout(
                () => navigate(activeTab, nextFilters, nextContactPage, nextCompanyPage),
                250,
            );
            return;
        }

        navigate(activeTab, nextFilters, nextContactPage, nextCompanyPage);
    }

    function switchTab(tab) {
        if (tab === activeTab) {
            return;
        }

        setActiveTab(tab);
        navigate(tab);
    }

    function closeModal() {
        const isRouteModal = Boolean(selectedContact || selectedCompany);
        setModal(null);

        if (isRouteModal) {
            navigate(activeTab);
        }
    }

    function openRecordModal(type, mode, record = null) {
        if (mode === 'view' && record) {
            clearSearchTimer();
            router.get(
                resourcePath(type, record.id),
                filtersToQuery(filters, contactPage, companyPage),
                { preserveScroll: true, preserveState: true, replace: false },
            );
            return;
        }

        setModal({ type, mode, record });
    }

    function deleteRecord(type, record) {
        if (deletingRef.current) {
            return;
        }

        const label = record.name;
        const recordType = type === 'contact' ? 'contact' : 'company';

        if (!window.confirm(`Archive ${recordType} "${label}" from this directory?`)) {
            return;
        }

        deletingRef.current = true;
        setDeleting(true);
        router.delete(
            resourcePath(type, record.id),
            {
                preserveScroll: true,
                onFinish: () => {
                    deletingRef.current = false;
                    setDeleting(false);
                },
            },
        );
    }

    const isContacts = activeTab === 'contacts';
    const total = isContacts ? contacts.total : companies.total;

    return (
        <>
            <Head title="Contacts & Companies" />
            <div className={`crm-shell${sidebarOpen ? ' sidebar-visible' : ''}`}>
                <DashboardSidebar
                    isOpen={sidebarOpen}
                    onClose={() => setSidebarOpen(false)}
                    activeItem={isContacts ? 'Contacts' : 'Companies'}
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
                    <DashboardHeader
                        onMenuClick={() => setSidebarOpen(true)}
                        pageTitle={isContacts ? 'Contacts' : 'Companies'}
                    />
                    <main className="dashboard-content contacts-content">
                        <div className="contacts-page-heading">
                            <div>
                                <div className="eyebrow">CUSTOMER DIRECTORY</div>
                                <h2>Contacts &amp; companies</h2>
                                <p>Keep people and organizations connected in one place.</p>
                            </div>
                            <button
                                type="button"
                                className="btn contacts-primary-button"
                                onClick={() => openRecordModal(isContacts ? 'contact' : 'company', 'create')}
                            >
                                <Icon name="plus" size={17} />
                                Add {isContacts ? 'contact' : 'company'}
                            </button>
                        </div>

                        <div className="contacts-tabs" role="tablist" aria-label="Directory type">
                            <button
                                type="button"
                                role="tab"
                                id="contacts-tab"
                                aria-selected={isContacts}
                                aria-controls="contacts-panel"
                                className={`contacts-tab${isContacts ? ' is-active' : ''}`}
                                onClick={() => switchTab('contacts')}
                            >
                                <Icon name="contacts" size={16} />
                                Contacts
                                <span>{contacts.total}</span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                id="companies-tab"
                                aria-selected={!isContacts}
                                aria-controls="contacts-panel"
                                className={`contacts-tab${!isContacts ? ' is-active' : ''}`}
                                onClick={() => switchTab('companies')}
                            >
                                <Icon name="building" size={16} />
                                Companies
                                <span>{companies.total}</span>
                            </button>
                        </div>

                        <div id="contacts-panel" role="tabpanel" aria-labelledby={`${activeTab}-tab`}>
                            <ContactSummaryCards
                                tab={activeTab}
                                stats={isContacts ? contactStats : companyStats}
                            />

                            <ContactToolbar
                                tab={activeTab}
                                filters={filters[activeTab]}
                                companies={companyOptions}
                                resultCount={total}
                                onChange={(key, value) => updateFilter(activeTab, key, value)}
                            />

                            <section className="contacts-table-card" aria-label={`${activeTab} records`}>
                                {isContacts ? (
                                    <ContactsTable
                                        contacts={contacts.data}
                                        onView={(record) => openRecordModal('contact', 'view', record)}
                                        onEdit={(record) => openRecordModal('contact', 'edit', record)}
                                        onDelete={(record) => deleteRecord('contact', record)}
                                        deleting={deleting}
                                    />
                                ) : (
                                    <CompaniesTable
                                        companies={companies.data}
                                        onView={(record) => openRecordModal('company', 'view', record)}
                                        onEdit={(record) => openRecordModal('company', 'edit', record)}
                                        onDelete={(record) => deleteRecord('company', record)}
                                        deleting={deleting}
                                    />
                                )}
                                <ContactsPagination
                                    page={isContacts ? contacts.current_page : companies.current_page}
                                    pageCount={isContacts ? contacts.last_page : companies.last_page}
                                    pageSize={isContacts ? contacts.per_page : companies.per_page}
                                    totalCount={total}
                                    itemLabel={activeTab}
                                    onPageChange={(page) => navigate(
                                        activeTab,
                                        filters,
                                        isContacts ? page : contactPage,
                                        isContacts ? companyPage : page,
                                    )}
                                />
                            </section>
                        </div>

                        <footer className="dashboard-footer contacts-footer">
                            <span>© 2026 SmartCRM</span>
                            <span>People and organizations, connected</span>
                        </footer>
                    </main>
                </div>
            </div>
            {modal && (
                <RecordModal
                    key={`${modal.type}-${modal.mode}-${modal.record?.id ?? 'new'}`}
                    type={modal.type}
                    mode={modal.mode}
                    record={modal.record}
                    companies={companyOptions}
                    onClose={closeModal}
                    onSaved={() => setModal(null)}
                    onEdit={() => setModal((current) => ({ ...current, mode: 'edit' }))}
                    onDelete={() => deleteRecord(modal.type, modal.record)}
                    deleting={deleting}
                />
            )}
        </>
    );
}
