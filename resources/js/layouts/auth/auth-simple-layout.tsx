import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10">
            <div className="w-full max-w-sm">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <Link
                            href={home()}
                            className="flex flex-col items-center gap-2 font-medium"
                        >
                            <div className="mb-1 flex h-9 items-center justify-center">
                                <AppLogoIcon className="h-9 w-auto" />
                            </div>
                            <span className="sr-only">{title}</span>
                        </Link>

                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-medium">{title}</h1>
                            <p className="text-center text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}

{
    "data": {
        "id": 17,
        "product_id": 1,
        "title": "Məhsul: Vizitka (90x50 mm).\nAd / Soyad: Amid Haqverdiyev\nVəz…",
        "layout_json": {
            "version": 1,
            "unit": "mm",
            "canvas": {
                "width_mm": 90,
                "height_mm": 50,
                "bleed_mm": 2,
                "safe_margin_mm": 4
            },
            "pages": [
                {
                    "side": "front",
                    "background": "#FFFFFF",
                    "_html_source": "<style>\n  :root { --bg: #FFFFFF; --text: #0E1230; --accent: #3A38F2; }\n  .canvas-f, .canvas-f * { box-sizing: border-box; margin: 0; }\n  .canvas-f {\n    width: 90mm; height: 50mm; padding: 4mm;\n    background: var(--accent);\n    display: flex; align-items: center; justify-content: center;\n    font-family: 'Inter', sans-serif; overflow: hidden;\n  }\n  .card-f {\n    width: 100%; height: 100%;\n    background: var(--bg); border-radius: 5px;\n    padding: 3.5mm 4mm;\n    display: flex; flex-direction: column; align-items: center; justify-content: center;\n    text-align: center; gap: 2mm;\n  }\n  .photo-f {\n    width: 14mm; aspect-ratio: 1.0792;\n    border-radius: 5px; overflow: hidden; flex: 0 0 auto;\n  }\n  .photo-f img { width: 100%; height: 100%; object-fit: contain; aspect-ratio: 1.0792; display: block; }\n  .id-f { display: flex; flex-direction: column; align-items: center; gap: 0.6mm; }\n  .name-f { font-size: 13pt; font-weight: 700; line-height: 1.25; letter-spacing: -0.2px; color: var(--text); }\n  .role-f { font-size: 8pt; font-weight: 600; line-height: 1.3; color: var(--text); }\n  .rule-f { width: 8mm; height: 0.5mm; background: var(--accent); border-radius: 4px; }\n  .skills-f { font-size: 8pt; font-weight: 600; line-height: 1.3; letter-spacing: 0.2px; color: var(--accent); }\n</style>\n<div class=\"canvas-f\">\n  <div class=\"card-f\">\n    <div class=\"photo-f\">\n      <img src=\"\" data-asset-code=\"img_1\" data-aspect-ratio=\"1.0792\" alt=\"Photo\" />\n    </div>\n    <div class=\"id-f\">\n      <h1 class=\"name-f\">John Doe</h1>\n      <p class=\"role-f\">Product Designer</p>\n    </div>\n    <div class=\"rule-f\"></div>\n    <p class=\"skills-f\">Figma · UI/UX · Prototyping</p>\n  </div>\n</div>",
                    "elements": [
                        {
                            "id": "text_1",
                            "type": "text",
                            "x": 4,
                            "y": 4,
                            "width": 82,
                            "height": 7,
                            "text": "John Doe",
                            "font_size_pt": 16,
                            "font_family": "Inter",
                            "font_weight": 700,
                            "font_style": "normal",
                            "color": "#000000",
                            "align": "left",
                            "line_height": 1.2,
                            "letter_spacing_mm": 0,
                            "opacity": 1,
                            "rotation": 0
                        },
                        {
                            "id": "text_2",
                            "type": "text",
                            "x": 4,
                            "y": 13,
                            "width": 82,
                            "height": 6,
                            "text": "Product Designer",
                            "font_size_pt": 10,
                            "font_family": "Inter",
                            "font_weight": 400,
                            "font_style": "normal",
                            "color": "#333333",
                            "align": "left",
                            "line_height": 1.2,
                            "letter_spacing_mm": 0,
                            "opacity": 1,
                            "rotation": 0
                        },
                        {
                            "id": "text_3",
                            "type": "text",
                            "x": 4,
                            "y": 21,
                            "width": 82,
                            "height": 6,
                            "text": "Figma · UI/UX · Prototyping",
                            "font_size_pt": 10,
                            "font_family": "Inter",
                            "font_weight": 400,
                            "font_style": "normal",
                            "color": "#333333",
                            "align": "left",
                            "line_height": 1.2,
                            "letter_spacing_mm": 0,
                            "opacity": 1,
                            "rotation": 0
                        },
                        {
                            "id": "img_4",
                            "type": "img",
                            "x": 35,
                            "y": 29,
                            "width": 20,
                            "height": 18.53,
                            "asset_code": "img_1",
                            "fit": "contain",
                            "opacity": 1,
                            "rotation": 0
                        }
                    ]
                },
                {
                    "side": "back",
                    "background": "#FFFFFF",
                    "_html_source": "<style>\n  :root { --bg: #FFFFFF; --text: #0E1230; --accent: #3A38F2; }\n  .canvas-b, .canvas-b * { box-sizing: border-box; margin: 0; }\n  .canvas-b {\n    width: 90mm; height: 50mm; padding: 4mm;\n    background: var(--text);\n    display: flex; align-items: center; justify-content: center;\n    font-family: 'Inter', sans-serif; overflow: hidden;\n  }\n  .card-b {\n    width: 100%; height: 100%;\n    background: var(--bg); border-radius: 5px;\n    padding: 3.5mm 4mm;\n    display: flex; flex-direction: column; align-items: center; justify-content: center;\n    gap: 3.5mm;\n  }\n  .logo-b {\n    width: 22mm; aspect-ratio: 1.7778;\n    background: var(--accent); border-radius: 5px; overflow: hidden; flex: 0 0 auto;\n  }\n  .logo-b img { width: 100%; height: 100%; object-fit: contain; aspect-ratio: 1.7778; display: block; }\n  .contacts-b {\n    width: 100%;\n    display: grid; grid-template-columns: 1fr 1fr; column-gap: 3mm; row-gap: 2mm;\n    justify-items: start; padding: 0 2mm;\n  }\n  .item-b {\n    display: flex; align-items: center; gap: 1.5mm;\n    font-size: 8pt; font-weight: 500; line-height: 1.3; color: var(--text); white-space: nowrap;\n  }\n  .dot-b { flex: 0 0 auto; width: 1.4mm; height: 1.4mm; border-radius: 50%; background: var(--accent); }\n</style>\n<div class=\"canvas-b\">\n  <div class=\"card-b\">\n    <div class=\"logo-b\">\n      <img src=\"\" data-asset-code=\"img_2\" data-aspect-ratio=\"1.7778\" alt=\"Logo\" />\n    </div>\n    <div class=\"contacts-b\">\n      <div class=\"item-b\"><span class=\"dot-b\"></span>+1 234 567 8900</div>\n      <div class=\"item-b\"><span class=\"dot-b\"></span>john@design.io</div>\n      <div class=\"item-b\"><span class=\"dot-b\"></span>design.io</div>\n      <div class=\"item-b\"><span class=\"dot-b\"></span>New York, USA</div>\n    </div>\n  </div>\n</div>",
                    "elements": [
                        {
                            "id": "img_1",
                            "type": "img",
                            "x": 35,
                            "y": 4,
                            "width": 20,
                            "height": 11.25,
                            "asset_code": "img_2",
                            "fit": "contain",
                            "opacity": 1,
                            "rotation": 0
                        }
                    ]
                }
            ]
        },
        "ai_generations_used": 1,
        "local_saves_count": 0,
        "share_as_template": false,
        "updated_at": "2026-12-17T11:07:15+00:00"
    },
    "meta": {
        "used_fallback": false,
        "ai_generations": {
            "used": 11,
            "limit": 12,
            "remaining": 1
        },
        "debug": {
            "layout_mode": "html",
            "layout_generator": "HtmlLayoutService"
        }
    }
}