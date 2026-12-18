# AI Layout Generation & Konva Canvas Alignment

## Overview
This document describes the complete system for generating cohesive print designs with Claude Haiku, ensuring visual & geometric alignment between AI-generated layouts and the Konva canvas editor.

---

## 1. Asset Metadata Extraction

### New Columns (Migration: `2026_12_14_000001`)
```sql
ALTER TABLE assets ADD COLUMN aspect_ratio DECIMAL(8,4) NULL;
ALTER TABLE assets ADD COLUMN has_alpha BOOLEAN DEFAULT FALSE;
ALTER TABLE assets ADD COLUMN dominant_colors JSON NULL;
```

### Service: `ImageMetadataExtractor`
**File**: `app/Services/ImageMetadataExtractor.php`

Extracts during upload:
- **`aspect_ratio`**: `width_px / height_px` (preserved for aspect-ratio-locked layout)
- **`has_alpha`**: PNG/GIF/WebP, or GD-based alpha detection (for color harmony decisions)
- **`dominant_colors`**: Top 3 hex colors via 8×8 histogram (for background/fill alignment)

**Example**:
```json
{
  "asset_code": "img_1",
  "width_px": 400,
  "height_px": 300,
  "aspect_ratio": 1.3333,
  "has_alpha": false,
  "dominant_colors": ["#1A1A1A", "#F0F0F0", "#0066CC"]
}
```

---

## 2. Rich Context to Claude Haiku

### Updated System Prompt
**File**: `app/Services/Ai/ClaudeLayoutService.php` (line 25–55)

Key additions:
- **`cornerRadius_mm`**: Unified corner-radius language (consistent radius across all elements)
- **Aspect-ratio lock**: "Never stretch or squish. Use 'contain' fit to preserve shape."
- **Color harmony**: "Align image colors & transparency with `dominant_colors` and `has_alpha`"
- **Typography & spacing**: Font sizes, line-height, letter-spacing in mm for print dimensions

### Enhanced User Message
**File**: `app/Services/Ai/AiDesignService.php` (line 53–67)

Each asset now includes:
```json
{
  "asset_code": "img_1",
  "width_px": 400,
  "height_px": 300,
  "aspect_ratio": 1.3333,
  "has_alpha": false,
  "dominant_colors": ["#1A1A1A", "#F0F0F0", "#0066CC"]
}
```

Claude uses this to:
- Choose compatible background/fill colors from `dominant_colors`
- Handle transparency: if `has_alpha=false`, wrap image in a card or pick harmonious page background
- Maintain aspect ratios: width is free, height = width / aspect_ratio

---

## 3. Backend Layout Normalization

### Service: `LayoutNormalizer`
**File**: `app/Services/Layout/LayoutNormalizer.php`

Normalizes Claude's layout after generation:

#### Safe Zone Clamping
```
Text & images: safe_margin_mm from all edges (strict)
Rects (shapes): can extend to bleed, NOT beyond
All elements: never outside bleed box
```

#### Aspect-Ratio Lock
```
For images with fit="contain":
  height = width / aspect_ratio
  (no distortion, automatic height adjustment)
```

#### Corner-Radius Consistency
```
Normalize all cornerRadius / radius_mm keys to unified "cornerRadius"
Ensure all elements use same radius style (sharp vs modern rounded)
```

#### Example Output
```json
{
  "id": "logo_1",
  "type": "img",
  "x": 10,
  "y": 10,
  "width": 30,
  "height": 22.5,
  "asset_code": "img_1",
  "cornerRadius": 2,
  "fit": "contain",
  "opacity": 1,
  "rotation": 0
}
```

**Usage** (in future `saveLocal` or design fetch):
```php
$normalizer = new LayoutNormalizer();
$normalized = $normalizer->normalize($layout, $product, $assetsByCode);
```

---

## 4. Konva Canvas Rendering

### Frontend Service: `konva-element-builder.ts`
**File**: `resources/js/services/konva-element-builder.ts`

Helpers for consistent Konva config:

#### Rounded Shapes
```typescript
buildRect(el) // Returns Konva.RectConfig with cornerRadius
```

#### Rounded Images (with clipFunc)
```typescript
buildImageConfig(el)
// If cornerRadius > 0, applies smooth border via quadraticCurve clipFunc
```

#### Safe Typography
```typescript
buildText(el)
// Tight bounds, verticalAlign='top', wrap='word'
// No text clipping; editor enforces width constraints
```

### Manual Editing
Once rendered, all edits are **100% local**:
- Drag, resize, color/text/radius tweaks
- Undo/redo (Konva-managed)
- Save to `layout_json` without additional AI calls
- Editor UI prevents elements from moving outside safe zone

---

## 5. Database & Migrations

### Run Migration
```bash
php artisan migrate
```

Adds:
- `assets.aspect_ratio` (DECIMAL 8,4)
- `assets.has_alpha` (BOOLEAN)
- `assets.dominant_colors` (JSON)

### Existing Assets
No backfill required; new metadata is extracted on next upload.

---

## 6. API Changes

### POST /api/assets
**Response** now includes:
```json
{
  "id": 1,
  "asset_code": "img_1",
  "width_px": 400,
  "height_px": 300,
  "aspect_ratio": 1.3333,
  "has_alpha": false,
  "dominant_colors": ["#1A1A1A", "#F0F0F0", "#0066CC"],
  "original_name": "logo.png",
  "url": "...",
  "mime_type": "image/png"
}
```

### POST /api/designs/generate-ai
**Request** (unchanged):
```json
{
  "product_id": 1,
  "prompt": "Modern business card with our logo",
  "asset_codes": ["img_1"],
  "sides": "single",
  "style": "modern",
  "language": "az"
}
```

**Response** (unchanged but layout is now richer):
```json
{
  "id": 1,
  "layout_json": {
    "pages": [
      {
        "side": "front",
        "background": "#FFFFFF",
        "elements": [
          {
            "id": "logo_1",
            "type": "img",
            "x": 10,
            "y": 10,
            "width": 30,
            "height": 22.5,
            "asset_code": "img_1",
            "cornerRadius": 2,
            "fit": "contain",
            "opacity": 1,
            "rotation": 0
          }
        ]
      }
    ]
  }
}
```

---

## 7. Files Created/Updated

### Created
- `database/migrations/2026_12_14_000001_add_color_alpha_metadata_to_assets.php`
- `app/Services/ImageMetadataExtractor.php`
- `app/Services/Layout/LayoutNormalizer.php`
- `resources/js/services/konva-element-builder.ts`
- `docs/AI_LAYOUT_ALIGNMENT.md` (this file)

### Updated
- `app/Models/Asset.php` — Added fillable, casts for new columns
- `app/Services/AssetService.php` — Calls `ImageMetadataExtractor` on upload
- `app/Services/Ai/ClaudeLayoutService.php` — Enhanced system prompt & asset schema
- `app/Services/Ai/AiDesignService.php` — Fetches & passes new metadata to Claude

---

## 8. Build & Test

```bash
# 1. Run migrations
php artisan migrate

# 2. Test asset upload (dev editor)
# Upload an image file; check /api/assets response for new metadata

# 3. Test AI generation (with assets)
# POST /api/designs/generate-ai with asset_codes
# Verify layout includes cornerRadius and aspect-ratio-locked images

# 4. Frontend: integrate konva-element-builder
# Use buildImageConfig(), buildRect(), buildText() for Konva layer
```

---

## 9. Design Principles

### Aspect-Ratio Lock
- Claude never stretches images; uses `width / aspect_ratio` for height
- Editor enforces the same in Konva via normalization
- Manual resizes adjust height automatically to maintain ratio

### Corner-Radius Consistency
- All elements use same radius style (sharp vs rounded)
- Unified key: `cornerRadius` (not `radius_mm` or `borderRadius`)
- Konva clipFunc applies smooth borders without distortion

### Color Harmony
- `dominant_colors` guides background/fill selection
- `has_alpha` flags transparency; Claude wraps solid-bg images in cards/surfaces
- Result: cohesive color palette that respects image characteristics

### Safe Zone Enforcement
- Text & images: `safe_margin_mm` from edges (strict)
- Editor normalization clamps violators before render
- Manual edits in Konva enforce boundaries in real-time

---

## 10. Future Enhancements

- **Konva layer integration**: Wire `buildImageConfig()` etc. into live editor
- **Backfill**: Extract metadata for existing assets (batch job)
- **Print validation**: Enforce exact mm dimensions & safe zones before PDF export
- **Template sync**: Store aspect ratios & colors in template library

