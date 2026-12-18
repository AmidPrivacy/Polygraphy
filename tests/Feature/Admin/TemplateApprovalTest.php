<?php

namespace Tests\Feature\Admin;

use App\Models\Design;
use App\Models\Product;
use App\Models\User;
use App\Services\Layout\LayoutFactory;
use App\Services\Template\TemplateSanitizer;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Design $design;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);

        $card = Product::where('slug', 'business-card')->firstOrFail();
        $layout = app(LayoutFactory::class)->blank($card, 2);
        $text = ['type' => 'text', 'x' => 6, 'y' => 10, 'width' => 78, 'height' => 8, 'opacity' => 1, 'rotation' => 0,
            'font_family' => 'Inter', 'font_size_pt' => 9, 'font_weight' => 400, 'font_style' => 'normal',
            'color' => '#000000', 'align' => 'left', 'line_height' => 1.2, 'letter_spacing_mm' => 0];
        $layout['pages'][0]['elements'] = [
            ['id' => 'text_1', 'text' => 'Əli Məmmədov'] + $text,
            ['id' => 'text_2', 'text' => "+994 50 123 45 67\nali@firma.az\nwww.firma.az"] + $text,
            ['id' => 'image_1', 'type' => 'img', 'x' => 6, 'y' => 30, 'width' => 10, 'height' => 10, 'opacity' => 1, 'rotation' => 0, 'asset_code' => 'img_1', 'fit' => 'contain'],
        ];
        $this->design = Design::create([
            'session_token' => str_repeat('a', 64), 'product_id' => $card->id, 'title' => 'Firma vizitkası',
            'layout_json' => $layout, 'share_as_template' => true,
        ]);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_pending_shared_designs_are_listed(): void
    {
        Design::create(['session_token' => 'x', 'product_id' => $this->design->product_id, 'layout_json' => ['pages' => []]]);

        $this->actingAs($this->admin)->getJson(route('admin.templates.index', ['status' => 'pending']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->design->id)
            ->assertJsonPath('data.0.template_approved', false);
    }

    public function test_preview_shows_what_cleaning_would_change(): void
    {
        $response = $this->actingAs($this->admin)->getJson(route('admin.templates.preview', $this->design))->assertOk();

        $this->assertEqualsCanonicalizing(
            ['image', 'phone', 'email', 'url'],
            array_column($response->json('data.findings'), 'kind'),
        );
        $this->assertSame(
            TemplateSanitizer::PHONE."\n".TemplateSanitizer::EMAIL."\n".TemplateSanitizer::URL,
            $response->json('data.layout_json.pages.0.elements.1.text'),
        );
        // Preview changes nothing.
        $this->assertCount(3, $this->design->refresh()->layout_json['pages'][0]['elements']);
    }

    public function test_approval_publishes_a_cleaned_copy_and_leaves_the_customers_design_alone(): void
    {
        $edited = $this->design->layout_json;
        $edited['pages'][0]['elements'][0]['text'] = 'Ad Soyad';

        $response = $this->actingAs($this->admin)
            ->postJson(route('admin.templates.approve', $this->design), ['title' => 'Minimal vizitka', 'layout_json' => $edited])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Minimal vizitka')
            ->assertJsonPath('data.template_approved', true)
            ->assertJsonPath('data.template_source_id', $this->design->id);

        $copy = Design::findOrFail($response->json('data.id'));
        $elements = $copy->layout_json['pages'][0]['elements'];
        $this->assertSame(Design::TEMPLATE_SESSION, $copy->session_token);
        $this->assertSame(['text_1', 'text_2'], array_column($elements, 'id'));
        $this->assertSame('Ad Soyad', $elements[0]['text']);
        $this->assertStringNotContainsString('ali@firma.az', $elements[1]['text']);

        $this->design->refresh();
        $this->assertTrue($this->design->template_approved);
        $this->assertNotNull($this->design->template_approved_at);
        $this->assertSame('Əli Məmmədov', $this->design->layout_json['pages'][0]['elements'][0]['text']);
        $this->assertCount(3, $this->design->layout_json['pages'][0]['elements']);
    }

    public function test_a_design_is_approved_only_once(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.templates.approve', $this->design))->assertCreated();
        $this->actingAs($this->admin)->postJson(route('admin.templates.approve', $this->design))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('design');

        $this->assertSame(2, Design::count());
    }

    public function test_designs_not_shared_by_the_customer_cannot_be_approved(): void
    {
        $this->design->update(['share_as_template' => false]);

        $this->actingAs($this->admin)->postJson(route('admin.templates.approve', $this->design))->assertNotFound();
        $this->assertFalse($this->design->refresh()->template_approved);
    }

    public function test_an_edited_layout_must_still_be_valid(): void
    {
        $edited = $this->design->layout_json;
        $edited['pages'][0]['elements'][0]['font_family'] = 'Comic Sans';

        $this->actingAs($this->admin)
            ->postJson(route('admin.templates.approve', $this->design), ['layout_json' => $edited])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layout_json');
        $this->assertFalse($this->design->refresh()->template_approved);
    }

    public function test_templates_are_admin_only(): void
    {
        $this->actingAs(User::factory()->create())->getJson(route('admin.templates.index'))->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson(route('admin.templates.approve', $this->design))->assertForbidden();
    }
}
