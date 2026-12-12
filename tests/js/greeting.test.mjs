import assert from 'node:assert/strict';
import { greetingAt, greetingForHour, resolveGreetingTimezone } from '../../resources/js/components/dashboard/greeting.js';

let assertions = 0;

function check(actual, expected, label) {
    assertions += 1;
    assert.equal(actual, expected, label);
}

// Exact greeting boundaries.
const hourCases = [
    [0, 'Good night'],
    [4, 'Good night'],
    [5, 'Good morning'],
    [11, 'Good morning'],
    [12, 'Good afternoon'],
    [16, 'Good afternoon'],
    [17, 'Good evening'],
    [20, 'Good evening'],
    [21, 'Good night'],
    [23, 'Good night'],
];

for (const [hour, expected] of hourCases) {
    check(greetingForHour(hour), expected, `hour ${hour} should be ${expected}`);
}

// Fixed instants expressed in UTC, evaluated in Asia/Kolkata (UTC+5:30).
// 2026-12-12T12:30:00Z is 18:00 in Asia/Kolkata (the reported bug).
const timezoneCases = [
    ['2026-12-12T03:30:00Z', 'Good morning'], // 09:00 IST
    ['2026-12-12T09:30:00Z', 'Good afternoon'], // 15:00 IST
    ['2026-12-12T12:30:00Z', 'Good evening'], // 18:00 IST
    ['2026-12-12T16:30:00Z', 'Good night'], // 22:00 IST
    ['2026-12-11T20:00:00Z', 'Good night'], // 01:30 IST next day
];

for (const [iso, expected] of timezoneCases) {
    check(greetingAt(new Date(iso), 'Asia/Kolkata'), expected, `${iso} in Asia/Kolkata should be ${expected}`);
}

// Explicit UTC is the provisioner default ("not configured") and
// missing/invalid zones must fall back to the browser local zone.
const localZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
check(resolveGreetingTimezone('Asia/Kolkata'), 'Asia/Kolkata', 'configured zone is kept');
check(resolveGreetingTimezone('UTC'), localZone, 'default UTC falls back to local zone');
check(resolveGreetingTimezone(null), localZone, 'missing zone falls back to local zone');
check(resolveGreetingTimezone(undefined), localZone, 'undefined zone falls back to local zone');
check(resolveGreetingTimezone(''), localZone, 'empty zone falls back to local zone');
check(resolveGreetingTimezone('Not/AZone'), localZone, 'invalid zone falls back to local zone');

const eveningInstant = new Date('2026-12-12T12:30:00Z');
check(
    greetingAt(eveningInstant, 'UTC'),
    greetingAt(eveningInstant, localZone),
    'unconfigured UTC greeting matches local-zone greeting',
);

console.log(`greeting.test.mjs: ${assertions} assertions passed`);
