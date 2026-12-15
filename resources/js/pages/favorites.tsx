import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import { Tag, Camera, Heart, MapPin, AlertCircle } from 'lucide-react';

type ListingImage = {
    id: number;
    listing_id?: number;
    image_path: string;
};

type Listing = {
    id: number;
    user_id: number;
    title: string;
    brand: string;
    model: string;
    category: string;
    pickup_location?: string;
    price_per_day: string | number;
    status: 'available' | 'unavailable';
    archived_at?: string | null;
    images: ListingImage[];
};

type Favorite = {
    id: number;
    user_id: number;
    listing_id: number;
    listing: Listing;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedFavorites = {
    data: Favorite[];
    total: number;
    current_page: number;
    last_page: number;
    links: PaginationLink[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    favorites: PaginatedFavorites;
};

export default function FavoritesPage({ favorites }: Props) {
    const [removingId, setRemovingId] = useState<number | null>(null);

    function handleUnfavorite(listingId: number, page: number) {
        if (removingId !== null) return;
        setRemovingId(listingId);
        router.delete(`/listings/${listingId}/favorite`, {
            data: { page },
            preserveScroll: true,
            onFinish: () => {
                setRemovingId(null);
            },
        });
    }

    return (
        <>
            <Head title="Favorites" />

            <main className="mx-auto max-w-6xl px-4 py-8">
                <div className="space-y-8">
                    <Heading title="" description="" />

                    <div>
                        <h2 className="mb-4 text-lg font-semibold text-foreground">
                            Saved Equipment
                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                ({favorites.total}{' '}
                                {favorites.total === 1
                                    ? 'favorite'
                                    : 'favorites'}
                                )
                            </span>
                        </h2>

                        {favorites.data.length === 0 ? (
                            <div className="flex flex-col items-center justify-center rounded-xl border border-dashed px-6 py-16 text-center">
                                <Heart className="mb-4 size-12 text-muted-foreground opacity-30" />
                                <h3 className="text-lg font-semibold text-foreground">
                                    No favorites yet
                                </h3>
                                <p className="mt-2 max-w-md text-sm text-muted-foreground">
                                    Browse cameras and equipment, and click the
                                    favorite button on any listing to save it
                                    here.
                                </p>

                                <Button asChild className="mt-6">
                                    <Link href="/">Browse Equipment</Link>
                                </Button>
                            </div>
                        ) : (
                            <div className="grid gap-6 sm:grid-cols-2 md:grid-cols-3">
                                {favorites.data.map(
                                    ({ id: favoriteId, listing }) => {
                                        const isArchived = Boolean(
                                            listing.archived_at,
                                        );
                                        const isUnavailable =
                                            isArchived ||
                                            listing.status === 'unavailable';
                                        const CardContent = (
                                            <div className="relative overflow-hidden rounded-xl border border-border bg-card shadow-sm transition-shadow hover:shadow-md">
                                                <div className="relative aspect-[4/3] w-full overflow-hidden bg-muted">
                                                    {listing.images &&
                                                    listing.images.length >
                                                        0 ? (
                                                        <img
                                                            src={`/storage/${listing.images[0].image_path}`}
                                                            alt={listing.title}
                                                            className={`size-full object-cover ${isArchived ? 'grayscale-[35%]' : ''}`}
                                                        />
                                                    ) : (
                                                        <div className="flex size-full items-center justify-center">
                                                            <Camera className="size-12 text-muted-foreground/40" />
                                                        </div>
                                                    )}

                                                    <div className="absolute top-2.5 right-2.5 flex flex-col items-end gap-1.5">
                                                        {isUnavailable ? (
                                                            <Badge
                                                                variant="secondary"
                                                                className="bg-background/95 font-medium text-amber-700 shadow-xs backdrop-blur dark:text-amber-400"
                                                            >
                                                                Unavailable For
                                                                Rent
                                                            </Badge>
                                                        ) : (
                                                            <Badge className="bg-emerald-600 font-medium text-white shadow-xs hover:bg-emerald-600">
                                                                Available for
                                                                Rent
                                                            </Badge>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="space-y-2 p-4">
                                                    <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                        <Badge
                                                            variant="outline"
                                                            className="gap-1 font-medium"
                                                        >
                                                            <Tag className="size-3" />
                                                            {listing.category}
                                                        </Badge>
                                                    </span>
                                                    <h3 className="mt-2 line-clamp-1 leading-tight font-semibold text-foreground">
                                                        {listing.title}
                                                    </h3>
                                                    {listing.pickup_location && (
                                                        <p className="flex items-center gap-1 text-xs text-muted-foreground">
                                                            <MapPin className="size-3.5 shrink-0" />
                                                            <span className="truncate">
                                                                {
                                                                    listing.pickup_location
                                                                }
                                                            </span>
                                                        </p>
                                                    )}

                                                    <p className="pt-1 text-base font-bold text-foreground">
                                                        ₱
                                                        {Number(
                                                            listing.price_per_day,
                                                        ).toLocaleString(
                                                            'en-PH',
                                                        )}
                                                        <span className="text-sm font-normal text-muted-foreground">
                                                            {' '}
                                                            / day
                                                        </span>
                                                    </p>

                                                    {isArchived && (
                                                        <div className="flex items-center gap-1.5 pt-1 text-xs text-muted-foreground">
                                                            <AlertCircle className="size-3.5 shrink-0 text-muted-foreground" />
                                                            <span>
                                                                This item has
                                                                been archived by
                                                                the owner and
                                                                may not be up
                                                                for rent
                                                                anymore. We
                                                                recommend
                                                                reaching out to
                                                                the owner.
                                                            </span>
                                                        </div>
                                                    )}

                                                    <div className="border-t border-border pt-3">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            disabled={
                                                                removingId ===
                                                                listing.id
                                                            }
                                                            onClick={(e) => {
                                                                e.preventDefault();
                                                                e.stopPropagation();
                                                                handleUnfavorite(
                                                                    listing.id,
                                                                    favorites.current_page,
                                                                );
                                                            }}
                                                            className="w-full text-red-600 hover:cursor-pointer hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/20"
                                                        >
                                                            {removingId ===
                                                            listing.id ? (
                                                                <>
                                                                    <Spinner className="mr-1.5 size-3.5" />
                                                                    Remove from
                                                                    Favorites
                                                                </>
                                                            ) : (
                                                                <>
                                                                    <Heart className="mr-1.5 size-3.5 fill-red-500 text-red-500" />
                                                                    Remove from
                                                                    Favorites
                                                                </>
                                                            )}
                                                        </Button>
                                                    </div>
                                                </div>
                                            </div>
                                        );

                                        return (
                                            <div key={favoriteId}>
                                                {isArchived ? (
                                                    CardContent
                                                ) : (
                                                    <Link
                                                        href={`/listings/${listing.id}`}
                                                        className="block focus:outline-none"
                                                    >
                                                        {CardContent}
                                                    </Link>
                                                )}
                                            </div>
                                        );
                                    },
                                )}
                            </div>
                        )}

                        {favorites.last_page > 1 && (
                            <nav
                                className="mt-8 flex justify-center"
                                aria-label="Pagination"
                            >
                                <div className="flex items-center gap-1">
                                    {favorites.prev_page_url ? (
                                        <Link
                                            href={favorites.prev_page_url}
                                            className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-foreground transition-colors hover:bg-muted"
                                        >
                                            Previous
                                        </Link>
                                    ) : (
                                        <span className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-muted-foreground opacity-50">
                                            Previous
                                        </span>
                                    )}

                                    {favorites.links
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

                                    {favorites.next_page_url ? (
                                        <Link
                                            href={favorites.next_page_url}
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
