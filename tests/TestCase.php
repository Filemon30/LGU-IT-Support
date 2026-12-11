<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function signInAs(User $user): void
    {
        $user->loadMissing('role', 'information');
        $token = Str::random(64);
        $request = Request::create('/');
        $request->headers->set('User-Agent', $this->defaultHeaders['User-Agent'] ?? 'Symfony');
        $user->account()->toBase()->update([
            'active_session_hash' => UserAccount::sessionHash($token, $request),
            'active_session_last_activity' => now()->timestamp,
        ]);

        $this->session([
            'logged_in' => true,
            'user_id' => $user->user_id,
            'user_acc_id' => $user->user_acc_id,
            'active_session_token' => $token,
            'role' => strtolower($user->role->role_name),
            'user_name' => $user->information->first_name.' '.$user->information->last_name,
            'staff_ref_num' => $user->staff_ref_num,
        ]);
    }

    protected function createUserForRole(string $roleName): User
    {
        return User::factory()->active()->create([
            'role_id' => Role::firstOrCreate(['role_name' => $roleName])->role_id,
            'user_info_id' => UserInformation::factory(),
            'user_acc_id' => UserAccount::factory(),
        ]);
    }
}
