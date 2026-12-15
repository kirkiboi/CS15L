import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import BrandLogo from '@/components/brand-logo';
import { NotificationBell } from '@/components/notification-bell';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetTrigger } from '@/components/ui/sheet';
import { login } from '@/routes';
import type { NotificationSummary } from '@/types/notification';
import {
    CalendarDays,
    Camera,
    ClipboardList,
    Heart,
    LogOut,
    MessageCircle,
    Package,
    Settings,
    UserRound,
} from 'lucide-react';

function SidebarItem({
    icon,
    label,
    href,
    className,
    onClick,
}: {
    icon: React.ReactNode;
    label: string;
    href?: string;
    className?: string;
    onClick?: () => void;
}) {
    const classes = `flex w-full cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground ${className ?? ''}`;
    const content = (
        <>
            <span className="size-5 [&>svg]:size-5">{icon}</span>
            {label}
        </>
    );

    if (href) {
        return (
            <Link href={href} onClick={onClick} className={classes}>
                {content}
            </Link>
        );
    }

    return (
        <button type="button" onClick={onClick} className={classes}>
            {content}
        </button>
    );
}

export function SiteHeader() {
    const { auth, notificationSummary } = usePage<{
        auth: { user: { name: string; email: string } | null };
        notificationSummary: NotificationSummary;
    }>().props;
    const [sheetOpen, setSheetOpen] = useState(false);

    const initials =
        auth.user?.name
            .trim()
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part[0])
            .join('')
            .toUpperCase() ?? '';

    const closeSheet = () => setSheetOpen(false);

    return (
        <header className="sticky top-0 z-10 border-b border-border bg-background/95 backdrop-blur">
            <div className="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
                <Link href="/" className="flex items-center">
                    <BrandLogo
                        alt="LetMeSee"
                        className="h-12 w-auto object-contain"
                    />
                </Link>

                <nav className="flex items-center gap-3">
                    {auth.user && (
                        <NotificationBell summary={notificationSummary} />
                    )}
                    {auth.user ? (
                        <Sheet open={sheetOpen} onOpenChange={setSheetOpen}>
                            <SheetTrigger asChild>
                                <button
                                    type="button"
                                    className="flex items-center gap-3 rounded-full opacity-80 transition-opacity hover:cursor-pointer"
                                >
                                    <Avatar className="size-9">
                                        <AvatarFallback className="bg-primary font-semibold text-primary-foreground">
                                            {initials}
                                        </AvatarFallback>
                                    </Avatar>

                                    <span className="text-sm font-medium text-foreground">
                                        {auth.user.name}
                                    </span>
                                </button>
                            </SheetTrigger>

                            <SheetContent
                                side="right"
                                className="flex flex-col"
                            >
                                <div className="flex items-center gap-3 border-b px-6 pt-8 pb-6">
                                    <Avatar className="size-12">
                                        <AvatarFallback className="bg-primary font-semibold text-primary-foreground">
                                            {initials}
                                        </AvatarFallback>
                                    </Avatar>

                                    <div className="min-w-0">
                                        <p className="font-semibold text-foreground">
                                            {auth.user.name}
                                        </p>
                                        <p className="truncate text-sm text-muted-foreground">
                                            {auth.user.email}
                                        </p>
                                    </div>
                                </div>

                                <div className="flex-1 space-y-6 overflow-y-auto px-4 py-6">
                                    {' '}
                                    <div className="space-y-2">
                                        <p className="px-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                            Discover
                                        </p>
                                        <SidebarItem
                                            href="/"
                                            icon={<Camera />}
                                            label="Browse Cameras"
                                            onClick={closeSheet}
                                        />
                                        <SidebarItem
                                            href="/favorites"
                                            icon={<Heart />}
                                            label="Favorites"
                                            onClick={closeSheet}
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <p className="px-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                            Renting
                                        </p>
                                        <SidebarItem
                                            href="/my-bookings"
                                            icon={<CalendarDays />}
                                            label="My Bookings"
                                            onClick={closeSheet}
                                        />
                                        <SidebarItem
                                            href="/messages"
                                            icon={<MessageCircle />}
                                            label="Messages"
                                            onClick={closeSheet}
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <p className="px-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                            My Equipment
                                        </p>
                                        <SidebarItem
                                            href="/my-listings"
                                            icon={<Package />}
                                            label="My Listings"
                                            onClick={closeSheet}
                                        />
                                        <SidebarItem
                                            href="/incoming-bookings"
                                            icon={<ClipboardList />}
                                            label="Rental Requests"
                                            onClick={closeSheet}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <p className="px-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                            Account
                                        </p>
                                        <SidebarItem
                                            href="/settings/profile"
                                            icon={<UserRound />}
                                            label="My Profile"
                                            onClick={closeSheet}
                                        />
                                        <div className="border-t px-4 pt-3 pb-4">
                                            <AlertDialog>
                                                <AlertDialogTrigger asChild>
                                                    <button
                                                        type="button"
                                                        className="flex w-full cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-destructive transition-colors hover:bg-destructive/10"
                                                    >
                                                        <span className="size-5 [&>svg]:size-5">
                                                            <LogOut />
                                                        </span>
                                                        Log out
                                                    </button>
                                                </AlertDialogTrigger>

                                                <AlertDialogContent>
                                                    <AlertDialogHeader>
                                                        <AlertDialogTitle>
                                                            Confirm logout
                                                        </AlertDialogTitle>
                                                        <AlertDialogDescription>
                                                            Are you sure you
                                                            want to log out of
                                                            your account?
                                                        </AlertDialogDescription>
                                                    </AlertDialogHeader>

                                                    <AlertDialogFooter>
                                                        <AlertDialogCancel>
                                                            Cancel
                                                        </AlertDialogCancel>
                                                        <AlertDialogAction
                                                            className="bg-destructive text-white hover:bg-destructive/90"
                                                            onClick={() =>
                                                                router.post(
                                                                    '/logout',
                                                                )
                                                            }
                                                        >
                                                            Confirm Log Out
                                                        </AlertDialogAction>
                                                    </AlertDialogFooter>
                                                </AlertDialogContent>
                                            </AlertDialog>
                                        </div>
                                    </div>
                                </div>
                            </SheetContent>
                        </Sheet>
                    ) : (
                        <Link href={login().url}>
                            <Button className="hover:cursor-pointer" size="sm">
                                Log In
                            </Button>
                        </Link>
                    )}
                </nav>
            </div>
        </header>
    );
}
