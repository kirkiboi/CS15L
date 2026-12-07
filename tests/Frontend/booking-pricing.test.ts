import assert from 'node:assert/strict';
import test from 'node:test';
import {
    calculateEstimatedTotal,
    calculateInclusiveRentalDays,
    formatPeso,
    getManilaTodayDateString,
} from '../../resources/js/lib/booking-pricing.ts';

test('same-day rental counts as 1 inclusive rental day', () => {
    assert.equal(
        calculateInclusiveRentalDays('2026-12-10', '2026-12-10'),
        1,
    );

    assert.deepEqual(
        calculateEstimatedTotal('1500.00', '2026-12-10', '2026-12-10'),
        { days: 1, total: 1500 },
    );
});

test('multi-day rental calculates inclusive days and exact decimal totals', () => {
    assert.equal(
        calculateInclusiveRentalDays('2026-12-10', '2026-12-12'),
        3,
    );

    assert.deepEqual(
        calculateEstimatedTotal('1500.00', '2026-12-10', '2026-12-12'),
        { days: 3, total: 4500 },
    );

    assert.deepEqual(
        calculateEstimatedTotal('19.99', '2026-12-10', '2026-12-12'),
        { days: 3, total: 59.97 },
    );
});

test('invalid or reversed date ranges return null', () => {
    assert.equal(
        calculateInclusiveRentalDays('2026-12-12', '2026-12-10'),
        null,
    );
    assert.equal(
        calculateInclusiveRentalDays('2026-02-30', '2026-03-01'),
        null,
    );
    assert.equal(
        calculateEstimatedTotal('1500.00', '', '2026-12-12'),
        null,
    );
});

test('getManilaTodayDateString formats date using Asia/Manila timezone', () => {
    // 2026-12-07T17:00:00Z is 2026-12-08 01:00:00 in Asia/Manila (UTC+8)
    const utcEvening = new Date('2026-12-07T17:00:00Z');
    assert.equal(getManilaTodayDateString(utcEvening), '2026-12-08');
});

test('formatPeso formats amounts in Philippine peso currency', () => {
    assert.equal(formatPeso(4500), '₱4,500.00');
    assert.equal(formatPeso('59.97'), '₱59.97');
});
