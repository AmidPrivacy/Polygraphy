import AppLogoIcon from '@/components/app-logo-icon';
import AppLogoMark from '@/components/app-logo-mark';

// Full logo; inside a sidebar collapsed to icons, only the square mark.
export default function AppLogo() {
    return (
        <>
            <AppLogoIcon className="h-8 w-auto shrink-0 group-data-[collapsible=icon]:hidden" />
            <AppLogoMark className="hidden size-8 shrink-0 group-data-[collapsible=icon]:block" />
        </>
    );
}
