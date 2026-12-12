import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import Icon from './Icon';
import { formatDateTime } from '../reports/reportFormat';

const TYPE_ICONS = {
    lead_assigned: 'leads',
    deal_assigned: 'dollar',
    task_assigned: 'checkSquare',
    organization_invitation: 'contacts',
};

export default function NotificationBell() {
    const { props } = usePage();
    const center = props.notificationCenter ?? { unreadCount: 0, items: [] };
    const unreadCount = center.unreadCount ?? 0;
    const items = center.items ?? [];
    const [open, setOpen] = useState(false);
    const [markingAll, setMarkingAll] = useState(false);
    const wrapRef = useRef(null);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        function onDocumentMouseDown(event) {
            if (wrapRef.current && !wrapRef.current.contains(event.target)) {
                setOpen(false);
            }
        }

        document.addEventListener('mousedown', onDocumentMouseDown);

        return () => document.removeEventListener('mousedown', onDocumentMouseDown);
    }, [open]);

    function openItem(item) {
        if (!item.url) {
            if (!item.read) {
                router.post(`/notifications/${item.id}/read`, {}, { preserveScroll: true });
            }
            return;
        }

        if (item.read) {
            setOpen(false);
            router.visit(item.url);
            return;
        }

        router.post(`/notifications/${item.id}/read`, {}, {
            preserveScroll: true,
            onFinish: () => {
                setOpen(false);
                router.visit(item.url);
            },
        });
    }

    function markAllRead() {
        if (markingAll || unreadCount === 0) {
            return;
        }

        setMarkingAll(true);
        router.post('/notifications/read-all', {}, {
            preserveScroll: true,
            onFinish: () => setMarkingAll(false),
        });
    }

    return (
        <div className="header-popover-wrap" ref={wrapRef}>
            <button
                className={`icon-button notification-button${open ? ' selected' : ''}`}
                type="button"
                aria-label={unreadCount > 0 ? `Notifications, ${unreadCount} unread` : 'Notifications'}
                aria-expanded={open}
                onClick={() => setOpen(!open)}
            >
                <Icon name="bell" size={19} />
                {unreadCount > 0 && (
                    <span className="notification-count" aria-hidden="true">
                        {unreadCount > 99 ? '99+' : unreadCount}
                    </span>
                )}
            </button>
            {open && (
                <div className="header-popover notification-popover">
                    <div className="popover-heading">
                        <strong>Notifications</strong>
                        <span>{unreadCount > 0 ? `${unreadCount} unread` : ''}</span>
                        {unreadCount > 0 && (
                            <button
                                type="button"
                                className="notification-mark-all"
                                onClick={markAllRead}
                                disabled={markingAll}
                            >
                                {markingAll ? 'Marking…' : 'Mark all read'}
                            </button>
                        )}
                    </div>
                    {items.length > 0 ? (
                        <div className="notifications-list">
                            {items.map((item) => (
                                <button
                                    key={item.id}
                                    type="button"
                                    className={`notification-item${item.read ? '' : ' is-unread'}`}
                                    onClick={() => openItem(item)}
                                >
                                    <span className="notification-item-icon">
                                        <Icon name={TYPE_ICONS[item.type] ?? 'bell'} size={16} />
                                    </span>
                                    <div>
                                        <strong>{item.title}</strong>
                                        {item.message && <small>{item.message}</small>}
                                        {item.createdAt && (
                                            <small className="notification-time">
                                                {formatDateTime(item.createdAt)}
                                            </small>
                                        )}
                                    </div>
                                </button>
                            ))}
                        </div>
                    ) : (
                        <div className="notification-empty">
                            <span className="notification-item-icon"><Icon name="checkSquare" size={16} /></span>
                            <div>
                                <strong>You&apos;re all caught up</strong>
                                <small>No notifications yet.</small>
                            </div>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
