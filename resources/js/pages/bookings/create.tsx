import { Head, Link, useForm } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    calculateEstimatedTotal,
    formatPeso,
    getManilaTodayDateString,
} from '@/lib/booking-pricing';
import {
    ArrowLeft,
    CalendarDays,
    Camera,
    MapPin,
    Tag,
    User,
} from 'lucide-react';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useState } from 'react';

type ListingOwner = {
    id: number;
    name: string;
};

type AcceptedBooking = {
    start_date: string;
    end_date: string;
};

type RentalListing = {
    id: number;
    title: string;
    brand: string;
    model: string;
    category: string;
    pickup_location?: string | null;
    price_per_day: string | number;
    status: 'available' | 'unavailable' | string;
    thumbnail?: string | null;
    owner: ListingOwner | null;
};

type Props = {
    listing: RentalListing;
    acceptedBookings: AcceptedBooking[];
    today?: string;
};

type BookingFormData = {
    start_date: string;
    end_date: string;
};

function parseDateString(dateString: string): Date {
    const [year, month, day] = dateString.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function formatDateString(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function formatDisplayDate(dateString: string): string {
    return new Intl.DateTimeFormat('en-PH', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(parseDateString(dateString));
}

export default function BookingCreate({
    listing,
    acceptedBookings,
    today,
}: Props) {
    const minDate = today ?? getManilaTodayDateString();
    const { data, setData, post, processing, errors } =
        useForm<BookingFormData>({ start_date: '', end_date: '' });
    const [startCalendarOpen, setStartCalendarOpen] = useState(false);
    const [endCalendarOpen, setEndCalendarOpen] = useState(false);

    const isStartDateDisabled = (date: Date) => {
        const dateString = formatDateString(date);

        return (
            dateString <= minDate ||
            acceptedBookings.some(
                (booking) =>
                    dateString >= booking.start_date &&
                    dateString <= booking.end_date,
            )
        );
    };

    const isEndDateDisabled = (date: Date) => {
        const dateString = formatDateString(date);

        if (dateString <= minDate) return true;
        if (!data.start_date) return true;
        if (dateString < data.start_date) return true;

        return acceptedBookings.some(
            (booking) =>
                booking.start_date <= dateString &&
                booking.end_date >= data.start_date,
        );
    };

    function handleStartDateSelect(date: Date | undefined) {
        const nextStartDate = date ? formatDateString(date) : '';

        setData({
            ...data,
            start_date: nextStartDate,
            end_date:
                data.end_date &&
                nextStartDate &&
                data.end_date >= nextStartDate &&
                !acceptedBookings.some(
                    (booking) =>
                        booking.start_date <= data.end_date &&
                        booking.end_date >= nextStartDate,
                )
                    ? data.end_date
                    : '',
        });

        setStartCalendarOpen(false);
    }

    function handleEndDateSelect(date: Date | undefined) {
        setData('end_date', date ? formatDateString(date) : '');
        setEndCalendarOpen(false);
    }
    const isAvailable = listing.status === 'available';
    const isPastStartDate =
        Boolean(data.start_date) && data.start_date < minDate;
    const isEndBeforeStart =
        Boolean(data.start_date) &&
        Boolean(data.end_date) &&
        data.end_date < data.start_date;
    const estimate =
        !isPastStartDate && !isEndBeforeStart
            ? calculateEstimatedTotal(
                  listing.price_per_day,
                  data.start_date,
                  data.end_date,
              )
            : null;

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        if (!isAvailable || processing) return;

        post(`/listings/${listing.id}/bookings`);
    }

    return (
        <>
            <Head title={`Request to Rent ${listing.title} - LetMeSee`} />

            <main className="mx-auto max-w-4xl px-4 py-8">
                <div className="mb-6">
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="gap-2"
                    >
                        <Link href={`/listings/${listing.id}`}>
                            <ArrowLeft className="size-4" />
                            Back to Listing
                        </Link>
                    </Button>
                </div>

                <div className="space-y-8">
                    <Heading
                        title="Request to Rent"
                        description="Choose your rental dates and review the estimated cost before sending your request to the owner."
                    />

                    {!isAvailable ? (
                        <div className="flex flex-col items-center justify-center rounded-xl border border-dashed px-6 py-14 text-center">
                            <Camera className="mb-4 size-12 text-muted-foreground opacity-30" />
                            <h2 className="text-lg font-semibold text-foreground">
                                Listing is currently unavailable
                            </h2>
                            <p className="mt-2 max-w-md text-sm text-muted-foreground">
                                This equipment is not accepting rental requests
                                right now.
                            </p>
                            <Button asChild className="mt-6" variant="outline">
                                <Link href={`/listings/${listing.id}`}>
                                    Return to Listing
                                </Link>
                            </Button>
                        </div>
                    ) : (
                        <div className="grid gap-6 lg:grid-cols-12">
                            <div className="space-y-4 lg:col-span-5">
                                <div className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                                    <div className="relative aspect-[4/3] w-full overflow-hidden bg-muted">
                                        {listing.thumbnail ? (
                                            <img
                                                src={`/storage/${listing.thumbnail}`}
                                                alt={listing.title}
                                                className="size-full object-cover"
                                            />
                                        ) : (
                                            <div className="flex size-full flex-col items-center justify-center gap-2 text-muted-foreground">
                                                <Camera className="size-12 opacity-40" />
                                                <span className="text-xs">
                                                    No photo available
                                                </span>
                                            </div>
                                        )}
                                    </div>

                                    <div className="space-y-3 p-5">
                                        <Badge
                                            variant="outline"
                                            className="gap-1 font-medium"
                                        >
                                            <Tag className="size-3" />
                                            {listing.category}
                                        </Badge>

                                        <div>
                                            <h2 className="text-lg font-bold text-foreground">
                                                {listing.title}
                                            </h2>
                                            <p className="text-sm text-muted-foreground">
                                                {listing.brand} {listing.model}
                                            </p>
                                        </div>

                                        <div className="space-y-2 border-t border-border pt-3 text-sm text-muted-foreground">
                                            <p className="flex items-center gap-2">
                                                <User className="size-4 shrink-0" />
                                                <span>
                                                    Owner:{' '}
                                                    <span className="font-medium text-foreground">
                                                        {listing.owner?.name ??
                                                            'Community Member'}
                                                    </span>
                                                </span>
                                            </p>

                                            {listing.pickup_location && (
                                                <p className="flex items-center gap-2">
                                                    <MapPin className="size-4 shrink-0" />
                                                    <span>
                                                        {
                                                            listing.pickup_location
                                                        }
                                                    </span>
                                                </p>
                                            )}
                                        </div>

                                        <div className="rounded-lg bg-muted/60 p-3.5">
                                            <span className="text-xs font-medium tracking-wider text-muted-foreground uppercase">
                                                Daily Rental Rate
                                            </span>
                                            <p className="mt-1 text-2xl font-extrabold text-foreground">
                                                {formatPeso(
                                                    listing.price_per_day,
                                                )}
                                                <span className="text-sm font-normal text-muted-foreground">
                                                    {' '}
                                                    / day
                                                </span>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div className="lg:col-span-7">
                                <form
                                    onSubmit={handleSubmit}
                                    className="space-y-6 rounded-xl border border-border bg-card p-6 shadow-xs"
                                >
                                    <div className="flex items-center gap-2 border-b border-border pb-4">
                                        <CalendarDays className="size-5 text-primary" />
                                        <div>
                                            <h2 className="text-base font-semibold text-foreground">
                                                Rental Dates
                                            </h2>
                                            <p className="text-xs text-muted-foreground">
                                                Both start and end dates are
                                                counted inclusively.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="start_date">
                                                Start Date
                                            </Label>
                                            <Popover
                                                open={startCalendarOpen}
                                                onOpenChange={
                                                    setStartCalendarOpen
                                                }
                                            >
                                                <PopoverTrigger asChild>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        className="w-full justify-start text-left font-normal"
                                                    >
                                                        <CalendarDays className="mr-2 size-4" />
                                                        {data.start_date
                                                            ? formatDisplayDate(
                                                                  data.start_date,
                                                              )
                                                            : 'Select start date'}
                                                    </Button>
                                                </PopoverTrigger>

                                                <PopoverContent
                                                    align="start"
                                                    className="w-auto p-0"
                                                >
                                                    <Calendar
                                                        selected={
                                                            data.start_date
                                                                ? parseDateString(
                                                                      data.start_date,
                                                                  )
                                                                : undefined
                                                        }
                                                        onSelect={
                                                            handleStartDateSelect
                                                        }
                                                        disabled={
                                                            isStartDateDisabled
                                                        }
                                                        defaultMonth={parseDateString(
                                                            minDate,
                                                        )}
                                                    />
                                                </PopoverContent>
                                            </Popover>
                                            <InputError
                                                message={errors.start_date}
                                            />
                                            {!errors.start_date &&
                                                isPastStartDate && (
                                                    <p className="text-sm text-destructive">
                                                        The start date cannot be
                                                        in the past.
                                                    </p>
                                                )}
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="end_date">
                                                End Date
                                            </Label>
                                            <Popover
                                                open={endCalendarOpen}
                                                onOpenChange={
                                                    setEndCalendarOpen
                                                }
                                            >
                                                <PopoverTrigger asChild>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        className="w-full justify-start text-left font-normal"
                                                        disabled={
                                                            !data.start_date
                                                        }
                                                    >
                                                        <CalendarDays className="mr-2 size-4" />
                                                        {data.end_date
                                                            ? formatDisplayDate(
                                                                  data.end_date,
                                                              )
                                                            : 'Select end date'}
                                                    </Button>
                                                </PopoverTrigger>

                                                <PopoverContent
                                                    align="start"
                                                    className="w-auto p-0"
                                                >
                                                    <Calendar
                                                        selected={
                                                            data.end_date
                                                                ? parseDateString(
                                                                      data.end_date,
                                                                  )
                                                                : undefined
                                                        }
                                                        onSelect={
                                                            handleEndDateSelect
                                                        }
                                                        disabled={
                                                            isEndDateDisabled
                                                        }
                                                        defaultMonth={
                                                            data.start_date
                                                                ? parseDateString(
                                                                      data.start_date,
                                                                  )
                                                                : parseDateString(
                                                                      minDate,
                                                                  )
                                                        }
                                                    />
                                                </PopoverContent>
                                            </Popover>
                                            <InputError
                                                message={errors.end_date}
                                            />
                                            {!errors.end_date &&
                                                isEndBeforeStart && (
                                                    <p className="text-sm text-destructive">
                                                        The end date must be on
                                                        or after the start date.
                                                    </p>
                                                )}
                                        </div>
                                    </div>

                                    <div className="rounded-xl border border-border bg-muted/40 p-4">
                                        <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                            Price Summary
                                        </p>

                                        {estimate ? (
                                            <div className="mt-3 space-y-2">
                                                <div className="flex items-center justify-between text-sm text-muted-foreground">
                                                    <span>
                                                        {formatPeso(
                                                            listing.price_per_day,
                                                        )}{' '}
                                                        × {estimate.days}{' '}
                                                        {estimate.days === 1
                                                            ? 'rental day'
                                                            : 'rental days'}
                                                    </span>
                                                    <span className="font-medium text-foreground">
                                                        {formatPeso(
                                                            estimate.total,
                                                        )}
                                                    </span>
                                                </div>

                                                <div className="flex items-baseline justify-between border-t border-border pt-3">
                                                    <span className="text-sm font-semibold text-foreground">
                                                        Total
                                                    </span>
                                                    <span className="text-2xl font-extrabold text-foreground">
                                                        {formatPeso(
                                                            estimate.total,
                                                        )}
                                                    </span>
                                                </div>
                                            </div>
                                        ) : (
                                            <p className="mt-2 text-sm text-muted-foreground">
                                                {isPastStartDate ||
                                                isEndBeforeStart
                                                    ? 'Adjust your selected dates to view the rental total.'
                                                    : 'Select a start and end date to see the total rental price.'}
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                                        <Button
                                            asChild
                                            variant="outline"
                                            className={
                                                processing
                                                    ? 'pointer-events-none opacity-50'
                                                    : ''
                                            }
                                        >
                                            <Link
                                                href={`/listings/${listing.id}`}
                                            >
                                                Cancel
                                            </Link>
                                        </Button>

                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            className="gap-2 hover:cursor-pointer"
                                        >
                                            {processing ? (
                                                <>
                                                    <Spinner className="size-4" />
                                                    <span>
                                                        Submit Rental Request
                                                    </span>
                                                </>
                                            ) : (
                                                <span>
                                                    Submit Rental Request
                                                </span>
                                            )}
                                        </Button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    )}
                </div>
            </main>
        </>
    );
}
