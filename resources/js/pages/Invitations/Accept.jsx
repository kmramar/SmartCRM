import { Head, useForm, usePage } from '@inertiajs/react';
import '../../../css/settings.css';

export default function Accept({ token = '', email = null }) {
    const { errors } = usePage().props;
    const form = useForm({ token });

    function submit(event) {
        event.preventDefault();
        form.post('/invitations/accept', { preserveScroll: true });
    }

    return (
        <>
            <Head title="Accept invitation" />
            <div className="accept-invitation-shell">
                <section className="settings-card accept-invitation-card" aria-labelledby="accept-heading">
                    <div className="eyebrow">SmartCRM</div>
                    <h3 id="accept-heading" style={{ marginTop: 4 }}>Accept your invitation</h3>
                    <p className="settings-card-sub">
                        {email
                            ? <>You are signed in as <strong>{email}</strong>. The invitation must have been issued to this email address.</>
                            : 'Paste the invitation token from your invitation link to join the workspace.'}
                    </p>
                    <form className="settings-form" onSubmit={submit} noValidate>
                        <label>
                            Invitation token
                            <input
                                type="text"
                                value={form.data.token}
                                onChange={(event) => form.setData('token', event.target.value)}
                                autoComplete="off"
                                required
                            />
                            {(form.errors.token || errors?.token) && (
                                <span className="settings-error">{form.errors.token || errors.token}</span>
                            )}
                        </label>
                        <div className="settings-actions">
                            <button type="submit" className="settings-button" disabled={form.processing}>
                                {form.processing ? 'Joining…' : 'Accept invitation'}
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </>
    );
}
