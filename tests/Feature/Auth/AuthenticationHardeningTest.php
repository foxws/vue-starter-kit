<?php

declare(strict_types=1);

use Domain\Users\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'user@example.com']);
});

it('limits logins per account when the address keeps changing', function () {
    foreach (range(1, 20) as $attempt) {
        $this->post(route('login.store'), ['email' => 'user@example.com', 'password' => 'wrong-password'], ['X-Forwarded-For' => "198.51.100.{$attempt}"])
            ->assertRedirect();
    }

    $this->post(route('login.store'), ['email' => 'USER@example.com', 'password' => 'wrong-password'], ['X-Forwarded-For' => '198.51.100.200'])
        ->assertTooManyRequests();
});

it('limits logins per account and address', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), ['email' => 'user@example.com', 'password' => 'wrong-password'])->assertRedirect();
    }

    $this->post(route('login.store'), ['email' => 'user@example.com', 'password' => 'wrong-password'])->assertTooManyRequests();
});

it('mails a reset link on the configured host, whatever the request names', function () {
    config(['app.url' => 'https://app.example.com']);

    $this->post('http://attacker.example/forgot-password', ['email' => 'user@example.com'], ['X-Forwarded-Host' => 'forwarded.example'])
        ->assertRedirect();

    Notification::assertSentTo(
        $this->user,
        fn (ResetPassword $notification): bool => str_starts_with($notification->toMail($this->user)->actionUrl, "https://app.example.com/reset-password/{$notification->token}?"),
    );
});

it('signs a session out when the password changes elsewhere', function () {
    $this->post(route('login.store'), ['email' => 'user@example.com', 'password' => 'password'])->assertRedirect();
    $this->get(route('passkeys.index'))->assertSuccessful();

    $this->user->forceFill(['password' => Hash::make('An0ther-Secret-Passw0rd!')])->save();
    app('auth')->forgetGuards();

    $this->get(route('passkeys.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('keeps the session that changes the password', function () {
    $this->post(route('login.store'), ['email' => 'user@example.com', 'password' => 'password'])->assertRedirect();
    $this->get(route('passkeys.index'))->assertSuccessful();

    $this->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'An0ther-Secret-Passw0rd!',
        'password_confirmation' => 'An0ther-Secret-Passw0rd!',
    ])->assertSessionHasNoErrors();
    app('auth')->forgetGuards();

    $this->get(route('passkeys.index'))->assertSuccessful();
});

it('limits guesses at the current password', function (string $method, string $route, array $data) {
    $this->actingAs($this->user);

    foreach (range(1, 6) as $attempt) {
        $this->{$method}(route($route), $data)->assertRedirect();
    }

    $this->{$method}(route($route), $data)->assertTooManyRequests();
})->with([
    'confirming it' => ['post', 'password.confirm.store', ['password' => 'wrong-password']],
    'changing it' => ['put', 'user-password.update', ['current_password' => 'wrong-password', 'password' => 'An0ther-Secret-Passw0rd!']],
    'changing the email' => ['put', 'user-profile-information.update', ['name' => 'Jane', 'email' => 'new@example.com', 'current_password' => 'wrong-password']],
]);

it('does not limit saving the name', function () {
    $this->actingAs($this->user);

    foreach (range(1, 7) as $attempt) {
        $this->put(route('user-profile-information.update'), ['name' => "Jane {$attempt}", 'email' => 'user@example.com'])->assertRedirect();
    }
});
