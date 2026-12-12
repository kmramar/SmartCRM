import { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import DashboardHeader from '../../components/dashboard/DashboardHeader';
import DashboardSidebar from '../../components/dashboard/DashboardSidebar';
import Icon from '../../components/dashboard/Icon';
import { formatDateTime } from '../../components/reports/reportFormat';
import '../../../css/workspace.css';

export default function Overview() {
    const { props } = usePage();
    const {
        organization = {},
        membersTotal = null,
        pendingInvitations = null,
        canViewTeams = false,
        canManageOrganizationSettings = false,
    } = props;
    const [sidebarOpen, setSidebarOpen] = useState(false);

    const showStats = membersTotal !== null || pendingInvitations !== null;
    const showShortcuts = canViewTeams || canManageOrganizationSettings;

    const details = [
        { label: 'Workspace name', value: organization.name ?? '—' },
        { label: 'Timezone', value: organization.timezone ?? 'UTC' },
        { label: 'Default currency', value: organization.defaultCurrency ?? 'Not set' },
        {
            label: 'Member since',
            value: organization.createdAt ? formatDateTime(organization.createdAt) : '—',
        },
    ];

    return (
        <>
            <Head title="Workspace Overview" />
            <div className={`crm-shell${sidebarOpen ? ' sidebar-visible' : ''}`}>
                <DashboardSidebar isOpen={sidebarOpen} onClose={() => setSidebarOpen(false)} activeItem="Workspace" />
                {sidebarOpen && (
                    <button
                        className="sidebar-backdrop"
                        type="button"
                        aria-label="Close navigation"
                        onClick={() => setSidebarOpen(false)}
                    />
                )}
                <div className="crm-main">
                    <DashboardHeader onMenuClick={() => setSidebarOpen(true)} pageTitle="Workspace Overview" />
                    <main className="dashboard-content workspace-overview">
                        <div className="workspace-overview-heading">
                            <div>
                                <h2>{organization.name ?? 'Workspace'}</h2>
                                <p>Organization-level overview for your active workspace.</p>
                            </div>
                            <span className="workspace-status-badge">
                                <span className="live-dot" />
                                Active workspace
                            </span>
                        </div>

                        {showStats && (
                            <div className="workspace-stats-grid">
                                {membersTotal !== null && (
                                    <div className="workspace-stat-card">
                                        <span className="workspace-stat-icon"><Icon name="contacts" size={18} /></span>
                                        <div>
                                            <strong>{membersTotal}</strong>
                                            <span>Total organization members</span>
                                        </div>
                                    </div>
                                )}
                                {pendingInvitations !== null && (
                                    <div className="workspace-stat-card">
                                        <span className="workspace-stat-icon"><Icon name="leads" size={18} /></span>
                                        <div>
                                            <strong>{pendingInvitations}</strong>
                                            <span>Pending invitations</span>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}

                        <div className="workspace-overview-grid">
                            <section className="workspace-card" aria-labelledby="workspace-details-title">
                                <div className="workspace-card-heading">
                                    <span className="workspace-stat-icon"><Icon name="building" size={18} /></span>
                                    <h3 id="workspace-details-title">Organization details</h3>
                                </div>
                                <dl className="workspace-details-list">
                                    {details.map((detail) => (
                                        <div key={detail.label} className="workspace-details-row">
                                            <dt>{detail.label}</dt>
                                            <dd>{detail.value}</dd>
                                        </div>
                                    ))}
                                </dl>
                            </section>

                            <section className="workspace-card" aria-labelledby="workspace-shortcuts-title">
                                <div className="workspace-card-heading">
                                    <span className="workspace-stat-icon"><Icon name="settings" size={18} /></span>
                                    <h3 id="workspace-shortcuts-title">Shortcuts</h3>
                                </div>
                                {showShortcuts ? (
                                    <div className="workspace-shortcuts">
                                        {canViewTeams && (
                                            <Link href="/settings/teams" className="workspace-shortcut">
                                                <span>
                                                    <strong>Team Management</strong>
                                                    <small>Teams and their members in this workspace</small>
                                                </span>
                                                <Icon name="arrowUpRight" size={16} />
                                            </Link>
                                        )}
                                        {canManageOrganizationSettings && (
                                            <Link href="/settings/organization" className="workspace-shortcut">
                                                <span>
                                                    <strong>Organization Settings</strong>
                                                    <small>Name, timezone, and default currency</small>
                                                </span>
                                                <Icon name="arrowUpRight" size={16} />
                                            </Link>
                                        )}
                                    </div>
                                ) : (
                                    <p className="workspace-empty-note">
                                        No management shortcuts are available for your role.
                                    </p>
                                )}
                            </section>
                        </div>
                    </main>
                </div>
            </div>
        </>
    );
}
