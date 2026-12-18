import { useEffect, useMemo } from 'react';
import type { Asset } from '../types';

interface Props {
  htmlSource: string;
  canvasWidthMm: number;
  canvasHeightMm: number;
  assets?: Map<string, Asset>;
}

export function HtmlBackgroundRenderer({
  htmlSource,
  canvasWidthMm,
  canvasHeightMm,
  assets,
}: Props) {
  // Ensure fonts are loaded
  useEffect(() => {
    const link = document.createElement('link');
    link.rel = 'preload';
    link.as = 'style';
    link.href = 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap';
    document.head.appendChild(link);

    const styleLink = document.createElement('link');
    styleLink.rel = 'stylesheet';
    styleLink.href = 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap';
    document.head.appendChild(styleLink);

    return () => {
      document.head.removeChild(link);
      document.head.removeChild(styleLink);
    };
  }, []);

  const processedHtml = useMemo(() => {
    let html = htmlSource;

    if (assets) {
      html = html.replace(
        /src=""\s+data-asset-code="([^"]+)"/g,
        (match, assetCode) => {
          const asset = assets.get(assetCode);
          if (asset?.url) {
            return `src="${asset.url}" data-asset-code="${assetCode}"`;
          }
          return `src="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%27100%27 height=%27100%27%3E%3Crect fill=%27%23e0e0e0%27 width=%27100%27 height=%27100%27/%3E%3Ctext x=%2750%27 y=%2750%27 font-size=%2710%27 fill=%27%23999%27 text-anchor=%27middle%27 dominant-baseline=%27middle%27%3EImage%3C/text%3E%3C/svg%3E" data-asset-code="${assetCode}"`;
        }
      );
    } else {
      html = html.replace(
        /src=""\s+data-asset-code="([^"]+)"/g,
        'src="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%27100%27 height=%27100%27%3E%3Crect fill=%27%23e0e0e0%27 width=%27100%27 height=%27100%27/%3E%3Ctext x=%2750%27 y=%2750%27 font-size=%2710%27 fill=%27%23999%27 text-anchor=%27middle%27 dominant-baseline=%27middle%27%3EImage%3C/text%3E%3C/svg%3E" data-asset-code="$1"'
      );
    }

    return html;
  }, [htmlSource, assets]);

  return (
    <div
      style={{
        width: `${canvasWidthMm}mm`,
        height: `${canvasHeightMm}mm`,
        margin: 0,
        padding: 0,
      }}
      dangerouslySetInnerHTML={{ __html: processedHtml }}
    />
  );
}
