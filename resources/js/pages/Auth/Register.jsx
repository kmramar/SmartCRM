import { useForm } from '@inertiajs/react';
import AuthLayout from '../../components/auth/AuthLayout';
import { AuthPasswordField, AuthTextField } from '../../components/auth/AuthFields';

export default function Register() {
    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event) {
        event.preventDefault();
        form.post('/register', {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    }

    return (
        <AuthLayout title="Create account">
            <div className="auth-heading register-heading">
                <span className="auth-kicker">GET STARTED FOR FREE</span>
                <h1>Create your account</h1>
                <p>Set up your workspace and start growing together.</p>
            </div>

            <form className="auth-form register-form" onSubmit={submit}>
                <AuthTextField
                    id="name"
                    label="Full name"
                    autoComplete="name"
                    placeholder="Your full name"
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    error={form.errors.name}
                />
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
                    autoComplete="new-password"
                    placeholder="Create a password"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    error={form.errors.password}
                />
                <AuthPasswordField
                    id="password_confirmation"
                    label="Confirm password"
                    autoComplete="new-password"
                    placeholder="Re-enter your password"
                    value={form.data.password_confirmation}
                    onChange={(event) => form.setData('password_confirmation', event.target.value)}
                    error={form.errors.password_confirmation}
                />

                <label className="auth-checkbox auth-terms">
                    <input className="form-check-input" type="checkbox" name="terms" required />
                    <span>I agree to the <a href="#terms">Terms of Service</a> and <a href="#privacy">Privacy Policy</a>.</span>
                </label>

                <button className="btn auth-submit-button" type="submit" disabled={form.processing}>
                    {form.processing ? 'Creating account...' : 'Create account'}
                </button>
            </form>

            <p className="auth-switch-prompt">
                Already have an account? <a href="/login">Sign in</a>
            </p>
        </AuthLayout>
    );
}
