import { usePage } from '@inertiajs/react';
import BrandLogo from '@/components/brand-logo';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <BrandLogo alt={name} className="size-8 rounded-md object-contain" />
    );
}
