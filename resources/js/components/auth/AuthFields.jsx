import { useState } from 'react';

export function AuthTextField({
    id,
    label,
    type = 'text',
    autoComplete,
    placeholder,
    required = true,
    value,
    onChange,
    error,
}) {
    return (
        <div className="auth-field">
            <label className="auth-label" htmlFor={id}>{label}</label>
            <input
                className="form-control auth-input"
                id={id}
                name={id}
                type={type}
                autoComplete={autoComplete}
                placeholder={placeholder}
                required={required}
                value={value}
                onChange={onChange}
                aria-invalid={Boolean(error)}
                aria-describedby={error ? `${id}-error` : undefined}
            />
            {error && <div className="invalid-feedback d-block" id={`${id}-error`} role="alert">{error}</div>}
        </div>
    );
}

export function AuthPasswordField({
    id,
    label,
    autoComplete,
    placeholder = 'Enter your password',
    required = true,
    labelAction,
    value,
    onChange,
    error,
}) {
    const [visible, setVisible] = useState(false);

    return (
        <div className="auth-field">
            <div className="auth-label-row">
                <label className="auth-label" htmlFor={id}>{label}</label>
                {labelAction}
            </div>
            <div className="auth-password-wrap">
                <input
                    className="form-control auth-input"
                    id={id}
                    name={id}
                    type={visible ? 'text' : 'password'}
                    autoComplete={autoComplete}
                    placeholder={placeholder}
                    required={required}
                    minLength={8}
                    value={value}
                    onChange={onChange}
                    aria-invalid={Boolean(error)}
                    aria-describedby={error ? `${id}-error` : undefined}
                />
                <button
                    className="auth-password-toggle"
                    type="button"
                    onClick={() => setVisible(!visible)}
                    aria-label={visible ? 'Hide password' : 'Show password'}
                    aria-pressed={visible}
                >
                    {visible ? (
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                            <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c5.5 0 9 7 9 7a15 15 0 0 1-3.1 3.8M6.2 6.2C4.1 7.6 3 12 3 12s3.5 7 9 7a10 10 0 0 0 3-.5" />
                        </svg>
                    ) : (
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M2.5 12s3.3-7 9.5-7 9.5 7 9.5 7-3.3 7-9.5 7-9.5-7-9.5-7Z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                    )}
                </button>
            </div>
            {error && <div className="invalid-feedback d-block" id={`${id}-error`} role="alert">{error}</div>}
            <div className="auth-input-validation">Use at least 8 characters.</div>
        </div>
    );
}
