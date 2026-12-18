<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Grants or revokes print-shop admin access. is_admin is not mass-assignable,
 * so this (or a direct DB update) is the only way to make an admin.
 */
class MakeAdmin extends Command
{
    protected $signature = 'app:make-admin {email : The user\'s email} {--revoke : Remove admin access instead}';

    /** @var list<string> */
    protected $aliases = ['capai:admin'];

    protected $description = 'Grant (or revoke) admin access to the print-shop panel';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No user with that email. Register the account first.');

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();

        $this->info($this->option('revoke')
            ? "{$user->email} is no longer an admin."
            : "{$user->email} is now an admin.");

        if (! $this->option('revoke') && $user->email_verified_at === null) {
            $this->warn('The email is not verified yet: admin pages need a verified email.');
        }

        return self::SUCCESS;
    }
}
