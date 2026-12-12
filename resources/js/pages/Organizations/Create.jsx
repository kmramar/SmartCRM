import { useForm } from '@inertiajs/react';
import AuthLayout from '../../components/auth/AuthLayout';
import { AuthTextField } from '../../components/auth/AuthFields';

export default function CreateOrganization() {
    const form = useForm({ name: '' });

    function submit(event) {
        event.preventDefault();
        form.post('/organizations');
    }

    return (
        <AuthLayout title="Create organization">
            <div className="auth-heading">
                <span className="auth-kicker">SET UP YOUR WORKSPACE</span>
                <h1>Create an organization</h1>
                <p>Give your team a shared place to manage customer relationships.</p>
            </div>

            <form className="auth-form" onSubmit={submit}>
                <AuthTextField
                    id="name"
                    label="Organization name"
                    autoComplete="organization"
                    placeholder="Acme Corporation"
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    error={form.errors.name}
                />

                <button className="btn auth-submit-button" type="submit" disabled={form.processing}>
                    {form.processing ? 'Creating organization...' : 'Create organization'}
                </button>
            </form>

            <p className="auth-switch-prompt">
                Need to return to your workspace? <a href="/">Go to dashboard</a>
            </p>
        </AuthLayout>
    );
}
