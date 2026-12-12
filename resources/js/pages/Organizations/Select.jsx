import { useState } from 'react';
import { router } from '@inertiajs/react';
import AuthLayout from '../../components/auth/AuthLayout';

export default function SelectOrganization({ organizations }) {
    const [processingId, setProcessingId] = useState(null);

    function selectOrganization(organization) {
        router.post('/organizations/switch', {
            organization_id: organization.id,
        }, {
            onStart: () => setProcessingId(organization.id),
            onFinish: () => setProcessingId(null),
            onSuccess: () => router.visit('/'),
        });
    }

    return (
        <AuthLayout title="Select organization">
            <div className="auth-heading">
                <span className="auth-kicker">YOUR WORKSPACES</span>
                <h1>Select an organization</h1>
                <p>Choose an organization to continue to its dashboard.</p>
            </div>

            {organizations.length > 0 ? (
                <div className="auth-form">
                    {organizations.map((organization) => (
                        <button
                            className="btn auth-submit-button"
                            type="button"
                            key={organization.id}
                            disabled={processingId !== null}
                            onClick={() => selectOrganization(organization)}
                        >
                            {processingId === organization.id
                                ? 'Opening organization...'
                                : organization.name}
                        </button>
                    ))}
                </div>
            ) : (
                <div className="auth-status-message" role="status">
                    You do not currently have access to an active organization. Contact an organization
                    administrator, or <a href="/organizations/create">create a new organization</a>.
                </div>
            )}
        </AuthLayout>
    );
}
