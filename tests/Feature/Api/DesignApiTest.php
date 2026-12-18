<?php

namespace Tests\Feature\Api;

use App\Models\AiGenerationLog;
use App\Models\Asset;
use App\Models\Design;
use App\Models\Product;
use App\Models\User;
use App\Services\Ai\GeneratedLayout;
use App\Services\Ai\LayoutGenerator;
use App\Services\Layout\LayoutFactory;
use App\Services\Layout\LayoutSchema;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DesignApiTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'sessiontoken0000000000000000000000000000000000000000000000000001';

    private Product $card;

    private User $user;

    /** @var array{calls: int, result: GeneratedLayout} */
    private array $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        $this->card = Product::where('slug', 'business-card')->firstOrFail();
        $this->withHeader('X-Session-Token', self::TOKEN);
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->fakeGenerator(new GeneratedLayout($this->validPages(), inputTokens: 1200, outputTokens: 800));
    }

    public function test_products_list_active_products_without_cost_price(): void
    {
        $response = $this->getJson('/api/products')->assertOk();

        $response->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'business-card')
            ->assertJsonPath('data.0.width_mm', 90)
            ->assertJsonCount(3, 'data.0.variants')
            ->assertJsonPath('data.0.variants.1.price_with_template_discount_azn', '27.00');
        $this->assertStringNotContainsString('printshop_cost', $response->getContent());
    }

    public function test_a_session_token_is_issued_when_missing(): void
    {
        $token = $this->withHeaders(['X-Session-Token' => ''])->getJson('/api/products')->headers->get('X-Session-Token');

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', (string) $token);
    }

    public function test_uploads_get_sequential_asset_codes_per_session(): void
    {
        Storage::fake('public');

        $this->postJson('/api/assets', ['file' => UploadedFile::fake()->image('logo.png', 400, 200)])
            ->assertCreated()
            ->assertJsonPath('data.asset_code', 'img_1')
            ->assertJsonPath('data.width_px', 400)
            ->assertJsonPath('data.height_px', 200);
        $this->postJson('/api/assets', ['file' => UploadedFile::fake()->image('photo.webp', 100, 100)])
            ->assertJsonPath('data.asset_code', 'img_2');
        $this->withHeaders(['X-Session-Token' => str_repeat('b', 64)])
            ->postJson('/api/assets', ['file' => UploadedFile::fake()->image('other.jpg', 50, 50)])
            ->assertJsonPath('data.asset_code', 'img_1');

        Storage::disk('public')->assertExists(Asset::firstOrFail()->file_path);
    }

    public function test_uploads_reject_other_file_types(): void
    {
        Storage::fake('public');

        $this->postJson('/api/assets', ['file' => UploadedFile::fake()->image('anim.gif')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_uploads_are_limited_to_6000_pixels_per_side(): void
    {
        Storage::fake('public');

        $this->postJson('/api/assets', ['file' => UploadedFile::fake()->image('wide.png', 6000, 20)])
            ->assertCreated()
            ->assertJsonPath('data.width_px', 6000);

        $this->postJson('/api/assets', ['file' => UploadedFile::fake()->image('too-wide.png', 6001, 20)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Şəkil ən az 16×16, ən çox 6000×6000 piksel ola bilər.']);
        $this->postJson('/api/assets', ['file' => UploadedFile::fake()->image('too-tall.jpg', 20, 6001)])
            ->assertUnprocessable();
    }

    public function test_generate_ai_creates_a_design_and_logs_usage(): void
    {
        $this->makeAsset('img_1');

        $response = $this->postJson('/api/designs/generate-ai', [
            'product_id' => $this->card->id,
            'prompt' => 'Minimalist vizitka, tünd göy fon',
        ])->assertCreated();

        $response->assertJsonPath('meta.used_fallback', false)
            ->assertJsonPath('data.ai_generations_used', 1)
            ->assertJsonPath('meta.ai_generations', ['used' => 1, 'limit' => 2, 'remaining' => 1])
            ->assertJsonPath('data.layout_json.canvas.width_mm', 90)
            ->assertJsonPath('data.layout_json.pages.0.elements.2.asset_code', 'img_1');

        $log = AiGenerationLog::sole();
        $this->assertFalse($log->used_fallback);
        $this->assertSame(1, $log->attempt_number);
        $this->assertSame($this->user->id, $log->user_id);
        $this->assertSame(1200, $log->input_tokens);
        $this->assertSame('0.020800', $log->estimated_cost_usd); // 1200 * $4 + 800 * $20 per 1M
    }

    public function test_invalid_ai_layout_falls_back_and_refunds_the_attempt(): void
    {
        $pages = $this->validPages();
        $pages[0]['elements'][1]['x'] = 1; // text inside the 4 mm safe margin
        $this->fakeGenerator(new GeneratedLayout($pages, inputTokens: 900, outputTokens: 400));

        $response = $this->postJson('/api/designs/generate-ai', [
            'product_id' => $this->card->id,
            'prompt' => 'Vizitka',
        ])->assertCreated();

        $response->assertJsonPath('meta.used_fallback', true)
            ->assertJsonPath('data.ai_generations_used', 0)
            ->assertJsonPath('meta.ai_generations.remaining', 2)
            ->assertJsonPath('data.layout_json.pages.0.elements.0.id', 'headline_1');

        $log = AiGenerationLog::sole();
        $this->assertTrue($log->used_fallback);
        $this->assertStringContainsString('safe zone', (string) $log->error_message);
        $this->assertSame(900, $log->input_tokens);
    }

    public function test_api_failure_keeps_the_existing_layout(): void
    {
        $design = $this->makeDesign();
        $before = $design->layout_json;
        $this->fakeGenerator(GeneratedLayout::failed('Claude connection error'));

        $this->postJson('/api/designs/generate-ai', ['design_id' => $design->id, 'prompt' => 'Rəngi dəyiş'])
            ->assertOk()
            ->assertJsonPath('meta.used_fallback', true)
            ->assertJsonPath('data.layout_json', $before);
    }

    public function test_generate_ai_stops_at_the_limit_without_calling_claude(): void
    {
        $this->user->forceFill(['ai_generations_used' => 2])->save();
        $design = $this->makeDesign();

        $this->postJson('/api/designs/generate-ai', ['design_id' => $design->id, 'prompt' => 'Yenidən'])
            ->assertStatus(429)
            ->assertJsonPath('ai_generations', ['used' => 2, 'limit' => 2, 'remaining' => 0]);
        // A new design is not created either.
        $this->postJson('/api/designs/generate-ai', ['product_id' => $this->card->id, 'prompt' => 'Yeni'])
            ->assertStatus(429);

        $this->assertSame(0, $this->fake['calls']);
        $this->assertSame(0, AiGenerationLog::count());
        $this->assertSame(1, Design::count());
    }

    public function test_guests_cannot_generate(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/designs/generate-ai', ['product_id' => $this->card->id, 'prompt' => 'Vizitka'], ['X-Session-Token' => self::TOKEN])
            ->assertUnauthorized();

        $this->assertSame(0, $this->fake['calls']);
        $this->assertSame(0, Design::count());
    }

    public function test_the_allowance_is_per_account_across_designs(): void
    {
        $this->assertSame(['used' => 0, 'limit' => 2, 'remaining' => 2], User::factory()->create()->refresh()->aiAllowance());
        $this->makeAsset('img_1'); // the fake layout uses it; otherwise it falls back (refunded)

        $this->postJson('/api/designs/generate-ai', ['product_id' => $this->card->id, 'prompt' => 'Birinci'])->assertCreated();
        $this->postJson('/api/designs/generate-ai', ['product_id' => $this->card->id, 'prompt' => 'İkinci'])
            ->assertCreated()
            ->assertJsonPath('meta.ai_generations.remaining', 0);
        $this->postJson('/api/designs/generate-ai', ['product_id' => $this->card->id, 'prompt' => 'Üçüncü'])->assertStatus(429);

        $this->assertSame(2, $this->user->refresh()->ai_generations_used);
        $this->assertSame(2, AiGenerationLog::where('user_id', $this->user->id)->count());
    }

    public function test_designs_of_other_sessions_are_not_found(): void
    {
        $design = $this->makeDesign(['session_token' => str_repeat('c', 64)]);

        $this->postJson('/api/designs/generate-ai', ['design_id' => $design->id, 'prompt' => 'Salam'])->assertNotFound();
        $this->putJson("/api/designs/{$design->id}/local", ['layout_json' => $design->layout_json])->assertNotFound();
    }

    public function test_local_save_stores_layout_and_counts_saves(): void
    {
        $design = $this->makeDesign();
        $layout = $design->layout_json;
        $layout['canvas']['width_mm'] = 500; // ignored: the canvas comes from the product
        $layout['pages'][0]['elements'][] = [
            'id' => 'note_1', 'type' => 'text', 'x' => 2, 'y' => 40, 'width' => 30, 'height' => 5,
            'text' => 'Kənarda', 'font_family' => 'Inter', 'font_size_pt' => 7, 'color' => '#000000',
        ];

        $this->putJson("/api/designs/{$design->id}/local", ['layout_json' => $layout, 'title' => 'Mənim vizitkam'])
            ->assertOk()
            ->assertJsonPath('data.local_saves_count', 1)
            ->assertJsonPath('data.title', 'Mənim vizitkam')
            ->assertJsonPath('data.layout_json.canvas.width_mm', 90)
            ->assertJsonPath('data.layout_json.pages.0.elements.1.id', 'note_1');

        $this->assertSame(0, $this->fake['calls']);
    }

    public function test_local_save_rejects_invalid_layouts(): void
    {
        $design = $this->makeDesign();
        $layout = $design->layout_json;
        $layout['pages'][0]['elements'][] = [
            'id' => 'logo_9', 'type' => 'img', 'x' => 5, 'y' => 5, 'width' => 10, 'height' => 10, 'asset_code' => 'img_404',
        ];

        $this->putJson("/api/designs/{$design->id}/local", ['layout_json' => $layout])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layout_json');
        $this->assertSame(0, $design->refresh()->local_saves_count);
    }

    public function test_claude_schema_is_valid_for_strict_structured_outputs(): void
    {
        $check = function (array $node) use (&$check): void {
            if (($node['type'] ?? null) === 'object') {
                $this->assertFalse($node['additionalProperties']);
                $this->assertEqualsCanonicalizing(array_keys($node['properties']), $node['required']);
            }
            foreach ([...($node['properties'] ?? []), ...($node['anyOf'] ?? []), ...isset($node['items']) ? [$node['items']] : []] as $child) {
                $check($child);
            }
        };

        $check(LayoutSchema::forClaude());
    }

    private function fakeGenerator(GeneratedLayout $result): void
    {
        $this->fake = ['calls' => 0, 'result' => $result];
        $fake = &$this->fake;

        $this->app->instance(LayoutGenerator::class, new class($fake) implements LayoutGenerator
        {
            /** @param array{calls: int, result: GeneratedLayout} $state */
            public function __construct(private array &$state) {}

            public function generate(Product $product, int $pageCount, string $prompt, array $assets, ?array $existingPages, array $brief = []): GeneratedLayout
            {
                $this->state['calls']++;

                return $this->state['result'];
            }
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function validPages(): array
    {
        return [
            ['side' => 'front', 'background' => '#FFFFFF', 'elements' => [
                ['type' => 'rect', 'id' => 'bg_1', 'x' => -2, 'y' => -2, 'width' => 94, 'height' => 54, 'opacity' => 1, 'rotation' => 0,
                    'fill' => '#0F2A4A', 'stroke' => null, 'stroke_width_mm' => 0, 'radius_mm' => 0],
                ['type' => 'text', 'id' => 'name_1', 'x' => 6, 'y' => 28, 'width' => 78, 'height' => 8, 'opacity' => 1, 'rotation' => 0,
                    'text' => 'Əli Məmmədov', 'font_family' => 'Montserrat', 'font_size_pt' => 14, 'font_weight' => 700,
                    'font_style' => 'normal', 'color' => '#FFFFFF', 'align' => 'left', 'line_height' => 1.2, 'letter_spacing_mm' => 0],
                ['type' => 'img', 'id' => 'logo_1', 'x' => 6, 'y' => 6, 'width' => 18, 'height' => 18, 'opacity' => 1, 'rotation' => 0,
                    'asset_code' => 'img_1', 'fit' => 'contain'],
            ]],
            ['side' => 'back', 'background' => '#FFFFFF', 'elements' => []],
        ];
    }

    private function makeAsset(string $code): Asset
    {
        return Asset::create([
            'session_token' => self::TOKEN, 'asset_code' => $code, 'original_name' => 'logo.png',
            'file_path' => "assets/{$code}.png", 'mime_type' => 'image/png', 'file_size_bytes' => 100,
            'width_px' => 200, 'height_px' => 200,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeDesign(array $attributes = []): Design
    {
        return Design::create($attributes + [
            'session_token' => self::TOKEN,
            'product_id' => $this->card->id,
            'layout_json' => app(LayoutFactory::class)->fallback($this->card, 2, null),
        ]);
    }
}
