<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RevokeIdentitySessions
{
    public function execute(User $user): void
    {
        if (config('session.driver') === 'database') {
            $connection = config('session.connection') ?? config('database.default');
            if ($connection !== config('database.default')) {
                throw new \LogicException('Session revocation requires an approved shared connection.');
            }
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
