import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { getManilaTodayDateString } from '@/lib/booking-pricing';
import {
    AlertCircle,
    ArrowLeft,
    CalendarDays,
    Camera,
    Check,
    ClipboardList,
    Clock,
    User,
    X,
} from 'lucide-react';

type BookingStatus =
    | 'pending'
    | 'accepted'
    | 'declined'
    | 'cancelled'
    | 'expired'
    | 'ongoing'
    | 'completed'
    | string;

type IncomingBookingListing = {
    id: number;
    title: string;
    brand: string;
    model: string;
    status: 'available' | 'unavailable' | string;
    is_archived: boolean;
    thumbnail?: string | null;
};

type BookingRenter = {
    id: number;
    name: string;
};

type ManualResolutionPayment = {
    id: number;
    amount: string | number;
    currency: string;
};

type IncomingBookingItem = {
    id: number;
    start_date: string;
    end_date: string;
    daily_rate: string | number;
    total_price: string | number;
    status: BookingStatus;
    payment_status?: string;
    payment_deadline_at?: string | null;
    renter_handover_confirmed_at?: string | null;
    owner_handover_confirmed_at?: string | null;
    returned_at?: string | null;
    created_at?: string | null;
    manual_resolution_payments?: ManualResolutionPayment[];
    renter: BookingRenter | null;
    listing: IncomingBookingListing | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedIncomingBookings = {
    data: IncomingBookingItem[];
    total: number;
    current_page: number;
    last_page: number;
    links: PaginationLink[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    bookings: PaginatedIncomingBookings;
    today?: string;
};

const STATUS_STYLES: Record<string, { label: string; className: string }> = {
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
        className: 'border-border bg-muted text-muted-foreground',
    },
    expired: {
        label: 'Expired',
        className: 'border-border bg-muted text-muted-foreground',
    },
    completed: {
        label: 'Completed',
        className:
            'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/50 dark:bg-emerald-950/40 dark:text-emerald-300',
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

function formatRequestDate(isoString?: string | null): string | null {
    if (!isoString) {
        return null;
    }

    const date = new Date(isoString);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    return date.toLocaleDateString('en-US', {
        timeZone: 'Asia/Manila',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

function formatDeadline(isoString?: string | null): string | null {
    if (!isoString) {
        return null;
    }

    const date = new Date(isoString);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    return date.toLocaleString('en-US', {
        timeZone: 'Asia/Manila',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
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

export default function IncomingBookings({ bookings, today }: Props) {
    const todayManila = today ?? getManilaTodayDateString();
    const { errors: pageErrors } = usePage<{ errors?: { booking?: string } }>()
        .props;
    const [processingBooking, setProcessingBooking] = useState<{
        id: number;
        action:
            | 'accept'
            | 'decline'
            | 'owner-cancel'
            | 'owner-handover'
            | 'owner-return';
    } | null>(null);
    const [actionError, setActionError] = useState<{
        bookingId: number;
        message: string;
    } | null>(null);

    function handleAction(
        bookingId: number,
        action:
            | 'accept'
            | 'decline'
            | 'owner-cancel'
            | 'owner-handover'
            | 'owner-return',
    ) {
        if (processingBooking !== null) {
            return;
        }

        setActionError(null);
        setProcessingBooking({ id: bookingId, action });

        router.post(
            `/bookings/${bookingId}/${action}`,
            {},
            {
                preserveScroll: true,
                onError: (errors) => {
                    if (errors.booking) {
                        setActionError({ bookingId, message: errors.booking });
                    }
                },
                onFinish: () => {
                    setProcessingBooking(null);
                },
            },
        );
    }

    return (
        <>
            <Head title="LetMeSee" />

            <main className="mx-auto max-w-6xl px-4 py-8">
                <div className="space-y-8">
                    <h2 className="mb-4 text-lg font-semibold text-foreground">
                        Booking Requests
                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                            ({bookings.total}{' '}
                            {bookings.total === 1 ? 'booking' : 'bookings'})
                        </span>
                    </h2>
                    <Heading title="" />

                    <div>
                        {pageErrors?.booking && !actionError && (
                            <div className="mb-4 flex items-center gap-2 rounded-lg border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                                <AlertCircle className="size-4 shrink-0" />
                                <span>{pageErrors.booking}</span>
                            </div>
                        )}

                        {bookings.data.length === 0 ? (
                            <div className="flex flex-col items-center justify-center rounded-xl border border-dashed px-6 py-16 text-center">
                                <ClipboardList className="mb-4 size-12 text-muted-foreground opacity-30" />

                                <h3 className="text-lg font-semibold text-foreground">
                                    No rental requests yet
                                </h3>

                                <p className="mt-2 max-w-md text-sm text-muted-foreground">
                                    When renters submit booking requests for
                                    your listed equipment, they will appear
                                    here.
                                </p>

                                <Button asChild className="mt-6">
                                    <Link href="/my-listings">
                                        View My Listings
                                    </Link>
                                </Button>
                            </div>
                        ) : (
                            <div className="space-y-4">
                                {bookings.data.map((booking) => {
                                    const listing = booking.listing;
                                    const statusInfo = getStatusDisplay(
                                        booking.status,
                                    );
                                    const requestedOn = formatRequestDate(
                                        booking.created_at,
                                    );
                                    const listingNote = !listing
                                        ? 'Listing no longer exists'
                                        : listing.is_archived
                                          ? 'Listing is archived'
                                          : listing.status !== 'available'
                                            ? 'Listing is currently unavailable'
                                            : null;
                                    const isPending =
                                        booking.status === 'pending';
                                    const isExpiredOrSameDay =
                                        isPending &&
                                        booking.start_date <= todayManila;
                                    const isUnpaid =
                                        !booking.payment_status ||
                                        [
                                            'unpaid',
                                            'pending',
                                            'failed',
                                        ].includes(booking.payment_status);
                                    const isConfirmedPaid = Boolean(
                                        booking.payment_status &&
                                        [
                                            'paid',
                                            'held',
                                            'release_pending',
                                            'released',
                                        ].includes(booking.payment_status),
                                    );
                                    const renterHasConfirmed = Boolean(
                                        booking.renter_handover_confirmed_at,
                                    );
                                    const ownerHasConfirmed = Boolean(
                                        booking.owner_handover_confirmed_at,
                                    );
                                    const showHandoverStatus =
                                        booking.status === 'ongoing' ||
                                        (booking.status === 'accepted' &&
                                            isConfirmedPaid);
                                    const canConfirmHandover =
                                        booking.status === 'accepted' &&
                                        isConfirmedPaid &&
                                        !ownerHasConfirmed;
                                    const canConfirmReturn =
                                        booking.status === 'ongoing' &&
                                        renterHasConfirmed &&
                                        ownerHasConfirmed &&
                                        !booking.returned_at;
                                    const isDeadlinePassed = Boolean(
                                        booking.payment_deadline_at &&
                                        new Date(
                                            booking.payment_deadline_at,
                                        ).getTime() <= Date.now(),
                                    );
                                    const canOwnerCancelUnpaid =
                                        booking.status === 'accepted' &&
                                        isUnpaid &&
                                        isDeadlinePassed;
                                    const isAccepting =
                                        processingBooking?.id === booking.id &&
                                        processingBooking.action === 'accept';
                                    const isDeclining =
                                        processingBooking?.id === booking.id &&
                                        processingBooking.action === 'decline';
                                    const isOwnerCancelling =
                                        processingBooking?.id === booking.id &&
                                        processingBooking.action ===
                                            'owner-cancel';
                                    const isOwnerConfirmingHandover =
                                        processingBooking?.id === booking.id &&
                                        processingBooking.action ===
                                            'owner-handover';
                                    const isOwnerConfirmingReturn =
                                        processingBooking?.id === booking.id &&
                                        processingBooking.action ===
                                            'owner-return';
                                    const isAnyProcessing =
                                        processingBooking !== null;
                                    const cardError =
                                        actionError?.bookingId === booking.id
                                            ? actionError.message
                                            : null;

                                    return (
                                        <div
                                            key={booking.id}
                                            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="flex min-w-0 flex-1 flex-col gap-4 sm:flex-row sm:items-center">
                                                {listing &&
                                                !listing.is_archived ? (
                                                    <Link
                                                        href={`/listings/${listing.id}`}
                                                        target="blank"
                                                        aria-label={`View ${listing.title}`}
                                                        className="group relative aspect-[4/3] w-full shrink-0 overflow-hidden rounded-lg border border-border bg-muted focus:ring-2 focus:ring-primary focus:outline-none sm:h-24 sm:w-32"
                                                    >
                                                        {listing.thumbnail ? (
                                                            <img
                                                                src={`/storage/${listing.thumbnail}`}
                                                                alt={
                                                                    listing.title
                                                                }
                                                                className="size-full object-cover transition-transform duration-200 group-hover:scale-105"
                                                            />
                                                        ) : (
                                                            <div className="flex size-full items-center justify-center transition-colors group-hover:bg-muted/70">
                                                                <Camera className="size-8 text-muted-foreground/40" />
                                                            </div>
                                                        )}
                                                    </Link>
                                                ) : (
                                                    <div className="relative aspect-[4/3] w-full shrink-0 overflow-hidden rounded-lg border border-border bg-muted sm:h-24 sm:w-32">
                                                        {listing?.thumbnail ? (
                                                            <img
                                                                src={`/storage/${listing.thumbnail}`}
                                                                alt={
                                                                    listing.title
                                                                }
                                                                className={`size-full object-cover ${listing.is_archived ? 'grayscale-[35%]' : ''}`}
                                                            />
                                                        ) : (
                                                            <div className="flex size-full items-center justify-center">
                                                                <Camera className="size-8 text-muted-foreground/40" />
                                                            </div>
                                                        )}
                                                    </div>
                                                )}

                                                <div className="min-w-0 flex-1 space-y-2">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <h3 className="truncate text-base font-semibold text-foreground">
                                                            {listing?.title ??
                                                                'Unavailable Listing'}
                                                        </h3>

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
                                                                Renter:{' '}
                                                                <span className="font-medium text-foreground">
                                                                    {booking
                                                                        .renter
                                                                        ?.name ??
                                                                        'Unknown renter'}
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

                                                        {requestedOn && (
                                                            <span className="flex items-center gap-1.5">
                                                                <Clock className="size-3.5 shrink-0" />
                                                                <span>
                                                                    Requested{' '}
                                                                    {
                                                                        requestedOn
                                                                    }
                                                                </span>
                                                            </span>
                                                        )}
                                                    </div>

                                                    {listingNote && (
                                                        <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                            <AlertCircle className="size-3.5 shrink-0" />
                                                            <span>
                                                                {listingNote}
                                                            </span>
                                                        </p>
                                                    )}

                                                    {cardError && (
                                                        <p className="flex items-center gap-1.5 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs font-medium text-destructive">
                                                            <AlertCircle className="size-3.5 shrink-0" />
                                                            <span>
                                                                {cardError}
                                                            </span>
                                                        </p>
                                                    )}

                                                    {isExpiredOrSameDay && (
                                                        <p className="flex items-center gap-1.5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 dark:border-amber-800/50 dark:bg-amber-950/40 dark:text-amber-300">
                                                            <AlertCircle className="size-3.5 shrink-0" />
                                                            <span>
                                                                Accepting this
                                                                booking request
                                                                is disabled as
                                                                its start date
                                                                is today or has
                                                                already passed.
                                                                You may still
                                                                decline this
                                                                request.
                                                            </span>
                                                        </p>
                                                    )}

                                                    {booking.status ===
                                                        'accepted' &&
                                                        isUnpaid &&
                                                        booking.payment_deadline_at && (
                                                            <p className="flex items-center gap-1.5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 dark:border-amber-800/50 dark:bg-amber-950/40 dark:text-amber-300">
                                                                <Clock className="size-3.5 shrink-0" />
                                                                <span>
                                                                    Payment
                                                                    pending ·
                                                                    Due{' '}
                                                                    {formatDeadline(
                                                                        booking.payment_deadline_at,
                                                                    )}{' '}
                                                                    (PHT)
                                                                </span>
                                                            </p>
                                                        )}

                                                    {booking.status ===
                                                        'accepted' &&
                                                        isConfirmedPaid && (
                                                            <p className="flex items-center gap-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-400">
                                                                <Check className="size-3.5 shrink-0" />
                                                                <span>
                                                                    Payment
                                                                    confirmed
                                                                </span>
                                                            </p>
                                                        )}

                                                    {showHandoverStatus && (
                                                        <div className="space-y-1 rounded-md border border-border bg-muted/40 px-3 py-2 text-xs">
                                                            <p className="font-semibold text-foreground">
                                                                Equipment
                                                                handover
                                                            </p>
                                                            <p className="text-muted-foreground">
                                                                Renter:{' '}
                                                                {renterHasConfirmed
                                                                    ? 'Confirmed'
                                                                    : 'Not confirmed'}
                                                                {' · '}
                                                                Owner:{' '}
                                                                {ownerHasConfirmed
                                                                    ? 'Confirmed'
                                                                    : 'Not confirmed'}
                                                            </p>
                                                            <p className="font-medium text-foreground">
                                                                {booking.status ===
                                                                'ongoing'
                                                                    ? 'Both parties confirmed. The rental is ongoing.'
                                                                    : renterHasConfirmed !==
                                                                        ownerHasConfirmed
                                                                      ? ownerHasConfirmed
                                                                          ? 'You confirmed handover. Waiting for the renter.'
                                                                          : 'The renter confirmed handover. Please confirm to start the rental.'
                                                                      : 'Both parties must confirm before the rental can begin.'}
                                                            </p>
                                                        </div>
                                                    )}

                                                    {(booking.status ===
                                                        'ongoing' ||
                                                        booking.status ===
                                                            'completed') && (
                                                        <div className="space-y-1 rounded-md border border-border bg-muted/40 px-3 py-2 text-xs">
                                                            <p className="font-semibold text-foreground">
                                                                Equipment return
                                                            </p>
                                                            <p className="text-muted-foreground">
                                                                {booking.returned_at
                                                                    ? `Returned on ${formatDeadline(booking.returned_at) ?? 'time unavailable'} (PHT)`
                                                                    : 'Not returned yet'}
                                                            </p>
                                                        </div>
                                                    )}

                                                    {booking.status ===
                                                        'expired' && (
                                                        <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                            <AlertCircle className="size-3.5 shrink-0" />
                                                            <span>
                                                                Payment deadline
                                                                passed. Dates
                                                                have been
                                                                released.
                                                            </span>
                                                        </p>
                                                    )}

                                                    {booking.manual_resolution_payments &&
                                                        booking
                                                            .manual_resolution_payments
                                                            .length > 0 && (
                                                            <div
                                                                role="alert"
                                                                className="space-y-1 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-800/50 dark:bg-amber-950/40 dark:text-amber-200"
                                                            >
                                                                <p className="font-semibold">
                                                                    Payment
                                                                    requires
                                                                    manual
                                                                    resolution
                                                                </p>
                                                                <p>
                                                                    A successful
                                                                    payment for
                                                                    booking #
                                                                    {booking.id}{' '}
                                                                    was recorded
                                                                    after the
                                                                    booking was
                                                                    no longer
                                                                    payable. It
                                                                    has not been
                                                                    reactivated
                                                                    and requires
                                                                    manual
                                                                    resolution.
                                                                </p>
                                                                <p>
                                                                    Payment
                                                                    record(s):{' '}
                                                                    {booking.manual_resolution_payments
                                                                        .map(
                                                                            (
                                                                                payment,
                                                                            ) =>
                                                                                `#${payment.id} (${payment.currency} ${formatPrice(payment.amount)})`,
                                                                        )
                                                                        .join(
                                                                            ', ',
                                                                        )}
                                                                </p>
                                                            </div>
                                                        )}
                                                </div>
                                            </div>

                                            <div className="flex shrink-0 flex-col gap-3 border-t border-border pt-3 sm:items-end sm:border-t-0 sm:pt-0">
                                                <div className="flex items-baseline justify-between gap-2 sm:block sm:space-y-0.5 sm:text-right">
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

                                                {canConfirmHandover && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={
                                                            isAnyProcessing
                                                        }
                                                        onClick={() =>
                                                            handleAction(
                                                                booking.id,
                                                                'owner-handover',
                                                            )
                                                        }
                                                        className="gap-1.5"
                                                    >
                                                        {isOwnerConfirmingHandover ? (
                                                            <>
                                                                <Spinner className="size-3.5" />
                                                                <span>
                                                                    Confirming…
                                                                </span>
                                                            </>
                                                        ) : (
                                                            <span>
                                                                Confirm
                                                                Equipment
                                                                Handover
                                                            </span>
                                                        )}
                                                    </Button>
                                                )}

                                                {canConfirmReturn && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={
                                                            isAnyProcessing
                                                        }
                                                        onClick={() =>
                                                            handleAction(
                                                                booking.id,
                                                                'owner-return',
                                                            )
                                                        }
                                                        className="gap-1.5"
                                                    >
                                                        {isOwnerConfirmingReturn ? (
                                                            <>
                                                                <Spinner className="size-3.5" />
                                                                <span>
                                                                    Confirming…
                                                                </span>
                                                            </>
                                                        ) : (
                                                            <span>
                                                                Confirm
                                                                Equipment Return
                                                            </span>
                                                        )}
                                                    </Button>
                                                )}

                                                {canOwnerCancelUnpaid && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={
                                                            isAnyProcessing
                                                        }
                                                        onClick={() =>
                                                            handleAction(
                                                                booking.id,
                                                                'owner-cancel',
                                                            )
                                                        }
                                                        className="gap-1.5 text-destructive hover:cursor-pointer hover:bg-destructive/10 hover:text-destructive"
                                                    >
                                                        {isOwnerCancelling ? (
                                                            <>
                                                                <Spinner className="size-3.5" />
                                                                <span>
                                                                    Cancelling…
                                                                </span>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <X className="size-3.5" />
                                                                <span>
                                                                    Cancel
                                                                    Unpaid
                                                                </span>
                                                            </>
                                                        )}
                                                    </Button>
                                                )}

                                                {isPending && (
                                                    <div className="flex items-center gap-2">
                                                        {!isExpiredOrSameDay && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                disabled={
                                                                    isAnyProcessing
                                                                }
                                                                onClick={() =>
                                                                    handleAction(
                                                                        booking.id,
                                                                        'accept',
                                                                    )
                                                                }
                                                                className="flex-1 gap-1.5 bg-emerald-600 text-white hover:cursor-pointer hover:bg-emerald-700 sm:flex-initial"
                                                            >
                                                                {isAccepting ? (
                                                                    <>
                                                                        <Spinner className="size-3.5" />
                                                                        <span>
                                                                            Accept
                                                                        </span>
                                                                    </>
                                                                ) : (
                                                                    <>
                                                                        <Check className="size-3.5" />
                                                                        <span>
                                                                            Accept
                                                                        </span>
                                                                    </>
                                                                )}
                                                            </Button>
                                                        )}

                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            disabled={
                                                                isAnyProcessing
                                                            }
                                                            onClick={() =>
                                                                handleAction(
                                                                    booking.id,
                                                                    'decline',
                                                                )
                                                            }
                                                            className="flex-1 gap-1.5 text-destructive hover:cursor-pointer hover:bg-destructive/10 hover:text-destructive sm:flex-initial"
                                                        >
                                                            {isDeclining ? (
                                                                <>
                                                                    <Spinner className="size-3.5" />
                                                                    <span>
                                                                        Decline
                                                                    </span>
                                                                </>
                                                            ) : (
                                                                <>
                                                                    <X className="size-3.5" />
                                                                    <span>
                                                                        Decline
                                                                    </span>
                                                                </>
                                                            )}
                                                        </Button>
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}

                        {bookings.last_page > 1 && (
                            <nav
                                className="mt-8 flex justify-center"
                                aria-label="Pagination"
                            >
                                <div className="flex items-center gap-1">
                                    {bookings.prev_page_url ? (
                                        <Link
                                            href={bookings.prev_page_url}
                                            className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-foreground transition-colors hover:bg-muted"
                                        >
                                            Previous
                                        </Link>
                                    ) : (
                                        <span className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-muted-foreground opacity-50">
                                            Previous
                                        </span>
                                    )}

                                    {bookings.links
                                        .slice(1, -1)
                                        .map((link, index) =>
                                            link.url ? (
                                                <Link
                                                    key={`${link.label}-${index}`}
                                                    href={link.url}
                                                    aria-current={
                                                        link.active
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                    className={`inline-flex size-9 items-center justify-center rounded-md border text-sm transition-colors ${
                                                        link.active
                                                            ? 'border-primary bg-primary text-primary-foreground'
                                                            : 'border-border text-foreground hover:bg-muted'
                                                    }`}
                                                >
                                                    {link.label}
                                                </Link>
                                            ) : (
                                                <span
                                                    key={`${link.label}-${index}`}
                                                    className="inline-flex size-9 items-center justify-center text-sm text-muted-foreground"
                                                >
                                                    {link.label}
                                                </span>
                                            ),
                                        )}

                                    {bookings.next_page_url ? (
                                        <Link
                                            href={bookings.next_page_url}
                                            className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-foreground transition-colors hover:bg-muted"
                                        >
                                            Next
                                        </Link>
                                    ) : (
                                        <span className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-muted-foreground opacity-50">
                                            Next
                                        </span>
                                    )}
                                </div>
                            </nav>
                        )}
                    </div>
                </div>
            </main>
        </>
    );
}
