import { Head, Link, usePage, router } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import {
    Camera,
    User,
    MapPin,
    Heart,
    MessageCircle,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Expand,
} from 'lucide-react';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
type ListingImage = {
    id: number;
    listing_id: number;
    image_path: string;
};

type Owner = {
    id: number;
    name: string;
};

type Listing = {
    id: number;
    user_id: number;
    title: string;
    brand: string;
    model: string;
    category: string;
    pickup_location: string;
    description: string;
    condition: string;
    price_per_day: string | number;
    status: 'available' | 'unavailable';
    archived_at?: string | null;
    images: ListingImage[];
    user: Owner;
};

type Props = {
    listing: Listing;
    isFavorited?: boolean;
    isOwner?: boolean;
    canRequestRent?: boolean;
};

export default function ListingShow({
    listing,
    isFavorited = false,
    isOwner = false,
    canRequestRent = false,
}: Props) {
    const { auth } = usePage<{
        auth: { user: { id: number; name: string } | null };
    }>().props;
    const [selectedImageIndex, setSelectedImageIndex] = useState(0);
    const [isLightboxOpen, setIsLightboxOpen] = useState(false);
    const hasImages = Boolean(listing.images && listing.images.length > 0);
    const hasMultipleImages = Boolean(
        listing.images && listing.images.length > 1,
    );
    const currentImage = hasImages
        ? (listing.images[selectedImageIndex] ?? listing.images[0])
        : null;

    function showPrevImage() {
        if (!hasMultipleImages) return;
        setSelectedImageIndex((prev) =>
            prev === 0 ? listing.images.length - 1 : prev - 1,
        );
    }

    function showNextImage() {
        if (!hasMultipleImages) return;
        setSelectedImageIndex((prev) =>
            prev === listing.images.length - 1 ? 0 : prev + 1,
        );
    }

    const [favorited, setFavorited] = useState(isFavorited);
    const [isToggling, setIsToggling] = useState(false);
    const [isStartingConversation, setIsStartingConversation] = useState(false);
    const [isRequestingRent, setIsRequestingRent] = useState(false);

    function handleRequestToRent() {
        if (!canRequestRent || isRequestingRent) return;

        setIsRequestingRent(true);
        router.visit(`/listings/${listing.id}/bookings/create`, {
            onFinish: () => setIsRequestingRent(false),
        });
    }
    useEffect(() => {
        setFavorited(isFavorited);
    }, [isFavorited]);

    function handleStartConversation() {
        if (!auth.user || isOwner || isStartingConversation) return;

        setIsStartingConversation(true);
        router.post(
            `/listings/${listing.id}/messages`,
            {},
            {
                onFinish: () => setIsStartingConversation(false),
            },
        );
    }

    function handleToggleFavorite() {
        if (!auth.user || isOwner || isToggling) return;

        setIsToggling(true);
        if (favorited) {
            router.delete(`/listings/${listing.id}/favorite`, {
                preserveScroll: true,
                onSuccess: () => setFavorited(false),
                onFinish: () => setIsToggling(false),
            });
        } else {
            router.post(
                `/listings/${listing.id}/favorite`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => setFavorited(true),
                    onFinish: () => setIsToggling(false),
                },
            );
        }
    }
    const formattedPrice = Number(listing.price_per_day).toLocaleString(
        'en-PH',
    );
    const isAvailable = listing.status === 'available';

    return (
        <>
            <Head title={`${listing.title}`} />

            <main className="mx-auto max-w-6xl px-4 py-8">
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

                            {listing.images && listing.images.length > 1 && (
                                <div className="flex gap-2 overflow-x-auto pb-1">
                                    {listing.images.map((img, index) => (
                                        <button
                                            key={img.id}
                                            type="button"
                                            onClick={() =>
                                                setSelectedImageIndex(index)
                                            }
                                            className={`relative size-20 shrink-0 overflow-hidden rounded-lg border-2 transition-all hover:opacity-90 ${selectedImageIndex === index ? 'border-primary ring-2 ring-primary/20' : 'border-border'}`}
                                        >
                                            <img
                                                src={`/storage/${img.image_path}`}
                                                alt={`${listing.title} thumbnail ${index + 1}`}
                                                className="h-full w-full object-cover"
                                            />
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="space-y-3 rounded-xl border border-border bg-card p-6">
                            <h2 className="text-lg font-semibold text-foreground">
                                Description
                            </h2>
                            <p className="text-sm leading-relaxed whitespace-pre-line text-muted-foreground sm:text-base">
                                {listing.description}
                            </p>
                        </div>
                    </div>

                    <div className="space-y-6 lg:col-span-5">
                        <div className="space-y-3 rounded-xl border border-border bg-card p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge
                                        variant={
                                            isAvailable
                                                ? 'default'
                                                : 'secondary'
                                        }
                                        className={
                                            isAvailable
                                                ? 'bg-emerald-600 text-white hover:bg-emerald-600'
                                                : ''
                                        }
                                    >
                                        {isAvailable
                                            ? 'Available for Rent'
                                            : 'Unavailable'}
                                    </Badge>
                                </div>

                                {isOwner ? (
                                    <span className="rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">
                                        Your Listing
                                    </span>
                                ) : !auth.user ? (
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="gap-1.5 hover:cursor-pointer"
                                    >
                                        <Link href="/login">
                                            <Heart className="size-4" />
                                            <span>Save to Favorites</span>
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={isToggling}
                                        onClick={handleToggleFavorite}
                                        className={`gap-1.5 hover:cursor-pointer ${favorited ? 'border-red-200 bg-red-50/60 text-red-600 hover:bg-red-50 hover:text-red-700 dark:border-red-900/40 dark:bg-red-950/20 dark:text-red-400' : 'text-foreground hover:text-red-600'}`}
                                    >
                                        <Heart
                                            className={`size-4 ${favorited ? 'fill-red-500 text-red-500' : ''}`}
                                        />
                                        <span>
                                            {favorited
                                                ? 'Favorite'
                                                : 'Save to Favorites'}
                                        </span>
                                    </Button>
                                )}
                            </div>

                            <div>
                                <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                                    {listing.title}
                                </h1>
                            </div>

                            <div className="mt-4 rounded-lg bg-muted/60 p-4">
                                <span className="text-xs font-medium tracking-wider text-muted-foreground uppercase">
                                    Daily Rental Rate
                                </span>
                                <div className="mt-1 flex items-baseline gap-1">
                                    <span className="text-3xl font-extrabold text-foreground">
                                        ₱{formattedPrice}
                                    </span>
                                    <span className="text-sm font-normal text-muted-foreground">
                                        / day
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div className="space-y-4 rounded-xl border border-border bg-card p-6">
                            <h2 className="text-base font-semibold text-foreground">
                                Equipment Details
                            </h2>

                            <dl className="grid grid-cols-2 gap-4 text-sm">
                                <div>
                                    <dt className="text-xs font-medium text-muted-foreground uppercase">
                                        Category
                                    </dt>
                                    <dd className="mt-1 font-medium text-foreground">
                                        {listing.category}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs font-medium text-muted-foreground uppercase">
                                        Brand
                                    </dt>
                                    <dd className="mt-1 font-medium text-foreground">
                                        {listing.brand}
                                    </dd>
                                </div>

                                <div>
                                    <dt className="text-xs font-medium text-muted-foreground uppercase">
                                        Model
                                    </dt>
                                    <dd className="mt-1 font-medium text-foreground">
                                        {listing.model}
                                    </dd>
                                </div>

                                <div>
                                    <dt className="text-xs font-medium text-muted-foreground uppercase">
                                        Condition
                                    </dt>
                                    <dd className="mt-1 flex items-center gap-1 font-medium text-foreground capitalize">
                                        {listing.condition}
                                    </dd>
                                </div>

                                {listing.pickup_location && (
                                    <div className="col-span-2">
                                        <dt className="text-xs font-medium text-muted-foreground uppercase">
                                            Pick-Up Location
                                        </dt>
                                        <dd className="mt-1 flex items-center gap-1 font-medium text-foreground">
                                            <MapPin className="size-3.5 text-muted-foreground" />
                                            {listing.pickup_location}
                                        </dd>
                                    </div>
                                )}
                            </dl>
                        </div>

                        <div className="rounded-xl border border-border bg-card p-6">
                            <h2 className="text-base font-semibold text-foreground">
                                Owner Information
                            </h2>

                            <div className="mt-3 flex items-center gap-3">
                                <div className="flex size-11 items-center justify-center rounded-full bg-primary/10 text-primary">
                                    <User className="size-5" />
                                </div>
                                <div className="min-w-0">
                                    <p className="text-xs tracking-wider text-muted-foreground uppercase">
                                        Owned by
                                    </p>
                                    <p className="truncate font-semibold text-foreground">
                                        {listing.user?.name}
                                    </p>
                                </div>
                            </div>

                            {!isOwner && (
                                <div className="mt-5 space-y-3 border-t border-border pt-4">
                                    {isAvailable &&
                                        !listing.archived_at &&
                                        !canRequestRent && (
                                            <p className="rounded-lg border border-border bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
                                                You must have a two-way
                                                conversation with the owner
                                                about this listing before you
                                                can submit a rental request.
                                            </p>
                                        )}
                                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                        {!auth.user ? (
                                            <Button
                                                asChild
                                                className="w-full gap-2 hover:cursor-pointer"
                                            >
                                                <Link href="/login">
                                                    <MessageCircle className="size-4" />
                                                    <span>Message Owner</span>
                                                </Link>
                                            </Button>
                                        ) : (
                                            <Button
                                                type="button"
                                                disabled={
                                                    isStartingConversation
                                                }
                                                onClick={
                                                    handleStartConversation
                                                }
                                                className="w-full gap-2 hover:cursor-pointer"
                                            >
                                                <>
                                                    <MessageCircle className="size-4" />
                                                    <span>Message Owner</span>
                                                </>
                                            </Button>
                                        )}
                                        {!isAvailable || listing.archived_at ? (
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                disabled
                                                className="w-full gap-2"
                                            >
                                                <CalendarDays className="size-4" />
                                                <span>
                                                    Unavailable for Rent
                                                </span>
                                            </Button>
                                        ) : (
                                            <Button
                                                type="button"
                                                disabled={
                                                    !canRequestRent ||
                                                    isRequestingRent
                                                }
                                                onClick={handleRequestToRent}
                                                className={`w-full gap-2 ${canRequestRent ? 'hover:cursor-pointer' : ''}`}
                                            >
                                                <CalendarDays className="size-4" />
                                                <span>Request to Rent</span>
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </main>
            <Dialog open={isLightboxOpen} onOpenChange={setIsLightboxOpen}>
                <DialogContent className="max-w-5xl border-border bg-background/95 p-2 backdrop-blur sm:p-4">
                    <DialogTitle className="sr-only">
                        {listing.title} — Photo {selectedImageIndex + 1} of{' '}
                        {listing.images?.length ?? 0}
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
