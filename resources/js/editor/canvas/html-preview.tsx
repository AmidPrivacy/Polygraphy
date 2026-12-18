import { useEffect, useRef } from 'react';
import type { Asset, LayoutElement } from '../types';

interface Props {
  htmlSource: string;
  canvasWidthMm: number;
  canvasHeightMm: number;
  assets?: Map<string, Asset>;
  asBackground?: boolean;
  pageElements?: LayoutElement[];
}

export function HtmlPreview({ htmlSource, canvasWidthMm, canvasHeightMm, assets, asBackground, pageElements }: Props) {
  const containerRef = useRef<HTMLDivElement>(null);
  const iframeRef = useRef<HTMLIFrameElement>(null);

  useEffect(() => {
    if (!iframeRef.current) return;

    const doc = iframeRef.current.contentDocument;
    if (!doc) return;

    // 1mm = 3.78px at 96dpi
    const mmToPx = 3.78;
    const widthPx = canvasWidthMm * mmToPx;
    const heightPx = canvasHeightMm * mmToPx;

    // Replace empty image srcs with actual asset URLs or placeholders
    let processedHtml = htmlSource;
    if (assets) {
      processedHtml = processedHtml.replace(
        /src=""\s+data-asset-code="([^"]+)"/g,
        (match, assetCode) => {
          const asset = assets.get(assetCode);
          if (asset?.url) {
            return `src="${asset.url}" data-asset-code="${assetCode}"`;
          }
          // Fallback to placeholder if no asset URL
          return `src="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%27100%27 height=%27100%27%3E%3Crect fill=%27%23e0e0e0%27 width=%27100%27 height=%27100%27/%3E%3Ctext x=%2750%27 y=%2750%27 font-size=%2710%27 fill=%27%23999%27 text-anchor=%27middle%27 dominant-baseline=%27middle%27%3EImage%3C/text%3E%3C/svg%3E" data-asset-code="${assetCode}"`;
        }
      );
    } else {
      // No assets provided, use placeholders
      processedHtml = processedHtml.replace(
        /src=""\s+data-asset-code="([^"]+)"/g,
        'src="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%27100%27 height=%27100%27%3E%3Crect fill=%27%23e0e0e0%27 width=%27100%27 height=%27100%27/%3E%3Ctext x=%2750%27 y=%2750%27 font-size=%2710%27 fill=%27%23999%27 text-anchor=%27middle%27 dominant-baseline=%27middle%27%3EImage%3C/text%3E%3C/svg%3E" data-asset-code="$1"'
      );
    }

    // Replace text content from pageElements if provided
    if (pageElements && pageElements.length > 0) {
      for (const el of pageElements) {
        if (el.type === 'text') {
          // Add data-element-id to track which text elements to update
          processedHtml = processedHtml.replace(
            new RegExp(`>([^<]*)</(h1|h2|h3|p|span|div)>`, 'g'),
            (match, content, tag) => {
              // Update matching text content
              return `data-element-id="${el.id}">${el.text}</${tag}>`;
            }
          );
        }
      }
    }

    const htmlWithPlaceholders = processedHtml;

    if (asBackground) {
      // For background rendering - no padding, no centering
      doc.open();
      doc.write(`
        <!DOCTYPE html>
        <html>
          <head>
            <meta charset="utf-8">
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
            <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
            <style>
              * { margin: 0; padding: 0; box-sizing: border-box; }
              html, body {
                width: ${widthPx}px;
                height: ${heightPx}px;
                margin: 0;
                padding: 0;
                -webkit-font-smoothing: antialiased;
                -moz-osx-font-smoothing: grayscale;
              }
              body {
                display: block;
              }
            </style>
          </head>
          <body>
            ${htmlWithPlaceholders}
          </body>
        </html>
      `);
      doc.close();
    } else {
      // For standalone preview - centered with padding
      doc.open();
      doc.write(`
        <!DOCTYPE html>
        <html>
          <head>
            <meta charset="utf-8">
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
            <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
            <style>
              * { margin: 0; padding: 0; box-sizing: border-box; }
              html, body {
                width: 100%;
                height: 100%;
                -webkit-font-smoothing: antialiased;
                -moz-osx-font-smoothing: grayscale;
              }
              body {
                display: flex;
                align-items: center;
                justify-content: center;
                background: #f5f5f5;
                padding: 20px;
              }
              #preview-wrapper {
                width: ${widthPx}px;
                height: ${heightPx}px;
                flex-shrink: 0;
                box-shadow: 0 2px 12px rgba(0,0,0,0.15);
              }
            </style>
          </head>
          <body>
            <div id="preview-wrapper">${htmlWithPlaceholders}</div>
          </body>
        </html>
      `);
      doc.close();
    }
  }, [htmlSource, canvasWidthMm, canvasHeightMm, assets, asBackground, pageElements]);

  return (
    <div
      ref={containerRef}
      style={{
        width: '100%',
        height: '100%',
        overflow: asBackground ? 'visible' : 'auto',
      }}
    >
      <iframe
        ref={iframeRef}
        style={{
          width: '100%',
          height: '100%',
          border: 'none',
          display: 'block',
        }}
        title="HTML Preview"
        sandbox="allow-same-origin allow-presentation"
      />
    </div>
  );
}
