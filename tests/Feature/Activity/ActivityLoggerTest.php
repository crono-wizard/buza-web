<?php

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\ActivityLogger;

/*
 * BIT-02: the central logger: who, branch, IP, and never sensitive data.
 */

beforeEach(function () {
    $this->logger = app(ActivityLogger::class);
});

it('uses the authenticated user and the request IP (as login_logs, request()->ip())', function () {
    $admin = adminUser();
    $this->actingAs($admin);
    $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.7');

    $log = $this->logger->log(ActivityAction::UserCreated, $admin);

    expect($log->user_id)->toBe($admin->id)
        ->and($log->ip)->toBe('203.0.113.7')
        ->and($log->subject_type)->toBe('user')
        ->and($log->branch_id)->toBeNull()
        ->and($log->created_at)->not->toBeNull();
});

it('takes the branch from the subject, or the subject itself when it is a branch', function () {
    $pos = posSetup();
    openCash($pos->staff, $pos->branch);
    $sale = sell($pos, [posLine($pos)]);

    expect($this->logger->log(ActivityAction::SaleReprinted, $sale)->branch_id)->toBe($pos->branch->id)
        ->and($this->logger->log(ActivityAction::BranchUpdated, $pos->branch)->branch_id)->toBe($pos->branch->id)
        ->and($this->logger->log(ActivityAction::PosSettingsUpdated)->branch_id)->toBeNull();
});

it('records the given user over the authenticated one, and none from the console', function () {
    $staff = User::factory()->create();

    expect($this->logger->log(ActivityAction::UserPasswordChanged, $staff, user: $staff)->user_id)->toBe($staff->id)
        ->and($this->logger->log(ActivityAction::UserPasswordChanged, $staff)->user_id)->toBeNull();
});

it('drops sensitive keys at any depth', function () {
    $log = $this->logger->log(ActivityAction::UserUpdated, null, [
        'password' => 'x', 'remember_token' => 'y', 'two_factor_secret' => 'z',
        'before' => ['name' => 'Ana', 'password' => 'old', 'two_factor_recovery_codes' => 'r', 'api_token' => 't'],
        'after' => ['name' => 'Ana María', 'secret_answer' => 's'],
    ]);

    expect(ActivityLog::find($log->id)->properties)->toBe([
        'before' => ['name' => 'Ana'],
        'after' => ['name' => 'Ana María'],
    ]);
});

it('stores no properties when there are none', function () {
    expect($this->logger->log(ActivityAction::UserDeactivated)->properties)->toBeNull();
});

it('diffs only what changed, comparing enums and values', function () {
    expect($this->logger->diff(['name' => 'A', 'role' => 'staff', 'n' => 1], ['name' => 'A', 'role' => 'admin', 'n' => 1]))
        ->toBe(['before' => ['role' => 'staff'], 'after' => ['role' => 'admin']])
        ->and($this->logger->diff(['a' => [1, 2]], ['a' => [1, 2]]))->toBe([])
        ->and($this->logger->diff(['a' => null], ['a' => 'x']))->toBe(['before' => ['a' => null], 'after' => ['a' => 'x']]);
});

it('takes a snapshot without hidden attributes, enums as values', function () {
    $user = User::factory()->admin()->create(['name' => 'Ana']);

    expect($this->logger->snapshot($user, ['name', 'role', 'password', 'remember_token']))->toBe(['name' => 'Ana', 'role' => 'admin']);
});

it('shows the subject, the label and the details of a log', function () {
    $branch = Branch::factory()->create(['name' => 'Pádel']);
    $log = $this->logger->log(ActivityAction::BranchUpdated, $branch, ['before' => ['is_active' => true], 'after' => ['is_active' => false], 'note' => ['a', 'b']]);

    expect($log->fresh()->subjectDescription())->toBe('Sucursal Pádel')
        ->and($log->actionLabel())->toBe('Sucursal editada')
        ->and($log->details())->toBe(['fields' => ['note' => ['a', 'b']], 'changes' => ['is_active' => [true, false]]])
        ->and(ActivityLog::displayValue(true))->toBe('Sí')
        ->and(ActivityLog::displayValue(null))->toBe('—')
        ->and(ActivityLog::displayValue(['a', 'b']))->toBe('a, b')
        ->and(ActivityLog::displayValue(['price' => '10.00', 'included_toppings' => 2]))->toBe('Precio: 10.00; Toppings incluidos: 2')
        ->and($this->logger->log(ActivityAction::BasePricesUpdated)->subjectDescription())->toBe('Precios');
});
