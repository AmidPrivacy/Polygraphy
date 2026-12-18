import type { SVGAttributes } from 'react';

// Square Çap AI mark (the "C" tile from cap-ai-logo.svg), for tight spaces.
export default function AppLogoMark(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 120 120"
            xmlns="http://www.w3.org/2000/svg"
            role="img"
            aria-label="Çap AI"
        >
            <rect width="120" height="120" rx="30" fill="#0F1222" />
            <path
                d="M77 33 A24 24 0 1 0 77 67"
                fill="none"
                stroke="#FFFFFF"
                strokeWidth="14"
                strokeLinecap="round"
            />
            <circle cx="90" cy="50" r="6" fill="#00A3E0" />
            <path
                d="M60 84 C61.2 91.5 63 93.5 70 95 C63 96.5 61.2 98.5 60 106 C58.8 98.5 57 96.5 50 95 C57 93.5 58.8 91.5 60 84 Z"
                fill="#E5006D"
            />
        </svg>
    );
}
