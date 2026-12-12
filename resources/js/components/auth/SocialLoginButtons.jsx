export default function SocialLoginButtons() {
    return (
        <div className="auth-social-grid">
            <button type="button" className="auth-social-button">
                <svg viewBox="0 0 18 18" aria-hidden="true">
                    <path fill="#4285F4" d="M17.6 9.2c0-.6-.1-1.2-.2-1.8H9v3.4h4.8a4.1 4.1 0 0 1-1.8 2.7v2.2h2.9c1.7-1.6 2.7-3.9 2.7-6.5Z" />
                    <path fill="#34A853" d="M9 18c2.4 0 4.4-.8 5.9-2.2L12 13.6c-.8.5-1.8.9-3 .9-2.3 0-4.2-1.5-4.9-3.6h-3v2.3A9 9 0 0 0 9 18Z" />
                    <path fill="#FBBC05" d="M4.1 10.9a5.4 5.4 0 0 1 0-3.8V4.8h-3a9 9 0 0 0 0 8.4l3-2.3Z" />
                    <path fill="#EA4335" d="M9 3.6c1.3 0 2.5.5 3.4 1.3l2.5-2.5A8.4 8.4 0 0 0 9 0a9 9 0 0 0-7.9 4.8l3 2.3c.7-2 2.6-3.5 4.9-3.5Z" />
                </svg>
                Google
            </button>
            <button type="button" className="auth-social-button">
                <svg viewBox="0 0 18 18" aria-hidden="true">
                    <path fill="#F25022" d="M1 1h7.2v7.2H1z" />
                    <path fill="#7FBA00" d="M9.8 1H17v7.2H9.8z" />
                    <path fill="#00A4EF" d="M1 9.8h7.2V17H1z" />
                    <path fill="#FFB900" d="M9.8 9.8H17V17H9.8z" />
                </svg>
                Microsoft
            </button>
        </div>
    );
}
