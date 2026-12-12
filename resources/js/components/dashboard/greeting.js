export function greetingForHour(hour) {
    if (hour >= 5 && hour < 12) {
        return 'Good morning';
    }

    if (hour >= 12 && hour < 17) {
        return 'Good afternoon';
    }

    if (hour >= 17 && hour < 21) {
        return 'Good evening';
    }

    return 'Good night';
}

export function hourInTimezone(date, timeZone) {
    try {
        const parts = new Intl.DateTimeFormat('en-US', {
            hour: 'numeric',
            hourCycle: 'h23',
            timeZone,
        }).formatToParts(date);
        const hour = Number(parts.find((part) => part.type === 'hour')?.value);

        return Number.isFinite(hour) ? hour % 24 : date.getHours();
    } catch {
        return date.getHours();
    }
}

/**
 * The organization's configured timezone wins when it is set to a
 * real zone. 'UTC' is the provisioner default meaning "not
 * configured", and missing/invalid values are likewise treated as
 * unconfigured; those cases fall back to the browser's local
 * timezone instead of silently using UTC.
 */
export function resolveGreetingTimezone(configuredTimezone) {
    if (typeof configuredTimezone === 'string' && configuredTimezone.trim() !== '' && configuredTimezone !== 'UTC') {
        try {
            new Intl.DateTimeFormat('en-US', { timeZone: configuredTimezone });

            return configuredTimezone;
        } catch {
            // Invalid zone: fall through to the local timezone.
        }
    }

    return Intl.DateTimeFormat().resolvedOptions().timeZone;
}

export function greetingAt(date, configuredTimezone) {
    return greetingForHour(hourInTimezone(date, resolveGreetingTimezone(configuredTimezone)));
}
