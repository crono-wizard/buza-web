<?php

use App\Actions\CashSessions\OpenCashSession;
use App\Actions\Sales\CompleteSale;
use App\Data\SaleInput;
use App\Data\TicketDocument;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Pricing\Money;
use App\Services\Printing\TicketLayout;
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

/*
| Cash and POS helpers.
*/

/**
 * A branch with a staff user and a small catalog: Grande (none 80, sweet 105/3,
 * healthy 115/2, mixed 115/2), extras sweet 10 / healthy 15, product "Natural",
 * toppings Nuez (sweet), Granola (healthy) and Fresa (both).
 */
function posSetup(): object
{
    $categories = toppingCategories();
    $branch = Branch::factory()->create(['code' => 'PAD', 'name' => 'Pádel']);

    return (object) [
        'branch' => $branch,
        'staff' => User::factory()->forBranches($branch)->create(['name' => 'Cajera Ana']),
        'product' => Product::factory()->create(['name' => 'Natural']),
        'size' => grande(),
        'sweet' => Topping::factory()->inCategories('sweet')->create(['name' => 'Nuez']),
        'healthy' => Topping::factory()->inCategories('healthy')->create(['name' => 'Granola']),
        'both' => Topping::factory()->inCategories('sweet', 'healthy')->create(['name' => 'Fresa']),
        'categories' => $categories,
    ];
}

/** Opens today's session of the branch as $user (activates the branch in the context). */
function openCash(User $user, Branch $branch, string $float = '500.00'): CashSession
{
    app(BranchContext::class)->hydrate($branch);

    return app(OpenCashSession::class)->handle($user, $branch, Money::of($float));
}

/** A POS line: product × Grande in a mode, with included toppings and extras. */
function posLine(object $pos, string $mode = 'none', array $included = [], array $extras = [], ?string $note = null): array
{
    return [
        'product_id' => $pos->product->id,
        'size_id' => $pos->size->id,
        'topping_mode' => $mode,
        'included' => array_map(fn (Topping $topping) => $topping->id, $included),
        'extras' => array_map(fn (array $extra) => ['topping_id' => $extra[0]->id, 'category' => $extra[1]], $extras),
        'note' => $note,
    ];
}

function saleInput(array $lines, string $method = 'cash', array $options = []): SaleInput
{
    $money = fn (?string $value) => $value === null ? null : Money::of($value);

    return new SaleInput(
        idempotencyKey: $options['key'] ?? (string) Str::uuid(),
        lines: $lines,
        paymentMethod: PaymentMethod::from($method),
        discountType: DiscountType::from($options['discount_type'] ?? 'none'),
        discountValue: $money($options['discount_value'] ?? null),
        discountReason: $options['discount_reason'] ?? null,
        cashAmount: $money($options['cash_amount'] ?? null),
        cardAmount: $money($options['card_amount'] ?? null),
        cashReceived: $money($options['cash_received'] ?? null),
    );
}

function sell(object $pos, array $lines, string $method = 'cash', array $options = [], ?User $user = null): Sale
{
    app(BranchContext::class)->hydrate($pos->branch);

    return app(CompleteSale::class)->handle($user ?? $pos->staff, $pos->branch, saleInput($lines, $method, $options));
}

/*
| Printing helpers.
*/

/** The ESC/POS text lines of a ticket document, joined with new lines. */
function ticketText(TicketDocument $document): string
{
    return implode("\n", array_column(app(TicketLayout::class)->lines($document), 'text'));
}

/**
 * A sale with everything the ticket shows: a Mixto line with included toppings,
 * one extra of each category and a note, plus a plain line; 10 % discount and
 * pago mixto with cash received. Subtotal 220, discount 22, total 198.
 */
function fullSale(object $pos): Sale
{
    return sell($pos, [
        posLine($pos, 'mixed', [$pos->sweet, $pos->both], [[$pos->both, 'sweet'], [$pos->healthy, 'healthy']], 'Sin crema'),
        posLine($pos),
    ], 'mixed', [
        'discount_type' => 'percent', 'discount_value' => '10', 'discount_reason' => 'Amiga',
        'cash_amount' => '100', 'card_amount' => '98', 'cash_received' => '150',
    ]);
}
