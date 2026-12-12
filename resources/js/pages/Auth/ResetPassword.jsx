import { useForm } from '@inertiajs/react';
import AuthLayout from '../../components/auth/AuthLayout';
import { AuthPasswordField, AuthTextField } from '../../components/auth/AuthFields';

export default function ResetPassword({ token, email }) {
    const form = useForm({
        token: token ?? '',
        email: email ?? '',
        password: '',
        password_confirmation: '',
    });

    function submit(event) {
        event.preventDefault();
        form.post('/reset-password', {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    }

    return (
        <AuthLayout title="Reset password">
            <div className="auth-heading">
                <span className="auth-kicker">ACCOUNT RECOVERY</span>
                <h1>Reset your password</h1>
                <p>Choose a new password for your SmartCRM account.</p>
            </div>

            <form className="auth-form" onSubmit={submit}>
                <input type="hidden" name="token" value={form.data.token} />

                <AuthTextField
                    id="email"
                    label="Work email"
                    type="email"
                    autoComplete="email"
                    placeholder="you@company.com"
                    value={form.data.email}
                    onChange={(event) => form.setData('email', event.target.value)}
                    error={form.errors.email}
                />

                <AuthPasswordField
                    id="password"
                    label="New password"
                    autoComplete="new-password"
                    placeholder="Create a new password"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    error={form.errors.password}
                />

                <AuthPasswordField
                    id="password_confirmation"
                    label="Confirm new password"
                    autoComplete="new-password"
                    placeholder="Re-enter your new password"
                    value={form.data.password_confirmation}
                    onChange={(event) => form.setData('password_confirmation', event.target.value)}
                    error={form.errors.password_confirmation}
                />

                {form.errors.token && (
                    <div className="invalid-feedback d-block" role="alert">{form.errors.token}</div>
                )}

                <button className="btn auth-submit-button" type="submit" disabled={form.processing}>
                    {form.processing ? 'Resetting password...' : 'Reset Password'}
                </button>
            </form>

            <p className="auth-switch-prompt">
                Remember your password? <a href="/login">Return to sign in</a>
            </p>
        </AuthLayout>
    );
}
