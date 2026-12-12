import { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import SettingsLayout from '../../components/settings/SettingsLayout';

export default function Members({
    members = [],
    invitations = [],
    roles = [],
    currentMembershipId = null,
    canManage = false,
    search = '',
}) {
    const [query, setQuery] = useState(search);

    const filteredMembers = useMemo(() => {
        const term = query.trim().toLowerCase();
        if (!term) {
            return members;
        }

        return members.filter((member) => member.name.toLowerCase().includes(term)
            || member.email.toLowerCase().includes(term));
    }, [members, query]);

    return (
        <SettingsLayout
            title="Members"
            activeTab="members"
            description="People in this workspace, their roles and pending invitations."
        >
            {canManage && <InviteForm />}

            <section className="settings-card" aria-labelledby="members-heading">
                <h3 id="members-heading">Workspace members</h3>
                <p className="settings-card-sub">{filteredMembers.length} member{filteredMembers.length === 1 ? '' : 's'}.</p>
                <div className="settings-search" style={{ marginBottom: 12 }}>
                    <input
                        type="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder="Search members…"
                        aria-label="Search members"
                    />
                </div>
                {filteredMembers.length === 0 ? (
                    <div className="settings-empty">
                        <strong>No members found</strong>
                        Try a different search.
                    </div>
                ) : (
                    <div className="settings-table-wrap">
                        <table className="settings-table">
                            <thead>
                                <tr>
                                    <th>Member</th>
                                    <th>Status</th>
                                    <th>Roles</th>
                                    <th>Teams</th>
                                    <th>Joined</th>
                                    {canManage && <th>Actions</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {filteredMembers.map((member) => (
                                    <MemberRow
                                        key={member.id}
                                        member={member}
                                        roles={roles}
                                        canManage={canManage}
                                    />
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <section className="settings-card" aria-labelledby="invitations-heading">
                <h3 id="invitations-heading">Pending invitations</h3>
                <p className="settings-card-sub">Invitation links expire after 7 days. Resending rotates the link.</p>
                {invitations.length === 0 ? (
                    <div className="settings-empty">
                        <strong>No pending invitations</strong>
                        Invited people will appear here until they accept or the invitation is revoked.
                    </div>
                ) : (
                    <div className="settings-table-wrap">
                        <table className="settings-table">
                            <thead>
                                <tr>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Invited by</th>
                                    <th>Expires</th>
                                    {canManage && <th>Actions</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {invitations.map((invitation) => (
                                    <tr key={invitation.id}>
                                        <td>{invitation.email}</td>
                                        <td>
                                            <span className={`settings-badge ${invitation.status === 'expired' ? 'expired' : 'active'}`}>
                                                {invitation.status}
                                            </span>
                                        </td>
                                        <td>{invitation.invitedBy}</td>
                                        <td>{invitation.expiresAt ?? '—'}</td>
                                        {canManage && (
                                            <td>
                                                <div className="settings-actions">
                                                    <button
                                                        type="button"
                                                        className="settings-button secondary small"
                                                        onClick={() => router.post(`/settings/members/invitations/${invitation.id}/resend`, {}, { preserveScroll: true })}
                                                    >
                                                        Resend
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="settings-button danger small"
                                                        onClick={() => {
                                                            if (window.confirm(`Revoke the invitation for ${invitation.email}?`)) {
                                                                router.post(`/settings/members/invitations/${invitation.id}/revoke`, {}, { preserveScroll: true });
                                                            }
                                                        }}
                                                    >
                                                        Revoke
                                                    </button>
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </SettingsLayout>
    );
}

function InviteForm() {
    const form = useForm({ email: '' });

    function submit(event) {
        event.preventDefault();
        form.post('/settings/members/invite', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <section className="settings-card" aria-labelledby="invite-heading">
            <h3 id="invite-heading">Invite a member</h3>
            <p className="settings-card-sub">
                The person joins with the Team Member role; an admin can adjust roles afterwards.
            </p>
            <form className="settings-inline-form" onSubmit={submit}>
                <label>
                    Email address
                    <input
                        type="email"
                        value={form.data.email}
                        onChange={(event) => form.setData('email', event.target.value)}
                        placeholder="colleague@company.com"
                        required
                    />
                </label>
                <button type="submit" className="settings-button" disabled={form.processing}>
                    {form.processing ? 'Inviting…' : 'Send invitation'}
                </button>
                {form.errors.email && <span className="settings-error">{form.errors.email}</span>}
            </form>
        </section>
    );
}

function MemberRow({ member, roles, canManage }) {
    const [editingRoles, setEditingRoles] = useState(false);
    const [selectedRoleIds, setSelectedRoleIds] = useState(
        () => member.roles.map((role) => role.id),
    );

    function toggleRole(roleId, checked) {
        setSelectedRoleIds((current) => (checked
            ? [...current, roleId]
            : current.filter((id) => id !== roleId)));
    }

    function saveRoles() {
        router.put(`/settings/members/${member.id}/roles`, {
            role_ids: selectedRoleIds,
        }, {
            preserveScroll: true,
            onSuccess: () => setEditingRoles(false),
        });
    }

    function toggleStatus() {
        const next = member.status === 'active' ? 'suspended' : 'active';
        const message = next === 'suspended'
            ? `Deactivate ${member.name}? They will lose workspace access immediately.`
            : `Reactivate ${member.name}?`;

        if (window.confirm(message)) {
            router.patch(`/settings/members/${member.id}/status`, { status: next }, { preserveScroll: true });
        }
    }

    function removeMember() {
        if (window.confirm(`Remove ${member.name} from this workspace? Their access is revoked immediately; historical records they owned are preserved.`)) {
            router.delete(`/settings/members/${member.id}`, { preserveScroll: true });
        }
    }

    return (
        <>
            <tr>
                <td>
                    <strong>{member.name}</strong>
                    {member.isCurrentUser && <span className="settings-badge system" style={{ marginLeft: 7 }}>You</span>}
                    <div className="settings-hint">{member.email}</div>
                </td>
                <td>
                    <span className={`settings-badge ${member.status === 'active' ? 'active' : 'suspended'}`}>
                        {member.status}
                    </span>
                </td>
                <td>
                    {member.roles.length === 0 ? (
                        <span className="settings-hint">No roles</span>
                    ) : (
                        member.roles.map((role) => (
                            <span key={role.id} className="settings-badge" style={{ marginRight: 5 }}>{role.name}</span>
                        ))
                    )}
                </td>
                <td>{member.teams.join(', ') || '—'}</td>
                <td>{member.joinedAt ?? '—'}</td>
                {canManage && (
                    <td>
                        <div className="settings-actions">
                            <button
                                type="button"
                                className="settings-button secondary small"
                                onClick={() => setEditingRoles((open) => !open)}
                            >
                                Roles
                            </button>
                            <button type="button" className="settings-button secondary small" onClick={toggleStatus}>
                                {member.status === 'active' ? 'Deactivate' : 'Reactivate'}
                            </button>
                            <button type="button" className="settings-button danger small" onClick={removeMember}>
                                Remove
                            </button>
                        </div>
                    </td>
                )}
            </tr>
            {editingRoles && canManage && (
                <tr>
                    <td colSpan={6}>
                        <div className="settings-member-roles-editor">
                            <strong>Assign roles for {member.name}</strong>
                            <p className="settings-hint" style={{ margin: 0 }}>
                                Only roles you are allowed to assign are listed. The last Organization Admin cannot be demoted.
                            </p>
                            {roles.map((role) => (
                                <label key={role.id} className="settings-role-check">
                                    <input
                                        type="checkbox"
                                        checked={selectedRoleIds.includes(role.id)}
                                        onChange={(event) => toggleRole(role.id, event.target.checked)}
                                    />
                                    <span>
                                        {role.name}
                                        <span className="settings-hint"> · {role.recordScope} scope</span>
                                    </span>
                                </label>
                            ))}
                            <div className="settings-actions">
                                <button type="button" className="settings-button small" onClick={saveRoles}>
                                    Save roles
                                </button>
                                <button
                                    type="button"
                                    className="settings-button secondary small"
                                    onClick={() => {
                                        setSelectedRoleIds(member.roles.map((role) => role.id));
                                        setEditingRoles(false);
                                    }}
                                >
                                    Cancel
                                </button>
                            </div>
                        </div>
                    </td>
                </tr>
            )}
        </>
    );
}
