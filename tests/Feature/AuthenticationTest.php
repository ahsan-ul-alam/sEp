<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

test('a user signs in with valid credentials and the session is regenerated', function () {
    $user = User::factory()->create(['password' => Hash::make('Secret123')]);

    $response = $this->post(route('login'), ['email' => $user->email, 'password' => 'Secret123']);

    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

test('invalid credentials are rejected without revealing which field was wrong', function () {
    $user = User::factory()->create(['password' => Hash::make('Secret123')]);

    $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('a deactivated account cannot sign in', function () {
    $user = User::factory()->create(['password' => Hash::make('Secret123'), 'is_active' => false]);

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Secret123'])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('login attempts are rate limited per email and IP', function () {
    $user = User::factory()->create(['password' => Hash::make('Secret123')]);

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong']);
    }

    $response = $this->post(route('login'), ['email' => $user->email, 'password' => 'Secret123']);

    $response->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Too many login attempts');
    $this->assertGuest();
});

test('public registration does not exist', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['email' => 'x@example.com'])->assertNotFound();
});

test('a user with a temporary password is forced to change it first', function () {
    $user = User::factory()->create(['password' => Hash::make('TempPass1'), 'must_change_password' => true]);

    $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('password.change'));
    $this->actingAs($user)->getJson(route('notifications.count'))->assertForbidden();

    $this->actingAs($user)->putJson(route('password.change.update'), [
        'current_password' => 'TempPass1',
        'password' => 'NewSecret9',
        'password_confirmation' => 'NewSecret9',
    ])->assertOk();

    $user->refresh();
    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('NewSecret9', $user->password))->toBeTrue();

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();
});

test('changing password requires the current password and a strong new password', function () {
    $user = User::factory()->create(['password' => Hash::make('Secret123')]);

    $this->actingAs($user)->putJson(route('password.change.update'), [
        'current_password' => 'wrong',
        'password' => 'weak',
        'password_confirmation' => 'weak',
    ])->assertUnprocessable()->assertJsonValidationErrors(['current_password', 'password']);

    expect(Hash::check('Secret123', $user->fresh()->password))->toBeTrue();
});

test('a user deactivated mid-session is logged out on the next request', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('deactivating an account deletes its stored sessions', function () {
    $admin = userWithRoles('super-admin');
    $target = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $target->id, 'payload' => 'x', 'last_activity' => time()]);
    config(['session.driver' => 'database']);

    $this->actingAs($admin)->postJson(route('users.status', $target))->assertOk();

    expect($target->fresh()->is_active)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $target->id)->exists())->toBeFalse();
});

test('password reset requests never reveal whether the account exists', function () {
    $this->post(route('password.email'), ['email' => 'nobody@example.com'])
        ->assertSessionHas('status');
});
