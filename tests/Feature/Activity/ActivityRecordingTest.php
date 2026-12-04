<?php

use App\Actions\Branches\CreateBranch;
use App\Actions\Branches\UpdateBranch;
use App\Actions\CashSessions\CloseCashSession;
use App\Actions\CashSessions\RecordCashMovement;
use App\Actions\CashSessions\ReopenCashSession;
use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateSize;
use App\Actions\Catalog\SaveTopping;
use App\Actions\Pricing\ApplyBasePriceToAllBranches;
use App\Actions\Pricing\SetBranchPrices;
use App\Actions\Pricing\UpdateBasePrices;
use App\Actions\Printing\RecordPrint;
use App\Actions\Sales\VoidSale;
use App\Actions\Users\CreateUser;
use App\Actions\Users\DeactivateUser;
use App\Actions\Users\ReactivateUser;
use App\Actions\Users\ResetPassword;
use App\Actions\Users\ResetTwoFactor;
use App\Actions\Users\UpdateUser;
use App\Console\Commands\ResetPassword as ResetPasswordCommand;
use App\Enums\CashMovementType;
use App\Enums\PrintDriver;
use App\Enums\PrintType;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Topping;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Pricing\Money;
use App\Services\Settings\Settings;

/*
 * BIT-01, BIT-02: every recorded action with who, branch, entity and detail.
 */

/** The only log of an action. */
function activity(string $action): ActivityLog
{
    return ActivityLog::where('action', $action)->sole();
}

beforeEach(function () {
    $this->admin = adminUser(['name' => 'Dueña']);
    $this->actingAs($this->admin);
});

describe('users', function () {
    beforeEach(function () {
        $this->branch = Branch::factory()->create(['code' => 'PAD', 'name' => 'Pádel']);
    });

    it('records a new user without its password', function () {
        $user = app(CreateUser::class)->handle(
            ['name' => 'Ana', 'username' => 'ana', 'email' => null], Role::Staff, 'secreta-123', true, [$this->branch->id], true,
        );

        $log = activity('user.created');
        expect($log->user_id)->toBe($this->admin->id)
            ->and($log->subject_type)->toBe('user')
            ->and($log->subject_id)->toBe($user->id)
            ->and($log->properties)->toMatchArray(['username' => 'ana', 'role' => 'staff', 'can_record_cash_movements' => true, 'branches' => ['Pádel']])
            ->and(json_encode($log->properties))->not->toContain('password')->not->toContain('secreta');
    });

    it('records the changes of an edit (role, branches, permission) and nothing when unchanged', function () {
        $other = Branch::factory()->create(['code' => 'REF', 'name' => 'Reforma']);
        $user = User::factory()->forBranches($this->branch)->create(['name' => 'Ana', 'username' => 'ana', 'email' => null])->fresh();
        $data = ['name' => 'Ana', 'username' => 'ana', 'email' => null, 'role' => Role::Staff, 'branch_ids' => [$this->branch->id, $other->id], 'can_record_cash_movements' => true];

        app(UpdateUser::class)->handle($user, $data);
        app(UpdateUser::class)->handle($user->fresh(), $data);

        $log = activity('user.updated');
        expect($log->properties)->toBe([
            'before' => ['can_record_cash_movements' => false, 'branches' => ['Pádel']],
            'after' => ['can_record_cash_movements' => true, 'branches' => ['Pádel', 'Reforma']],
        ]);

        app(UpdateUser::class)->handle($user->fresh(), [...$data, 'role' => Role::Admin]);
        expect(ActivityLog::where('action', 'user.updated')->latest('id')->first()->properties['after'])
            ->toMatchArray(['role' => 'admin', 'branches' => [], 'can_record_cash_movements' => false]);
    });

    it('records deactivation and reactivation', function () {
        $user = User::factory()->create();

        app(DeactivateUser::class)->handle($user);
        app(ReactivateUser::class)->handle($user);

        expect(activity('user.deactivated')->subject_id)->toBe($user->id)
            ->and(activity('user.reactivated')->user_id)->toBe($this->admin->id);
    });

    it('records a password reset by an admin with its source, never the password', function () {
        $user = User::factory()->create();

        $password = app(ResetPassword::class)->handle($user, 'admin', '10.0.0.1');

        $log = activity('user.password_reset');
        expect($log->properties)->toBe(['source' => 'admin'])
            ->and(json_encode($log))->not->toContain($password);
    });

    it('records a password reset from the console with no user', function () {
        auth()->logout();
        User::factory()->create(['username' => 'ana']);

        $this->artisan('buza:reset-password', ['username' => 'ana'])
            ->expectsConfirmation(ResetPasswordCommand::QUESTION, 'yes')
            ->assertSuccessful();

        $log = activity('user.password_reset');
        expect($log->user_id)->toBeNull()
            ->and($log->properties['source'])->toBe(ResetPasswordCommand::LOG_SOURCE);
    });

    it('records a two-factor reset by an admin once (not also as disabled by the user)', function () {
        $user = User::factory()->withTwoFactor()->create();

        app(ResetTwoFactor::class)->handle($user, 'admin');

        expect(activity('user.two_factor_reset')->subject_id)->toBe($user->id)
            ->and(ActivityLog::where('action', 'user.two_factor_disabled')->exists())->toBeFalse();
    });
});

describe('own account (Fortify)', function () {
    it('records the user changing their own password', function () {
        $user = User::factory()->create(['password' => 'actual-1234']);

        $this->actingAs($user)->put(gestion('/user/password'), [
            'current_password' => 'actual-1234', 'password' => 'nueva-contrasena', 'password_confirmation' => 'nueva-contrasena',
        ])->assertSessionHasNoErrors();

        $log = activity('user.password_changed');
        expect($log->user_id)->toBe($user->id)
            ->and($log->subject_id)->toBe($user->id)
            ->and($log->properties)->toBeNull();
    });

    it('records enabling (on confirmation) and disabling their own two-factor', function () {
        $user = User::factory()->create();

        actingWithConfirmedPassword($user)->post(gestion('/user/two-factor-authentication'));
        expect(ActivityLog::where('action', 'user.two_factor_enabled')->exists())->toBeFalse();

        actingWithConfirmedPassword($user)
            ->post(gestion('/user/confirmed-two-factor-authentication'), ['code' => currentOtp(decrypt($user->fresh()->two_factor_secret))])
            ->assertSessionHasNoErrors();
        expect(activity('user.two_factor_enabled')->user_id)->toBe($user->id);

        actingWithConfirmedPassword($user)->delete(gestion('/user/two-factor-authentication'));
        expect(activity('user.two_factor_disabled')->subject_id)->toBe($user->id);
    });
});

describe('branches and catalog', function () {
    it('records a new branch and the changes of an edit', function () {
        $branch = app(CreateBranch::class)->handle([
            'code' => 'PAD', 'name' => 'Pádel', 'address' => null, 'phone' => null, 'whatsapp' => null, 'opening_hours' => null,
            'map_url' => null, 'latitude' => null, 'longitude' => null, 'manual_folio_series' => 'PAD-M', 'ticket_paper_width' => 58, 'sort_order' => 1, 'is_active' => true, 'show_on_website' => true,
        ]);

        app(UpdateBranch::class)->handle($branch, [...$branch->only($branch->getFillable()), 'name' => 'Pádel Club']);

        expect(activity('branch.created')->branch_id)->toBe($branch->id)
            ->and(activity('branch.created')->properties['code'])->toBe('PAD')
            ->and(activity('branch.updated')->properties)->toBe(['before' => ['name' => 'Pádel'], 'after' => ['name' => 'Pádel Club']]);
    });

    it('records products: created, edited, deactivated and activated (through the HTTP forms)', function () {
        $product = app(CreateProduct::class)->handle(['name' => 'Natural', 'sort_order' => 1, 'is_active' => true]);
        expect(activity('product.created')->subject_id)->toBe($product->id);

        $this->put(gestion("/admin/productos/{$product->id}"), ['name' => 'Natural griego', 'sort_order' => '1', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->put(gestion("/admin/productos/{$product->id}"), ['name' => 'Natural griego', 'sort_order' => '1', 'is_active' => '0']);
        $this->put(gestion("/admin/productos/{$product->id}"), ['name' => 'Natural griego', 'sort_order' => '1', 'is_active' => '1']);

        expect(activity('product.updated')->properties)->toBe(['before' => ['name' => 'Natural'], 'after' => ['name' => 'Natural griego']])
            ->and(activity('product.deactivated')->properties['after'])->toBe(['is_active' => false])
            ->and(activity('product.activated')->properties['after'])->toBe(['is_active' => true]);
    });

    it('records sizes: created with prices, edited and deactivated (through the HTTP forms)', function () {
        $size = app(CreateSize::class)->handle(['name' => 'Chico', 'sort_order' => 1, 'is_active' => true], [
            'none' => ['price' => '50', 'included_toppings' => 0], 'sweet' => ['price' => '60', 'included_toppings' => 1],
            'healthy' => ['price' => '65', 'included_toppings' => 1], 'mixed' => ['price' => '65', 'included_toppings' => 1],
        ]);

        expect(activity('size.created')->properties['prices']['sweet'])->toBe(['price' => '60.00', 'included_toppings' => 1]);

        $this->put(gestion("/admin/tamanos/{$size->id}"), ['name' => 'Chiquito', 'sort_order' => '1', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->put(gestion("/admin/tamanos/{$size->id}"), ['name' => 'Chiquito', 'sort_order' => '1', 'is_active' => '0']);

        expect(activity('size.updated')->properties['after'])->toBe(['name' => 'Chiquito'])
            ->and(activity('size.deactivated')->subject_id)->toBe($size->id);
    });

    it('records toppings: created with categories, edited, deactivated and activated', function () {
        $categories = toppingCategories();
        $save = app(SaveTopping::class);

        $topping = $save->handle(new Topping, ['name' => 'Nuez', 'sort_order' => 1, 'is_active' => true], [$categories['sweet']->id]);
        $save->handle($topping, ['name' => 'Nuez', 'sort_order' => 1, 'is_active' => true], [$categories['sweet']->id, $categories['healthy']->id]);
        $save->handle($topping, ['name' => 'Nuez', 'sort_order' => 1, 'is_active' => false], [$categories['sweet']->id, $categories['healthy']->id]);
        $save->handle($topping, ['name' => 'Nuez', 'sort_order' => 1, 'is_active' => true], [$categories['sweet']->id, $categories['healthy']->id]);
        $save->handle($topping, ['name' => 'Nuez', 'sort_order' => 1, 'is_active' => true], [$categories['sweet']->id, $categories['healthy']->id]);

        expect(activity('topping.created')->properties)->toMatchArray(['name' => 'Nuez', 'categories' => [$categories['sweet']->name]])
            ->and(activity('topping.updated')->properties['after']['categories'])->toHaveCount(2)
            ->and(activity('topping.deactivated')->subject_id)->toBe($topping->id)
            ->and(activity('topping.activated')->subject_id)->toBe($topping->id);
    });
});

describe('prices and settings', function () {
    beforeEach(function () {
        $this->categories = toppingCategories();
        $this->size = grande();
        $this->branch = Branch::factory()->create(['code' => 'PAD', 'name' => 'Pádel']);
        $this->sweet = $this->size->prices->firstWhere('topping_mode.value', 'sweet');
    });

    it('records only the base prices that changed', function () {
        app(UpdateBasePrices::class)->handle(
            [$this->sweet->id => ['price' => '110', 'included_toppings' => 3]],
            [$this->categories['sweet']->id => ['name' => $this->categories['sweet']->name, 'extra_price' => '10.00']],
        );

        $log = activity('prices.base_updated');
        expect($log->subject_type)->toBeNull()
            ->and($log->properties)->toBe([
                'before' => ['Grande · Endulzados' => ['price' => '105.00', 'included_toppings' => 3]],
                'after' => ['Grande · Endulzados' => ['price' => '110.00', 'included_toppings' => 3]],
            ]);
    });

    it('records the overrides of a branch and the "apply base" with what it removed', function () {
        app(SetBranchPrices::class)->handle($this->branch, [$this->sweet->id => '120'], [$this->categories['healthy']->id => '18']);

        $log = activity('prices.branch_updated');
        expect($log->branch_id)->toBe($this->branch->id)
            ->and($log->properties['before'])->toBe(['Grande · Endulzados' => null, 'Extra '.$this->categories['healthy']->name => null])
            ->and($log->properties['after'])->toBe(['Grande · Endulzados' => '120.00', 'Extra '.$this->categories['healthy']->name => '18.00']);

        app(ApplyBasePriceToAllBranches::class)->handle($this->sweet);
        app(ApplyBasePriceToAllBranches::class)->handle();

        $logs = ActivityLog::where('action', 'prices.base_applied')->orderBy('id')->get();
        expect($logs[0]->properties)->toBe(['price' => 'Grande · Endulzados', 'overrides_removed' => 1])
            ->and($logs[1]->properties)->toBe(['price' => 'Todos los precios', 'overrides_removed' => 1]);
    });

    it('records the discount cap and the ticket settings (through the HTTP forms)', function () {
        $this->put(gestion('/admin/ajustes/pos'), ['discount_max_percent' => '15'])->assertSessionHasNoErrors();
        $this->put(gestion('/admin/ajustes/ticket'), ['footer' => 'Vuelve pronto', 'legal_text' => '', 'business_name' => '', 'tax_id' => ''])
            ->assertSessionHasNoErrors();

        expect(activity('settings.pos_updated')->properties)->toBe(['before' => ['discount_max_percent' => null], 'after' => ['discount_max_percent' => 15]])
            ->and(activity('settings.ticket_updated')->properties['after'])->toBe(['footer' => 'Vuelve pronto', 'legal_text' => null])
            ->and(app(Settings::class)->discountMaxPercent())->toBe(15);
    });
});

describe('cash and sales', function () {
    beforeEach(function () {
        $this->pos = posSetup();
        $this->staff = $this->pos->staff;
        $this->staff->forceFill(['can_record_cash_movements' => true])->save();
        $this->session = openCash($this->staff, $this->pos->branch, '500');
    });

    it('records the opening with its float, in the branch, by the staff user', function () {
        $log = activity('cash_session.opened');

        expect($log->user_id)->toBe($this->staff->id)
            ->and($log->branch_id)->toBe($this->pos->branch->id)
            ->and($log->subject_id)->toBe($this->session->id)
            ->and($log->properties)->toBe(['opening_float' => '500.00']);
    });

    it('records a sale, its discount, and not again on an idempotent replay', function () {
        $sale = sell($this->pos, [posLine($this->pos), posLine($this->pos)], 'cash', [
            'key' => 'b7a0e6c4-1111-4c1e-9f00-000000000001', 'discount_type' => 'amount', 'discount_value' => '20', 'discount_reason' => 'Cliente frecuente',
        ]);
        sell($this->pos, [posLine($this->pos), posLine($this->pos)], 'cash', [
            'key' => 'b7a0e6c4-1111-4c1e-9f00-000000000001', 'discount_type' => 'amount', 'discount_value' => '20', 'discount_reason' => 'Cliente frecuente',
        ]);

        expect(activity('sale.completed')->properties)->toMatchArray(['folio' => $sale->folio, 'total' => '140.00', 'payment_method' => 'cash', 'items_count' => 2])
            ->and(activity('sale.completed')->branch_id)->toBe($this->pos->branch->id)
            ->and(activity('sale.discount_applied')->properties)->toMatchArray(['discount_type' => 'amount', 'discount_total' => '20.00', 'reason' => 'Cliente frecuente']);
    });

    it('records a sale without discount only as completed', function () {
        sell($this->pos, [posLine($this->pos)]);

        expect(ActivityLog::where('action', 'sale.discount_applied')->exists())->toBeFalse();
    });

    it('records a cash movement', function () {
        app(RecordCashMovement::class)->handle($this->staff, $this->session, CashMovementType::Expense, Money::of('35.50'), 'Hielo');

        $log = activity('cash_movement.created');
        expect($log->subject_type)->toBe('cash_movement')
            ->and($log->branch_id)->toBe($this->pos->branch->id)
            ->and($log->properties)->toBe(['type' => 'expense', 'amount' => '35.50', 'reason' => 'Hielo', 'cash_session_id' => $this->session->id]);
    });

    it('records the closing with expected, counted and difference', function () {
        sell($this->pos, [posLine($this->pos)]);

        app(CloseCashSession::class)->handle($this->staff, $this->session, Money::of('570'));

        expect(activity('cash_session.closed')->properties)->toBe([
            'expected_cash' => '580.00', 'counted_cash' => '570.00', 'cash_difference' => '-10.00', 'net_total' => '80.00',
        ]);
    });

    it('records a void before the closing, and after it with the adjustment', function () {
        $first = sell($this->pos, [posLine($this->pos)]);
        $second = sell($this->pos, [posLine($this->pos, 'sweet')]);

        app(VoidSale::class)->handle($this->staff, $first, 'Error de captura');
        app(CloseCashSession::class)->handle($this->staff, $this->session, Money::of('605'));
        app(BranchContext::class)->hydrate(null);
        app(VoidSale::class)->handle($this->admin, $second, 'Cobro doble');

        $voids = ActivityLog::where('action', 'sale.voided')->orderBy('id')->get();
        expect($voids[0]->properties)->toBe(['folio' => $first->folio, 'total' => '80.00', 'reason' => 'Error de captura', 'after_close' => false])
            ->and($voids[1]->properties['after_close'])->toBeTrue()
            ->and($voids[1]->user_id)->toBe($this->admin->id)
            ->and($voids[1]->branch_id)->toBe($this->pos->branch->id);

        $adjusted = activity('cash_session.adjusted');
        expect($adjusted->subject_id)->toBe($this->session->id)
            ->and($adjusted->properties)->toBe([
                'reason' => 'void_after_close',
                'folio' => $second->folio,
                'before' => ['net_total' => '105.00', 'cash_total' => '105.00', 'expected_cash' => '605.00', 'cash_difference' => '0.00'],
                'after' => ['net_total' => '0.00', 'cash_total' => '0.00', 'expected_cash' => '500.00', 'cash_difference' => '105.00'],
            ]);
    });

    it('records the reopening with the replaced closing', function () {
        app(CloseCashSession::class)->handle($this->staff, $this->session, Money::of('500'));

        app(ReopenCashSession::class)->handle($this->admin, $this->session);

        expect(activity('cash_session.reopened')->properties['replaced_closing'])->toMatchArray(['net_total' => '0.00', 'cash_difference' => '0.00'])
            ->and(activity('cash_session.reopened')->user_id)->toBe($this->admin->id);
    });

    it('records reprints of a sale ticket, not the original prints', function () {
        $sale = sell($this->pos, [posLine($this->pos)]);
        $print = app(RecordPrint::class);

        $print->handle($this->staff, $sale, PrintType::Customer, PrintDriver::Browser);
        $print->handle($this->staff, $sale, PrintType::CashCopy, PrintDriver::Browser);
        $print->handle($this->staff, $sale, PrintType::Reprint, PrintDriver::RawBt);

        expect(activity('sale.reprinted')->properties)->toBe(['folio' => $sale->folio, 'driver' => 'rawbt'])
            ->and(activity('sale.reprinted')->user_id)->toBe($this->staff->id);
    });
});
