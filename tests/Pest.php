<?php

use App\Actions\CashSessions\OpenCashSession;
use App\Actions\Sales\CompleteSale;
use App\Actions\Sales\VoidSale;
use App\Data\SaleInput;
use App\Data\TicketDocument;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Pricing\Money;
use App\Services\Printing\TicketLayout;
use App\Services\Settings\Settings;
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

// Migrations that change existing data: run without RefreshDatabase (DDL
// commits the transaction) and leave the test database migrated and empty.
pest()->extend(TestCase::class)->in('Migrations');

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

/** P-44: the security setting "Exigir verificación en dos pasos a administradores" (off by default). */
function requireAdminTwoFactor(bool $required = true): void
{
    app(Settings::class)->put(Settings::SECURITY_REQUIRE_ADMIN_TWO_FACTOR, $required);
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

/*
| Reports helpers.
*/

/**
 * Known sales for the reports, all today (Grande: none 80, sweet 105, healthy
 * 115, mixed 115; extras sweet 10 / healthy 15):
 * - Pádel (Ana): A none 80 cash; B sweet [Nuez, Fresa] + extra Nuez = 115 card;
 *   C healthy [Granola, Fresa] + extra Granola (130) and none (80) = 210,
 *   discount 10 "Cumpleaños" = 200 cash; D sweet [Nuez] + extra Nuez = 115,
 *   10 % "Amiga" (rounded to pesos) = 103, voided by Ana with the session open.
 * - Reforma (Luis): E product Chocolate mixed [Nuez, Granola] = 115, discount
 *   5 "Cumpleaños" = 110 cash.
 * Completed: Pádel 3 orders / 4 ice creams / gross 405 / discount 10 / net 395
 * (cash 280, card 115, extras 25); all 4 / 5 / 520 / 15 / 505.
 */
function reportSales(): object
{
    $pos = posSetup();
    $pad = openCash($pos->staff, $pos->branch, '500');

    $sales = (object) ['pos' => $pos, 'padSession' => $pad];
    $sales->a = sell($pos, [posLine($pos)]);
    $sales->b = sell($pos, [posLine($pos, 'sweet', [$pos->sweet, $pos->both], [[$pos->sweet, 'sweet']])], 'card');
    $sales->c = sell($pos, [posLine($pos, 'healthy', [$pos->healthy, $pos->both], [[$pos->healthy, 'healthy']]), posLine($pos)], 'cash', [
        'discount_type' => 'amount', 'discount_value' => '10', 'discount_reason' => 'Cumpleaños',
    ]);
    $sales->d = sell($pos, [posLine($pos, 'sweet', [$pos->sweet], [[$pos->sweet, 'sweet']])], 'cash', [
        'discount_type' => 'percent', 'discount_value' => '10', 'discount_reason' => 'Amiga',
    ]);
    app(VoidSale::class)->handle($pos->staff, $sales->d, 'Error de captura');

    $sales->ref = Branch::factory()->create(['code' => 'REF', 'name' => 'Reforma']);
    $sales->luis = User::factory()->forBranches($sales->ref)->create(['name' => 'Cajero Luis']);
    $sales->refSession = openCash($sales->luis, $sales->ref, '100');
    $other = (object) [...(array) $pos, 'branch' => $sales->ref, 'staff' => $sales->luis, 'product' => Product::factory()->create(['name' => 'Chocolate'])];
    $sales->e = sell($other, [posLine($other, 'mixed', [$pos->sweet, $pos->healthy])], 'cash', [
        'discount_type' => 'amount', 'discount_value' => '5', 'discount_reason' => 'Cumpleaños',
    ]);

    app(BranchContext::class)->hydrate(null);

    return $sales;
}

/*
| Catalog by categories (P-42) helpers.
*/

/** A category inserted by the migration: Helados, Panadería or Cafetería. */
function productCategory(string $name): ProductCategory
{
    return ProductCategory::where('name', $name)->sole();
}

/** A fixed-price product of a category (Panadería by default); null price = "Sin precio". */
function fixedProduct(string $name, ?string $price, string $category = 'Panadería', array $attributes = []): Product
{
    return Product::factory()->fixed(productCategory($category), $price)->create(['name' => $name, ...$attributes]);
}

/** A POS line of a fixed-price product. */
function fixedSaleLine(Product $product, int $quantity = 1, ?string $note = null): array
{
    return ['kind' => 'fixed', 'product_id' => $product->id, 'quantity' => $quantity, 'note' => $note];
}

/** The latest activity log entry of an action. */
function latestActivity(string $action): ActivityLog
{
    return ActivityLog::where('action', $action)->latest('id')->firstOrFail();
}
