import { useForm } from '@inertiajs/react';
import SettingsLayout from '../../components/settings/SettingsLayout';

export default function Profile({ user }) {
    const form = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
    });

    function submit(event) {
        event.preventDefault();
        form.put('/settings/profile', { preserveScroll: true });
    }

    return (
        <SettingsLayout
            title="Profile"
            activeTab="profile"
            description="Your global SmartCRM account details. These are shared across every workspace you belong to."
        >
            <section className="settings-card" aria-labelledby="profile-heading">
                <h3 id="profile-heading">Personal information</h3>
                <p className="settings-card-sub">
                    Updating your profile never changes your workspace memberships or permissions.
                    Avatar upload is not currently supported.
                </p>
                <form className="settings-form" onSubmit={submit} noValidate>
                    <label>
                        Full name
                        <input
                            type="text"
                            value={form.data.name}
                            onChange={(event) => form.setData('name', event.target.value)}
                            autoComplete="name"
                            required
                        />
                        {form.errors.name && <span className="settings-error">{form.errors.name}</span>}
                    </label>
                    <label>
                        Email address
                        <input
                            type="email"
                            value={form.data.email}
                            onChange={(event) => form.setData('email', event.target.value)}
                            autoComplete="email"
                            required
                        />
                        {form.errors.email && <span className="settings-error">{form.errors.email}</span>}
                    </label>
                    <p className="settings-hint">
                        {user?.emailVerifiedAt
                            ? `Verified on ${user.emailVerifiedAt}. Changing your email resets verification.`
                            : 'Your email is not currently marked as verified. Changing your email resets verification.'}
                    </p>
                    <div className="settings-actions">
                        <button type="submit" className="settings-button" disabled={form.processing}>
                            {form.processing ? 'Saving…' : 'Save profile'}
                        </button>
                    </div>
                </form>
            </section>
        </SettingsLayout>
    );
}
