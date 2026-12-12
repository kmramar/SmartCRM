import test from 'node:test';
import assert from 'node:assert/strict';
import { formatDealDate } from '../../resources/js/components/deals/dealOptions.js';

test('formats database date and ISO date-time strings', () => {
    assert.equal(formatDealDate('2026-12-10'), 'Dec 10, 2026');
    assert.equal(formatDealDate('2026-12-10T00:00:00.000000Z'), 'Dec 10, 2026');
    assert.equal(formatDealDate('2026-12-10T23:59:59+05:30'), 'Dec 10, 2026');
});

test('returns an em dash for missing or invalid dates', () => {
    for (const value of [
        null,
        undefined,
        '',
        '  ',
        'not-a-date',
        '2026-02-29',
        '0000-01-01',
        '2026-12-10T25:00:00Z',
        20261210,
    ]) {
        assert.equal(formatDealDate(value), '—');
    }
});
