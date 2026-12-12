import { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import SettingsLayout from '../../components/settings/SettingsLayout';

export default function Teams({ teams = [], availableMembers = [], canManage = false, search = '' }) {
    const [query, setQuery] = useState(search);
    const [editingTeam, setEditingTeam] = useState(null);
    const [formOpen, setFormOpen] = useState(false);

    const filteredTeams = useMemo(() => {
        const term = query.trim().toLowerCase();
        if (!term) {
            return teams;
        }

        return teams.filter((team) => team.name.toLowerCase().includes(term)
            || (team.description ?? '').toLowerCase().includes(term)
            || (team.managerName ?? '').toLowerCase().includes(term));
    }, [teams, query]);

    function startCreate() {
        setEditingTeam(null);
        setFormOpen(true);
    }

    function startEdit(team) {
        setEditingTeam(team);
        setFormOpen(true);
    }

    function removeTeam(team) {
        if (window.confirm(`Delete team "${team.name}"? Its members keep their workspace access.`)) {
            router.delete(`/settings/teams/${team.id}`, { preserveScroll: true });
        }
    }

    return (
        <SettingsLayout
            title="Teams"
            activeTab="teams"
            description="Group members into teams for assignment and team-scoped record access."
            actions={canManage ? (
                <button type="button" className="settings-button" onClick={startCreate}>
                    New team
                </button>
            ) : null}
        >
            {canManage && (
                <div className="settings-search">
                    <input
                        type="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder="Search teams…"
                        aria-label="Search teams"
                    />
                </div>
            )}

            {formOpen && canManage && (
                <TeamForm
                    team={editingTeam}
                    availableMembers={availableMembers}
                    onClose={() => setFormOpen(false)}
                />
            )}

            <section className="settings-card" aria-labelledby="teams-list-heading">
                <h3 id="teams-list-heading">All teams</h3>
                <p className="settings-card-sub">{filteredTeams.length} team{filteredTeams.length === 1 ? '' : 's'} in this workspace.</p>
                {filteredTeams.length === 0 ? (
                    <div className="settings-empty">
                        <strong>No teams found</strong>
                        {teams.length === 0 ? 'Create your first team to organize members.' : 'Try a different search.'}
                    </div>
                ) : (
                    <div className="settings-table-wrap">
                        <table className="settings-table">
                            <thead>
                                <tr>
                                    <th>Team</th>
                                    <th>Lead</th>
                                    <th>Members</th>
                                    {canManage && <th>Actions</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {filteredTeams.map((team) => (
                                    <TeamRow
                                        key={team.id}
                                        team={team}
                                        availableMembers={availableMembers}
                                        canManage={canManage}
                                        onEdit={() => startEdit(team)}
                                        onDelete={() => removeTeam(team)}
                                    />
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </SettingsLayout>
    );
}

function TeamForm({ team, availableMembers, onClose }) {
    const form = useForm({
        name: team?.name ?? '',
        description: team?.description ?? '',
        manager_membership_id: team?.managerMembershipId ? String(team.managerMembershipId) : '',
    });
    const isEditing = team !== null;

    function submit(event) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onClose() };

        if (isEditing) {
            form.put(`/settings/teams/${team.id}`, options);
        } else {
            form.post('/settings/teams', options);
        }
    }

    return (
        <section className="settings-card" aria-labelledby="team-form-heading">
            <h3 id="team-form-heading">{isEditing ? `Edit team · ${team.name}` : 'Create team'}</h3>
            <form className="settings-form" onSubmit={submit} noValidate>
                <label>
                    Team name
                    <input
                        type="text"
                        value={form.data.name}
                        onChange={(event) => form.setData('name', event.target.value)}
                        required
                    />
                    {form.errors.name && <span className="settings-error">{form.errors.name}</span>}
                </label>
                <label>
                    Description
                    <textarea
                        value={form.data.description}
                        onChange={(event) => form.setData('description', event.target.value)}
                        rows={2}
                    />
                    {form.errors.description && <span className="settings-error">{form.errors.description}</span>}
                </label>
                <label>
                    Team lead (optional)
                    <select
                        value={form.data.manager_membership_id}
                        onChange={(event) => form.setData('manager_membership_id', event.target.value)}
                    >
                        <option value="">No lead</option>
                        {availableMembers.map((member) => (
                            <option key={member.id} value={member.id}>{member.name} ({member.email})</option>
                        ))}
                    </select>
                    {form.errors.manager_membership_id && (
                        <span className="settings-error">{form.errors.manager_membership_id}</span>
                    )}
                </label>
                <div className="settings-actions">
                    <button type="submit" className="settings-button" disabled={form.processing}>
                        {form.processing ? 'Saving…' : isEditing ? 'Save team' : 'Create team'}
                    </button>
                    <button type="button" className="settings-button secondary" onClick={onClose}>
                        Cancel
                    </button>
                </div>
            </form>
        </section>
    );
}

function TeamRow({ team, availableMembers, canManage, onEdit, onDelete }) {
    const [showMembers, setShowMembers] = useState(false);
    const addForm = useForm({ membership_id: '' });

    const candidates = availableMembers.filter(
        (member) => !team.members.some((existing) => existing.id === member.id),
    );

    function addMember(event) {
        event.preventDefault();
        addForm.post(`/settings/teams/${team.id}/members`, { preserveScroll: true });
    }

    function removeMember(member) {
        if (window.confirm(`Remove ${member.name} from "${team.name}"?`)) {
            router.delete(`/settings/teams/${team.id}/members/${member.id}`, { preserveScroll: true });
        }
    }

    return (
        <>
            <tr>
                <td>
                    <strong>{team.name}</strong>
                    {team.description && <div className="settings-hint">{team.description}</div>}
                </td>
                <td>{team.managerName ?? '—'}</td>
                <td>{team.memberCount}</td>
                {canManage && (
                    <td>
                        <div className="settings-actions">
                            <button type="button" className="settings-button secondary small" onClick={() => setShowMembers((open) => !open)}>
                                {showMembers ? 'Hide members' : 'Members'}
                            </button>
                            <button type="button" className="settings-button secondary small" onClick={onEdit}>
                                Edit
                            </button>
                            <button type="button" className="settings-button danger small" onClick={onDelete}>
                                Delete
                            </button>
                        </div>
                    </td>
                )}
            </tr>
            {showMembers && (
                <tr>
                    <td colSpan={canManage ? 4 : 3}>
                        <div className="settings-member-roles-editor">
                            {team.members.length === 0 ? (
                                <span className="settings-hint">No members yet.</span>
                            ) : (
                                team.members.map((member) => (
                                    <div key={member.id} className="settings-actions" style={{ justifyContent: 'space-between' }}>
                                        <span>{member.name} <span className="settings-hint">({member.email})</span></span>
                                        <button
                                            type="button"
                                            className="settings-button danger small"
                                            onClick={() => removeMember(member)}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                ))
                            )}
                            {candidates.length > 0 ? (
                                <form className="settings-inline-form" onSubmit={addMember}>
                                    <label>
                                        Add member
                                        <select
                                            value={addForm.data.membership_id}
                                            onChange={(event) => addForm.setData('membership_id', event.target.value)}
                                            required
                                        >
                                            <option value="">Select a member…</option>
                                            {candidates.map((member) => (
                                                <option key={member.id} value={member.id}>
                                                    {member.name} ({member.email})
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <button type="submit" className="settings-button small" disabled={addForm.processing || !addForm.data.membership_id}>
                                        Add
                                    </button>
                                    {addForm.errors.membership_id && (
                                        <span className="settings-error">{addForm.errors.membership_id}</span>
                                    )}
                                </form>
                            ) : (
                                <span className="settings-hint">Every active member is already in this team.</span>
                            )}
                        </div>
                    </td>
                </tr>
            )}
        </>
    );
}
