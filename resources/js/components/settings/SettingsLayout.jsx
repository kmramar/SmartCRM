import { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import DashboardHeader from '../dashboard/DashboardHeader';
import DashboardSidebar from '../dashboard/DashboardSidebar';
import Icon from '../dashboard/Icon';
import '../../../css/settings.css';

const TABS = [
    { key: 'profile', label: 'Profile', href: '/settings/profile' },
    { key: 'account', label: 'Account', href: '/settings/account' },
    { key: 'organization', label: 'Organization', href: '/settings/organization', permission: 'organization.settings.manage' },
    { key: 'teams', label: 'Teams', href: '/settings/teams', permission: 'teams.view' },
    { key: 'members', label: 'Members', href: '/settings/members', permission: 'members.view' },
    { key: 'roles', label: 'Roles & Permissions', href: '/settings/roles', permission: 'roles.view' },
];

export default function SettingsLayout({ title, activeTab, eyebrow = 'Settings', description, actions = null, children }) {
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const { authorization, flash } = usePage().props;
    const permissions = authorization?.permissions ?? null;
    const visibleTabs = TABS.filter(
        (tab) => !tab.permission || permissions === null || permissions.includes(tab.permission),
    );

    return (
        <>
            <Head title={title} />
            <div className={`crm-shell${sidebarOpen ? ' sidebar-visible' : ''}`}>
                <DashboardSidebar
                    isOpen={sidebarOpen}
                    onClose={() => setSidebarOpen(false)}
                    activeItem=""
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
                    <DashboardHeader pageTitle="Settings" onMenuClick={() => setSidebarOpen(true)} />
                    <main className="dashboard-content settings-content">
                        <div className="settings-page-heading">
                            <div>
                                <div className="eyebrow">{eyebrow}</div>
                                <h2>{title}</h2>
                                {description && <p>{description}</p>}
                            </div>
                            {actions && <div className="settings-actions">{actions}</div>}
                        </div>

                        <nav className="settings-tabs" aria-label="Settings sections">
                            {visibleTabs.map((tab) => (
                                <Link
                                    key={tab.key}
                                    href={tab.href}
                                    className={tab.key === activeTab ? 'active' : undefined}
                                    aria-current={tab.key === activeTab ? 'page' : undefined}
                                >
                                    {tab.label}
                                </Link>
                            ))}
                        </nav>

                        {flash?.success && (
                            <div className="settings-alert-success" role="status">
                                <Icon name="checkSquare" size={15} /> {flash.success}
                            </div>
                        )}

                        {children}
                    </main>
                </div>
            </div>
        </>
    );
}
