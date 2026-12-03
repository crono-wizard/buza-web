<?php

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * SUC-01, SUC-02: branch administration (admin, Administración mode).
 */

beforeEach(function () {
    $this->actingAs(adminUser());
});

function branchForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Centro',
        'code' => 'cen',
        'manual_folio_series' => '',
        'address' => 'Av. Juárez 10',
        'phone' => '4440000000',
        'whatsapp' => '4440000001',
        'map_url' => 'https://maps.google.com/?q=centro',
        'latitude' => '22.1500000',
        'longitude' => '-100.9800000',
        'opening_hours' => [
            ['days' => 'Lun-Vie', 'from' => '12:00', 'to' => '21:00'],
            ['days' => '', 'from' => '', 'to' => ''],
        ],
        'ticket_paper_width' => '80',
        'sort_order' => '3',
        'is_active' => '1',
        'show_on_website' => '0',
    ], $overrides);
}

describe('listing and creating', function () {
    it('lists branches with code, series, paper and status', function () {
        Branch::factory()->create(['name' => 'Pádel', 'code' => 'PAD', 'manual_folio_series' => 'PAD-M']);
        Branch::factory()->inactive()->create(['name' => 'Vieja']);

        $response = $this->get(gestion('/admin/sucursales'))
            ->assertOk()
            ->assertSee('Pádel')->assertSee('PAD')->assertSee('Serie manual PAD-M')->assertSee('Ticket 58 mm')
            ->assertSee('Vieja')->assertSee('Inactiva');

        expectNoInlineCode($response->getContent());
    });

    it('shows the create form', function () {
        $response = $this->get(gestion('/admin/sucursales/crear'))->assertOk()
            ->assertSee('Nueva sucursal')->assertSee('name="opening_hours[3][days]"', false);

        expectNoInlineCode($response->getContent());
    });

    it('creates a branch with a slug, the default manual series and the opening hours', function () {
        $this->post(gestion('/admin/sucursales'), branchForm())
            ->assertRedirect(route('admin.branches.index'))
            ->assertSessionHas('status', 'Se creó la sucursal Centro.');

        expect(Branch::sole())
            ->code->toBe('CEN')
            ->slug->toBe('centro')
            ->manual_folio_series->toBe('CEN-M')
            ->ticket_paper_width->toBe(80)
            ->sort_order->toBe(3)
            ->is_active->toBeTrue()
            ->show_on_website->toBeFalse()
            ->latitude->toBe('22.1500000')
            ->opening_hours->toBe([['days' => 'Lun-Vie', 'from' => '12:00', 'to' => '21:00']])
            ->last_folio_number->toBe(0);
    });

    it('makes the slug unique', function () {
        Branch::factory()->create(['slug' => 'centro']);

        $this->post(gestion('/admin/sucursales'), branchForm());

        expect(Branch::where('code', 'CEN')->sole()->slug)->toBe('centro-2');
    });

    it('never takes folio counters or the slug from the form', function () {
        $this->post(gestion('/admin/sucursales'), branchForm([
            'last_folio_number' => 500, 'last_manual_folio_number' => 9, 'slug' => 'otro',
        ]));

        expect(Branch::sole())->last_folio_number->toBe(0)->last_manual_folio_number->toBe(0)->slug->toBe('centro');
    });

    it('validates the fields', function (array $overrides, string $field) {
        Branch::factory()->create(['code' => 'PAD', 'manual_folio_series' => 'PAD-M']);

        $this->post(gestion('/admin/sucursales'), branchForm($overrides))->assertSessionHasErrors($field);

        expect(Branch::count())->toBe(1);
    })->with([
        'code too long' => [['code' => 'CENT'], 'code'],
        'code with digits' => [['code' => 'C3N'], 'code'],
        'taken code' => [['code' => 'pad'], 'code'],
        'taken series' => [['manual_folio_series' => 'PAD-M'], 'manual_folio_series'],
        'bad series' => [['manual_folio_series' => 'CEN M'], 'manual_folio_series'],
        'missing name' => [['name' => ''], 'name'],
        'paper width' => [['ticket_paper_width' => '70'], 'ticket_paper_width'],
        'latitude' => [['latitude' => '91'], 'latitude'],
        'longitude' => [['longitude' => '-181'], 'longitude'],
        'map url' => [['map_url' => 'no es url'], 'map_url'],
        'hours without days' => [['opening_hours' => [['days' => '', 'from' => '12:00', 'to' => '21:00']]], 'opening_hours.0.days'],
        'bad hour' => [['opening_hours' => [['days' => 'Lun', 'from' => '25:00', 'to' => '21:00']]], 'opening_hours.0.from'],
        'too many rows' => [['opening_hours' => array_fill(0, 5, ['days' => 'Lun', 'from' => '12:00', 'to' => '21:00'])], 'opening_hours'],
    ]);

    it('keeps only valid codes and paper widths at the database level', function () {
        expect(fn () => DB::table('branches')->insert(['code' => 'pad', 'name' => 'x', 'slug' => 'x', 'manual_folio_series' => 'X']))
            ->toThrow(QueryException::class)
            ->and(fn () => DB::table('branches')->insert(['code' => 'XYZ', 'name' => 'x', 'slug' => 'x', 'manual_folio_series' => 'X', 'ticket_paper_width' => 70]))
            ->toThrow(QueryException::class);
    });
});

describe('editing', function () {
    it('updates the branch and keeps its slug', function () {
        $branch = Branch::factory()->create(['code' => 'CEN', 'slug' => 'centro', 'manual_folio_series' => 'CEN-M']);

        $this->get(gestion("/admin/sucursales/{$branch->id}/editar"))->assertOk()->assertSee('Editar');

        $this->put(gestion("/admin/sucursales/{$branch->id}"), branchForm(['name' => 'Centro Histórico', 'code' => 'CEH']))
            ->assertRedirect(route('admin.branches.index'));

        expect($branch->fresh())->name->toBe('Centro Histórico')->code->toBe('CEH')->slug->toBe('centro');
    });

    it('freezes the code and the manual series once folios were issued', function (array $state) {
        $branch = Branch::factory()->create(['code' => 'CEN', 'manual_folio_series' => 'CEN-M'] + $state);

        $this->get(gestion("/admin/sucursales/{$branch->id}/editar"))
            ->assertSee('ya emitió folios')->assertSee('readonly', false);

        $this->put(gestion("/admin/sucursales/{$branch->id}"), branchForm(['code' => 'XYZ', 'manual_folio_series' => 'XYZ-M']))
            ->assertSessionHasErrors(['code', 'manual_folio_series']);

        expect($branch->fresh())->code->toBe('CEN')->manual_folio_series->toBe('CEN-M');

        // Everything else can still change.
        $this->put(gestion("/admin/sucursales/{$branch->id}"), branchForm(['code' => 'CEN', 'manual_folio_series' => 'CEN-M', 'name' => 'Otro']))
            ->assertSessionHasNoErrors();
        expect($branch->fresh()->name)->toBe('Otro');
    })->with([
        'regular folios' => [['last_folio_number' => 1]],
        'manual pads' => [['last_manual_folio_number' => 100]],
    ]);

    it('deactivates a branch without deleting it (SUC-02)', function () {
        $branch = Branch::factory()->create(['code' => 'CEN', 'manual_folio_series' => 'CEN-M']);
        $staff = User::factory()->forBranches($branch)->create();

        $this->put(gestion("/admin/sucursales/{$branch->id}"), branchForm(['code' => 'CEN', 'is_active' => '0']));

        expect($branch->fresh()->is_active)->toBeFalse()
            ->and($staff->branches()->count())->toBe(1)
            ->and($staff->canUseBranch($branch->fresh()))->toBeFalse();
    });

    it('has no delete route', function () {
        $branch = Branch::factory()->create();

        $this->delete(gestion("/admin/sucursales/{$branch->id}"))->assertStatus(405);
        expect($branch->fresh())->not->toBeNull();
    });
});
