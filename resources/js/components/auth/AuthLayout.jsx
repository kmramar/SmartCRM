import { Head, usePage } from '@inertiajs/react';
import '../../../css/auth.css';

export default function AuthLayout({ title, children }) {
    const { flash = {} } = usePage().props;
    const message = flash.status || flash.success;

    return (
        <>
            <Head title={title} />
            <main className="auth-page">
                <div className="auth-decorations" aria-hidden="true">
                    <span className="auth-decoration auth-decoration-orbit" />
                    <span className="auth-decoration auth-decoration-cube" />
                    <span className="auth-decoration auth-decoration-sphere" />
                    <span className="auth-decoration auth-decoration-diamond" />
                </div>
                <section className="auth-card">
                    <a className="auth-brand-lockup" href="/" aria-label="SmartCRM home">
                        <span className="auth-brand-mark">S</span>
                        <span className="auth-brand-name">smart<span>crm</span></span>
                    </a>
                    <div className="auth-form-content">
                        {message && <div className="auth-status-message" role="status">{message}</div>}
                        {children}
                    </div>
                    <footer className="auth-legal-footer">
                        <span>© 2026 SmartCRM</span>
                        <span><a href="#privacy">Privacy</a><i /> <a href="#terms">Terms</a></span>
                    </footer>
                </section>
            </main>
        </>
    );
}
