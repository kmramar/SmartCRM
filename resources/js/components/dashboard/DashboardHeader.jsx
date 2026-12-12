import { useEffect, useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import GlobalSearch from './GlobalSearch';
import { greetingAt } from './greeting';
import Icon from './Icon';
import NotificationBell from './NotificationBell';

function initialsOf(name) {
    return String(name ?? 'User')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('') || 'U';
}

export default function DashboardHeader({ onMenuClick, pageTitle = 'Dashboard' }) {
    const { props } = usePage();
    const userName = props.authUser?.name ?? 'User';
    const workspaceName = props.tenantContext?.organization?.name ?? 'Workspace';
    const timezone = props.tenantContext?.organization?.timezone ?? null;
    const firstName = String(userName).split(/\s+/)[0] || 'User';
    const [profileOpen, setProfileOpen] = useState(false);
    const [logoutProcessing, setLogoutProcessing] = useState(false);
    const [nowTick, setNowTick] = useState(0);

    useEffect(() => {
        const timer = setInterval(() => setNowTick((tick) => tick + 1), 30000);

        return () => clearInterval(timer);
    }, []);

    const greeting = useMemo(
        () => greetingAt(new Date(), timezone),
        // nowTick refreshes the greeting as time passes, without a reload.
        [timezone, nowTick],
    );

    function logout() {
        if (logoutProcessing) {
            return;
        }

        setLogoutProcessing(true);
        router.post('/logout', {}, {
            onFinish: () => setLogoutProcessing(false),
        });
    }

    return (
        <header className="dashboard-header">
            <div className="header-heading">
                <button
                    className="mobile-menu-button"
                    type="button"
                    onClick={onMenuClick}
                    aria-label="Open navigation"
                >
                    <Icon name="menu" size={20} />
                </button>
                <div>
                    <div className="breadcrumb-line">
                        <Link href="/workspace">Workspace</Link>
                        <span className="breadcrumb-separator">/</span>
                        {pageTitle === 'Dashboard' ? (
                            <Link href="/" aria-current="page"><strong>Dashboard</strong></Link>
                        ) : (
                            <strong>{pageTitle}</strong>
                        )}
                    </div>
                    <h1>{greeting}, {firstName} <span className="greeting-wave">✦</span></h1>
                    <p>Here&apos;s your {workspaceName} workspace overview.</p>
                </div>
            </div>

            <div className="header-actions">
                <GlobalSearch />

                <NotificationBell />

                <span className="header-divider" />

                <div className="header-popover-wrap">
                    <button
                        className="profile-button"
                        type="button"
                        aria-expanded={profileOpen}
                        onClick={() => {
                            setProfileOpen(!profileOpen);
                        }}
                    >
                        <span className="profile-avatar">{initialsOf(userName)}</span>
                        <span className="profile-copy"><strong>{userName}</strong><small>{workspaceName}</small></span>
                        <Icon name="chevronDown" size={15} />
                    </button>
                    {profileOpen && (
                        <div className="header-popover profile-popover">
                            <a href="/settings/profile">My profile</a>
                            <a href="/settings/account">Account settings</a>
                            <button
                                type="button"
                                onClick={logout}
                                disabled={logoutProcessing}
                            >
                                {logoutProcessing ? 'Signing out...' : 'Sign out'}
                            </button>
                        </div>
                    )}
                </div>
            </div>
        </header>
    );
}
