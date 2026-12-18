<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderEventType;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Layout\LayoutFactory;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Order $order;

    private Design $design;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        Queue::fake();

        $card = Product::where('slug', 'business-card')->firstOrFail();
        $layout = app(LayoutFactory::class)->blank($card, 2);
        $this->design = Design::create([
            'session_token' => str_repeat('a', 64), 'product_id' => $card->id, 'title' => 'Firma',
            'layout_json' => $layout, 'share_as_template' => true,
        ]);
        $this->order = Order::create([
            'order_number' => 'PG-TEST-0001', 'session_token' => 'token', 'design_id' => $this->design->id,
            'product_variant_id' => $card->variants()->firstOrFail()->id, 'layout_json' => $layout,
            'customer_name' => 'Aysel', 'customer_phone' => '+994500000000', 'delivery_address' => 'Bakı',
            'base_price_azn' => '30.00', 'total_price_azn' => '30.00', 'payment_method' => 'cash',
        ]);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_the_orders_page_lists_orders_with_the_filters(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['status' => 'pending_confirmation', 'search' => 'Aysel']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/index')
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', 'PG-TEST-0001')
                ->where('orders.meta.total', 1)
                ->where('filters.status', 'pending_confirmation')
                ->where('filters.search', 'Aysel'));
    }

    public function test_json_clients_still_get_the_order_list(): void
    {
        $this->actingAs($this->admin)
            ->getJson(route('admin.orders.index'))
            ->assertOk()
            ->assertJsonPath('data.0.order_number', 'PG-TEST-0001');
    }

    public function test_the_order_page_shows_the_order_layout_and_history(): void
    {
        $this->order->recordEvent(OrderEventType::Placed);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.show', $this->order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/show')
                ->where('order.order_number', 'PG-TEST-0001')
                ->where('order.variant.product', $this->design->product->name_az)
                ->where('order.design.share_as_template', true)
                ->has('layout.pages', 2)
                ->has('events', 1));
    }

    public function test_actions_from_the_page_go_back_with_a_toast(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.orders.show', $this->order))
            ->post(route('admin.orders.status', $this->order), ['status' => 'confirmed'])
            ->assertRedirect(route('admin.orders.show', $this->order))
            ->assertInertiaFlash('toast', 'Sifariş təsdiqləndi; çap faylı hazırlanır.');
    }

    public function test_the_templates_page_lists_shared_designs(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.templates.index', ['status' => 'pending']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/templates/index')
                ->has('templates.data', 1)
                ->where('templates.data.0.product', $this->design->product->name_az)
                ->where('filters.status', 'pending'));
    }

    public function test_the_review_page_shows_the_original_and_the_cleaned_layout(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.templates.show', $this->design))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/templates/show')
                ->where('template.id', $this->design->id)
                ->has('original.pages', 2)
                ->has('cleaned.pages', 2)
                ->has('findings', 0));
    }

    public function test_approving_from_the_page_returns_to_it_with_a_toast(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.templates.approve', $this->design), ['title' => 'Şablon'])
            ->assertRedirect(route('admin.templates.show', $this->design))
            ->assertInertiaFlash('toast', 'Şablon təsdiqləndi və dərc edildi.');

        $this->actingAs($this->admin)
            ->get(route('admin.templates.show', $this->design))
            ->assertInertia(fn (Assert $page) => $page
                ->where('template.template_approved', true)
                ->where('template.template_copy_id', Design::where('template_source_id', $this->design->id)->value('id')));
    }

    public function test_admin_pages_are_admin_only(): void
    {
        $user = User::factory()->create();

        foreach ([
            route('admin.orders.index'),
            route('admin.orders.show', $this->order),
            route('admin.templates.index'),
            route('admin.templates.show', $this->design),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }
}
