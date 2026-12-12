import { useForm } from '@inertiajs/react';
import AuthLayout from '../../components/auth/AuthLayout';
import { AuthPasswordField, AuthTextField } from '../../components/auth/AuthFields';
import SocialLoginButtons from '../../components/auth/SocialLoginButtons';

export default function Login() {
    const form = useForm({
        email: '',
        password: '',
        remember: false,
    });

    function submit(event) {
        event.preventDefault();
        form.post('/login', {
            onFinish: () => form.reset('password'),
        });
    }

    return (
        <AuthLayout title="Sign in">
            <div className="auth-heading">
                <span className="auth-kicker">WELCOME TO SMARTCRM</span>
                <h1>Welcome back</h1>
                <p>Sign in to pick up where you left off.</p>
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

                <AuthPasswordField
                    id="password"
                    label="Password"
                    autoComplete="current-password"
                    labelAction={<a href="/forgot-password">Forgot password?</a>}
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    error={form.errors.password}
                />

                <label className="auth-checkbox">
                    <input
                        className="form-check-input"
                        type="checkbox"
                        name="remember"
                        checked={form.data.remember}
                        onChange={(event) => form.setData('remember', event.target.checked)}
                    />
                    <span>Remember me</span>
                </label>

                <button className="btn auth-submit-button" type="submit" disabled={form.processing}>
                    {form.processing ? 'Signing in...' : 'Sign in'}
                </button>
            </form>

            <div className="auth-divider"><span>or continue with</span></div>
            <SocialLoginButtons />

            <p className="auth-switch-prompt">
                Don&apos;t have an account? <a href="/register">Create an account</a>
            </p>
        </AuthLayout>
    );
}
