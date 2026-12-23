<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveSessionToken;
use App\Http\Requests\Api\ExtractHtmlLayoutRequest;
use App\Http\Requests\Api\GenerateDesignRequest;
use App\Http\Requests\Api\SaveLocalDesignRequest;
use App\Http\Requests\Api\StoreDesignRequest;
use App\Http\Resources\DesignResource;
use App\Models\Asset;
use App\Models\Design;
use App\Models\Product;
use App\Services\Ai\AiDesignService;
use App\Services\Layout\LayoutFactory;
use App\Services\Layout\LayoutSchema;
use App\Services\Layout\LayoutValidator;
use App\Services\Layout\HtmlToLayoutConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DesignController extends Controller
{
    /**
     * Create a blank design for the editor (no AI involved).
     */
    public function store(StoreDesignRequest $request, LayoutFactory $factory): JsonResponse
    {
        $product = Product::query()->findOrFail($request->integer('product_id'));

        $design = Design::create([
            'session_token' => ResolveSessionToken::of($request),
            'user_id' => $request->user()?->id,
            'product_id' => $product->id,
            'layout_json' => $factory->blank($product, $request->input('sides') === 'single' ? 1 : 2),
        ] + $request->safe()->only('title'));

        return DesignResource::make($design)->response()->setStatusCode(201);
    }

    public function show(Request $request, Design $design): DesignResource
    {
        // Allow dev-mock designs in local mode (bypass session check)
        $isDevMock = app()->isLocal() && str_starts_with($design->session_token, 'dev-mock-');

        // Otherwise require session token to match
        abort_unless($isDevMock || $design->session_token === ResolveSessionToken::of($request), 404);

        return DesignResource::make($design);
    }

    public function generateAi(GenerateDesignRequest $request, AiDesignService $service): JsonResponse
    {
        $token = ResolveSessionToken::of($request);

        $design = $request->filled('design_id')
            ? Design::query()->where('session_token', $token)->findOrFail($request->integer('design_id'))
            : null;
        $product = $design->product ?? Product::query()->findOrFail($request->integer('product_id'));

        $pageCount = match ($request->input('sides')) {
            'single' => 1,
            'double' => 2,
            default => $design !== null ? max(1, min(2, count($design->layout_json['pages'] ?? []))) : 2,
        };

        // MOCK MODE: Generate clean test elements
        if (env('MOCK_AI_RESPONSE') === 'true') {
            $design->update(['layout_json' => [
                'version' => 1,
                'unit' => 'mm',
                'canvas' => [
                    'width_mm' => 90,
                    'height_mm' => 50,
                    'bleed_mm' => 2,
                    'safe_margin_mm' => 4,
                ],
                'pages' => [
                    [
                        'side' => 'front',
                        'background' => '#FFFFFF',
                        'elements' => [
                            ['id' => 'title_1', 'type' => 'text', 'text' => 'Your Name', 'x' => 4, 'y' => 4, 'width' => 82, 'height' => 10, 'font_size_pt' => 24, 'font_family' => 'Inter', 'font_weight' => 700, 'color' => '#1A1A1A', 'align' => 'left', 'line_height' => 1.2, 'letter_spacing_mm' => 0, 'opacity' => 1, 'rotation' => 0],
                            ['id' => 'subtitle_1', 'type' => 'text', 'text' => 'Your Title', 'x' => 4, 'y' => 16, 'width' => 82, 'height' => 6, 'font_size_pt' => 12, 'font_family' => 'Inter', 'font_weight' => 400, 'color' => '#666666', 'align' => 'left', 'line_height' => 1.2, 'letter_spacing_mm' => 0, 'opacity' => 1, 'rotation' => 0],
                        ],
                    ],
                    [
                        'side' => 'back',
                        'background' => '#FFFFFF',
                        'elements' => [
                            ['id' => 'title_2', 'type' => 'text', 'text' => 'Contact Info', 'x' => 4, 'y' => 4, 'width' => 82, 'height' => 10, 'font_size_pt' => 18, 'font_family' => 'Inter', 'font_weight' => 700, 'color' => '#1A1A1A', 'align' => 'left', 'line_height' => 1.2, 'letter_spacing_mm' => 0, 'opacity' => 1, 'rotation' => 0],
                            ['id' => 'info_1', 'type' => 'text', 'text' => 'email@example.com', 'x' => 4, 'y' => 18, 'width' => 82, 'height' => 6, 'font_size_pt' => 11, 'font_family' => 'Inter', 'font_weight' => 400, 'color' => '#333333', 'align' => 'left', 'line_height' => 1.2, 'letter_spacing_mm' => 0, 'opacity' => 1, 'rotation' => 0],
                        ],
                    ],
                ],
            ]]);

            return DesignResource::make($design)
                ->additional(['meta' => [
                    'used_fallback' => false,
                    'ai_generations' => $request->user()->refresh()->aiAllowance(),
                    'debug' => ['layout_mode' => 'mock', 'layout_generator' => 'Mock Elements'],
                ]]);
        }

        // Claude can take a while; allow for the HTTP timeout plus one retry.
        set_time_limit((int) config('services.anthropic.timeout') * 2 + 30);

        // ✅ Load user's assets with full metadata (URLs, dimensions)
        $assetCodes = $request->has('asset_codes')
            ? $request->collect('asset_codes')->map(fn (string $code) => $code)->all()
            : null;
        $assets = $assetCodes
            ? Asset::query()
                ->where('session_token', $token)
                ->whereIn('asset_code', $assetCodes)
                ->get(['asset_code', 'disk', 'file_path', 'width_px', 'height_px', 'aspect_ratio', 'has_alpha'])
                ->map(fn ($asset) => [
                    'asset_code' => $asset->asset_code,
                    'url' => $asset->url(),
                    'width_px' => $asset->width_px,
                    'height_px' => $asset->height_px,
                    'aspect_ratio' => $asset->aspect_ratio,
                    'has_alpha' => $asset->has_alpha,
                ])
                ->toArray()
            : [];

        $result = $service->generate(
            $token,
            $design,
            $product,
            $request->string('prompt')->trim()->toString(),
            $pageCount,
            $assetCodes,
            $request->user(),
            [
                'style' => $request->input('style'),
                'language' => $request->input('language'),
                'content' => $request->safe()->only('content')['content'] ?? [],
                'assets' => $assets, // ✅ Pass full asset data
                'model' => $request->input('model', 'opus'), // ✅ AI model selection (haiku, sonnet, opus)
            ],
        );

        $layoutMode = env('ANTHROPIC_LAYOUT_MODE', 'json');

        // Create asset map: asset_code → url for frontend image resolution
        $assetMap = collect($assets)->mapWithKeys(fn ($asset) => [
            $asset['asset_code'] => $asset['url']
        ])->all();

        // Validate content against user input
        $contentWarnings = [];
        $prompt = $request->string('prompt')->trim()->toString();
        $parsedSource = null;

        if ($result->design->layout_json) {
            $userInput = [
                'name' => $request->safe()->only('content')['content']['name'] ?? null,
                'title' => $request->safe()->only('content')['content']['title'] ?? null,
                'skills' => $request->safe()->only('content')['content']['skills'] ?? [],
                'contacts' => $request->safe()->only('content')['content']['contacts'] ?? [],
                'asset_codes' => $assetCodes,
            ];
            $contentWarnings = \App\Services\Ai\ContentValidator::validate(
                $result->design->layout_json,
                $userInput
            );

            // C.9: Parse skills/contacts from prompt text
            $parsedSource = \App\Services\Ai\ContentValidator::parsePromptSource($prompt);
        }

        return DesignResource::make($result->design)
            ->additional(['meta' => [
                'used_fallback' => $result->usedFallback,
                'ai_generations' => $request->user()->refresh()->aiAllowance(),
                'assets_map' => $assetMap, // ✅ asset_code → URL mapping for image resolution
                'debug' => [
                    'layout_mode' => $layoutMode,
                    'layout_generator' => $layoutMode === 'html' ? 'HtmlLayoutService' : 'ClaudeLayoutService',
                    'source' => $parsedSource ?? $result->debugSource,
                    'content_warnings' => $contentWarnings,
                ],
            ]])
            ->response()
            ->setStatusCode($result->created ? 201 : 200);
    }

    public function saveLocal(
        SaveLocalDesignRequest $request,
        Design $design,
        LayoutValidator $validator,
        LayoutFactory $factory,
    ): DesignResource {
        $token = ResolveSessionToken::of($request);
        abort_unless($design->session_token === $token, 404);

        // The canvas always comes from the product; the client cannot change physical sizes.
        $layout = array_merge($request->validated('layout_json'), [
            'version' => LayoutSchema::VERSION,
            'unit' => 'mm',
            'canvas' => $factory->canvas($design->product),
        ]);

        $assetCodes = Asset::query()->where('session_token', $token)->get(['asset_code'])
            ->map(fn (Asset $a) => $a->asset_code)->all();
        $errors = $validator->validate($layout, $design->product, $assetCodes, enforceSafeZone: false);

        if ($errors !== []) {
            throw ValidationException::withMessages(['layout_json' => $errors]);
        }

        $design->fill(['layout_json' => $layout] + $request->safe()->only('title'))->save();
        $design->increment('local_saves_count');

        return DesignResource::make($design);
    }

    /**
     * Extract Konva elements from frontend-rendered HTML DOM.
     * Frontend renders Claude's HTML, extracts geometry via getBoundingClientRect,
     * sends extracted elements here for validation and storage.
     */
    public function extractHtmlLayout(Design $design, ExtractHtmlLayoutRequest $request, HtmlToLayoutConverter $converter): JsonResponse
    {
        $token = ResolveSessionToken::of($request);
        abort_unless($design->session_token === $token, 404);

        $elements = $request->validated('elements');
        $page = $request->string('page')->toString();

        // Convert extracted HTML DOM to Konva layout
        $layoutPage = $converter->convert(
            $elements,
            (float) $design->product->width_mm,
            (float) $design->product->height_mm,
            $page,
        );

        return response()->json([
            'page' => $layoutPage,
        ], 200);
    }
}
