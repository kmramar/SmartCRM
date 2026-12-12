import { useForm } from '@inertiajs/react';
import SettingsLayout from '../../components/settings/SettingsLayout';

export default function Account() {
    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event) {
        event.preventDefault();
        form.put('/settings/account', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <SettingsLayout
            title="Account"
            activeTab="account"
            description="Password and session security for your global SmartCRM account."
        >
            <section className="settings-card" aria-labelledby="password-heading">
                <h3 id="password-heading">Change password</h3>
                <p className="settings-card-sub">
                    After a successful change you stay signed in on this device; every other
                    session is signed out.
                </p>
                <form className="settings-form" onSubmit={submit} noValidate>
                    <label>
                        Current password
                        <input
                            type="password"
                            value={form.data.current_password}
                            onChange={(event) => form.setData('current_password', event.target.value)}
                            autoComplete="current-password"
                            required
                        />
                        {form.errors.current_password && (
                            <span className="settings-error">{form.errors.current_password}</span>
                        )}
                    </label>
                    <label>
                        New password
                        <input
                            type="password"
                            value={form.data.password}
                            onChange={(event) => form.setData('password', event.target.value)}
                            autoComplete="new-password"
                            required
                        />
                        {form.errors.password && <span className="settings-error">{form.errors.password}</span>}
                    </label>
                    <label>
                        Confirm new password
                        <input
                            type="password"
                            value={form.data.password_confirmation}
                            onChange={(event) => form.setData('password_confirmation', event.target.value)}
                            autoComplete="new-password"
                            required
                        />
                    </label>
                    <div className="settings-actions">
                        <button type="submit" className="settings-button" disabled={form.processing}>
                            {form.processing ? 'Updating…' : 'Update password'}
                        </button>
                    </div>
                </form>
            </section>
        </SettingsLayout>
    );
}
