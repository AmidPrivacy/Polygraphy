<?php

return [

    // Raster resolution of the print file.
    'dpi' => (int) env('PRINT_DPI', 300),

    // Where finished PDFs go; orders.print_file_path is relative to this disk.
    'disk' => env('PRINT_DISK', 'local'),
    'directory' => 'print-files',

    // TTF files: {fonts_path}/{Family}/{FamilyNoSpaces}-{Style}.ttf,
    // e.g. resources/fonts/Open Sans/OpenSans-SemiBoldItalic.ttf
    'fonts_path' => env('PRINT_FONTS_PATH', resource_path('fonts')),

];
