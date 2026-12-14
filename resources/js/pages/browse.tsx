import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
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

type Props = {
    listings: Listing[];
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
export default function Browse({ listings }: Props) {
    const [search, setSearch] = useState('');
    const [location, setLocation] = useState('');
    const filtered = listings.filter((listing) => {
        if (listing.archived_at) {
            return false;
        }

        const searchableText = `${listing.title} ${listing.brand} ${listing.model} ${listing.category}`.toLowerCase();
        const matchesKeyword = search.trim() === '' || searchableText.includes(search.trim().toLowerCase());
        const matchesLocation = location.trim() === '' ||
            Boolean(
                listing.pickup_location &&
                listing.pickup_location.toLowerCase().includes(location.trim().toLowerCase()),
            );

        return matchesKeyword && matchesLocation;
    });

    return (
        <>
            <Head />

            <main className="mx-auto max-w-6xl space-y-10 px-4 py-10">
                <section className="space-y-3 text-center">
                    <p className="mx-auto max-w-xl text-lg text-muted-foreground">
                        Browse cameras and equipment available for rent from photographers near you.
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
                            ({filtered.length}{' '}
                            {filtered.length === 1 ? 'result' : 'results'})
                        </span>
                    </h2>

                    {filtered.length > 0 ? (
                        <div className="grid gap-6 sm:grid-cols-2 md:grid-cols-3">
                            {filtered.map((listing) => (
                                <Link
                                    key={listing.id}
                                    href={`/listings/${listing.id}`}
                                    className="block focus:outline-none">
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
                </section>
            </main>
        </>
    );
}