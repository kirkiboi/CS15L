import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    AlertCircle,
    ArrowLeft,
    CalendarDays,
    Camera,
    ExternalLink,
    User,
} from 'lucide-react';

type BookingStatus = 'pending' | 'accepted' | 'declined' | 'cancelled' | string;

type BookingListing = {
    id: number;
    title: string;
    brand: string;
    model: string;
    status: 'available' | 'unavailable' | string;
    is_archived: boolean;
    is_accessible: boolean;
    thumbnail?: string | null;
};

type BookingOwner = {
    id: number;
    name: string;
};

type BookingItem = {
    id: number;
    start_date: string;
    end_date: string;
    daily_rate: string | number;
    total_price: string | number;
    status: BookingStatus;
    created_at?: string | null;
    owner: BookingOwner | null;
    listing: BookingListing | null;
};

type Props = {
    bookings: BookingItem[];
};

const STATUS_STYLES: Record<
    string,
    { label: string; className: string }
> = {
    pending: {
        label: 'Pending',
        className:
            'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/50 dark:bg-amber-950/40 dark:text-amber-300',
    },
    accepted: {
        label: 'Accepted',
        className:
            'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/50 dark:bg-emerald-950/40 dark:text-emerald-300',
    },
    declined: {
        label: 'Declined',
        className:
            'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-800/50 dark:bg-rose-950/40 dark:text-rose-300',
    },
    cancelled: {
        label: 'Cancelled',
        className:
            'border-border bg-muted text-muted-foreground',
    },
};

function formatDate(dateString: string): string {
    const [year, month, day] = dateString.split('-').map(Number);

    if (!year || !month || !day) {
        return dateString;
    }

    return new Date(year, month - 1, day).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

function formatPrice(amount: string | number): string {
    return Number(amount).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

function getStatusDisplay(status: BookingStatus): {
    label: string;
    className: string;
} {
    const normalized = status.toLowerCase();

    if (STATUS_STYLES[normalized]) {
        return STATUS_STYLES[normalized];
    }

    return {
        label: status.charAt(0).toUpperCase() + status.slice(1),
        className: 'border-border bg-muted text-foreground',
    };
}

export default function BookingsIndex({ bookings }: Props) {
    return (
        <>
            <Head title="My Bookings - LetMeSee" />

            <header className="sticky top-0 z-10 border-b border-border bg-background/95 backdrop-blur">
                <div className="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
                    <Link
                        href="/"
                        className="text-xl font-bold tracking-tight text-foreground"
                    >
                        LetMeSee
                    </Link>
                </div>
            </header>

            <main className="mx-auto max-w-6xl px-4 py-8">
                <div className="mb-6">
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="gap-2"
                    >
                        <Link href="/">
                            <ArrowLeft className="size-4" />
                            Back to Browse
                        </Link>
                    </Button>
                </div>

                <div className="space-y-8">
                    <Heading
                        title="My Bookings"
                        description="View and track all rental booking requests you have submitted."
                    />

                    <div>
                        <h2 className="mb-4 text-lg font-semibold text-foreground">
                            Submitted Requests ({bookings.length})
                        </h2>

                        {bookings.length === 0 ? (
                            <div className="flex flex-col items-center justify-center rounded-xl border border-dashed px-6 py-16 text-center">
                                <CalendarDays className="mb-4 size-12 text-muted-foreground opacity-30" />

                                <h3 className="text-lg font-semibold text-foreground">
                                    No booking requests yet
                                </h3>

                                <p className="mt-2 max-w-md text-sm text-muted-foreground">
                                    Your submitted rental booking requests will
                                    appear here once you request to rent camera
                                    equipment.
                                </p>

                                <Button asChild className="mt-6">
                                    <Link href="/">Browse Listings</Link>
                                </Button>
                            </div>
                        ) : (
                            <div className="space-y-4">
                                {bookings.map((booking) => {
                                    const listing = booking.listing;
                                    const statusInfo = getStatusDisplay(
                                        booking.status,
                                    );
                                    const canViewListing = Boolean(
                                        listing?.is_accessible,
                                    );
                                    const availabilityNote = !listing
                                        ? 'Listing no longer exists'
                                        : listing.is_archived
                                            ? 'Listing archived by owner'
                                            : listing.status !== 'available'
                                                ? 'Listing currently unavailable'
                                                : null;

                                    return (
                                        <div
                                            key={booking.id}
                                            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="flex min-w-0 flex-1 flex-col gap-4 sm:flex-row sm:items-center">
                                                <div className="relative aspect-[4/3] w-full shrink-0 overflow-hidden rounded-lg border border-border bg-muted sm:h-24 sm:w-32">
                                                    {listing?.thumbnail ? (
                                                        <img
                                                            src={`/storage/${listing.thumbnail}`}
                                                            alt={listing.title}
                                                            className={`size-full object-cover ${listing.is_archived
                                                                    ? 'grayscale-[35%]'
                                                                    : ''
                                                                }`}
                                                        />
                                                    ) : (
                                                        <div className="flex size-full items-center justify-center">
                                                            <Camera className="size-8 text-muted-foreground/40" />
                                                        </div>
                                                    )}
                                                </div>

                                                <div className="min-w-0 flex-1 space-y-2">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        {canViewListing &&
                                                            listing ? (
                                                            <Link
                                                                href={`/listings/${listing.id}`}
                                                                className="truncate text-base font-semibold text-foreground hover:underline"
                                                            >
                                                                {listing.title}
                                                            </Link>
                                                        ) : (
                                                            <h3 className="truncate text-base font-semibold text-foreground">
                                                                {listing?.title ??
                                                                    'Unavailable Listing'}
                                                            </h3>
                                                        )}

                                                        <Badge
                                                            variant="outline"
                                                            className={
                                                                statusInfo.className
                                                            }
                                                        >
                                                            {statusInfo.label}
                                                        </Badge>
                                                    </div>

                                                    {listing && (
                                                        <p className="text-sm text-muted-foreground">
                                                            {listing.brand}{' '}
                                                            {listing.model}
                                                        </p>
                                                    )}

                                                    <div className="flex flex-wrap items-center gap-x-5 gap-y-1.5 text-sm text-muted-foreground">
                                                        <span className="flex items-center gap-1.5">
                                                            <User className="size-3.5 shrink-0" />
                                                            <span>
                                                                Owner:{' '}
                                                                <span className="font-medium text-foreground">
                                                                    {booking
                                                                        .owner
                                                                        ?.name ??
                                                                        'Unknown owner'}
                                                                </span>
                                                            </span>
                                                        </span>

                                                        <span className="flex items-center gap-1.5">
                                                            <CalendarDays className="size-3.5 shrink-0" />
                                                            <span>
                                                                {formatDate(
                                                                    booking.start_date,
                                                                )}{' '}
                                                                –{' '}
                                                                {formatDate(
                                                                    booking.end_date,
                                                                )}
                                                            </span>
                                                        </span>
                                                    </div>

                                                    {availabilityNote && (
                                                        <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                            <AlertCircle className="size-3.5 shrink-0" />
                                                            <span>
                                                                {
                                                                    availabilityNote
                                                                }
                                                            </span>
                                                        </p>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="flex shrink-0 flex-row items-center justify-between gap-4 border-t border-border pt-3 sm:flex-col sm:items-end sm:border-t-0 sm:pt-0">
                                                <div className="space-y-0.5 sm:text-right">
                                                    <p className="text-xs text-muted-foreground">
                                                        ₱
                                                        {formatPrice(
                                                            booking.daily_rate,
                                                        )}{' '}
                                                        / day
                                                    </p>
                                                    <p className="text-base font-bold text-foreground">
                                                        Total: ₱
                                                        {formatPrice(
                                                            booking.total_price,
                                                        )}
                                                    </p>
                                                </div>

                                                {canViewListing && listing && (
                                                    <Button
                                                        asChild
                                                        variant="outline"
                                                        size="sm"
                                                        className="gap-1.5"
                                                    >
                                                        <Link
                                                            href={`/listings/${listing.id}`}
                                                        >
                                                            View Listing
                                                            <ExternalLink className="size-3.5" />
                                                        </Link>
                                                    </Button>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </div>
            </main>
        </>
    );
}
