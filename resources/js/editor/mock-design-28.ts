import type { Design } from "./types";

export const DESIGN_28_MOCK: Design = {
  "id": 28,
  "product_id": 1,
  "title": "Amid Haqverdiyev - Golden Business Card",
  "layout_json": {
    "version": 1,
    "unit": "mm",
    "schemaVersion": 2,
    "pages": [
      {
        "side": "front",
        "background": "#FFFFFF",
        "elements": [
          {
            "id": "wave_light",
            "type": "path",
            "data": "M0 34.5 C 21 28.5, 43 39.5, 64 31.5 S 86 21.5, 90 20.5 L90 50 L0 50 Z",
            "viewBox": {
              "width": 90,
              "height": 50
            },
            "x": 0,
            "y": 0,
            "width": 90,
            "height": 50,
            "fill": "#C5CFEB",
            "stroke": null,
            "stroke_width_mm": 0,
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "wave_white_line",
            "type": "path",
            "data": "M0 38.2 C 21.5 33, 43 42.5, 64.5 36 S 86.2 26.8, 90 26.2",
            "viewBox": {
              "width": 90,
              "height": 50
            },
            "x": 0,
            "y": 0,
            "width": 90,
            "height": 50,
            "fill": null,
            "stroke": "#FFFFFF",
            "stroke_width_mm": 0.7,
            "line_cap": "round",
            "line_join": "round",
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "wave_gradient",
            "type": "path",
            "data": "M0 40 C 22 35.2, 43 44.2, 64.5 38 S 86.2 29.2, 90 28.8 L90 50 L0 50 Z",
            "viewBox": {
              "width": 90,
              "height": 50
            },
            "x": 0,
            "y": 0,
            "width": 90,
            "height": 50,
            "fill": {
              "type": "linear",
              "angle": 135,
              "stops": [
                {
                  "offset": 0,
                  "color": "#4A6BC4"
                },
                {
                  "offset": 1,
                  "color": "#2A4596"
                }
              ]
            },
            "stroke": null,
            "stroke_width_mm": 0,
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "front_logo",
            "type": "img",
            "asset_code": "img_2",
            "fit": "cover",
            "x": 38.5,
            "y": 5.5,
            "width": 13,
            "height": 13,
            "corner_radius_mm": 2.5,
            "border_width_mm": 0,
            "shadow": {
              "color": "#000000",
              "blur": 1.5,
              "offsetX": 0.6,
              "offsetY": 0.6,
              "opacity": 0.25
            },
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "front_name",
            "type": "text",
            "text": "AMID HAQVERDIYEV",
            "x": 22.5,
            "y": 21.5,
            "width": 45,
            "height": 5,
            "font_size_pt": 11.1,
            "font_family": "Montserrat",
            "font_weight": 800,
            "color": "#1F2E5C",
            "align": "center",
            "line_height": 1,
            "letter_spacing_mm": 0.15,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          },
          {
            "id": "front_role",
            "type": "text",
            "text": "FULLSTACK & FRONTEND WEB DEVELOPER",
            "x": 22.5,
            "y": 27,
            "width": 45,
            "height": 2,
            "font_size_pt": 4.7,
            "font_family": "Montserrat",
            "font_weight": 500,
            "color": "#7A8BB5",
            "align": "center",
            "line_height": 1,
            "letter_spacing_mm": 0.45,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          }
        ]
      },
      {
        "side": "back",
        "background": "#FFFFFF",
        "elements": [
          {
            "id": "back_curve_light",
            "type": "path",
            "data": "M0 0 L 28.5 0 C 32 15, 34.5 33, 38 50 L0 50 Z",
            "viewBox": {
              "width": 90,
              "height": 50
            },
            "x": 0,
            "y": 0,
            "width": 90,
            "height": 50,
            "fill": "#C5CFEB",
            "stroke": null,
            "stroke_width_mm": 0,
            "opacity": 0.75,
            "rotation": 0
          },
          {
            "id": "back_curve_line",
            "type": "path",
            "data": "M26.2 0 C 29.7 15, 32.2 33, 35.7 50",
            "viewBox": {
              "width": 90,
              "height": 50
            },
            "x": 0,
            "y": 0,
            "width": 90,
            "height": 50,
            "fill": null,
            "stroke": "#FFFFFF",
            "stroke_width_mm": 0.7,
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "back_curve_gradient",
            "type": "path",
            "data": "M0 0 L 24.5 0 C 28 15, 30.5 33, 34 50 L0 50 Z",
            "viewBox": {
              "width": 90,
              "height": 50
            },
            "x": 0,
            "y": 0,
            "width": 90,
            "height": 50,
            "fill": {
              "type": "linear",
              "angle": 135,
              "stops": [
                {
                  "offset": 0,
                  "color": "#4A6BC4"
                },
                {
                  "offset": 1,
                  "color": "#2A4596"
                }
              ]
            },
            "stroke": null,
            "stroke_width_mm": 0,
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "back_photo",
            "type": "img",
            "asset_code": "img_1",
            "fit": "cover",
            "focal_y": 0.25,
            "x": 5,
            "y": 5,
            "width": 17,
            "height": 21,
            "corner_radius_mm": 2.5,
            "border_width_mm": 0.6,
            "border_color": "#FFFFFF",
            "shadow": {
              "color": "#000000",
              "blur": 2,
              "offsetX": 0.8,
              "offsetY": 0.8,
              "opacity": 0.35
            },
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "back_mini_logo",
            "type": "img",
            "asset_code": "img_2",
            "fit": "contain",
            "x": 5,
            "y": 37,
            "width": 8,
            "height": 8,
            "corner_radius_mm": 1.8,
            "border_width_mm": 0.4,
            "border_color": "#FFFFFF",
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "back_brand_capai",
            "type": "text",
            "text": "CAPAI",
            "x": 14.5,
            "y": 36.5,
            "width": 20,
            "height": 2.5,
            "font_size_pt": 6,
            "font_family": "Montserrat",
            "font_weight": 800,
            "color": "#FFFFFF",
            "align": "left",
            "line_height": 1,
            "letter_spacing_mm": 0.2,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          },
          {
            "id": "back_brand_webdev",
            "type": "text",
            "text": "WEB DEV",
            "x": 14.5,
            "y": 39,
            "width": 20,
            "height": 1.5,
            "font_size_pt": 4.3,
            "font_family": "Montserrat",
            "font_weight": 600,
            "color": "#FFFFFF",
            "align": "left",
            "line_height": 1.35,
            "letter_spacing_mm": 0.3,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          },
          {
            "id": "back_name",
            "type": "text",
            "text": "AMID HAQVERDIYEV",
            "x": 41,
            "y": 5,
            "width": 44.5,
            "height": 2.5,
            "font_size_pt": 9.4,
            "font_family": "Montserrat",
            "font_weight": 800,
            "color": "#1F2E5C",
            "align": "left",
            "line_height": 1.05,
            "letter_spacing_mm": 0,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          },
          {
            "id": "back_role",
            "type": "text",
            "text": "Fullstack & Frontend\nWeb Developer",
            "x": 41,
            "y": 8,
            "width": 44.5,
            "height": 2.5,
            "font_size_pt": 4.1,
            "font_family": "Montserrat",
            "font_weight": 600,
            "color": "#7A8BB5",
            "align": "left",
            "line_height": 1.3,
            "letter_spacing_mm": 0.18,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          },
          {
            "id": "skill_1",
            "type": "chip",
            "text": "Laravel",
            "font_family": "Montserrat",
            "font_size_pt": 3.8,
            "font_weight": 600,
            "color": "#3D5DB5",
            "bg_fill": "#EEF2FB",
            "border_color": "#C5CFEB",
            "corner_radius_mm": 1,
            "x": 41,
            "y": 11.5,
            "width": 10,
            "height": 1.5,
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "skill_2",
            "type": "chip",
            "text": "React",
            "font_family": "Montserrat",
            "font_size_pt": 3.8,
            "font_weight": 600,
            "color": "#3D5DB5",
            "bg_fill": "#EEF2FB",
            "border_color": "#C5CFEB",
            "corner_radius_mm": 1,
            "x": 51.5,
            "y": 11.5,
            "width": 8,
            "height": 1.5,
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "skill_3",
            "type": "chip",
            "text": "TypeScript",
            "font_family": "Montserrat",
            "font_size_pt": 3.8,
            "font_weight": 600,
            "color": "#3D5DB5",
            "bg_fill": "#EEF2FB",
            "border_color": "#C5CFEB",
            "corner_radius_mm": 1,
            "x": 60,
            "y": 11.5,
            "width": 12.5,
            "height": 1.5,
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "skill_4",
            "type": "chip",
            "text": "Next.js",
            "font_family": "Montserrat",
            "font_size_pt": 3.8,
            "font_weight": 600,
            "color": "#3D5DB5",
            "bg_fill": "#EEF2FB",
            "border_color": "#C5CFEB",
            "corner_radius_mm": 1,
            "x": 73,
            "y": 11.5,
            "width": 10,
            "height": 1.5,
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "divider",
            "type": "divider",
            "x": 41,
            "y": 14.3,
            "width": 10,
            "height": 0.25,
            "fill": "#3D5DB5",
            "stroke": null,
            "stroke_width_mm": 0,
            "opacity": 1,
            "rotation": 0
          },
          {
            "id": "contact_1",
            "type": "text",
            "text": "+994 50 000 00 00",
            "x": 41,
            "y": 16,
            "width": 44,
            "height": 1.6,
            "font_size_pt": 4.5,
            "font_family": "Montserrat",
            "font_weight": 500,
            "color": "#1F2E5C",
            "align": "left",
            "line_height": 1,
            "letter_spacing_mm": 0,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          },
          {
            "id": "contact_2",
            "type": "text",
            "text": "amid@example.az",
            "x": 41,
            "y": 18,
            "width": 44,
            "height": 1.6,
            "font_size_pt": 4.5,
            "font_family": "Montserrat",
            "font_weight": 500,
            "color": "#1F2E5C",
            "align": "left",
            "line_height": 1,
            "letter_spacing_mm": 0,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          },
          {
            "id": "contact_3",
            "type": "text",
            "text": "capai.az",
            "x": 41,
            "y": 20,
            "width": 44,
            "height": 1.6,
            "font_size_pt": 4.5,
            "font_family": "Montserrat",
            "font_weight": 500,
            "color": "#1F2E5C",
            "align": "left",
            "line_height": 1,
            "letter_spacing_mm": 0,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          },
          {
            "id": "contact_4",
            "type": "text",
            "text": "Bakı, Azərbaycan",
            "x": 41,
            "y": 22,
            "width": 44,
            "height": 1.6,
            "font_size_pt": 4.5,
            "font_family": "Montserrat",
            "font_weight": 500,
            "color": "#1F2E5C",
            "align": "left",
            "line_height": 1,
            "letter_spacing_mm": 0,
            "opacity": 1,
            "font_style": "normal", "rotation": 0
          }
        ]
      }
    ]
  }
};