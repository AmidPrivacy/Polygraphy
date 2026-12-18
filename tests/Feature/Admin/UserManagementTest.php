<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Baş Admin', 'email' => 'admin@capai.az']);
    }

    public function test_users_are_listed_with_search_and_role_filter(): void
    {
        User::factory()->create(['name' => 'Aysel Həsənova', 'email' => 'aysel@example.com']);
        User::factory()->create(['name' => 'Rəşad', 'email' => 'rashad@example.com']);

        $this->actingAs($this->admin)->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['id', 'name', 'email', 'is_admin', 'email_verified_at', 'created_at']], 'meta' => ['total']])
            ->assertJsonMissingPath('data.0.password');

        $this->actingAs($this->admin)->getJson('/api/admin/users?search=ayse')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'aysel@example.com');

        $this->actingAs($this->admin)->getJson('/api/admin/users?role=admin')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'admin@capai.az');

        $this->actingAs($this->admin)->getJson('/api/admin/users?role=customer')->assertJsonCount(2, 'data');
        $this->actingAs($this->admin)->getJson('/api/admin/users?search=%25')->assertJsonCount(0, 'data');
        $this->actingAs($this->admin)->getJson('/api/admin/users?role=owner')->assertUnprocessable();
    }

    public function test_the_admin_page_renders(): void
    {
        $this->actingAs($this->admin)->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users.data', 1)
                ->where('users.data.0.is_current_user', true)
                ->where('admin_count', 1));
    }

    public function test_an_admin_updates_a_user_and_the_password_is_optional(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        $hash = $user->password;

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$user->id}", ['name' => 'Yeni Ad', 'email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Yeni Ad')
            ->assertJsonPath('data.email', 'new@example.com');
        $this->assertSame($hash, $user->refresh()->password);

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$user->id}", ['name' => 'Yeni Ad', 'email' => 'new@example.com', 'password' => 'NewSecret123'])
            ->assertOk();
        $this->assertTrue(Hash::check('NewSecret123', $user->refresh()->password));
    }

    public function test_changing_the_email_resets_verification_and_sends_a_new_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);

        // Same email: nothing changes, nothing is sent.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$user->id}", ['name' => 'Yeni Ad', 'email' => 'old@example.com'])
            ->assertOk();
        $this->assertNotNull($user->refresh()->email_verified_at);
        Notification::assertNothingSent();

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$user->id}", ['name' => 'Yeni Ad', 'email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('data.email_verified_at', null);
        $this->assertNull($user->refresh()->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_the_only_verified_admin_cannot_change_email(): void
    {
        Notification::fake();
        $unverifiedAdmin = User::factory()->admin()->unverified()->create();

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$this->admin->id}", ['name' => 'Baş Admin', 'email' => 'typo@capai.az'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->assertSame('admin@capai.az', $this->admin->refresh()->email);
        $this->assertNotNull($this->admin->email_verified_at);
        Notification::assertNothingSent();

        // With a second verified admin it is allowed, and the first loses admin pages until verified.
        $unverifiedAdmin->markEmailAsVerified();
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$this->admin->id}", ['name' => 'Baş Admin', 'email' => 'new-admin@capai.az'])
            ->assertOk();
        $this->actingAs($this->admin->refresh())->get('/admin/orders')->assertRedirect(route('verification.notice'));
    }

    public function test_email_must_be_unique_except_for_the_user_itself(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.com']);

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$user->id}", ['name' => 'X', 'email' => 'admin@capai.az'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$user->id}", ['name' => 'X', 'email' => 'mine@example.com'])
            ->assertOk();

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$user->id}", ['name' => '', 'email' => 'not-an-email', 'password' => 'short'])
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_admin_role_can_be_granted_and_revoked(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->patchJson("/api/admin/users/{$user->id}/role", ['is_admin' => true])
            ->assertOk()
            ->assertJsonPath('data.is_admin', true);
        $this->actingAs($user->refresh())->get('/admin/orders')->assertOk();

        $this->actingAs($this->admin)->patchJson("/api/admin/users/{$user->id}/role", ['is_admin' => false])
            ->assertOk()
            ->assertJsonPath('data.is_admin', false);
        $this->actingAs($user->refresh())->get('/admin/orders')->assertForbidden();
    }

    public function test_an_admin_cannot_revoke_their_own_role(): void
    {
        User::factory()->admin()->create();

        $this->actingAs($this->admin)->patchJson("/api/admin/users/{$this->admin->id}/role", ['is_admin' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_admin');
        $this->assertTrue($this->admin->refresh()->is_admin);
    }

    public function test_the_last_admin_cannot_be_revoked(): void
    {
        // Two admins demote each other "at the same time": the first wins, and the
        // second request (already past the admin middleware) must not leave zero admins.
        $second = User::factory()->admin()->create();
        $this->actingAs($this->admin)->patchJson("/api/admin/users/{$second->id}/role", ['is_admin' => false])->assertOk();

        $this->actingAs($second)->withoutMiddleware(Authorize::class)
            ->patchJson("/api/admin/users/{$this->admin->id}/role", ['is_admin' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_admin' => 'Sonuncu adminin adminliyi alına bilməz.']);
        $this->assertTrue($this->admin->refresh()->is_admin);
    }

    public function test_page_actions_go_back_with_a_toast(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->from('/admin/users')
            ->patch("/admin/users/{$user->id}/role", ['is_admin' => true])
            ->assertRedirect('/admin/users');
        $this->assertTrue($user->refresh()->is_admin);

        $this->actingAs($this->admin)->from('/admin/users')
            ->put("/admin/users/{$user->id}", ['name' => 'Ad', 'email' => 'taken'])
            ->assertRedirect('/admin/users')
            ->assertSessionHasErrors('email');
    }

    public function test_admins_can_give_more_ai_attempts(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['ai_generations_used' => 2])->save();

        $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$user->id}/ai-attempts", ['add' => 3])
            ->assertOk()
            ->assertJsonPath('data.ai_generations', ['used' => 2, 'limit' => 5, 'remaining' => 3]);

        $this->actingAs($this->admin)
            ->from('/admin/users')
            ->post("/admin/users/{$user->id}/ai-attempts", ['add' => 1])
            ->assertRedirect('/admin/users')
            ->assertInertiaFlash('toast', "{$user->name}: +1 AI cəhdi. Qalan: 4 / 6.");

        foreach ([0, 101, 'abc', null] as $bad) {
            $this->actingAs($this->admin)
                ->postJson("/api/admin/users/{$user->id}/ai-attempts", ['add' => $bad])
                ->assertJsonValidationErrors('add');
        }

        $user->forceFill(['ai_generations_limit' => 9950])->save();
        $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$user->id}/ai-attempts", ['add' => 100])
            ->assertJsonValidationErrors('add');
        $this->assertSame(9950, $user->refresh()->ai_generations_limit);
    }

    public function test_user_management_is_admin_only(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/admin/users')->assertForbidden();
        $this->actingAs($user)->putJson("/api/admin/users/{$user->id}", ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
        $this->actingAs($user)->patchJson("/api/admin/users/{$user->id}/role", ['is_admin' => true])->assertForbidden();
        $this->actingAs($user)->postJson("/api/admin/users/{$user->id}/ai-attempts", ['add' => 50])->assertForbidden();
        $this->assertSame(2, $user->refresh()->ai_generations_limit);
        $this->actingAs($user)->get('/admin/users')->assertForbidden();
        $this->assertFalse($user->refresh()->is_admin);

        auth()->logout();
        $this->getJson('/api/admin/users')->assertUnauthorized();
    }
}
