import { useEffect, useRef, useState } from 'react';
import type { Asset } from '../types';
import { HtmlBackgroundRenderer } from './html-background-renderer';

/** Room around the bleed box, in px - matches EditorCanvas PADDING */
const PADDING = 40;

interface Props {
  htmlSource: string;
  canvasWidthMm: number;
  canvasHeightMm: number;
  bleedMm: number;
  assets?: Map<string, Asset>;
}

export function HtmlPreviewBackground({
  htmlSource,
  canvasWidthMm,
  canvasHeightMm,
  bleedMm,
  assets,
}: Props) {
  const containerRef = useRef<HTMLDivElement>(null);
  const parentRef = useRef<HTMLDivElement>(null);
  const [transform, setTransform] = useState('');

  useEffect(() => {
    const updatePosition = () => {
      if (!parentRef.current) return;

      const rect = parentRef.current.getBoundingClientRect();
      const width = rect.width;
      const height = rect.height;

      if (width === 0 || height === 0) return;

      // 1mm = 3.78px at 96dpi
      const mmToPx = 3.78;
      const totalW = (canvasWidthMm + 2 * bleedMm) * mmToPx;
      const totalH = (canvasHeightMm + 2 * bleedMm) * mmToPx;

      // Calculate scale to fit canvas with padding (same as EditorCanvas)
      const scale = Math.max(
        0.1,
        Math.min(
          (width - 2 * PADDING) / totalW,
          (height - 2 * PADDING) / totalH,
        ),
      );

      // Calculate origin position (same as EditorCanvas)
      const originX = (width - totalW * scale) / 2 + bleedMm * mmToPx * scale;
      const originY = (height - totalH * scale) / 2 + bleedMm * mmToPx * scale;

      setTransform(
        `translate(${originX}px, ${originY}px) scale(${scale})`
      );
    };

    // Initial update
    requestAnimationFrame(updatePosition);

    // Use ResizeObserver to track container size changes
    const resizeObserver = new ResizeObserver(updatePosition);
    if (parentRef.current) {
      resizeObserver.observe(parentRef.current);
    }

    return () => resizeObserver.disconnect();
  }, [canvasWidthMm, canvasHeightMm, bleedMm]);

  return (
    <div ref={parentRef} className="absolute inset-0">
      <div
        ref={containerRef}
        className="absolute top-0 left-0 pointer-events-none"
        style={{
          transform,
          transformOrigin: '0 0',
        }}
      >
        <style>{`
          [data-html-background] * {
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
          }
        `}</style>
        <div data-html-background style={{ opacity: 0.4 }}>
          <HtmlBackgroundRenderer
            htmlSource={htmlSource}
            canvasWidthMm={canvasWidthMm}
            canvasHeightMm={canvasHeightMm}
            assets={assets}
          />
        </div>
      </div>
    </div>
  );
}
