import { useForm } from '@inertiajs/react';
import SettingsLayout from '../../components/settings/SettingsLayout';

export default function Organization({ organization, settings, timezones = [], currencies = [] }) {
    const form = useForm({
        name: organization?.name ?? '',
        timezone: settings?.timezone ?? 'UTC',
        default_currency: settings?.defaultCurrency ?? '',
    });

    function submit(event) {
        event.preventDefault();
        form.put('/settings/organization', { preserveScroll: true });
    }

    return (
        <SettingsLayout
            title="Organization Settings"
            activeTab="organization"
            description="Regional settings for this workspace. Changes apply to everyone in the organization."
        >
            <section className="settings-card" aria-labelledby="org-settings-heading">
                <h3 id="org-settings-heading">General &amp; regional</h3>
                <p className="settings-card-sub">
                    The timezone drives Dashboard and Reports date boundaries. Changing the default
                    currency only affects new defaults — historical deal currencies are never rewritten.
                </p>
                <form className="settings-form" onSubmit={submit} noValidate>
                    <label>
                        Organization name
                        <input
                            type="text"
                            value={form.data.name}
                            onChange={(event) => form.setData('name', event.target.value)}
                            required
                        />
                        {form.errors.name && <span className="settings-error">{form.errors.name}</span>}
                    </label>
                    <label>
                        Timezone
                        <select
                            value={form.data.timezone}
                            onChange={(event) => form.setData('timezone', event.target.value)}
                        >
                            {timezones.map((timezone) => (
                                <option key={timezone} value={timezone}>{timezone}</option>
                            ))}
                        </select>
                        {form.errors.timezone && <span className="settings-error">{form.errors.timezone}</span>}
                    </label>
                    <label>
                        Default currency (ISO 4217)
                        <select
                            value={form.data.default_currency}
                            onChange={(event) => form.setData('default_currency', event.target.value)}
                        >
                            <option value="">Not set</option>
                            {currencies.map((currency) => (
                                <option key={currency} value={currency}>{currency}</option>
                            ))}
                        </select>
                        {form.errors.default_currency && (
                            <span className="settings-error">{form.errors.default_currency}</span>
                        )}
                    </label>
                    <p className="settings-hint">
                        Workspace: {organization?.name} · Slug: {organization?.slug}
                    </p>
                    <div className="settings-actions">
                        <button type="submit" className="settings-button" disabled={form.processing}>
                            {form.processing ? 'Saving…' : 'Save settings'}
                        </button>
                    </div>
                </form>
            </section>
        </SettingsLayout>
    );
}
