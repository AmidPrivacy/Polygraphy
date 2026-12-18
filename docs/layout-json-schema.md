# `designs.layout_json` schema

`layout_json` stores the whole canvas of a design: its size in millimetres, its pages (front and back),
and every element on each page. The canvas editor, the Claude generator and the print-file renderer all read
and write this one structure. The `Design` model casts it to a PHP array (`'layout_json' => 'array'`).

## Coordinate system

- **Units:** millimetres everywhere (`x`, `y`, `width`, `height`). Font sizes are in points (`font_size_pt`).
- **Origin `(0, 0)`:** the top-left corner of the **trim box**, the finished size after cutting
  (for example 90 × 50 mm for a business card).
- **Bleed:** the area from `-bleed_mm` to `width_mm + bleed_mm`. Backgrounds and anything that should reach
  the edge must extend into the bleed: start at `x = -bleed_mm` and use `width = width_mm + 2 × bleed_mm`.
- **Safe zone:** from `safe_margin_mm` to `width_mm - safe_margin_mm`, and the same vertically.
  All text and important content must stay inside it.
- **Stacking order:** array order. The first element is drawn at the bottom and the last on top.
- **Rotation:** in degrees, clockwise, around the element's centre.
- **Colours:** hex strings, `#RRGGBB` (or `#RRGGBBAA` for transparency).

Take `canvas.width_mm`, `height_mm`, `bleed_mm` and `safe_margin_mm` from the `products` row when the
design is created. They are copied into the JSON so the layout can be rendered on its own.

## Example: two-sided business card (90 × 50 mm, 2 mm bleed, 4 mm safe margin)

```json
{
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
      "elements": [
        {
          "id": "bg_1",
          "type": "rect",
          "x": -2, "y": -2, "width": 94, "height": 54,
          "fill": "#0F2A4A",
          "stroke": null, "stroke_width_mm": 0,
          "radius_mm": 0, "opacity": 1, "rotation": 0
        },
        {
          "id": "logo_1",
          "type": "img",
          "x": 6, "y": 6, "width": 18, "height": 18,
          "asset_code": "img_1",
          "fit": "contain",
          "opacity": 1, "rotation": 0
        },
        {
          "id": "name_1",
          "type": "text",
          "x": 6, "y": 28, "width": 78, "height": 8,
          "text": "Əli Məmmədov",
          "font_family": "Montserrat",
          "font_size_pt": 14,
          "font_weight": 700,
          "font_style": "normal",
          "color": "#FFFFFF",
          "align": "left",
          "line_height": 1.2,
          "letter_spacing_mm": 0,
          "opacity": 1, "rotation": 0
        },
        {
          "id": "role_1",
          "type": "text",
          "x": 6, "y": 37, "width": 78, "height": 6,
          "text": "Satış meneceri",
          "font_family": "Montserrat",
          "font_size_pt": 9,
          "font_weight": 400,
          "font_style": "normal",
          "color": "#C9D6E8",
          "align": "left",
          "line_height": 1.2,
          "letter_spacing_mm": 0,
          "opacity": 1, "rotation": 0
        }
      ]
    },
    {
      "side": "back",
      "background": "#FFFFFF",
      "elements": [
        {
          "id": "contact_1",
          "type": "text",
          "x": 6, "y": 16, "width": 78, "height": 18,
          "text": "+994 50 000 00 00\ninfo@example.az\nBakı, Nizami küç. 1",
          "font_family": "Inter",
          "font_size_pt": 9,
          "font_weight": 400,
          "font_style": "normal",
          "color": "#1A1A1A",
          "align": "center",
          "line_height": 1.4,
          "letter_spacing_mm": 0,
          "opacity": 1, "rotation": 0
        }
      ]
    }
  ]
}
```

## Field reference

### Root

| Field     | Type    | Notes |
|-----------|---------|-------|
| `version` | integer | Schema version. Currently `1`. Increase it when the structure changes. |
| `unit`    | `"mm"`  | Always millimetres. |
| `canvas`  | object  | See below. |
| `pages`   | array   | One page for `sides = single`, two (`front`, `back`) for `sides = double`. |

### `canvas`

| Field            | Type   | Source |
|------------------|--------|--------|
| `width_mm`       | number | `products.width_mm` (trim width) |
| `height_mm`      | number | `products.height_mm` (trim height) |
| `bleed_mm`       | number | `products.bleed_mm`, on each side |
| `safe_margin_mm` | number | `products.safe_margin_mm`, measured inwards from the trim edge |

### `pages[]`

| Field        | Type                   | Notes |
|--------------|------------------------|-------|
| `side`       | `"front"` \| `"back"`  | |
| `background` | colour                 | Fills the full bleed box under all elements. |
| `elements`   | array                  | `rect`, `text` and `img` elements, bottom to top. |

### Fields shared by every element

| Field      | Type   | Notes |
|------------|--------|-------|
| `id`       | string | Unique within the design (for example `name_1`). The editor uses it for selection and undo. |
| `type`     | string | `rect`, `text` or `img`. |
| `x`, `y`   | number | Top-left corner in mm, measured from the trim-box origin. Can be negative (inside the bleed). |
| `width`, `height` | number | In mm, greater than 0. |
| `rotation` | number | Degrees, default `0`. |
| `opacity`  | number | 0–1, default `1`. |

### `rect`

| Field             | Type          | Notes |
|-------------------|---------------|-------|
| `fill`            | colour \| null | `null` means no fill. |
| `stroke`          | colour \| null | `null` means no border. |
| `stroke_width_mm` | number        | Default `0`. |
| `radius_mm`       | number        | Corner radius, default `0`. |

### `text`

| Field               | Type                                   | Notes |
|---------------------|----------------------------------------|-------|
| `text`              | string                                 | `\n` starts a new line. Must support Azerbaijani letters (ə, ğ, ı, ö, ü, ç, ş). |
| `font_family`       | string                                 | Must be a font the editor and the renderer both load. |
| `font_size_pt`      | number                                 | Points. Keep it at 6 pt or more for print. |
| `font_weight`       | 100–900                                | `400` regular, `700` bold. |
| `font_style`        | `"normal"` \| `"italic"`               | |
| `color`             | colour                                 | |
| `align`             | `"left"` \| `"center"` \| `"right"`    | Horizontal alignment inside the box. |
| `line_height`       | number                                 | Multiple of the font size, default `1.2`. |
| `letter_spacing_mm` | number                                 | Default `0`. |

### `img`

| Field        | Type                       | Notes |
|--------------|----------------------------|-------|
| `asset_code` | string                     | `assets.asset_code` (for example `img_1`), looked up together with the design's `session_token`. Claude receives only these codes, never the image files. |
| `fit`        | `"contain"` \| `"cover"`   | `contain` shows the whole image inside the box. `cover` fills the box and crops the overflow. |

## Rules for generated layouts (Claude and the editor)

1. Use only `rect`, `text` and `img`. Unknown types or fields are rejected.
2. Every `asset_code` must exist in `assets` for the same `session_token`.
3. `text` and `img` boxes must lie fully inside the safe zone. Only backgrounds and decorative `rect` elements
   may extend into the bleed, and never beyond `-bleed_mm` or `width_mm + bleed_mm`.
4. Element `id` values must be unique across all pages.
5. Page count must match the chosen variant's `sides`.
6. When `has_existing_layout` is true (see `ai_generation_logs`), send the current JSON to Claude and ask it to
   edit it, keeping existing `id` values, rather than generate a new layout from scratch.

## Print rendering

The print file (`orders.print_file_path`) is the full bleed box,
`(width_mm + 2 × bleed_mm) × (height_mm + 2 × bleed_mm)`, at 300 DPI.
To convert millimetres to pixels: `px = mm / 25.4 × 300`. For a business card with bleed, that is
94 × 54 mm = 1110 × 638 px.
