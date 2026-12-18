<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_grants_and_revokes_admin_access(): void
    {
        $user = User::factory()->create(['email' => 'shop@capai.az']);
        $this->actingAs($user)->get('/admin/orders')->assertForbidden();

        $this->artisan('app:make-admin', ['email' => 'shop@capai.az'])
            ->expectsOutput('shop@capai.az is now an admin.')
            ->assertSuccessful();

        $this->assertTrue($user->refresh()->is_admin);
        $this->actingAs($user)->get('/admin')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/admin/orders')->assertOk();
        $this->actingAs($user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_admin', true)
                ->has('printshop.queues'));

        $this->artisan('capai:admin', ['email' => 'shop@capai.az', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->refresh()->is_admin);
    }

    public function test_unknown_email_fails(): void
    {
        $this->artisan('app:make-admin', ['email' => 'nobody@capai.az'])->assertFailed();
    }

    public function test_a_newly_registered_user_is_a_customer(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Yeni', 'email' => 'yeni@example.com',
            'password' => 'password', 'password_confirmation' => 'password',
        ]);
        $user = User::where('email', 'yeni@example.com')->firstOrFail();
        $user->markEmailAsVerified();

        $this->assertFalse($user->refresh()->is_admin);
        $this->actingAs($user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_admin', false)
                ->where('printshop', null));
        foreach (['/admin', '/admin/orders', '/admin/templates', '/admin/metrics'] as $path) {
            $this->actingAs($user)->get($path)->assertForbidden();
        }
    }
}
