<?php

namespace Tests\Feature;

use App\Models\AiGenerationLog;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Ai\GeneratedLayout;
use App\Services\Ai\LayoutGenerator;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The whole ÇapAI flow for each product, through the real HTTP endpoints:
 * upload → AI layout → local edit → order with template discount →
 * payment → production → 300 DPI print PDF → template approval.
 * Claude is replaced by a fake; the print PDF is really rendered.
 */
class FullWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'workflowtoken000000000000000000000000000000000000000000000000001';

    /** @var array{calls: int, brief: array<string, mixed>|null} */
    private array $claude = ['calls' => 0, 'brief' => null];

    private string $fontsDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        Storage::fake('public');
        Storage::fake(config('print.disk'));

        // Any TTF stands in for Montserrat so text can be rendered into the PDF.
        $this->fontsDir = sys_get_temp_dir().'/print-fonts-'.uniqid();
        $system = collect(['C:/Windows/Fonts/arial.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'])->first(fn ($f) => is_file($f));
        if ($system === null) {
            $this->markTestSkipped('No system TTF font available to render text.');
        }
        mkdir($this->fontsDir.'/Montserrat', 0777, true);
        copy($system, $this->fontsDir.'/Montserrat/Montserrat-Regular.ttf');
        config(['print.fonts_path' => $this->fontsDir]);
    }

    /**
     * @return array<string, array{string, float, float}>
     */
    public static function products(): array
    {
        return [
            'business card 90x50' => ['business-card', 90.0, 50.0],
            'A5 flyer 148x210' => ['flyer-a5', 148.0, 210.0],
        ];
    }

    #[DataProvider('products')]
    public function test_full_workflow(string $slug, float $width, float $height): void
    {
        $product = Product::where('slug', $slug)->firstOrFail();
        $this->assertSame([$width, $height], [(float) $product->width_mm, (float) $product->height_mm]);
        $this->fakeClaude($product);
        $this->withHeader('X-Session-Token', self::TOKEN);
        $this->actingAs(User::factory()->create()); // AI needs an account

        // 1. Image upload → img_1 with pixel size and a public URL.
        $this->postJson('/api/assets', ['file' => UploadedFile::fake()->image('logo.png', 400, 200)])
            ->assertCreated()
            ->assertJsonPath('data.asset_code', 'img_1')
            ->assertJsonPath('data.width_px', 400)
            ->assertJsonPath('data.height_px', 200)
            ->assertJsonPath('data.url', fn (string $url) => str_contains($url, '/storage/assets/'));

        // 2. Structured content → AI layout (validated inside safe margins), one attempt used.
        $design = $this->postJson('/api/designs/generate-ai', [
            'product_id' => $product->id,
            'sides' => 'double',
            'style' => 'minimalist, tünd göy',
            'language' => 'az',
            'content' => [
                'headline' => 'Çap AI',
                'subheadline' => 'Onlayn çap',
                'contacts' => ['phone' => '+994 50 123 45 67', 'email' => 'info@capai.az'],
                'cta' => 'Sifariş et',
            ],
            'asset_codes' => ['img_1'],
        ])
            ->assertCreated()
            ->assertJsonPath('meta.used_fallback', false)
            ->assertJsonPath('data.ai_generations_used', 1)
            ->assertJsonPath('meta.ai_generations', ['used' => 1, 'limit' => 2, 'remaining' => 1])
            ->assertJsonPath('data.layout_json.unit', 'mm')
            ->assertJsonPath('data.layout_json.canvas.width_mm', fn ($v) => (float) $v === $width)
            ->assertJsonPath('data.layout_json.pages.0.elements.1.text', 'Çap AI')
            ->json('data');

        $this->assertSame(1, $this->claude['calls']);
        $this->assertSame('Çap AI', $this->claude['brief']['content']['headline']);
        $this->assertSame('minimalist, tünd göy', $this->claude['brief']['style']);
        $log = AiGenerationLog::sole();
        $this->assertFalse($log->used_fallback);
        $this->assertSame(1000, $log->input_tokens);

        // 3. Local canvas edit: saved, counted, and no AI involved.
        $layout = $design['layout_json'];
        $layout['pages'][0]['elements'][1]['text'] = 'Çap AI MMC';
        $this->putJson("/api/designs/{$design['id']}/local", ['layout_json' => $layout])
            ->assertOk()
            ->assertJsonPath('data.local_saves_count', 1)
            ->assertJsonPath('data.ai_generations_used', 1)
            ->assertJsonPath('data.layout_json.pages.0.elements.1.text', 'Çap AI MMC');
        $this->assertSame(1, $this->claude['calls']);
        $this->assertSame(1, AiGenerationLog::count());

        // 4. Order with the template discount; card-to-card awaits verification.
        $variant = $product->variants()->where('sides', 'double')->where('is_active', true)->orderBy('quantity')->firstOrFail();
        $discount = bcdiv(bcmul($variant->sell_price_azn, (string) $variant->template_discount_pct, 4), '100', 2);
        $order = $this->postJson('/api/orders', [
            'design_id' => $design['id'],
            'product_variant_id' => $variant->id,
            'customer_name' => 'Aysel Həsənova',
            'customer_phone' => '+994 50 123 45 67',
            'delivery_address' => 'Bakı, Nizami küç. 10',
            'payment_method' => 'card_to_card',
            'payment_note' => 'A. Həsənova, *1234',
            'share_as_template' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.base_price_azn', $variant->sell_price_azn)
            ->assertJsonPath('data.discount_amount_azn', $discount)
            ->assertJsonPath('data.total_price_azn', bcsub($variant->sell_price_azn, $discount, 2))
            ->assertJsonPath('data.payment_status', 'pending_verification')
            ->assertJsonPath('data.status', 'pending_confirmation')
            ->json('data');
        $this->assertNotSame('0.00', $discount);
        $order = Order::where('order_number', $order['order_number'])->sole();

        // 5. Print shop: payment confirmed → paid_at set.
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->postJson(route('admin.orders.mark-paid', $order))
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'paid');
        $this->assertNotNull($order->refresh()->paid_at);

        // 6. Confirm → the print PDF is rendered (queue is sync in tests).
        $this->actingAs($admin)->postJson(route('admin.orders.confirm', $order))
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');
        $order->refresh();
        $this->assertSame('print-files/'.$order->order_number.'.pdf', $order->print_file_path);

        // Bleed box = trim + 2 × bleed_mm; images at 300 DPI.
        $pdf = Storage::disk(config('print.disk'))->get($order->print_file_path);
        $bleed = (float) $product->bleed_mm;
        $boxW = $width + 2 * $bleed;
        $boxH = $height + 2 * $bleed;
        $pt = fn (float $mm) => rtrim(rtrim(sprintf('%.4F', $mm * 72 / 25.4), '0'), '.');
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString("/MediaBox [0 0 {$pt($boxW)} {$pt($boxH)}]", $pdf);
        $this->assertStringContainsString("/TrimBox [{$pt($bleed)} {$pt($bleed)} {$pt($width + $bleed)} {$pt($height + $bleed)}]", $pdf);
        $this->assertStringContainsString(
            sprintf('/Width %d /Height %d', round($boxW / 25.4 * 300), round($boxH / 25.4 * 300)),
            $pdf,
        );

        // 7. Production steps, one at a time.
        foreach (['printing', 'ready', 'shipped'] as $status) {
            $this->actingAs($admin)->postJson(route('admin.orders.status', $order), ['status' => $status])
                ->assertOk()
                ->assertJsonPath('data.status', $status);
        }
        $order->refresh();
        $this->assertNotNull($order->printed_at);
        $this->assertNotNull($order->shipped_at);

        // 8. PDF download.
        $this->actingAs($admin)->get(route('admin.orders.print-file', $order))
            ->assertOk()
            ->assertDownload($order->order_number.'.pdf');

        // 9. Template approval publishes a cleaned copy.
        $this->actingAs($admin)->postJson(route('admin.templates.approve', $order->design_id))
            ->assertCreated()
            ->assertJsonPath('data.template_approved', true);
        $this->assertTrue(Design::findOrFail($order->design_id)->template_approved);
    }

    public function test_the_second_generation_is_the_last(): void
    {
        $product = Product::where('slug', 'flyer-a5')->firstOrFail();
        $this->fakeClaude($product);
        $this->withHeader('X-Session-Token', self::TOKEN);
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/assets', ['file' => UploadedFile::fake()->image('logo.png', 400, 200)])->assertCreated();

        $id = $this->postJson('/api/designs/generate-ai', ['product_id' => $product->id, 'sides' => 'double', 'prompt' => 'Flayer'])
            ->assertCreated()
            ->json('data.id');
        $this->postJson('/api/designs/generate-ai', ['design_id' => $id, 'prompt' => 'Variant 2'])
            ->assertOk()
            ->assertJsonPath('meta.ai_generations.remaining', 0);

        $this->postJson('/api/designs/generate-ai', ['design_id' => $id, 'prompt' => 'Bir daha'])
            ->assertStatus(429);
        $this->assertSame(2, $this->claude['calls']);
        $this->assertSame(2, AiGenerationLog::count());
    }

    /**
     * A fake Claude that returns a valid two-sided layout for the product and
     * records the brief it was given.
     */
    private function fakeClaude(Product $product): void
    {
        $state = &$this->claude;
        $pages = $this->pagesFor($product);

        $this->app->instance(LayoutGenerator::class, new class($state, $pages) implements LayoutGenerator
        {
            /**
             * @param  array{calls: int, brief: array<string, mixed>|null}  $state
             * @param  list<array<string, mixed>>  $pages
             */
            public function __construct(private array &$state, private array $pages) {}

            public function generate(Product $product, int $pageCount, string $prompt, array $assets, ?array $existingPages, array $brief = []): GeneratedLayout
            {
                $this->state['calls']++;
                $this->state['brief'] = $brief;

                return new GeneratedLayout(array_slice($this->pages, 0, $pageCount), inputTokens: 1000, outputTokens: 600);
            }
        });
    }

    /**
     * Background over the bleed; text and logo inside the safe margin.
     *
     * @return list<array<string, mixed>>
     */
    private function pagesFor(Product $product): array
    {
        $w = (float) $product->width_mm;
        $h = (float) $product->height_mm;
        $b = (float) $product->bleed_mm;
        $s = (float) $product->safe_margin_mm;
        $inner = $w - 2 * $s;

        $bg = fn (string $id, string $fill) => ['type' => 'rect', 'id' => $id, 'x' => -$b, 'y' => -$b, 'width' => $w + 2 * $b, 'height' => $h + 2 * $b,
            'opacity' => 1, 'rotation' => 0, 'fill' => $fill, 'stroke' => null, 'stroke_width_mm' => 0, 'radius_mm' => 0];
        $text = fn (string $id, string $value, float $y, float $size) => ['type' => 'text', 'id' => $id, 'x' => $s, 'y' => $y, 'width' => $inner,
            'height' => round($size * 1.2 * 0.353 + 1, 2), 'opacity' => 1, 'rotation' => 0, 'text' => $value, 'font_family' => 'Montserrat',
            'font_size_pt' => $size, 'font_weight' => 700, 'font_style' => 'normal', 'color' => '#FFFFFF', 'align' => 'left',
            'line_height' => 1.2, 'letter_spacing_mm' => 0];

        return [
            ['side' => 'front', 'background' => '#0F1222', 'elements' => [
                $bg('bg_1', '#0F1222'),
                $text('headline_1', 'Çap AI', $h / 2, 14),
                ['type' => 'img', 'id' => 'logo_1', 'x' => $s, 'y' => $s, 'width' => 16, 'height' => 8, 'opacity' => 1, 'rotation' => 0,
                    'asset_code' => 'img_1', 'fit' => 'contain'],
            ]],
            ['side' => 'back', 'background' => '#FFFFFF', 'elements' => [
                $bg('bg_2', '#E5006D'),
                $text('cta_1', 'Sifariş et', $h / 2, 12),
            ]],
        ];
    }
}
