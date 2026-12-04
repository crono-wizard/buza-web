<?php

use App\Http\Middleware\EnforceIdleTimeout;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireTwoFactorForAdmins;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\Branch;
use App\Models\User;
use App\Services\Branches\BranchContext;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Middleware\SubstituteBindings;

/*
 * {sale} and {cashSession} go through BranchScope, so the active branch must be
 * resolved before route model binding. In production every request starts with
 * an empty BranchContext; here it is forgotten before each request to match.
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->session = openCash($this->pos->staff, $this->pos->branch);
    $this->sale = sell($this->pos, [posLine($this->pos)]);
    app()->forgetInstance(BranchContext::class);
});

it('resolves the branch before binding the models of a fresh request', function (string $path) {
    $path = str_replace(['{sale}', '{session}'], [$this->sale->id, $this->session->id], $path);

    $this->actingAs($this->pos->staff)->withSession(['active_branch_id' => $this->pos->branch->id])
        ->get(gestion($path))->assertOk();
})->with(['/ventas/{sale}', '/ventas/{sale}/ticket', '/caja/{session}', '/caja/{session}/corte']);

it('still hides another branch in a fresh request', function () {
    $other = Branch::factory()->create(['code' => 'REF']);

    $this->actingAs(User::factory()->forBranches($other)->create())
        ->get(gestion("/ventas/{$this->sale->id}"))->assertNotFound();
});

it('runs the session middleware in order, before route model binding', function () {
    app(Kernel::class); // registers the middleware groups and priority in the router
    $route = app('router')->getRoutes()->getByName('pos.sales.show');
    $order = array_values(array_intersect(
        app('router')->gatherRouteMiddleware($route),
        [EnsureUserIsActive::class, EnforceIdleTimeout::class, EnsurePasswordChanged::class, RequireTwoFactorForAdmins::class, ResolveBranchContext::class, SubstituteBindings::class],
    ));

    expect($order)->toBe([EnsureUserIsActive::class, EnforceIdleTimeout::class, EnsurePasswordChanged::class, RequireTwoFactorForAdmins::class, ResolveBranchContext::class, SubstituteBindings::class]);
});
