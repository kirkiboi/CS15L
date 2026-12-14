import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { SiteHeader } from '@/components/site-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <SiteHeader />
                {children}
            </AppContent>
        </AppShell>
    );
}
