export type NotificationItem = {
    id: string;
    type: string;
    title: string;
    message: string;
    url: string;
    read_at: string | null;
    created_at: string;
};

export type NotificationSummary = {
    unreadCount: number;
    recent: NotificationItem[];
};
