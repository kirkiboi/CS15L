export function getManilaTodayDateString(date: Date = new Date()): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Manila',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(date);
}

export function calculateInclusiveRentalDays(
    startDate: string,
    endDate: string,
): number | null {
    if (
        !/^\d{4}-\d{2}-\d{2}$/.test(startDate) ||
        !/^\d{4}-\d{2}-\d{2}$/.test(endDate)
    ) {
        return null;
    }

    const [startYear, startMonth, startDay] = startDate.split('-').map(Number);
    const [endYear, endMonth, endDay] = endDate.split('-').map(Number);

    const startUtc = Date.UTC(startYear, startMonth - 1, startDay);
    const endUtc = Date.UTC(endYear, endMonth - 1, endDay);

    if (Number.isNaN(startUtc) || Number.isNaN(endUtc) || endUtc < startUtc) {
        return null;
    }

    const checkStart = new Date(startUtc);
    const checkEnd = new Date(endUtc);

    if (
        checkStart.getUTCFullYear() !== startYear ||
        checkStart.getUTCMonth() !== startMonth - 1 ||
        checkStart.getUTCDate() !== startDay ||
        checkEnd.getUTCFullYear() !== endYear ||
        checkEnd.getUTCMonth() !== endMonth - 1 ||
        checkEnd.getUTCDate() !== endDay
    ) {
        return null;
    }

    return Math.round((endUtc - startUtc) / 86_400_000) + 1;
}

export function calculateEstimatedTotal(
    dailyRate: string | number,
    startDate: string,
    endDate: string,
): { days: number; total: number } | null {
    const days = calculateInclusiveRentalDays(startDate, endDate);
    const numericRate = Number(dailyRate);

    if (days === null || !Number.isFinite(numericRate) || numericRate < 0) {
        return null;
    }

    const rateCents = Math.round(numericRate * 100);
    const totalCents = rateCents * days;

    return {
        days,
        total: totalCents / 100,
    };
}

export function formatPeso(amount: string | number): string {
    return `₱${Number(amount).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;
}
