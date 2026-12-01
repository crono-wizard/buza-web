<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * AUT-09: deactivate a user and invalidate all of their open sessions.
 * Authorization (admin only, not oneself) belongs to the users module.
 */
class DeactivateUser
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill([
                'is_active' => false,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        });
    }
}
