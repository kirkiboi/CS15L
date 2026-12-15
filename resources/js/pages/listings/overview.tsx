import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowLeft,
    Archive,
    CalendarDays,
    Camera,
    Check,
    ChevronLeft,
    ChevronRight,
    ExternalLink,
    Expand,
    Eye,
    Heart,
    MapPin,
    MessageCircle,
    Pencil,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';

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
    const [selectedImageIndex, setSelectedImageIndex] = useState(0);
    const [isLightboxOpen, setIsLightboxOpen] = useState(false);
    const hasImages = listing.images.length > 0;
    const hasMultipleImages = listing.images.length > 1;
    const currentImage = hasImages
        ? (listing.images[selectedImageIndex] ?? listing.images[0])
        : null;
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

    function showPrevImage() {
        if (!hasMultipleImages) return;
        setSelectedImageIndex((previous) =>
            previous === 0 ? listing.images.length - 1 : previous - 1,
        );
    }

    function showNextImage() {
        if (!hasMultipleImages) return;
        setSelectedImageIndex((previous) =>
            previous === listing.images.length - 1 ? 0 : previous + 1,
        );
    }

    return (
        <>
            <Head title={`${listing.title} Overview`} />

            <main className="mx-auto max-w-6xl space-y-8 px-4 py-10">
                <div>
                    <div className="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div className="space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                {isArchived && (
                                    <Badge
                                        variant="secondary"
                                        className="gap-1"
                                    >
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
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                >
                    {metrics.map(({ label, value, icon: Icon }) => (
                        <div
                            key={label}
                            className="rounded-xl border border-border bg-card p-5"
                        >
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
                    <div className="min-w-0 space-y-8 lg:col-span-7">
                        <div className="space-y-3">
                            <div className="group relative aspect-[4/3] w-full overflow-hidden rounded-xl border border-border bg-muted sm:aspect-[16/10]">
                                {currentImage ? (
                                    <button
                                        type="button"
                                        onClick={() => setIsLightboxOpen(true)}
                                        className="relative h-full w-full cursor-zoom-in focus:outline-none"
                                        aria-label="Open full-screen photo viewer"
                                    >
                                        <img
                                            src={`/storage/${currentImage.image_path}`}
                                            alt={listing.title}
                                            className="absolute inset-0 h-full w-full object-contain"
                                        />
                                        <span className="pointer-events-none absolute right-3 bottom-3 flex items-center gap-1.5 rounded-full bg-background/85 px-3 py-1.5 text-xs font-medium text-foreground shadow-sm backdrop-blur transition-opacity group-hover:opacity-100 sm:opacity-90">
                                            <Expand className="size-3.5" />
                                            <span>View Full Size</span>
                                        </span>
                                    </button>
                                ) : (
                                    <div className="flex h-full flex-col items-center justify-center gap-2 text-muted-foreground">
                                        <Camera className="size-16 opacity-40" />
                                        <p className="text-sm">
                                            No photos uploaded for this listing
                                        </p>
                                    </div>
                                )}
                            </div>

                            {hasMultipleImages && (
                                <div className="flex gap-2 overflow-x-auto pb-1">
                                    {listing.images.map((image, index) => (
                                        <button
                                            key={image.id}
                                            type="button"
                                            onClick={() =>
                                                setSelectedImageIndex(index)
                                            }
                                            className={`relative size-20 shrink-0 overflow-hidden rounded-lg border-2 transition-all hover:opacity-90 ${selectedImageIndex === index ? 'border-primary ring-2 ring-primary/20' : 'border-border'}`}
                                        >
                                            <img
                                                src={`/storage/${image.image_path}`}
                                                alt={`${listing.title} thumbnail ${index + 1}`}
                                                className="h-full w-full object-cover"
                                            />
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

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
            <Dialog open={isLightboxOpen} onOpenChange={setIsLightboxOpen}>
                <DialogContent className="max-w-5xl border-border bg-background/95 p-2 backdrop-blur sm:p-4">
                    <DialogTitle className="sr-only">
                        {listing.title} — Photo {selectedImageIndex + 1} of{' '}
                        {listing.images.length}
                    </DialogTitle>

                    {currentImage && (
                        <div className="relative flex h-[75vh] w-full items-center justify-center overflow-hidden rounded-lg bg-muted/40">
                            <img
                                src={`/storage/${currentImage.image_path}`}
                                alt={`${listing.title} photo ${selectedImageIndex + 1}`}
                                className="max-h-full max-w-full object-contain"
                            />

                            {hasMultipleImages && (
                                <>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="icon"
                                        onClick={showPrevImage}
                                        aria-label="Previous photo"
                                        className="absolute left-3 rounded-full shadow-md"
                                    >
                                        <ChevronLeft className="size-5" />
                                    </Button>

                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="icon"
                                        onClick={showNextImage}
                                        aria-label="Next photo"
                                        className="absolute right-3 rounded-full shadow-md"
                                    >
                                        <ChevronRight className="size-5" />
                                    </Button>

                                    <div className="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full bg-background/85 px-3 py-1 text-xs font-medium text-foreground shadow-sm backdrop-blur">
                                        {selectedImageIndex + 1} /{' '}
                                        {listing.images.length}
                                    </div>
                                </>
                            )}
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
