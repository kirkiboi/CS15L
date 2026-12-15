import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    Archive,
    CalendarDays,
    Camera,
    Check,
    ExternalLink,
    Eye,
    Heart,
    MapPin,
    MessageCircle,
    Pencil,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type ListingImage = {
    id: number;
    image_path: string;
};

type Listing = {
    id: number;
    title: string;
    brand: string;
    model: string;
    category: string;
    pickup_location: string;
    description: string;
    condition: string;
    price_per_day: string | number;
    status: 'available' | 'unavailable';
    archived_at: string | null;
    images: ListingImage[];
};

type Analytics = {
    views: number;
    favorites: number;
    conversations: number;
    bookings: number;
    acceptedBookings: number;
    completedBookings: number;
};

type Props = {
    listing: Listing;
    analytics: Analytics;
};

export default function ListingOverview({ listing, analytics }: Props) {
    const isArchived = listing.archived_at !== null;
    const metrics = [
        { label: 'Total listing views', value: analytics.views, icon: Eye },
        { label: 'Favorites', value: analytics.favorites, icon: Heart },
        {
            label: 'Conversations',
            value: analytics.conversations,
            icon: MessageCircle,
        },
        {
            label: 'Total rental requests',
            value: analytics.bookings,
            icon: CalendarDays,
        },
        {
            label: 'Accepted rentals',
            value: analytics.acceptedBookings,
            icon: Check,
        },
        {
            label: 'Completed rentals',
            value: analytics.completedBookings,
            icon: Check,
        },
    ];

    return (
        <>
            <Head title={`${listing.title} Overview`} />

            <main className="mx-auto max-w-6xl space-y-8 px-4 py-10">
                <div>
                    <div className="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div className="space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                {isArchived && (
                                    <Badge variant="secondary" className="gap-1">
                                        <Archive className="size-3" />
                                        Archived
                                    </Badge>
                                )}
                            </div>
                            <div>
                                <h1 className="text-3xl font-bold tracking-tight text-foreground">
                                    {listing.title}
                                </h1>
                                <p className="mt-1 text-muted-foreground">
                                    {listing.brand} {listing.model}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <section
                    aria-label="Listing analytics"
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {metrics.map(({ label, value, icon: Icon }) => (
                        <div
                            key={label}
                            className="rounded-xl border border-border bg-card p-5">
                            <div className="flex items-center gap-2 text-sm text-muted-foreground">
                                <Icon className="size-4" />
                                {label}
                            </div>
                            <p className="mt-3 text-2xl font-bold text-foreground">
                                {value.toLocaleString()}
                            </p>
                        </div>
                    ))}
                </section>

                <div className="grid gap-8 lg:grid-cols-12">
                    <div className="min-w-0 space-y-6 lg:col-span-7">
                        <section className="rounded-xl border border-border bg-card p-6">
                            <h2 className="mb-4 text-lg font-semibold">
                                Listing photos
                            </h2>
                            {listing.images.length > 0 ? (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {listing.images.map((image, index) => (
                                        <img
                                            key={image.id}
                                            src={`/storage/${image.image_path}`}
                                            alt={`${listing.title} photo ${index + 1}`}
                                            className={`w-full rounded-lg border border-border object-cover ${
                                                index === 0
                                                    ? 'aspect-[16/10] sm:col-span-2'
                                                    : 'aspect-[4/3]'
                                            }`}
                                        />
                                    ))}
                                </div>
                            ) : (
                                <div className="flex aspect-[4/3] flex-col items-center justify-center gap-2 rounded-lg bg-muted text-muted-foreground">
                                    <Camera className="size-12 opacity-40" />
                                    <p className="text-sm">
                                        No photos uploaded for this listing
                                    </p>
                                </div>
                            )}
                        </section>

                        <section className="rounded-xl border border-border bg-card p-6">
                            <h2 className="mb-3 text-lg font-semibold">
                                Description
                            </h2>
                            <p className="text-sm leading-relaxed whitespace-pre-line text-muted-foreground sm:text-base">
                                {listing.description}
                            </p>
                        </section>
                    </div>

                    <div className="space-y-6 lg:col-span-5">
                        <section className="rounded-xl border border-border bg-card p-6">
                            <span className="text-xs font-medium tracking-wider text-muted-foreground uppercase">
                                Daily rental rate
                            </span>
                            <div className="mt-1 flex items-baseline gap-1">
                                <span className="text-3xl font-extrabold text-foreground">
                                    ₱
                                    {Number(
                                        listing.price_per_day,
                                    ).toLocaleString('en-PH')}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    / day
                                </span>
                            </div>
                        </section>

                        <section className="rounded-xl border border-border bg-card p-6">
                            <h2 className="mb-4 text-base font-semibold">
                                Equipment details
                            </h2>
                            <dl className="grid grid-cols-2 gap-4 text-sm">
                                <div>
                                    <dt className="text-xs font-medium text-muted-foreground uppercase">
                                        Category
                                    </dt>
                                    <dd className="mt-1 font-medium">
                                        {listing.category}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs font-medium text-muted-foreground uppercase">
                                        Condition
                                    </dt>
                                    <dd className="mt-1 font-medium capitalize">
                                        {listing.condition}
                                    </dd>
                                </div>
                                <div className="col-span-2">
                                    <dt className="text-xs font-medium text-muted-foreground uppercase">
                                        Pickup location
                                    </dt>
                                    <dd className="mt-1 flex items-center gap-1 font-medium">
                                        <MapPin className="size-3.5 text-muted-foreground" />
                                        {listing.pickup_location}
                                    </dd>
                                </div>
                            </dl>
                        </section>
                    </div>
                </div>
            </main>
        </>
    );
}
