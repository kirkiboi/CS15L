import { usePage } from '@inertiajs/react';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <img
            src="/lms_logo.png"
            alt={name}
            className="size-8 rounded-md object-contain"
        />
    );
}
