import { useForm } from '@inertiajs/react';
import AuthLayout from '../../components/auth/AuthLayout';
import { AuthTextField } from '../../components/auth/AuthFields';

export default function ForgotPassword() {
    const form = useForm({ email: '' });

    function submit(event) {
        event.preventDefault();
        form.post('/forgot-password');
    }

    return (
        <AuthLayout title="Forgot password">
            <div className="auth-heading">
                <span className="auth-kicker">ACCOUNT RECOVERY</span>
                <h1>Forgot Password?</h1>
                <p>Enter your registered email address and we’ll help you get back into your account.</p>
            </div>

            <form className="auth-form" onSubmit={submit}>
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

                <button className="btn auth-submit-button" type="submit" disabled={form.processing}>
                    {form.processing ? 'Sending...' : 'Send Reset Link'}
                </button>
            </form>

            <p className="auth-switch-prompt">
                Remember your password? <a href="/login">Return to sign in</a>
            </p>
        </AuthLayout>
    );
}
