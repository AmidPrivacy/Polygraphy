/**
 * Extract Konva layout elements from rendered HTML.
 *
 * 1. Render HTML in hidden off-screen container
 * 2. Wait for fonts/images to load
 * 3. Traverse DOM and extract geometry + computed styles
 * 4. Convert to Konva layout schema
 * 5. Send to backend for normalization/validation
 */

export interface ExtractedElement {
  type: 'container' | 'text' | 'image';
  tag: string;
  text?: string;
  styles: Record<string, string>;
  rect: { x: number; y: number; width: number; height: number };
  assetCode?: string;
  aspectRatio?: number;
}

export async function extractKonvaElementsFromHtml(
  htmlContent: string,
  canvasWidth: number,
  canvasHeight: number,
  assetAspectRatios: Record<string, number>,
): Promise<ExtractedElement[]> {
  // Create hidden container
  const container = document.createElement('div');
  container.style.cssText = `
    visibility: visible;
    position: fixed;
    left: -9999px;
    top: -9999px;
    width: ${canvasWidth}mm;
    height: ${canvasHeight}mm;
    font-size: 16px;
    line-height: 1.2;
    display: block;
  `;

  container.innerHTML = htmlContent;
  document.body.appendChild(container);

  console.log(`Container created: ${canvasWidth}mm x ${canvasHeight}mm, children: ${container.children.length}`);

  // Wait for images/fonts
  await new Promise((resolve) => setTimeout(resolve, 500));
  await Promise.all(
    Array.from(container.querySelectorAll('img')).map(
      (img: HTMLImageElement) =>
        new Promise<void>((res) => {
          if (img.complete) res();
          else {
            img.onload = () => res();
            img.onerror = () => res();
          }
        }),
    ),
  );

  // Extract elements
  const elements = traverseHtmlTree(container, assetAspectRatios);

  console.log(`Traversal found ${elements.length} elements from container with ${container.querySelectorAll('*').length} total nodes`);
  console.log('📦 Extracted elements:', elements.map(e => ({ type: e.type, tag: e.tag, text: e.text?.substring(0, 50) })));

  // Constrain elements to canvas bounds with 2mm padding
  const constrainedElements = elements.map((el) => {
    const padding = 2;
    const maxX = canvasWidth - padding;
    const maxY = canvasHeight - padding;

    return {
      ...el,
      rect: {
        x: Math.max(padding, Math.min(el.rect.x, maxX - el.rect.width)),
        y: Math.max(padding, Math.min(el.rect.y, maxY - el.rect.height)),
        width: Math.min(el.rect.width, maxX - padding),
        height: Math.min(el.rect.height, maxY - padding),
      },
    };
  });

  // Cleanup
  document.body.removeChild(container);

  return constrainedElements;
}

function traverseHtmlTree(
  root: HTMLElement,
  assetAspectRatios: Record<string, number>,
): ExtractedElement[] {
  const elements: ExtractedElement[] = [];
  const visited = new Set<Node>();
  const textNodesExtracted = new Set<HTMLElement>(); // Track which elements had text extracted

  function traverse(node: Node) {
    if (visited.has(node)) return;
    visited.add(node);

    if (node instanceof HTMLElement) {
      // Skip meta, style, script, and other non-visual tags AND DON'T RECURSE INTO THEM
      const tagName = node.tagName.toLowerCase();
      if (['style', 'script', 'meta', 'link', 'title', 'noscript', 'head'].includes(tagName)) {
        return; // Don't recurse into these tags or their children
      }

      const style = getComputedStyle(node);
      const rect = node.getBoundingClientRect();
      const containerRect = root.getBoundingClientRect();

      // Normalize to container-relative coordinates (px to mm: 1mm ≈ 3.78px at 96dpi)
      const x = (rect.left - containerRect.left) / 3.78;
      const y = (rect.top - containerRect.top) / 3.78;
      const width = rect.width / 3.78;
      const height = rect.height / 3.78;

      // Skip invisible/off-screen elements
      if (style.display === 'none' || style.visibility === 'hidden' || width < 0.5 || height < 0.5) {
        if (width < 0.5 || height < 0.5) {
          console.debug(`Skipped tiny element: ${node.tagName} (${width}x${height}mm)`);
        }
        return;
      }

      // Images: extract and stop recursion
      if (node instanceof HTMLImageElement) {
        const assetCode = node.getAttribute('data-asset-code');
        if (assetCode) {
          elements.push({
            type: 'image',
            tag: 'img',
            styles: extractStyles(style),
            rect: { x, y, width, height },
            assetCode,
            aspectRatio: assetAspectRatios[assetCode],
          });
        }
        return; // Don't recurse
      }

      // Skip style and script tags entirely
      if (node instanceof HTMLStyleElement || node instanceof HTMLScriptElement) {
        return; // Don't recurse
      }

      // Text blocks: extract any element with text content (but not style/script content)
      const text = node.textContent?.trim() || '';
      if (text && !textNodesExtracted.has(node)) {
        const isHeading = /^h[1-6]$/.test(node.tagName.toLowerCase());
        const isTextBlock = ['p', 'span', 'div', 'section', 'article', 'button', 'label'].includes(node.tagName.toLowerCase());
        // Don't extract text from style or script tags
        const isStyleOrScript = tagName === 'style' || tagName === 'script';
        // Skip text that looks like CSS (contains { } or -- or : with common CSS patterns)
        const looksLikeCSS = /({|}|--\w+:|^\s*[\w-]+\s*{|\.\w+\s*{|@media|@keyframes)/.test(text);
        const hasSignificantText = text.length > 2;
        const hasTextColor = style.color && style.color !== 'rgba(0, 0, 0, 0)';

        if (!isStyleOrScript && !looksLikeCSS && (isHeading || isTextBlock) && hasSignificantText) {
          console.debug(`✅ Extracting text: ${text.substring(0, 60)}`);

          // Calculate height from font metrics, NOT container height
          const fontSizeStr = style.fontSize || '16px';
          const fontSizePx = parseFloat(fontSizeStr);
          const fontSizeMm = fontSizePx / 3.78; // px to mm at 96dpi

          const lineHeightStr = style.lineHeight || '1.2';
          let lineHeightMult = 1.2;
          if (!isNaN(parseFloat(lineHeightStr))) {
            lineHeightMult = parseFloat(lineHeightStr);
          }

          const lines = Math.max(1, (text.match(/\n/g) || []).length + 1);
          const textHeight = fontSizeMm * lineHeightMult * lines;
          const finalHeight = Math.min(textHeight, 20); // Cap at 20mm

          elements.push({
            type: 'text',
            tag: node.tagName.toLowerCase(),
            text: text,
            styles: extractStyles(style),
            rect: { x, y, width, height: finalHeight },
          });
          textNodesExtracted.add(node);
          return;
        } else if (looksLikeCSS) {
          console.debug(`⏭️ Skipped CSS-like text: ${text.substring(0, 60)}`);
        }
      }

      // Meaningful containers: backgrounds, borders, cards (skip transparent wrappers)
      const bgColor = style.backgroundColor;
      const hasStroke = style.borderWidth && parseInt(style.borderWidth) > 0;
      const hasRounding = style.borderRadius && parseInt(style.borderRadius) > 0;
      const isMeaningful = (bgColor && bgColor !== 'rgba(0, 0, 0, 0)' && bgColor !== 'transparent') || hasStroke;

      // Skip if this is just a layout wrapper (full canvas, no visual styling)
      const isFullCanvas = width > 85 && height > 45; // 90x50 business card typical dims
      const isNarrowColumn = width < 10 && height > 20; // Likely a sidebar/column, preserve if has bg

      if (isMeaningful && (!isFullCanvas || (hasRounding && width < 50))) {
        elements.push({
          type: 'container',
          tag: node.tagName.toLowerCase(),
          styles: extractStyles(style),
          rect: { x, y, width, height },
        });
      }
    }

    // Recurse into children only if we haven't extracted this node's content
    if (!textNodesExtracted.has(node as HTMLElement)) {
      for (const child of node.childNodes) {
        traverse(child);
      }
    }
  }

  traverse(root);
  return elements;
}

function extractLeafText(node: HTMLElement): string {
  // Get text content if this is a text-only element (no child elements)
  if (node.children.length === 0) {
    return node.textContent || '';
  }
  return '';
}

function extractStyles(style: CSSStyleDeclaration): Record<string, string> {
  return {
    backgroundColor: style.backgroundColor,
    color: style.color,
    fontSize: style.fontSize,
    fontFamily: style.fontFamily,
    fontWeight: style.fontWeight,
    fontStyle: style.fontStyle,
    textAlign: style.textAlign,
    lineHeight: style.lineHeight,
    letterSpacing: style.letterSpacing,
    objectFit: style.objectFit,
    borderRadius: style.borderRadius,
    borderColor: style.borderColor,
    borderWidth: style.borderWidth,
    opacity: style.opacity,
  };
}
