<?php

use App\Models\Size;
use App\Models\ToppingCategory;
use App\Models\User;
use Database\Seeders\ToppingCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against the MariaDB test database (buza_test) and are
| wrapped in a transaction by RefreshDatabase. Unit tests use the plain
| PHPUnit test case and must not touch the database.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function gestion(string $path): string
{
    return 'http://'.config('buza.domains.gestion').$path;
}

function siteAddress(string $path = '/'): string
{
    return 'http://'.config('buza.domains.site').$path;
}

/** The strict CSP blocks inline scripts, <style>, style attributes and event handlers. */
function expectNoInlineCode(string $html): void
{
    expect($html)->not->toMatch('/<script(?![^>]*\bsrc=)(?![^>]*type="application\/json")[^>]*>/i')
        ->not->toMatch('/<style\b/i')
        ->not->toMatch('/\sstyle=/i')
        ->not->toMatch('/\son[a-z]+=/i');
}

/*
| Two-factor helpers (TwoFactorTest, TrustedDeviceTest).
*/

const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

/** Acts as the user with a recently confirmed password (Fortify's two-factor routes require it). */
function actingWithConfirmedPassword(User $user)
{
    return test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
}

function currentOtp(string $secret = TOTP_SECRET): string
{
    return (new Google2FA)->getCurrentOtp($secret);
}

/** Logs in with the password and leaves the user at the two-factor challenge. */
function startChallenge(string $username)
{
    return test()->post(gestion('/login'), ['username' => $username, 'password' => 'contrasena-segura'])
        ->assertRedirect(gestion('/two-factor-challenge'));
}

/** An open session row of the user (buza:reset-2fa and buza:reset-password close them). */
function sessionRowFor(User $user): void
{
    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'payload' => '',
        'last_activity' => time(),
    ]);
}

/*
| Branches and users helpers.
*/

/** An admin that can use the app right away (confirmed two-factor, AUT-03). */
function adminUser(array $attributes = []): User
{
    return User::factory()->admin()->withTwoFactor()->create($attributes);
}

/*
| Catalog and prices helpers.
*/

/** The two fixed topping categories (sweet 10.00, healthy 15.00), keyed by code. */
function toppingCategories(): Collection
{
    (new ToppingCategorySeeder)->run();

    return ToppingCategory::all()->keyBy('code');
}

/** The legacy "Grande": none 80, sweet 105/3, healthy 115/2, mixed 115/2. */
function grande(): Size
{
    return Size::factory()->withPrices([
        'none' => ['80.00', 0], 'sweet' => ['105.00', 3], 'healthy' => ['115.00', 2], 'mixed' => ['115.00', 2],
    ])->create(['name' => 'Grande'])->load('prices');
}
