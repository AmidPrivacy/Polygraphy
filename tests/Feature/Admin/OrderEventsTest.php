<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderEventType;
use App\Jobs\GeneratePrintFile;
use App\Models\Design;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Product;
use App\Models\User;
use App\Services\Print\PrintFileRenderer;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderEventsTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        Queue::fake();

        $product = Product::where('slug', 'business-card')->firstOrFail();
        $design = Design::create(['session_token' => 'token', 'product_id' => $product->id, 'layout_json' => ['pages' => []]]);
        $this->order = Order::create([
            'order_number' => 'PG-TEST-0001', 'session_token' => 'token', 'design_id' => $design->id,
            'product_variant_id' => $product->variants()->firstOrFail()->id,
            'customer_name' => 'Test', 'customer_phone' => '+994500000000', 'delivery_address' => 'Bakı',
            'base_price_azn' => '30.00', 'total_price_azn' => '30.00', 'payment_method' => 'card_to_card',
        ]);
        $this->admin = User::factory()->admin()->create(['name' => 'Aysel']);
    }

    public function test_each_admin_action_is_recorded_with_who_why_and_what_changed(): void
    {
        $this->actingAs($this->admin);
        $this->postJson(route('admin.orders.mark-paid', $this->order), ['note' => 'Seen in bank app'])->assertOk();
        $this->postJson(route('admin.orders.confirm', $this->order))->assertOk();
        $this->postJson(route('admin.orders.cancel', $this->order), ['reason' => 'Customer asked'])->assertOk();
        $this->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'Refunded'])->assertOk();
        $this->postJson(route('admin.orders.reopen', $this->order), ['reason' => 'Customer changed mind again'])->assertOk();

        $events = $this->order->events()->get();
        $this->assertSame(
            ['marked_paid', 'confirmed', 'cancelled', 'payment_undone', 'reopened'],
            $events->map(fn (OrderEvent $e) => $e->type->value)->all(),
        );
        $this->assertSame([$this->admin->id], $events->pluck('user_id')->unique()->values()->all());
        $this->assertSame(['Seen in bank app', null, 'Customer asked', 'Refunded', 'Customer changed mind again'], $events->pluck('note')->all());

        $this->assertSame(['pending_confirmation', 'confirmed'], $events[1]->changes['status']);
        $this->assertSame(['unpaid', 'paid'], $events[0]->changes['payment_status']);
        $this->assertSame([null, 'Customer asked'], $events[2]->changes['cancellation_reason']);
        $this->assertSame(['paid', 'unpaid'], $events[3]->changes['payment_status']);
        // Reopening clears the reason on the order, but the event keeps it.
        $this->assertSame(['Customer asked', null], $events[4]->changes['cancellation_reason']);
        $this->assertSame(['cancelled', 'pending_confirmation'], $events[4]->changes['status']);
        $this->assertArrayNotHasKey('updated_at', $events[4]->changes);
    }

    public function test_refused_actions_record_nothing(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.confirm', $this->order))->assertUnprocessable();
        $this->actingAs($this->admin)->postJson(route('admin.orders.reopen', $this->order))->assertUnprocessable();

        $this->assertSame(0, $this->order->events()->count());
    }

    public function test_the_print_job_records_a_system_event(): void
    {
        Storage::fake('local');
        $this->order->update(['status' => 'confirmed']);
        $this->order->design->update(['layout_json' => [
            'canvas' => ['width_mm' => 90, 'height_mm' => 50, 'bleed_mm' => 2],
            'pages' => [['background' => '#FFFFFF', 'elements' => [
                ['type' => 'rect', 'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10, 'fill' => '#000000'],
            ]]],
        ]]);

        (new GeneratePrintFile($this->order))->handle(new PrintFileRenderer(72));

        $event = $this->order->events()->sole();
        $this->assertSame(OrderEventType::PrintFileGenerated, $event->type);
        $this->assertNull($event->user_id);
        $this->assertSame([null, 'print-files/PG-TEST-0001.pdf'], $event->changes['print_file_path']);
    }

    public function test_admins_can_read_the_history(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.cancel', $this->order), ['reason' => 'Duplicate order'])->assertOk();

        $this->actingAs($this->admin)
            ->getJson(route('admin.orders.events', $this->order))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'cancelled')
            ->assertJsonPath('data.0.note', 'Duplicate order')
            ->assertJsonPath('data.0.user.name', 'Aysel')
            ->assertJsonPath('data.0.changes.status', ['pending_confirmation', 'cancelled']);
    }

    public function test_events_outlive_a_deleted_admin_account(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.cancel', $this->order), ['reason' => 'x'])->assertOk();
        $other = User::factory()->admin()->create();
        $this->admin->delete();

        $this->actingAs($other)
            ->getJson(route('admin.orders.events', $this->order))
            ->assertOk()
            ->assertJsonPath('data.0.type', 'cancelled')
            ->assertJsonPath('data.0.user', null);
    }

    public function test_only_admins_can_read_the_history(): void
    {
        $this->actingAs(User::factory()->create())->getJson(route('admin.orders.events', $this->order))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('admin.orders.events', $this->order))->assertUnauthorized();
    }
}
