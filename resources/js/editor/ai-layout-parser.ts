import type { Layout } from './types';

export async function parseAiHtmlLayout(
    aiLayout: Layout,
): Promise<Layout> {
    // Backend now returns clean, ready-to-edit Konva elements
    // No extraction needed!
    console.log('✅ AI design loaded with', aiLayout.pages.map(p => p.elements.length), 'elements per page');
    return aiLayout;
}

// DEPRECATED: Backend (HtmlLayoutService) now extracts JSON → Konva layout
// This function is no longer needed as parsing happens server-side
// Keeping structure for reference only - DO NOT USE
/*
function extractElementsFromHtml(
    html: string,
    background: string,
    userAssets: Asset[],
    pageIdx: number
): any[] {
    if (!html) {
        console.warn('⚠️ No HTML to parse');
        return [];
    }

    console.log('🔧 Parsing HTML, length:', html.length);
    console.log('📄 RAW HTML:', html.substring(0, 300));

    const parser = new DOMParser();
    const doc = parser.parseFromString(html, 'text/html');

    // Try .canvas first, fall back to body or html
    let canvas = doc.querySelector('.canvas') as HTMLElement | null;
    if (!canvas) {
        console.warn('⚠️ No .canvas, using body/html');
        canvas = doc.body || doc.documentElement;
    }

    if (!canvas) {
        console.warn('⚠️ No canvas/body/html found');
        return [];
    }

    console.log('✅ Found container element');

    const elements: LayoutElement[] = [];
    let globalTextId = pageIdx * 1000;
    let globalImgId = pageIdx * 1000 + 100;
    let globalShapeId = pageIdx * 1000 + 200;

    // ✅ Extract text nodes using CSS inline styles (not DOM positions)
    canvas.querySelectorAll('h1, h2, h3, p, span, div').forEach((el) => {
        const htmlEl = el as HTMLElement;
        // Skip containers and canvas itself
        if (htmlEl.classList.contains('canvas') || htmlEl.querySelector('h1, h2, h3, p, span, img')) {
            return;
        }

        const text = htmlEl.textContent?.trim();
        if (!text || text.length === 0) return;

        try {
            const style = htmlEl.getAttribute('style') || '';
            // ✅ Extract from inline styles like "left: 10mm; top: 20mm; font-size: 16px"
            const leftMatch = style.match(/(?:left|margin-left):\s*([0-9.]+)(mm|px)/);
            const topMatch = style.match(/(?:top|margin-top):\s*([0-9.]+)(mm|px)/);
            const fontMatch = style.match(/font-size:\s*([0-9.]+)(pt|px)/);
            const colorMatch = style.match(/color:\s*(#[0-9a-f]{6}|rgb[^;]+)/i);
            const rawFontFamily = htmlEl.style.fontFamily || 'Inter';
            const validFonts = ['Inter', 'Montserrat', 'Roboto', 'Open Sans', 'Playfair Display'];
            const fontFamily = (validFonts.includes(rawFontFamily) ? rawFontFamily : 'Inter') as any;
            const fontWeight = parseInt(htmlEl.style.fontWeight || '400') || 400;

            // ✅ Use auto-positioning if no styles
            let x = leftMatch ? parseFloat(leftMatch[1]) * (leftMatch[2] === 'px' ? 0.26458 : 1) : 10;
            let y = topMatch ? parseFloat(topMatch[1]) * (topMatch[2] === 'px' ? 0.26458 : 1) : 10;

            // If no position set, stack elements vertically
            if (!leftMatch && !topMatch) {
                x = 10;
                y = 15 + (globalTextId % 10) * 8;  // Auto-stack
            }

            const fontSize = fontMatch ? parseFloat(fontMatch[1]) : 14;

            elements.push({
                type: 'text' as const,
                id: `text_${globalTextId++}`,
                text,
                x: Math.max(0, x),
                y: Math.max(0, y),
                font_size_pt: fontSize,
                font_family: fontFamily,
                font_weight: fontWeight as 300 | 400 | 500 | 600 | 700 | 800,
                font_style: 'normal' as const,
                color: colorMatch ? colorMatch[1] : '#000000',
                align: 'left' as const,
                line_height: 1.5,
                letter_spacing_mm: 0,
                rotation: 0,
                opacity: 1,
            } as LayoutElement);
        } catch (e) {
            console.error('Text extraction error:', e);
        }
    });

    // ✅ Extract image nodes with real URLs
    canvas.querySelectorAll('img').forEach((img) => {
        const htmlImg = img as HTMLImageElement;
        const assetCode = htmlImg.getAttribute('data-asset-code');
        const asset = userAssets.find((a) => a.asset_code === assetCode);

        if (asset) {
            try {
                const style = htmlImg.getAttribute('style') || '';
                const leftMatch = style.match(/(?:left|margin-left):\s*([0-9.]+)(mm|px)/);
                const topMatch = style.match(/(?:top|margin-top):\s*([0-9.]+)(mm|px)/);
                const widthMatch = style.match(/width:\s*([0-9.]+)(mm|px)/);
                const heightMatch = style.match(/height:\s*([0-9.]+)(mm|px)/);

                const x = leftMatch ? parseFloat(leftMatch[1]) * (leftMatch[2] === 'px' ? 0.26458 : 1) : 10;
                const y = topMatch ? parseFloat(topMatch[1]) * (topMatch[2] === 'px' ? 0.26458 : 1) : 10;
                const width = widthMatch ? parseFloat(widthMatch[1]) * (widthMatch[2] === 'px' ? 0.26458 : 1) : 25;
                const height = heightMatch ? parseFloat(heightMatch[1]) * (heightMatch[2] === 'px' ? 0.26458 : 1) : 25;
                const aspectRatio = asset.width_px && asset.height_px
                    ? asset.width_px / asset.height_px
                    : 1;

                elements.push({
                    type: 'img' as const,
                    id: `img_${globalImgId++}`,
                    asset_code: assetCode || '',
                    fit: 'contain' as const,
                    x: Math.max(0, x),
                    y: Math.max(0, y),
                    width,
                    height,
                    rotation: 0,
                    opacity: 1,
                } as LayoutElement);
            } catch (e) {
                console.error('Image extraction error:', e);
            }
        }
    });

    // ✅ Extract shapes with inline styles
    canvas.querySelectorAll('[data-type="shape"]').forEach((el) => {
        const htmlEl = el as HTMLElement;
        try {
            const style = htmlEl.getAttribute('style') || '';
            const leftMatch = style.match(/(?:left|margin-left):\s*([0-9.]+)(mm|px)/);
            const topMatch = style.match(/(?:top|margin-top):\s*([0-9.]+)(mm|px)/);
            const widthMatch = style.match(/width:\s*([0-9.]+)(mm|px)/);
            const heightMatch = style.match(/height:\s*([0-9.]+)(mm|px)/);
            const bgMatch = style.match(/background(?:-color)?:\s*(#[0-9a-f]{6}|rgb[^;]+)/i);

            const x = leftMatch ? parseFloat(leftMatch[1]) * (leftMatch[2] === 'px' ? 0.26458 : 1) : 10;
            const y = topMatch ? parseFloat(topMatch[1]) * (topMatch[2] === 'px' ? 0.26458 : 1) : 10;
            const width = widthMatch ? parseFloat(widthMatch[1]) * (widthMatch[2] === 'px' ? 0.26458 : 1) : 25;
            const height = heightMatch ? parseFloat(heightMatch[1]) * (heightMatch[2] === 'px' ? 0.26458 : 1) : 25;

            elements.push({
                type: 'rect' as const,
                id: `shape_${globalShapeId++}`,
                x: Math.max(0, x),
                y: Math.max(0, y),
                width,
                height,
                fill: bgMatch ? bgMatch[1] : '#000000',
                stroke: null,
                stroke_width_mm: 0,
                radius_mm: 0,
                rotation: 0,
                opacity: 1,
            } as LayoutElement);
        } catch (e) {
            console.error('Shape extraction error:', e);
        }
    });

    console.log('📊 Extracted elements:', {
        total: elements.length,
        texts: elements.filter(e => e.type === 'text').length,
        images: elements.filter(e => e.type === 'img').length,
        shapes: elements.filter(e => e.type === 'rect').length,
    });

    return elements;
}

// ✅ ENFORCE balanced business card layout (90x50mm)
function enforceLayoutStructure(elements: LayoutElement[]): LayoutElement[] {
    // LEFT (0-55mm): text, name, title
    // RIGHT (55-90mm): photo (prominent)

    return elements.map((el) => {
        if (el.type === 'text') {
            // ✅ Text must fit in left section (4-52mm width)
            return {
                ...el,
                x: Math.max(4, Math.min(el.x, 4)),
                width: Math.min(el.width, 48),
            };
        } else if (el.type === 'img') {
            // ✅ Image must be in RIGHT section (55-85mm)
            return {
                ...el,
                x: 55,
                width: Math.max(28, el.width),
                y: 4,
            };
        }
        return el;
    });
}
*/
