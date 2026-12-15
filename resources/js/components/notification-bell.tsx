import { Link, router } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { NotificationTypeIcon } from '@/components/notification-type-icon';
import type { NotificationSummary } from '@/types/notification';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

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

export function NotificationBell({
    summary,
}: {
    summary: NotificationSummary;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative"
                    aria-label={`Notifications${summary.unreadCount ? `, ${summary.unreadCount} unread` : ''}`}
                >
                    <Bell className="size-5" />
                    {summary.unreadCount > 0 && (
                        <span className="absolute -top-1 -right-1 min-w-4 rounded-full bg-destructive px-1 text-center text-[10px] leading-4 text-destructive-foreground">
                            {summary.unreadCount > 99
                                ? '99+'
                                : summary.unreadCount}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="w-80 max-w-[calc(100vw-2rem)]"
            >
                <DropdownMenuLabel>Notifications</DropdownMenuLabel>
                {summary.unreadCount > 0 && (
                    <DropdownMenuItem
                        onSelect={() => router.post('/notifications/read-all')}
                        className="text-xs font-medium text-primary"
                    >
                        Mark all as read
                    </DropdownMenuItem>
                )}
                <DropdownMenuSeparator />
                <div className="max-h-[min(70vh,28rem)] overflow-y-auto">
                    {summary.recent.length > 0 ? (
                        summary.recent.map((notification) => (
                            <DropdownMenuItem
                                key={notification.id}
                                onSelect={() =>
                                    router.post(
                                        `/notifications/${notification.id}/open`,
                                    )
                                }
                                className="items-start gap-3 py-3 whitespace-normal"
                            >
                                <span
                                    className={`mt-1.5 size-2 shrink-0 rounded-full ${
                                        notification.read_at
                                            ? 'bg-muted-foreground/30'
                                            : 'bg-primary'
                                    }`}
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="flex items-center gap-2 font-medium">
                                        <NotificationTypeIcon
                                            type={notification.type}
                                        />
                                        <span>{notification.title}</span>
                                    </span>
                                    <span className="mt-0.5 line-clamp-2 block text-xs text-muted-foreground">
                                        {notification.message}
                                    </span>
                                    <time
                                        dateTime={notification.created_at}
                                        className="mt-1 block text-[11px] text-muted-foreground"
                                    >
                                        {formatRelativeTime(
                                            notification.created_at,
                                        )}
                                    </time>
                                </span>
                            </DropdownMenuItem>
                        ))
                    ) : (
                        <p className="px-3 py-6 text-center text-sm text-muted-foreground">
                            No notifications yet.
                        </p>
                    )}
                </div>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    asChild
                    className="justify-center font-medium text-primary"
                >
                    <Link href="/notifications">View all notifications</Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
