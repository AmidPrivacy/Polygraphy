<?php

namespace App\Http\Controllers\Dev;

use App\Http\Middleware\ResolveSessionToken;
use App\Models\Design;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MockDesignController
{
    public function create(Request $request, string $key): RedirectResponse
    {
        // Only available in local/testing
        if (!app()->isLocal()) {
            abort(403, 'Mock designs only available in local mode');
        }

        // Load mock data
        $mockFile = storage_path('mock-api-responses.json');
        if (!file_exists($mockFile)) {
            abort(404, 'Mock API file not found');
        }

        $mockData = json_decode(file_get_contents($mockFile), true);
        if (!isset($mockData[$key])) {
            abort(404, "Mock design '$key' not found in mock-api-responses.json");
        }

        $response = $mockData[$key];
        $pages = $response['pages'] ?? [];

        \Illuminate\Support\Facades\Log::info('MockDesignController: Creating design from mock', [
            'key' => $key,
            'pages_count' => count($pages),
            'page_0_elements' => count($pages[0]['elements'] ?? []) ?? 0,
            'page_1_elements' => count($pages[1]['elements'] ?? []) ?? 0,
        ]);

        // Get or create product
        $product = Product::first() ?? Product::create([
            'name_en' => 'Test Product',
            'name_az' => 'Test Product',
            'width_mm' => 90,
            'height_mm' => 50,
            'bleed_mm' => 2,
            'safe_margin_mm' => 4,
        ]);

        // Create design with mock data - preserve full structure
        // Use a dev-specific token so the show() method can allow any session
        $layoutJson = [
            'schemaVersion' => 2,
            'canvas' => [
                'width_mm' => 90,
                'height_mm' => 50,
                'bleed_mm' => 2,
                'safe_margin_mm' => 4,
            ],
            'pages' => $pages,
        ];

        $design = Design::create([
            'product_id' => $product->id,
            'session_token' => 'dev-mock-' . $key . '-' . uniqid(),
            'layout_json' => $layoutJson,
        ]);

        \Illuminate\Support\Facades\Log::info('MockDesignController: Design created', [
            'design_id' => $design->id,
            'mock_key' => $key,
            'layout_pages' => count($design->layout_json['pages'] ?? []),
        ]);

        return redirect("/editor?design={$design->id}");
    }
}
