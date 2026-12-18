<?php

namespace Tests\Feature\Api;

use App\Models\Asset;
use App\Models\Design;
use App\Models\Product;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditorApiTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'sessiontoken0000000000000000000000000000000000000000000000000001';

    private Product $flyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        $this->flyer = Product::where('slug', 'flyer-a5')->firstOrFail();
        $this->withHeader('X-Session-Token', self::TOKEN);
    }

    public function test_a_blank_design_is_created_with_the_product_canvas(): void
    {
        $this->postJson('/api/designs', ['product_id' => $this->flyer->id, 'sides' => 'single'])
            ->assertCreated()
            ->assertJsonPath('data.product_id', $this->flyer->id)
            ->assertJsonPath('data.layout_json.canvas.width_mm', 148)
            ->assertJsonPath('data.layout_json.canvas.height_mm', 210)
            ->assertJsonCount(1, 'data.layout_json.pages')
            ->assertJsonPath('data.ai_generations_used', 0);

        $this->assertSame(self::TOKEN, Design::sole()->session_token);
    }

    public function test_designs_are_double_sided_by_default(): void
    {
        $this->postJson('/api/designs', ['product_id' => $this->flyer->id])
            ->assertCreated()
            ->assertJsonPath('data.layout_json.pages.1.side', 'back');
    }

    public function test_create_validates_the_product(): void
    {
        $this->postJson('/api/designs', ['product_id' => 999, 'sides' => 'triple'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['product_id', 'sides']);
    }

    public function test_a_design_is_shown_only_to_its_session(): void
    {
        $id = $this->postJson('/api/designs', ['product_id' => $this->flyer->id])->json('data.id');

        $this->getJson("/api/designs/{$id}")->assertOk()->assertJsonPath('data.id', $id);
        $this->withHeader('X-Session-Token', str_repeat('b', 64))->getJson("/api/designs/{$id}")->assertNotFound();
    }

    public function test_assets_are_listed_for_the_session_only(): void
    {
        $asset = fn (string $token, string $code) => Asset::create([
            'session_token' => $token, 'asset_code' => $code, 'original_name' => "{$code}.png", 'disk' => 'public',
            'file_path' => "assets/{$code}.png", 'mime_type' => 'image/png', 'file_size_bytes' => 10,
        ]);
        $asset(self::TOKEN, 'img_1');
        $asset(self::TOKEN, 'img_2');
        $asset(str_repeat('b', 64), 'img_1');

        $this->getJson('/api/assets')
            ->assertOk()
            ->assertJsonPath('data.*.asset_code', ['img_1', 'img_2'])
            ->assertJsonStructure(['data' => [['asset_code', 'url', 'width_px', 'height_px']]]);
    }

    public function test_the_editor_page_is_public(): void
    {
        $this->get('/editor')->assertOk();
    }
}
