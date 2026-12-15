import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Input } from '@/components/ui/input';
import { Search, MapPin, Camera } from 'lucide-react';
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
    price_per_day: string | number;
    status: 'available' | 'unavailable';
    archived_at?: string | null;
    images: ListingImage[];
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedListings = {
    data: Listing[];
    total: number;
    current_page: number;
    last_page: number;
    links: PaginationLink[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    listings: PaginatedListings;
    search: string;
    location: string;
};

function ListingCard({ listing }: { listing: Listing }) {
    return (
        <div className="overflow-hidden rounded-xl border border-border bg-card shadow-sm transition-shadow hover:shadow-md">
            {listing.images.length > 0 ? (
                <img
                    src={`/storage/${listing.images[0].image_path}`}
                    alt={listing.title}
                    className="aspect-[4/3] w-full object-cover"
                />
            ) : (
                <div className="flex aspect-[4/3] items-center justify-center bg-muted">
                    <Camera className="size-12 text-muted-foreground/40" />
                </div>
            )}

            <div className="space-y-1 p-4">
                <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                    {listing.category}
                </span>

                <h3 className="leading-tight font-semibold text-foreground">
                    {listing.title}
                </h3>

                <p className="text-sm text-muted-foreground">
                    {listing.brand} {listing.model}
                </p>

                {listing.pickup_location && (
                    <p className="flex items-center gap-1 text-xs text-muted-foreground">
                        <MapPin className="size-3.5 shrink-0" />
                        <span className="truncate">
                            {listing.pickup_location}
                        </span>
                    </p>
                )}

                <p className="pt-1 text-base font-bold text-foreground">
                    ₱{Number(listing.price_per_day).toLocaleString('en-PH')}
                    <span className="text-sm font-normal text-muted-foreground">
                        {' '}
                        / day
                    </span>
                </p>
            </div>
        </div>
    );
}
export default function Browse({
    listings,
    search: initialSearch,
    location: initialLocation,
}: Props) {
    const [search, setSearch] = useState(initialSearch);
    const [location, setLocation] = useState(initialLocation);

    useEffect(() => {
        setSearch(initialSearch);
    }, [initialSearch]);

    useEffect(() => {
        setLocation(initialLocation);
    }, [initialLocation]);

    useEffect(() => {
        if (search === initialSearch && location === initialLocation) {
            return;
        }

        const timeout = window.setTimeout(() => {
            router.get(
                '/',
                {
                    search: search.trim() || undefined,
                    location: location.trim() || undefined,
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        }, 300);

        return () => window.clearTimeout(timeout);
    }, [initialLocation, initialSearch, location, search]);

    return (
        <>
            <Head />

            <main className="mx-auto max-w-6xl space-y-10 px-4 py-10">
                <section className="space-y-3 text-center">
                    <p className="mx-auto max-w-xl text-lg text-muted-foreground">
                        Browse cameras and equipment available for rent from
                        photographers near you.
                    </p>
                </section>

                <section className="mx-auto flex max-w-2xl flex-col gap-3 sm:flex-row">
                    <div className="relative flex-1">
                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            placeholder="Search cameras or equipment"
                            className="pl-9"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </div>
                    <div className="relative flex-1">
                        <MapPin className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            placeholder="Search Location"
                            className="pl-9"
                            value={location}
                            onChange={(e) => setLocation(e.target.value)}
                        />
                    </div>
                </section>

                <section>
                    <h2 className="mb-4 text-lg font-semibold text-foreground">
                        Available Listings
                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                            ({listings.total}{' '}
                            {listings.total === 1 ? 'result' : 'results'})
                        </span>
                    </h2>

                    {listings.data.length > 0 ? (
                        <div className="grid gap-6 sm:grid-cols-2 md:grid-cols-3">
                            {listings.data.map((listing) => (
                                <Link
                                    key={listing.id}
                                    href={`/listings/${listing.id}`}
                                    className="block focus:outline-none"
                                >
                                    <ListingCard listing={listing} />
                                </Link>
                            ))}
                        </div>
                    ) : (
                        <div className="py-16 text-center text-muted-foreground">
                            <Camera className="mx-auto mb-3 size-10 opacity-30" />
                            <p>No listings match your search.</p>
                        </div>
                    )}

                    {listings.last_page > 1 && (
                        <nav
                            className="mt-8 flex justify-center"
                            aria-label="Pagination"
                        >
                            <div className="flex items-center gap-1">
                                {listings.prev_page_url ? (
                                    <Link
                                        href={listings.prev_page_url}
                                        className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-foreground transition-colors hover:bg-muted"
                                    >
                                        Previous
                                    </Link>
                                ) : (
                                    <span className="inline-flex h-9 items-center rounded-md border border-border px-3 text-sm text-muted-foreground opacity-50">
                                        Previous
                                    </span>
                                )}

                                {listings.links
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

                                {listings.next_page_url ? (
                                    <Link
                                        href={listings.next_page_url}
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
                </section>
            </main>
        </>
    );
}
