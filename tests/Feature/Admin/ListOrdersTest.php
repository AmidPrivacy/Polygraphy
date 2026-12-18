<?php

namespace Tests\Feature\Admin;

use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ListOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $designId;

    private int $variantId;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        Queue::fake();

        $product = Product::where('slug', 'business-card')->firstOrFail();
        $this->designId = Design::create(['session_token' => 'token', 'product_id' => $product->id, 'layout_json' => ['pages' => []]])->id;
        $this->variantId = $product->variants()->firstOrFail()->id;
        $this->admin = User::factory()->admin()->create();
    }

    public function test_orders_are_listed_newest_first_with_pagination(): void
    {
        $old = $this->order(['created_at' => '2026-12-01 09:00:00']);
        $new = $this->order(['created_at' => '2026-12-08 09:00:00']);
        $mid = $this->order(['created_at' => '2026-12-05 09:00:00']);

        $this->list()
            ->assertOk()
            ->assertJsonPath('data.*.id', [$new->id, $mid->id, $old->id])
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 25)
            ->assertJsonStructure(['data' => [['order_number', 'customer_name', 'status', 'payment_status']], 'links', 'meta']);

        $this->list(['sort' => 'oldest'])->assertJsonPath('data.*.id', [$old->id, $mid->id, $new->id]);
    }

    public function test_pages_do_not_overlap_when_orders_share_a_timestamp(): void
    {
        $ids = collect(range(1, 5))->map(fn () => $this->order(['created_at' => '2026-12-05 09:00:00'])->id);

        $page1 = $this->list(['per_page' => 2])->assertJsonPath('meta.last_page', 3)->json('data.*.id');
        $page2 = $this->list(['per_page' => 2, 'page' => 2])->json('data.*.id');
        $page3 = $this->list(['per_page' => 2, 'page' => 3])->json('data.*.id');

        $this->assertSame($ids->sortDesc()->values()->all(), [...$page1, ...$page2, ...$page3]);
    }

    public function test_pagination_links_keep_the_filters(): void
    {
        $this->order(['status' => 'confirmed']);
        $this->order(['status' => 'confirmed']);

        $next = $this->list(['status' => 'confirmed', 'per_page' => 1])->json('links.next');

        $this->assertStringContainsString('status=confirmed', $next);
        $this->assertStringContainsString('page=2', $next);
    }

    public function test_filters_by_status_payment_status_and_payment_method(): void
    {
        $match = $this->order(['status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'terminal']);
        $this->order(['status' => 'pending_confirmation', 'payment_status' => 'paid', 'payment_method' => 'terminal']);
        $this->order(['status' => 'confirmed', 'payment_status' => 'unpaid', 'payment_method' => 'terminal']);
        $this->order(['status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'cash']);

        $this->list(['status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'terminal'])
            ->assertJsonPath('data.*.id', [$match->id]);
    }

    public function test_filters_by_whole_days(): void
    {
        $this->order(['created_at' => '2026-12-04 23:59:59']);
        $first = $this->order(['created_at' => '2026-12-05 00:00:00']);
        $last = $this->order(['created_at' => '2026-12-06 23:59:59']);
        $this->order(['created_at' => '2026-12-07 00:00:00']);

        $this->list(['from' => '2026-12-05', 'to' => '2026-12-06'])->assertJsonPath('data.*.id', [$last->id, $first->id]);
    }

    #[TestWith(['PG-2026-0042', 'PG-2026-0042'])]
    #[TestWith(['məmmədov', 'Əli Məmmədov'])]
    #[TestWith(['50 123', '+994 50 123 45 67'])]
    #[TestWith(['ali@', 'ali@example.az'])]
    public function test_search_matches_order_number_name_phone_and_email(string $term, string $_value): void
    {
        $match = $this->order([
            'order_number' => 'PG-2026-0042', 'customer_name' => 'Əli Məmmədov',
            'customer_phone' => '+994 50 123 45 67', 'customer_email' => 'ali@example.az',
        ]);
        $this->order(['customer_name' => 'Leyla Həsənova', 'customer_phone' => '+994 55 999 00 00', 'customer_email' => 'leyla@example.az']);

        $this->list(['search' => $term])->assertJsonPath('data.*.id', [$match->id]);
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $this->order(['customer_name' => 'Anything']);
        $percent = $this->order(['customer_name' => '100% Print']);
        $underscore = $this->order(['customer_email' => 'a_b@example.az']);

        $this->list(['search' => '%'])->assertJsonPath('data.*.id', [$percent->id]);
        $this->list(['search' => '_'])->assertJsonPath('data.*.id', [$underscore->id]);
        $this->list(['search' => '!'])->assertJsonCount(0, 'data');
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->list(['status' => 'lost', 'payment_method' => 'crypto', 'from' => '05.12.2026', 'per_page' => 500])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'payment_method', 'from', 'per_page']);

        $this->list(['from' => '2026-12-06', 'to' => '2026-12-05'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_only_admins_can_list_orders(): void
    {
        $this->actingAs(User::factory()->create())->getJson(route('admin.orders.index'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('admin.orders.index'))->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return TestResponse<JsonResponse>
     */
    private function list(array $query = []): TestResponse
    {
        return $this->actingAs($this->admin)->getJson(route('admin.orders.index', $query));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(array $attributes = []): Order
    {
        $this->sequence++;
        $createdAt = $attributes['created_at'] ?? null;
        unset($attributes['created_at']);

        $order = Order::create($attributes + [
            'order_number' => sprintf('PG-TEST-%04d', $this->sequence), 'session_token' => 'token',
            'design_id' => $this->designId, 'product_variant_id' => $this->variantId,
            'customer_name' => 'Test Customer', 'customer_phone' => '+994 70 000 00 0'.$this->sequence,
            'delivery_address' => 'Bakı', 'base_price_azn' => '30.00', 'total_price_azn' => '30.00', 'payment_method' => 'cash',
        ]);

        if ($createdAt !== null) {
            // created_at is not fillable; set it directly.
            $order->forceFill(['created_at' => Carbon::parse($createdAt)])->saveQuietly();
        }

        return $order;
    }
}
