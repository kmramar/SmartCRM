import { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import SettingsLayout from '../../components/settings/SettingsLayout';

export default function Roles({
    roles = [],
    permissionModules = {},
    recordScopes = {},
    actorPermissions = [],
    canManage = false,
}) {
    const [query, setQuery] = useState('');
    const [editingRole, setEditingRole] = useState(null);
    const [formOpen, setFormOpen] = useState(false);

    const filteredRoles = useMemo(() => {
        const term = query.trim().toLowerCase();
        if (!term) {
            return roles;
        }

        return roles.filter((role) => role.name.toLowerCase().includes(term)
            || role.slug.toLowerCase().includes(term));
    }, [roles, query]);

    function startCreate() {
        setEditingRole(null);
        setFormOpen(true);
    }

    function startEdit(role) {
        setEditingRole(role);
        setFormOpen(true);
    }

    function duplicateRole(role) {
        if (window.confirm(`Duplicate role "${role.name}"?`)) {
            router.post(`/settings/roles/${role.id}/duplicate`, {}, { preserveScroll: true });
        }
    }

    function deleteRole(role) {
        if (window.confirm(`Delete custom role "${role.name}"? This is blocked while members use it.`)) {
            router.delete(`/settings/roles/${role.id}`, { preserveScroll: true });
        }
    }

    return (
        <SettingsLayout
            title="Roles & Permissions"
            activeTab="roles"
            description="Organization roles control which modules members can use and how widely they can see records."
            actions={canManage ? (
                <button type="button" className="settings-button" onClick={startCreate}>
                    New custom role
                </button>
            ) : null}
        >
            <div className="settings-search">
                <input
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder="Search roles…"
                    aria-label="Search roles"
                />
            </div>

            {formOpen && canManage && (
                <RoleForm
                    role={editingRole}
                    permissionModules={permissionModules}
                    recordScopes={recordScopes}
                    actorPermissions={actorPermissions}
                    onClose={() => setFormOpen(false)}
                />
            )}

            <section className="settings-card" aria-labelledby="roles-list-heading">
                <h3 id="roles-list-heading">Roles in this workspace</h3>
                <p className="settings-card-sub">
                    System roles (Organization Admin, Manager, Team Member) are protected and cannot be edited or deleted.
                </p>
                {filteredRoles.length === 0 ? (
                    <div className="settings-empty">
                        <strong>No roles found</strong>
                        Try a different search.
                    </div>
                ) : (
                    <div className="settings-table-wrap">
                        <table className="settings-table">
                            <thead>
                                <tr>
                                    <th>Role</th>
                                    <th>Record scope</th>
                                    <th>Permissions</th>
                                    <th>Members</th>
                                    {canManage && <th>Actions</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {filteredRoles.map((role) => (
                                    <tr key={role.id}>
                                        <td>
                                            <strong>{role.name}</strong>
                                            {role.isSystem && (
                                                <span className="settings-badge system" style={{ marginLeft: 7 }}>System</span>
                                            )}
                                            {role.description && <div className="settings-hint">{role.description}</div>}
                                        </td>
                                        <td>{recordScopes[role.recordScope] ?? role.recordScope}</td>
                                        <td>{role.permissions.length}</td>
                                        <td>{role.memberCount}</td>
                                        {canManage && (
                                            <td>
                                                <div className="settings-actions">
                                                    {!role.isSystem && (
                                                        <button
                                                            type="button"
                                                            className="settings-button secondary small"
                                                            onClick={() => startEdit(role)}
                                                        >
                                                            Edit
                                                        </button>
                                                    )}
                                                    <button
                                                        type="button"
                                                        className="settings-button secondary small"
                                                        onClick={() => duplicateRole(role)}
                                                        disabled={!role.assignable}
                                                        title={role.assignable ? undefined : 'You cannot grant all of this role’s permissions'}
                                                    >
                                                        Duplicate
                                                    </button>
                                                    {!role.isSystem && (
                                                        <button
                                                            type="button"
                                                            className="settings-button danger small"
                                                            onClick={() => deleteRole(role)}
                                                        >
                                                            Delete
                                                        </button>
                                                    )}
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

function RoleForm({ role, permissionModules, recordScopes, actorPermissions, onClose }) {
    const isEditing = role !== null;
    const form = useForm({
        name: role?.name ?? '',
        description: role?.description ?? '',
        record_scope: role?.recordScope ?? 'own',
        permissions: role?.permissions ?? [],
    });

    const granted = new Set(form.data.permissions);
    const actorGranted = new Set(actorPermissions);

    function togglePermission(code, checked) {
        form.setData('permissions', checked
            ? [...form.data.permissions, code]
            : form.data.permissions.filter((existing) => existing !== code));
    }

    function setModulePermissions(moduleKey, grant) {
        const moduleCodes = Object.keys(permissionModules[moduleKey]?.actions ?? {})
            .map((action) => `${moduleKey}.${action}`)
            .filter((code) => actorGranted.has(code));

        form.setData('permissions', grant
            ? [...new Set([...form.data.permissions, ...moduleCodes])]
            : form.data.permissions.filter((code) => !moduleCodes.includes(code)));
    }

    function submit(event) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onClose() };

        if (isEditing) {
            form.put(`/settings/roles/${role.id}`, options);
        } else {
            form.post('/settings/roles', options);
        }
    }

    return (
        <section className="settings-card" aria-labelledby="role-form-heading">
            <h3 id="role-form-heading">{isEditing ? `Edit role · ${role.name}` : 'Create custom role'}</h3>
            <p className="settings-card-sub">
                Permissions you do not hold yourself are disabled — nobody can grant more than they own.
            </p>
            <form className="settings-form" onSubmit={submit} noValidate>
                <label>
                    Role name
                    <input
                        type="text"
                        value={form.data.name}
                        onChange={(event) => form.setData('name', event.target.value)}
                        required
                    />
                    {form.errors.name && <span className="settings-error">{form.errors.name}</span>}
                </label>
                <label>
                    Description (optional)
                    <input
                        type="text"
                        value={form.data.description}
                        onChange={(event) => form.setData('description', event.target.value)}
                    />
                    {form.errors.description && <span className="settings-error">{form.errors.description}</span>}
                </label>
                <label>
                    Record scope
                    <select
                        value={form.data.record_scope}
                        onChange={(event) => form.setData('record_scope', event.target.value)}
                    >
                        {Object.entries(recordScopes).map(([value, label]) => (
                            <option key={value} value={value}>{label}</option>
                        ))}
                    </select>
                    {form.errors.record_scope && <span className="settings-error">{form.errors.record_scope}</span>}
                </label>

                <div>
                    <strong style={{ fontSize: 13.5 }}>Module permissions</strong>
                    <div className="permission-matrix-wrap">
                        <table className="permission-matrix">
                            <thead>
                                <tr>
                                    <th className="module-label">Module</th>
                                    {['view', 'create', 'edit', 'delete', 'assign', 'export', 'manage', 'settings.manage'].map((action) => (
                                        <th key={action}>{action.replace('settings.', '')}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {Object.entries(permissionModules).map(([moduleKey, definition]) => {
                                    const actions = Object.keys(definition.actions);
                                    const moduleCodes = actions.map((action) => `${moduleKey}.${action}`);

                                    return (
                                        <tr key={moduleKey}>
                                            <td className="module-label">
                                                {definition.label}
                                                <button
                                                    type="button"
                                                    className="permission-module-all"
                                                    onClick={() => setModulePermissions(moduleKey, true)}
                                                >
                                                    all
                                                </button>
                                                <button
                                                    type="button"
                                                    className="permission-module-all"
                                                    onClick={() => setModulePermissions(moduleKey, false)}
                                                >
                                                    none
                                                </button>
                                            </td>
                                            {['view', 'create', 'edit', 'delete', 'assign', 'export', 'manage', 'settings.manage'].map((action) => {
                                                const code = `${moduleKey}.${action}`;

                                                if (!actions.includes(action)) {
                                                    return <td key={action}>—</td>;
                                                }

                                                return (
                                                    <td key={action}>
                                                        <input
                                                            type="checkbox"
                                                            aria-label={`${definition.label}: ${definition.actions[action]}`}
                                                            title={definition.actions[action]}
                                                            checked={granted.has(code)}
                                                            disabled={!actorGranted.has(code)}
                                                            onChange={(event) => togglePermission(code, event.target.checked)}
                                                        />
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    {form.errors.permissions && <span className="settings-error">{form.errors.permissions}</span>}
                    {Object.entries(form.errors)
                        .filter(([key]) => key.startsWith('permissions.'))
                        .map(([key, message]) => (
                            <span key={key} className="settings-error" style={{ display: 'block' }}>{message}</span>
                        ))}
                </div>

                <div className="settings-actions">
                    <button type="submit" className="settings-button" disabled={form.processing}>
                        {form.processing ? 'Saving…' : isEditing ? 'Save role' : 'Create role'}
                    </button>
                    <button type="button" className="settings-button secondary" onClick={onClose}>
                        Cancel
                    </button>
                </div>
            </form>
        </section>
    );
}
