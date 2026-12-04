<?php

use App\Enums\ActivityAction;
use App\Enums\LoginEvent;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\LoginLog;
use App\Models\User;

/*
 * BIT-03: the activity and access logs for the admin: filters, pagination,
 * phone layout without inline code, admin-only.
 */

/** A log row written directly, at a given moment. */
function logRow(string $action, array $attributes = []): ActivityLog
{
    return ActivityLog::create([
        'action' => $action,
        'created_at' => now(),
        'ip' => '127.0.0.1',
        ...$attributes,
    ]);
}

beforeEach(function () {
    $this->admin = adminUser(['name' => 'Dueña']);
    $this->pad = Branch::factory()->create(['code' => 'PAD', 'name' => 'Pádel']);
    $this->ref = Branch::factory()->create(['code' => 'REF', 'name' => 'Reforma']);
    $this->ana = User::factory()->forBranches($this->pad)->create(['name' => 'Cajera Ana', 'username' => 'ana']);
    $this->luis = User::factory()->forBranches($this->ref)->create(['name' => 'Cajero Luis', 'username' => 'luis']);

    logRow('cash_session.opened', ['user_id' => $this->ana->id, 'branch_id' => $this->pad->id, 'properties' => ['opening_float' => '500.00']]);
    logRow('cash_movement.created', ['user_id' => $this->luis->id, 'branch_id' => $this->ref->id, 'properties' => ['reason' => 'Hielo']]);
    logRow('user.updated', ['user_id' => $this->admin->id, 'subject_type' => 'user', 'subject_id' => $this->ana->id,
        'properties' => ['before' => ['name' => 'Ana'], 'after' => ['name' => 'Cajera Ana']]]);
    logRow('prices.base_updated', ['user_id' => $this->admin->id, 'created_at' => now()->subDays(40)]);
});

function activityPage(array $query = [])
{
    return test()->actingAs(test()->admin)->get(gestion('/admin/bitacora/actividad').($query ? '?'.http_build_query($query) : ''));
}

it('lists this month newest first with user, branch, entity, IP and the before/after detail', function () {
    $response = activityPage()->assertOk()
        ->assertSeeInOrder(['>Usuario editado</p>', '>Movimiento de efectivo</p>', '>Caja abierta</p>'], false)
        ->assertSee('Usuario ana')
        ->assertSee('Cajera Ana')->assertSee('Pádel')->assertSee('127.0.0.1')
        ->assertSee('Ver detalle')->assertSee('Antes:')->assertSee('Después:')
        ->assertSee('Fondo:')->assertSee('500.00')
        ->assertDontSee('>Precios base editados</p>', false);

    expectNoInlineCode($response->getContent());
});

it('filters by user, branch, entity, action and dates', function (array $query, array $see, array $dontSee) {
    $response = activityPage($query)->assertOk();

    // The card titles (the action filter lists every label as an option).
    foreach ($see as $text) {
        $response->assertSee(">{$text}</p>", false);
    }
    foreach ($dontSee as $text) {
        $response->assertDontSee(">{$text}</p>", false);
    }
})->with([
    'user' => fn () => [['user_id' => test()->luis->id], ['Movimiento de efectivo'], ['Caja abierta', 'Usuario editado']],
    'branch' => fn () => [['branch_id' => test()->pad->id], ['Caja abierta'], ['Movimiento de efectivo', 'Usuario editado']],
    'entity' => fn () => [['entity' => 'cash_movement'], ['Movimiento de efectivo'], ['Caja abierta', 'Usuario editado']],
    'action' => fn () => [['action' => 'user.updated'], ['Usuario editado'], ['Caja abierta', 'Movimiento de efectivo']],
    'dates' => fn () => [['from' => now()->subDays(45)->toDateString(), 'to' => now()->subDays(35)->toDateString()], ['Precios base editados'], ['Caja abierta']],
]);

it('rejects unknown filter values', function (array $query, string $field) {
    activityPage($query)->assertSessionHasErrors($field);
})->with([
    [['entity' => 'secret'], 'entity'],
    [['action' => 'sale.deleted'], 'action'],
    [['user_id' => 99999], 'user_id'],
    [['from' => '2026-12-10', 'to' => '2026-12-01'], 'to'],
]);

it('paginates by 50', function () {
    foreach (range(1, 55) as $i) {
        logRow('sale.completed', ['user_id' => $this->ana->id, 'branch_id' => $this->pad->id]);
    }

    activityPage()->assertOk()->assertSee('58 registros')->assertSee('page=2', false);
    activityPage(['page' => 2])->assertOk()->assertSee('>Caja abierta</p>', false);
});

it('shows the access log tab with its filters', function () {
    LoginLog::create(['user_id' => $this->ana->id, 'branch_id' => $this->pad->id, 'username' => 'ana', 'event' => LoginEvent::Success, 'ip' => '10.0.0.5', 'user_agent' => 'Mozilla/5.0 Android']);
    LoginLog::create(['user_id' => null, 'username' => 'intruso', 'event' => LoginEvent::Failed, 'ip' => '10.0.0.9', 'user_agent' => 'curl']);

    $response = $this->actingAs($this->admin)->get(gestion('/admin/bitacora/accesos'))->assertOk()
        ->assertSee('Actividad')->assertSee('Accesos')
        ->assertSee('Inicio de sesión')->assertSee('10.0.0.5')->assertSee('Mozilla/5.0 Android')
        ->assertSee('Intento fallido')->assertSee('intruso');
    expectNoInlineCode($response->getContent());

    $this->get(gestion('/admin/bitacora/accesos?event=failed'))->assertSee('intruso')->assertDontSee('10.0.0.5');
    $this->get(gestion('/admin/bitacora/accesos?user_id='.$this->ana->id))->assertSee('10.0.0.5')->assertDontSee('intruso');
    $this->get(gestion('/admin/bitacora/accesos?branch_id='.$this->ref->id))->assertSee('No hay registros con estos filtros.');
    $this->get(gestion('/admin/bitacora/accesos?event=hack'))->assertSessionHasErrors('event');
});

it('is admin-only and in Administración mode', function (string $path) {
    $this->actingAs($this->ana)->get(gestion($path))->assertForbidden();

    $this->actingAs($this->admin)->withSession(['active_branch_id' => $this->pad->id])
        ->get(gestion($path))->assertRedirect(route('gestion.home'));

    auth()->logout();
    $this->get(gestion($path))->assertRedirect(route('login'));
})->with(['/admin/bitacora/actividad', '/admin/bitacora/accesos']);

it('shows the Bitácora link to admins in Administración', function () {
    $this->actingAs($this->admin)->get(gestion('/'))->assertSee(gestion('/admin/bitacora/actividad'));
});

it('lists every action of the catalog in the action filter', function () {
    $response = activityPage()->assertOk();

    foreach (ActivityAction::cases() as $action) {
        $response->assertSee('value="'.$action->value.'"', false);
    }
});
