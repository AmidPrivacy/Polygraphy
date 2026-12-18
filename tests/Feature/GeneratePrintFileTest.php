<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\GeneratePrintFile;
use App\Models\Asset;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Services\Print\PrintFileRenderer;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GeneratePrintFileTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'sessiontoken0000000000000000000000000000000000000000000000000001';

    private string $fontsDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        Storage::fake('public');
        Storage::fake('local');

        // Any TTF stands in for Montserrat; skip text when the machine has none.
        $this->fontsDir = sys_get_temp_dir().'/print-fonts-'.uniqid();
        $system = collect(['C:/Windows/Fonts/arial.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'])->first(fn ($f) => is_file($f));
        if ($system !== null) {
            mkdir($this->fontsDir.'/Montserrat', 0777, true);
            copy($system, $this->fontsDir.'/Montserrat/Montserrat-Regular.ttf');
        }
        config(['print.fonts_path' => $this->fontsDir]);
    }

    public function test_job_renders_the_bleed_box_at_300_dpi_and_stores_the_path(): void
    {
        $order = $this->order($this->layout(withText: is_dir($this->fontsDir)));

        GeneratePrintFile::dispatchSync($order);

        $order->refresh();
        $this->assertSame('print-files/'.$order->order_number.'.pdf', $order->print_file_path);
        $pdf = Storage::disk('local')->get($order->print_file_path);

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        // 94 × 54 mm bleed box = 266.4567 × 153.0709 pt; trim box inset by 2 mm = 5.6693 pt.
        $this->assertStringContainsString('/MediaBox [0 0 266.4567 153.0709]', $pdf);
        $this->assertStringContainsString('/TrimBox [5.6693 5.6693 260.7874 147.4016]', $pdf);
        // 94 × 54 mm at 300 DPI = 1110 × 638 px.
        $this->assertStringContainsString('/Width 1110 /Height 638', $pdf);
    }

    public function test_confirming_an_order_queues_the_print_file_once(): void
    {
        Queue::fake();
        $order = $this->order($this->layout(withText: false));
        Queue::assertNothingPushed();

        $order->update(['payment_note' => 'paid by card']);
        Queue::assertNothingPushed();

        $order->update(['status' => OrderStatus::Confirmed, 'confirmed_at' => now()]);
        Queue::assertPushed(GeneratePrintFile::class, fn (GeneratePrintFile $job) => $job->order->is($order));

        // Later saves while still confirmed (including the job's own path update) don't re-queue.
        $order->update(['print_file_path' => 'print-files/x.pdf']);
        Queue::assertPushed(GeneratePrintFile::class, 1);
    }

    public function test_an_order_created_as_confirmed_queues_the_print_file(): void
    {
        Queue::fake();

        $this->order($this->layout(withText: false), ['status' => OrderStatus::Confirmed]);

        Queue::assertPushed(GeneratePrintFile::class, 1);
    }

    public function test_opaque_black_renders(): void
    {
        // GD returns colour 0 for opaque black; it must not be mistaken for a failure.
        $renderer = new PrintFileRenderer(300, $this->fontsDir);
        $page = $renderer->renderPage(
            ['background' => '#000000', 'elements' => [['type' => 'rect', 'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10, 'fill' => '#000000']]],
            ['width_mm' => 90, 'height_mm' => 50, 'bleed_mm' => 2],
            collect(),
        );

        $this->assertSame(0x000000, imagecolorat($page, 200, 200) & 0xFFFFFF);
    }

    public function test_page_pixels_follow_mm_coordinates(): void
    {
        $design = $this->order($this->layout(withText: false))->design;
        $renderer = new PrintFileRenderer(300, $this->fontsDir);
        $assets = Asset::all()->keyBy('asset_code');

        $page = $renderer->renderPage($design->layout_json['pages'][0], $design->layout_json['canvas'], $assets);

        $this->assertSame([1110, 638], [imagesx($page), imagesy($page)]);
        $rgb = fn (int $x, int $y) => sprintf('#%06X', imagecolorat($page, $x, $y) & 0xFFFFFF);
        // Background rect covers the bleed corner.
        $this->assertSame('#0F2A4A', $rgb(0, 0));
        // Red square at x=10..20 mm → (10+2)/25.4*300 = 141.7 … 259.8 px.
        $this->assertSame('#FF0000', $rgb(143, 143));
        $this->assertSame('#0F2A4A', $rgb(140, 143));
        // Rotated 50 % red over navy, sampled at its centre (27, 37 mm incl. bleed).
        [$r, $g] = sscanf($rgb(378, 437), '#%2x%2x');
        $this->assertEqualsWithDelta(135, $r, 3);
        $this->assertEqualsWithDelta(21, $g, 3);
        // Logo (green image, cover) at x=40..60 mm.
        $this->assertSame('#00FF00', $rgb(600, 300));
    }

    /**
     * @return array<string, mixed>
     */
    private function layout(bool $withText): array
    {
        $elements = [
            ['id' => 'bg', 'type' => 'rect', 'x' => -2, 'y' => -2, 'width' => 94, 'height' => 54, 'fill' => '#0F2A4A', 'stroke' => null, 'stroke_width_mm' => 0, 'radius_mm' => 0, 'opacity' => 1, 'rotation' => 0],
            ['id' => 'sq', 'type' => 'rect', 'x' => 10, 'y' => 10, 'width' => 10, 'height' => 10, 'fill' => '#FF0000', 'stroke' => null, 'stroke_width_mm' => 0, 'radius_mm' => 0, 'opacity' => 1, 'rotation' => 0],
            ['id' => 'ring', 'type' => 'rect', 'x' => 70, 'y' => 10, 'width' => 10, 'height' => 10, 'fill' => null, 'stroke' => '#FFFFFF', 'stroke_width_mm' => 0.5, 'radius_mm' => 2, 'opacity' => 0.5, 'rotation' => 30],
            ['id' => 'fade', 'type' => 'rect', 'x' => 25, 'y' => 30, 'width' => 10, 'height' => 10, 'fill' => '#FF0000', 'stroke' => null, 'stroke_width_mm' => 0, 'radius_mm' => 0, 'opacity' => 0.5, 'rotation' => 45],
            ['id' => 'logo', 'type' => 'img', 'x' => 40, 'y' => 20, 'width' => 20, 'height' => 20, 'asset_code' => 'img_1', 'fit' => 'cover', 'opacity' => 1, 'rotation' => 0],
        ];
        if ($withText) {
            $elements[] = ['id' => 'name', 'type' => 'text', 'x' => 6, 'y' => 40, 'width' => 78, 'height' => 6, 'text' => "Əli Məmmədov\nSatış meneceri", 'font_family' => 'Montserrat', 'font_size_pt' => 9, 'font_weight' => 700, 'font_style' => 'normal', 'color' => '#FFFFFF', 'align' => 'center', 'line_height' => 1.2, 'letter_spacing_mm' => 0.2, 'opacity' => 1, 'rotation' => 5];
        }

        return [
            'version' => 1, 'unit' => 'mm',
            'canvas' => ['width_mm' => 90, 'height_mm' => 50, 'bleed_mm' => 2, 'safe_margin_mm' => 4],
            'pages' => [['side' => 'front', 'background' => '#FFFFFF', 'elements' => $elements]],
        ];
    }

    /**
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $attributes
     */
    private function order(array $layout, array $attributes = []): Order
    {
        $img = imagecreatetruecolor(50, 30);
        imagefill($img, 0, 0, 0x00FF00); // truecolour: the int is the RGB value
        ob_start();
        imagepng($img);
        Storage::disk('public')->put('assets/logo.png', (string) ob_get_clean());

        Asset::create([
            'session_token' => self::TOKEN, 'asset_code' => 'img_1', 'original_name' => 'logo.png', 'disk' => 'public',
            'file_path' => 'assets/logo.png', 'mime_type' => 'image/png', 'file_size_bytes' => 100, 'width_px' => 50, 'height_px' => 30,
        ]);

        $product = Product::where('slug', 'business-card')->firstOrFail();
        $design = Design::create(['session_token' => self::TOKEN, 'product_id' => $product->id, 'layout_json' => $layout]);

        return Order::create([
            'order_number' => 'PG-TEST-0001', 'session_token' => self::TOKEN, 'design_id' => $design->id,
            'product_variant_id' => $product->variants()->firstOrFail()->id,
            'customer_name' => 'Test', 'customer_phone' => '+994500000000', 'delivery_address' => 'Bakı',
            'base_price_azn' => '30.00', 'total_price_azn' => '30.00', 'payment_method' => 'cash',
        ] + $attributes);
    }
}
