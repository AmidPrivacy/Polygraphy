import * as FaSolidIcons from '@fortawesome/free-solid-svg-icons';
import * as FaBrandIcons from '@fortawesome/free-brands-svg-icons';

// Get all Font Awesome icons (solid + brand)
export function getFontAwesomeIcons(): string[] {
    const allIcons = { ...FaSolidIcons, ...FaBrandIcons };
    return Object.keys(allIcons)
        .filter(key => key.startsWith('fa') && typeof (allIcons as any)[key] === 'object')
        .map(key => {
            const icon = (allIcons as any)[key];
            // Extract the icon name from the key
            return icon.iconName || key.replace('fa', '').toLowerCase();
        })
        .filter((name, index, self) => self.indexOf(name) === index) // Remove duplicates
        .sort();
}

// Get SVG path for a Font Awesome icon
export function getFontAwesomeIconPath(iconName: string): string | null {
    const icons = FaSolidIcons as any;

    // Try to find the icon by name
    for (const key of Object.keys(icons)) {
        const icon = icons[key];
        if (icon && icon.iconName === iconName) {
            // Font Awesome icon structure: [width, height, [], unicode, path]
            if (Array.isArray(icon.icon) && icon.icon[4]) {
                return icon.icon[4]; // SVG path string
            }
        }
    }

    return null;
}

// Common icons for quick access (most used)
export const COMMON_ICONS = [
    'phone',
    'envelope', // mail
    'globe',
    'map-pin',
    'clock',
    'whatsapp',
    'instagram',
    'linkedin',
    'facebook',
    'twitter',
    'user',
    'heart',
    'star',
    'check',
    'times',
    'search',
    'home',
    'cog',
    'trash',
    'download',
    'upload',
    'calendar',
];
