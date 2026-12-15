type Props = {
    alt: string;
    className: string;
};

export default function BrandLogo({ alt, className }: Props) {
    return (
        <>
            <img
                src="/lms_logo.png"
                alt={alt}
                className={`${className} dark:hidden`}
            />
            <img
                src="/lms_logo_dark.png"
                alt={alt}
                className={`${className} hidden dark:block`}
            />
        </>
    );
}
