<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditorContinueTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_registers_and_is_brought_back_to_the_editor(): void
    {
        $this->get('/editor/continue?via=register&return='.urlencode('/editor?design=7'))
            ->assertRedirect(route('register'));

        $this->post(route('register.store'), [
            'name' => 'Yeni',
            'email' => 'yeni@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect('/editor?design=7');
    }

    public function test_a_guest_logs_in_and_is_brought_back_to_the_editor(): void
    {
        $this->get('/editor/continue?return='.urlencode('/editor?design=7'))
            ->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/editor?design=7');

        $this->get('/editor/continue?return='.urlencode('/editor?design=7'))->assertRedirect('/editor?design=7');
    }

    public function test_guests_still_get_401_from_the_ai_endpoint(): void
    {
        $this->postJson('/api/designs/generate-ai', ['product_id' => 1, 'prompt' => 'Vizitka'])->assertUnauthorized();
    }

    public function test_only_editor_urls_are_followed(): void
    {
        $user = User::factory()->create();

        foreach (['https://evil.example', '//evil.example', '/admin/users', '/editorx'] as $return) {
            $this->actingAs($user)->get('/editor/continue?return='.urlencode($return))->assertRedirect('/editor');
        }

        $this->app['auth']->forgetGuards();
        $this->get('/logout');
        $this->flushSession();
        $this->get('/editor/continue?via=register&return='.urlencode('https://evil.example'));
        $this->assertSame(url('/editor'), session('url.intended'));
    }

    public function test_new_accounts_get_two_ai_attempts(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Yeni',
            'email' => 'yeni@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::where('email', 'yeni@example.com')->sole();
        $this->assertSame(['used' => 0, 'limit' => 2, 'remaining' => 2], $user->aiAllowance());
    }

    public function test_registration_cannot_set_the_allowance(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Yeni',
            'email' => 'hack@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'ai_generations_limit' => 999,
        ]);

        $this->assertSame(2, User::where('email', 'hack@example.com')->sole()->ai_generations_limit);
    }
}
