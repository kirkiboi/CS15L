import { Head, Link, router } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import Heading from '@/components/heading';
import { NotificationTypeIcon } from '@/components/notification-type-icon';
import { Button } from '@/components/ui/button';
import type { NotificationItem } from '@/types/notification';

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedNotifications = {
    data: NotificationItem[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: PaginationLink[];
};

type Props = {
    notifications: PaginatedNotifications;
    unreadCount: number;
};

function formatRelativeTime(value: string): string {
    const elapsedSeconds = Math.round(
        (Date.now() - new Date(value).getTime()) / 1000,
    );
    if (!Number.isFinite(elapsedSeconds)) return 'Recently';

    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ['year', 31536000],
        ['month', 2592000],
        ['week', 604800],
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];
    const formatter = new Intl.RelativeTimeFormat(undefined, {
        numeric: 'auto',
    });

    for (const [unit, seconds] of units) {
        if (Math.abs(elapsedSeconds) >= seconds) {
            return formatter.format(
                -Math.round(elapsedSeconds / seconds),
                unit,
            );
        }
    }

    return formatter.format(-elapsedSeconds, 'second');
}

export default function NotificationsIndex({
    notifications,
    unreadCount,
}: Props) {
    return (
        <>
            <Head title="Notifications" />

            <main className="mx-auto max-w-4xl px-4 py-8">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <Heading title="Notifications" />
                        <p className="mt-1 text-sm text-muted-foreground">
                            {unreadCount === 0
                                ? 'You are all caught up.'
                                : `${unreadCount} unread notification${unreadCount === 1 ? '' : 's'}`}
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        disabled={unreadCount === 0}
                        onClick={() => router.post('/notifications/read-all')}
                    >
                        <CheckCheck className="mr-2 size-4" />
                        Mark all as read
                    </Button>
                </div>

                {notifications.data.length === 0 ? (
                    <div className="mt-8 flex flex-col items-center rounded-xl border border-dashed px-6 py-16 text-center">
                        <Bell className="mb-4 size-10 text-muted-foreground" />
                        <h2 className="font-semibold">No notifications yet</h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            New message and rental booking notifications will
                            appear here.
                        </p>
                    </div>
                ) : (
                    <div className="mt-6 space-y-3">
                        {notifications.data.map((notification) => (
                            <Link
                                key={notification.id}
                                href={notification.url}
                                onClick={(event) => {
                                    if (
                                        event.button !== 0 ||
                                        event.metaKey ||
                                        event.ctrlKey ||
                                        event.shiftKey ||
                                        event.altKey
                                    ) {
                                        return;
                                    }

                                    event.preventDefault();
                                    router.post(
                                        `/notifications/${notification.id}/open`,
                                    );
                                }}
                                className={`block rounded-xl border p-4 transition-colors hover:bg-muted/50 ${
                                    notification.read_at
                                        ? 'border-border bg-card'
                                        : 'border-primary/30 bg-primary/5'
                                }`}
                            >
                                <div className="flex items-start gap-3">
                                    <span
                                        className={`mt-1.5 size-2.5 shrink-0 rounded-full ${
                                            notification.read_at
                                                ? 'bg-muted-foreground/30'
                                                : 'bg-primary'
                                        }`}
                                    />
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                                            <h2 className="flex items-center gap-2 font-semibold">
                                                <NotificationTypeIcon
                                                    type={notification.type}
                                                />
                                                {notification.title}
                                            </h2>
                                            <time
                                                dateTime={
                                                    notification.created_at
                                                }
                                                className="shrink-0 text-xs text-muted-foreground"
                                            >
                                                {formatRelativeTime(
                                                    notification.created_at,
                                                )}
                                            </time>
                                        </div>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {notification.message}
                                        </p>
                                    </div>
                                </div>
                            </Link>
                        ))}
                    </div>
                )}

                {notifications.last_page > 1 && (
                    <nav
                        className="mt-8 flex items-center justify-center gap-2"
                        aria-label="Pagination"
                    >
                        {notifications.prev_page_url ? (
                            <Link
                                href={notifications.prev_page_url}
                                className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-foreground transition-colors hover:bg-muted"
                            >
                                Previous
                            </Link>
                        ) : (
                            <span className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-muted-foreground opacity-50">
                                Previous
                            </span>
                        )}
                        <span className="px-2 text-sm text-muted-foreground">
                            Page {notifications.current_page} of{' '}
                            {notifications.last_page}
                        </span>
                        {notifications.next_page_url ? (
                            <Link
                                href={notifications.next_page_url}
                                className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-foreground transition-colors hover:bg-muted"
                            >
                                Next
                            </Link>
                        ) : (
                            <span className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-muted-foreground opacity-50">
                                Next
                            </span>
                        )}
                    </nav>
                )}
            </main>
        </>
    );
}
