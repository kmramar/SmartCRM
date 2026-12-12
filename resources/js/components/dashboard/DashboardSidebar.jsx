import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import Icon from './Icon';

const navigation = [
    { label: 'Dashboard', icon: 'dashboard', href: '/', permission: 'dashboard.view' },
    { label: 'Leads', icon: 'leads', href: '/leads', permission: 'leads.view' },
    { label: 'Contacts', icon: 'contacts', href: '/contacts', permission: 'contacts.view' },
    { label: 'Companies', icon: 'building', href: '/companies', permission: 'companies.view' },
    { label: 'Deals', icon: 'briefcase', href: '/deals', permission: 'deals.view' },
    { label: 'Tasks', icon: 'checkSquare', href: '/tasks', permission: 'tasks.view' },
    { label: 'Activities', icon: 'activity', href: '/activities', permission: 'activities.view' },
    { label: 'Reports', icon: 'chart', href: '/reports', permission: 'reports.view' },
];

const manageNavigation = [
    { label: 'Team Management', icon: 'contacts', href: '/settings/teams', permission: 'teams.view' },
    { label: 'Members', icon: 'leads', href: '/settings/members', permission: 'members.view' },
    { label: 'Roles & Permissions', icon: 'settings', href: '/settings/roles', permission: 'roles.view' },
    { label: 'Organization Settings', icon: 'building', href: '/settings/organization', permission: 'organization.settings.manage' },
];

const accountNavigation = [
    { label: 'Profile', icon: 'dashboard', href: '/settings/profile' },
    { label: 'Account Settings', icon: 'settings', href: '/settings/account' },
];

export default function DashboardSidebar({ isOpen, onClose, activeItem = 'Dashboard' }) {
    const [workspaceOpen, setWorkspaceOpen] = useState(false);
    const [switchingOrganizationId, setSwitchingOrganizationId] = useState(null);
    const { tenantContext, authorization, url } = usePage().props;
    const activeOrganization = tenantContext?.organization;
    const organizations = tenantContext?.organizations ?? [];
    const permissions = authorization?.permissions ?? null;
    const can = (permission) => !permission || permissions === null || permissions.includes(permission);
    const visibleNavigation = navigation.filter((item) => can(item.permission));
    const visibleManage = manageNavigation.filter((item) => can(item.permission));
    const isActiveHref = (href) => {
        if (href === '/') {
            return url === '/';
        }

        return typeof url === 'string' && url.startsWith(href);
    };

    function switchOrganization(organization) {
        setWorkspaceOpen(false);

        if (
            switchingOrganizationId !== null
            || organization.id === activeOrganization?.id
        ) {
            return;
        }

        setSwitchingOrganizationId(organization.id);
        router.post('/organizations/switch', {
            organization_id: organization.id,
        }, {
            preserveScroll: true,
            onSuccess: () => router.reload(),
            onFinish: () => setSwitchingOrganizationId(null),
        });
    }

    return (
        <aside className={`crm-sidebar${isOpen ? ' is-open' : ''}`}>
            <div className="sidebar-brand">
                <a className="brand-lockup" href="/" aria-label="SmartCRM home">
                    <span className="brand-mark">S</span>
                    <span className="brand-name">smart<span>crm</span></span>
                </a>
                <button
                    className="sidebar-close"
                    type="button"
                    onClick={onClose}
                    aria-label="Close navigation"
                >
                    <Icon name="close" />
                </button>
            </div>

            <div className="workspace-switcher-wrap">
                <button
                    className="workspace-switcher"
                    type="button"
                    aria-label="Select workspace"
                    aria-haspopup="listbox"
                    aria-expanded={workspaceOpen}
                    onClick={() => setWorkspaceOpen((open) => !open)}
                >
                    <span className="workspace-avatar">
                        {activeOrganization?.name?.charAt(0).toUpperCase() ?? 'W'}
                    </span>
                    <span className="workspace-copy">
                        <span className="workspace-label">WORKSPACE</span>
                        <strong>{activeOrganization?.name ?? 'Workspace'}</strong>
                    </span>
                    <Icon
                        name="chevronDown"
                        size={15}
                        className={`workspace-chevron${workspaceOpen ? ' is-open' : ''}`}
                    />
                </button>
                {workspaceOpen && (
                    <div className="workspace-menu" role="listbox" aria-label="Available workspaces">
                        {organizations.map((organization) => {
                            const isSelected = organization.id === activeOrganization?.id;

                            return (
                                <button
                                    className={`workspace-option${isSelected ? ' is-selected' : ''}`}
                                    type="button"
                                    role="option"
                                    aria-selected={isSelected}
                                    key={organization.id}
                                    disabled={switchingOrganizationId !== null || isSelected}
                                    onClick={() => switchOrganization(organization)}
                                >
                                    <span>{organization.name}</span>
                                    {isSelected
                                        ? <span className="workspace-option-status">Selected</span>
                                        : null}
                                </button>
                            );
                        })}
                    </div>
                )}
            </div>

            <nav className="sidebar-nav" aria-label="Main navigation">
                <span className="nav-section-label">Workspace</span>
                {visibleNavigation.map((item) => {
                    const active = isActiveHref(item.href) || item.label === activeItem;

                    return (
                        <Link
                            key={item.label}
                            href={item.href}
                            className={`sidebar-link${active ? ' active' : ''}`}
                            aria-current={active ? 'page' : undefined}
                            onClick={onClose}
                        >
                            <Icon name={item.icon} size={18} />
                            <span>{item.label}</span>
                        </Link>
                    );
                })}

                {visibleManage.length > 0 && (
                    <>
                        <span className="nav-section-label nav-section-settings">Manage</span>
                        {visibleManage.map((item) => (
                            <Link
                                key={item.label}
                                href={item.href}
                                className={`sidebar-link${isActiveHref(item.href) ? ' active' : ''}`}
                                aria-current={isActiveHref(item.href) ? 'page' : undefined}
                                onClick={onClose}
                            >
                                <Icon name={item.icon} size={18} />
                                <span>{item.label}</span>
                            </Link>
                        ))}
                    </>
                )}

                <span className="nav-section-label nav-section-settings">Account</span>
                {accountNavigation.map((item) => (
                    <Link
                        key={item.label}
                        href={item.href}
                        className={`sidebar-link${isActiveHref(item.href) ? ' active' : ''}`}
                        aria-current={isActiveHref(item.href) ? 'page' : undefined}
                        onClick={onClose}
                    >
                        <Icon name={item.icon} size={18} />
                        <span>{item.label}</span>
                    </Link>
                ))}
            </nav>

            <div className="sidebar-bottom">
                <div className="sidebar-footer">
                    <span className="footer-status-dot" />
                    <span>All systems operational</span>
                    <button type="button" aria-label="More workspace options">
                        <Icon name="more" size={17} />
                    </button>
                </div>
            </div>
        </aside>
    );
}
