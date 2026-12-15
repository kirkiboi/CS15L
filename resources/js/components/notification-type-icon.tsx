import { Bell, CalendarDays, MessageCircle } from 'lucide-react';

export function NotificationTypeIcon({ type }: { type: string }) {
    const Icon =
        type === 'message'
            ? MessageCircle
            : type.startsWith('booking_')
              ? CalendarDays
              : Bell;

    return (
        <Icon
            aria-hidden="true"
            className="size-4 shrink-0 text-muted-foreground"
        />
    );
}
