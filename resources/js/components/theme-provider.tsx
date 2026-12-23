import { useEffect } from 'react';
import { useModelSelector } from '@/hooks/use-model-selector';

export function ThemeProvider({ children }: { children: React.ReactNode }) {
    const { theme, mounted } = useModelSelector();

    useEffect(() => {
        if (!mounted) return;

        const root = document.documentElement;

        // Set CSS variables for the theme
        root.style.setProperty('--theme-primary', theme.colors.primary);
        root.style.setProperty('--theme-secondary', theme.colors.secondary);
        root.style.setProperty('--theme-accent', theme.colors.accent);
        root.style.setProperty('--theme-background', theme.colors.background);
        root.style.setProperty('--theme-muted', theme.colors.muted);

        // Typography
        root.style.setProperty('--theme-font-size', theme.typography.fontSize);
        root.style.setProperty('--theme-font-weight', theme.typography.fontWeight);
        root.style.setProperty('--theme-letter-spacing', theme.typography.letterSpacing);

        // Spacing
        root.style.setProperty('--theme-spacing-compact', theme.spacing.compact);
        root.style.setProperty('--theme-spacing-normal', theme.spacing.normal);
        root.style.setProperty('--theme-spacing-spacious', theme.spacing.spacious);

        // Rounded
        root.style.setProperty('--theme-border-radius', theme.borderRadius);

        // Shadows
        root.style.setProperty('--theme-shadow', theme.shadows);

        // Add data attribute for model type
        root.setAttribute('data-model', theme.name.toLowerCase());
    }, [theme, mounted]);

    if (!mounted) {
        return <>{children}</>;
    }

    return <>{children}</>;
}
