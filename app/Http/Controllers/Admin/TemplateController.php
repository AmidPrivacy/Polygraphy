<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\TemplateResource;
use App\Models\Design;
use App\Services\Layout\LayoutFactory;
use App\Services\Layout\LayoutSchema;
use App\Services\Layout\LayoutValidator;
use App\Services\Template\TemplateSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Designs customers agreed to share (for the checkout discount). Approving makes a
 * cleaned copy that becomes the template; the customer's design, which their order
 * prints from, is never changed.
 */
class TemplateController extends Controller
{
    /**
     * Shared customer designs, waiting first (?status=pending|approved to filter).
     */
    public function index(Request $request): AnonymousResourceCollection|Response
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:pending,approved'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $designs = Design::query()
            ->where('share_as_template', true)
            ->whereNull('template_source_id')
            ->when($validated['status'] ?? null, fn (Builder $q, string $s) => $q->where('template_approved', $s === 'approved'))
            ->with(['templateCopy:id,template_source_id', 'product:id,name_az'])
            ->orderBy('template_approved')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 25))
            ->withQueryString();

        if ($request->expectsJson()) {
            return TemplateResource::collection($designs);
        }

        return Inertia::render('admin/templates/index', [
            'templates' => TemplateResource::collection($designs),
            'filters' => (object) array_intersect_key($validated, ['status' => true]),
        ]);
    }

    /**
     * Review page: the customer's design next to what approval publishes (or, once
     * approved, the published copy).
     */
    public function show(Design $design, TemplateSanitizer $sanitizer): Response
    {
        $this->ensureShared($design);
        $design->load(['templateCopy', 'product:id,name_az']);
        $result = $sanitizer->sanitize($design->layout_json);

        return Inertia::render('admin/templates/show', [
            // resolve(): a plain object, not wrapped in "data" like an API response.
            'template' => TemplateResource::make($design)->resolve(),
            'original' => $design->layout_json,
            'cleaned' => $design->templateCopy->layout_json ?? $result['layout'],
            'findings' => $design->templateCopy === null ? $result['findings'] : [],
        ]);
    }

    /**
     * What approval would publish: the cleaned layout and every change made to it.
     */
    public function preview(Design $design, TemplateSanitizer $sanitizer): JsonResponse
    {
        $this->ensureShared($design);
        $result = $sanitizer->sanitize($design->layout_json);

        return response()->json(['data' => [
            'layout_json' => $result['layout'],
            'findings' => $result['findings'],
        ]]);
    }

    /**
     * Approve: publish a cleaned copy. Send layout_json to publish an admin-edited
     * version (e.g. a name or address replaced); it is cleaned and validated too.
     */
    public function approve(
        Request $request,
        Design $design,
        TemplateSanitizer $sanitizer,
        LayoutValidator $validator,
        LayoutFactory $factory,
    ): JsonResponse|RedirectResponse {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'layout_json' => ['nullable', 'array'],
        ]);

        [$copy, $findings] = DB::transaction(function () use ($validated, $design, $sanitizer, $validator, $factory): array {
            $locked = Design::query()->lockForUpdate()->findOrFail($design->id);
            $this->ensureShared($locked);

            if ($locked->template_approved) {
                throw ValidationException::withMessages(['design' => 'Bu dizayn artıq şablon kimi təsdiqlənib.']);
            }

            // Physical sizes always come from the product.
            $source = array_merge($validated['layout_json'] ?? $locked->layout_json, [
                'version' => LayoutSchema::VERSION,
                'unit' => 'mm',
                'canvas' => $factory->canvas($locked->product),
            ]);
            $result = $sanitizer->sanitize($source);

            // No images survive cleaning, so no asset codes are allowed.
            $errors = $validator->validate($result['layout'], $locked->product, [], enforceSafeZone: false);
            if ($errors !== []) {
                throw ValidationException::withMessages(['layout_json' => $errors]);
            }

            $now = now();
            $copy = Design::create([
                'session_token' => Design::TEMPLATE_SESSION,
                'product_id' => $locked->product_id,
                'title' => trim((string) ($validated['title'] ?? '')) ?: $locked->title,
                'layout_json' => $result['layout'],
                'ai_generations_limit' => 0,
                'share_as_template' => true,
                'template_approved' => true,
                'template_approved_at' => $now,
                'template_source_id' => $locked->id,
            ]);
            $locked->update(['template_approved' => true, 'template_approved_at' => $now]);

            return [$copy, $result['findings']];
        });

        if (! $request->expectsJson()) {
            Inertia::flash('toast', 'Şablon təsdiqləndi və dərc edildi.');

            return to_route('admin.templates.show', $design);
        }

        return TemplateResource::make($copy)
            ->additional(['findings' => $findings])
            ->response()
            ->setStatusCode(201);
    }

    /** Only designs a customer agreed to share, and not template copies themselves. */
    private function ensureShared(Design $design): void
    {
        abort_unless($design->share_as_template && $design->template_source_id === null, 404);
    }
}
