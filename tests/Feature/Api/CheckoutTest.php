<?php

namespace Tests\Feature\Api;

use App\Enums\OrderEventType;
use App\Enums\PrintSides;
use App\Jobs\GeneratePrintFile;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Layout\LayoutFactory;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'sessiontoken0000000000000000000000000000000000000000000000000001';

    private Design $design;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        Queue::fake();
        $this->withHeader('X-Session-Token', self::TOKEN);

        $card = Product::where('slug', 'business-card')->firstOrFail();
        $this->variant = $card->variants()->where('sides', PrintSides::Double)->firstOrFail();
        $this->variant->update(['sell_price_azn' => '30.00', 'template_discount_pct' => '15.00']);
        $this->design = Design::create([
            'session_token' => self::TOKEN,
            'product_id' => $card->id,
            'layout_json' => app(LayoutFactory::class)->blank($card, 2),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'design_id' => $this->design->id,
            'product_variant_id' => $this->variant->id,
            'customer_name' => 'Aysel Həsənova',
            'customer_phone' => '+994 50 123 45 67',
            'customer_email' => 'aysel@example.com',
            'delivery_address' => 'Bakı, Nizami küç. 10',
            'payment_method' => 'cash',
        ];
    }

    public function test_an_order_is_placed_at_full_price(): void
    {
        $this->postJson('/api/orders', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.base_price_azn', '30.00')
            ->assertJsonPath('data.discount_amount_azn', '0.00')
            ->assertJsonPath('data.total_price_azn', '30.00')
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.status', 'pending_confirmation')
            ->assertJsonMissingPath('data.customer_phone');

        $order = Order::sole();
        $this->assertMatchesRegularExpression('/^PG-\d{6}-[A-Z2-9]{6}$/', $order->order_number);
        $this->assertSame(self::TOKEN, $order->session_token);
        $this->assertSame($this->design->layout_json, $order->layout_json);
        $this->assertSame(OrderEventType::Placed, $order->events()->sole()->type);
        $this->assertFalse($this->design->refresh()->share_as_template);
        Queue::assertNothingPushed();
    }

    public function test_sharing_as_a_template_applies_the_variant_discount(): void
    {
        $this->postJson('/api/orders', $this->payload(['share_as_template' => true]))
            ->assertCreated()
            ->assertJsonPath('data.discount_amount_azn', '4.50')
            ->assertJsonPath('data.total_price_azn', '25.50');

        $this->assertTrue($this->design->refresh()->share_as_template);
        $this->assertFalse($this->design->template_approved);
    }

    #[TestWith(['card_to_card', 'pending_verification'])]
    #[TestWith(['terminal', 'unpaid'])]
    #[TestWith(['cash', 'unpaid'])]
    public function test_initial_payment_status_follows_the_payment_method(string $method, string $status): void
    {
        $this->postJson('/api/orders', $this->payload(['payment_method' => $method, 'payment_note' => 'A. Həsənova, *1234']))
            ->assertCreated()
            ->assertJsonPath('data.payment_status', $status);

        $this->assertSame('A. Həsənova, *1234', Order::sole()->payment_note);
    }

    public function test_another_sessions_design_cannot_be_ordered(): void
    {
        $this->design->update(['session_token' => str_repeat('b', 64)]);

        $this->postJson('/api/orders', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('design_id');
        $this->assertSame(0, Order::count());
    }

    public function test_the_variant_must_be_active_and_for_the_designs_product(): void
    {
        $flyerVariant = Product::where('slug', 'flyer-a5')->firstOrFail()->variants()->firstOrFail();
        $this->postJson('/api/orders', $this->payload(['product_variant_id' => $flyerVariant->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_variant_id');

        $this->variant->update(['is_active' => false]);
        $this->postJson('/api/orders', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_variant_id');
    }

    public function test_the_design_needs_as_many_sides_as_the_variant_prints(): void
    {
        $layout = $this->design->layout_json;
        $layout['pages'] = [$layout['pages'][0]];
        $this->design->update(['layout_json' => $layout]);

        $this->postJson('/api/orders', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_variant_id');
    }

    public function test_an_invalid_saved_layout_cannot_be_ordered(): void
    {
        $layout = $this->design->layout_json;
        $layout['pages'][0]['elements'][] = ['id' => 'logo_1', 'type' => 'img', 'x' => 5, 'y' => 5, 'width' => 10, 'height' => 10, 'asset_code' => 'img_404'];
        $this->design->update(['layout_json' => $layout]);

        $this->postJson('/api/orders', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('design_id');
    }

    public function test_customer_and_payment_fields_are_validated(): void
    {
        $this->postJson('/api/orders', $this->payload([
            'customer_name' => '',
            'customer_phone' => 'call me',
            'customer_email' => 'not-an-email',
            'delivery_address' => '',
            'payment_method' => 'crypto',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_name', 'customer_phone', 'customer_email', 'delivery_address', 'payment_method']);
    }

    public function test_the_print_file_uses_the_layout_as_ordered(): void
    {
        $this->postJson('/api/orders', $this->payload())->assertCreated();
        $order = Order::sole();

        // The customer edits the design after ordering.
        $edited = $this->design->layout_json;
        $edited['pages'][0]['background'] = '#FF0000';
        $this->design->update(['layout_json' => $edited]);

        $order->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        Queue::assertPushed(GeneratePrintFile::class);
        $this->assertNotSame('#FF0000', $order->refresh()->layout_json['pages'][0]['background']);
    }
}
