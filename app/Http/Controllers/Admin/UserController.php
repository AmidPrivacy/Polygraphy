<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AddAiAttemptsRequest;
use App\Http\Requests\Admin\ListUsersRequest;
use App\Http\Requests\Admin\ResetAiAttemptsRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Http\Resources\Admin\UserResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * User and admin management. Served twice: /api/admin/users for JSON clients
 * and /admin/users for the admin page (Inertia, back with a toast).
 */
class UserController extends Controller
{
    public function index(ListUsersRequest $request): AnonymousResourceCollection|Response
    {
        $filters = $request->validated();
        $search = trim((string) ($filters['search'] ?? ''));

        $users = User::query()
            ->when($filters['role'] ?? null, fn (Builder $q, string $role) => $q->where('is_admin', $role === 'admin'))
            ->when($filters['from'] ?? null, fn (Builder $q, string $v) => $q->where('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn (Builder $q, string $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()->toDateString()))
            ->when($search !== '', function (Builder $q) use ($search) {
                // % and _ typed in the search box are literal; same escaping as the order search.
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
                $q->where(fn (Builder $w) => $w
                    ->whereRaw("name like ? escape '!'", [$like])
                    ->orWhereRaw("email like ? escape '!'", [$like]));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();

        if ($this->wantsJson($request)) {
            return UserResource::collection($users);
        }

        return Inertia::render('admin/users/index', [
            'users' => UserResource::collection($users),
            'filters' => (object) $filters,
            'admin_count' => User::query()->where('is_admin', true)->count(),
        ]);
    }

    /**
     * A new email must be verified again: it is marked unverified and a
     * verification link goes to the new address. Admin pages need a verified
     * email, so the change is refused if it would leave no verified admin.
     */
    public function update(UpdateUserRequest $request, User $user): UserResource|RedirectResponse
    {
        $data = $request->validated();

        $emailChanged = DB::transaction(function () use ($data, $user): bool {
            $user->fill(['name' => $data['name'], 'email' => $data['email']]);
            if (filled($data['password'] ?? null)) {
                $user->password = $data['password']; // hashed by the model cast
            }

            $emailChanged = $user->isDirty('email');
            if ($emailChanged && $user->email_verified_at !== null) {
                if ($user->is_admin) {
                    $verifiedAdmins = User::query()->where('is_admin', true)
                        ->whereNotNull('email_verified_at')->lockForUpdate()->pluck('id');
                    if ($verifiedAdmins->count() <= 1 && $verifiedAdmins->contains($user->id)) {
                        throw ValidationException::withMessages([
                            'email' => 'Bu, təsdiqlənmiş e-poçtu olan sonuncu admindir: e-poçtu dəyişsə, admin panelinə heç kim girə bilməz. Əvvəlcə başqa admin təyin edin.',
                        ]);
                    }
                }
                $user->email_verified_at = null;
            }

            $user->save();

            return $emailChanged;
        });

        if ($emailChanged) {
            $user->sendEmailVerificationNotification(); // mail failures are reported, not thrown
        }

        return $this->respond(
            $request,
            $user,
            $emailChanged ? "{$user->name} yeniləndi. Yeni e-poçta təsdiq linki göndərildi." : "{$user->name} yeniləndi.",
        );
    }

    /**
     * Grant or revoke admin. An admin cannot demote themselves, and the last
     * admin cannot be demoted; the admin rows are locked so two parallel
     * revokes cannot both pass the check.
     */
    public function updateRole(UpdateUserRoleRequest $request, User $user): UserResource|RedirectResponse
    {
        $makeAdmin = $request->boolean('is_admin');

        DB::transaction(function () use ($request, $user, $makeAdmin) {
            if (! $makeAdmin) {
                if ($request->user()?->is($user)) {
                    throw ValidationException::withMessages(['is_admin' => 'Öz adminliyinizi ala bilməzsiniz.']);
                }
                $admins = User::query()->where('is_admin', true)->lockForUpdate()->pluck('id');
                if ($admins->count() <= 1 && $admins->contains($user->id)) {
                    throw ValidationException::withMessages(['is_admin' => 'Sonuncu adminin adminliyi alına bilməz.']);
                }
            }

            $user->forceFill(['is_admin' => $makeAdmin])->save();
        });

        return $this->respond(
            $request,
            $user,
            $makeAdmin ? "{$user->name} artıq admindir." : "{$user->name} artıq admin deyil.",
        );
    }

    private function wantsJson(Request $request): bool
    {
        return $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'));
    }

    /**
     * Give a user more AI generations: the limit grows by `add` (1–100).
     * Atomic, so two admins adding at once both count.
     */
    public function addAiAttempts(AddAiAttemptsRequest $request, User $user): UserResource|RedirectResponse
    {
        $add = $request->integer('add');
        // The column is a small integer; a sane ceiling keeps it far from overflow.
        $grown = User::query()->whereKey($user->id)
            ->where('ai_generations_limit', '<=', 10000 - $add)
            ->increment('ai_generations_limit', $add);
        if ($grown === 0) {
            throw ValidationException::withMessages(['add' => 'Bir hesabın limiti 10000 cəhddən çox ola bilməz.']);
        }
        $allowance = $user->refresh()->aiAllowance();

        return $this->respond(
            $request,
            $user,
            "{$user->name}: +{$add} AI cəhdi. Qalan: {$allowance['remaining']} / {$allowance['limit']}.",
        );
    }

    /**
     * Reset a user's AI attempts used counter to 0, allowing them to use their
     * full allowance again. The limit remains unchanged.
     */
    public function resetAiAttempts(ResetAiAttemptsRequest $request, User $user): UserResource|RedirectResponse
    {
        $usedBefore = $user->ai_generations_used;

        User::query()->whereKey($user->id)->update(['ai_generations_used' => 0]);
        $user->refresh();

        $allowance = $user->aiAllowance();

        return $this->respond(
            $request,
            $user,
            "{$user->name}: {$usedBefore} cəhd sıfırlandı. Qalan: {$allowance['remaining']} / {$allowance['limit']}.",
        );
    }

    private function respond(Request $request, User $user, string $message): UserResource|RedirectResponse
    {
        if ($this->wantsJson($request)) {
            return UserResource::make($user->refresh());
        }
        Inertia::flash('toast', $message);

        return back();
    }
}
