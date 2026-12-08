<?php

use App\Models\Branch;
use App\Models\PrintLog;
use App\Models\User;

/*
 * TIC-08: print settings of the device and the test page.
 */

it('shows the settings to any signed-in role, without inline code', function (string $role) {
    $branch = Branch::factory()->create();
    $user = $role === 'admin' ? adminUser() : User::factory()->forBranches($branch)->create();

    $response = $this->actingAs($user)->get(gestion('/impresion'))->assertOk()
        ->assertSee('Configuración de impresión')->assertSee('RawBT')->assertSee('Navegador')
        ->assertSee('x-data="printerSettings"', false)
        ->assertSee('data-test-html="'.route('printing.test', ['formato' => 'html']).'"', false)
        ->assertSee('Impresión');
    expectNoInlineCode($response->getContent());
})->with(['staff', 'admin']);

it('requires login', function () {
    $this->get(gestion('/impresion'))->assertRedirect(route('login'));
});

it('prints the HTML test page in the width of the active branch', function () {
    $branch = Branch::factory()->create(['ticket_paper_width' => 80]);
    $staff = User::factory()->forBranches($branch)->create();

    $html = $this->actingAs($staff)->get(gestion('/impresion/prueba?formato=html'))->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertSee('PÁGINA DE PRUEBA')->getContent();

    expect($html)->toContain('ticket--80')->toContain(substr(str_repeat('1234567890', 5), 0, 48));
    expectNoInlineCode($html);
});

it('uses 58 mm for the admin without a branch', function () {
    $this->actingAs(adminUser())->get(gestion('/impresion/prueba'))->assertOk()->assertSee('ticket--58', false);
});

it('gives the ESC/POS test page for RawBT without recording it', function () {
    $staff = User::factory()->forBranches(Branch::factory()->create())->create();

    $response = $this->actingAs($staff)->getJson(gestion('/impresion/prueba?formato=escpos'))->assertOk()->assertJsonPath('driver', 'rawbt');
    $bytes = base64_decode($response->json('escpos'), true);

    expect($bytes)->toContain("\x1bt\x02")->toContain("P\xB5GINA DE PRUEBA")->toContain("\xA8Listo? \xADS\xA1!")
        ->toContain('12345678901234567890123456789012')->toContain("\x1dV")
        ->and(PrintLog::count())->toBe(0);
});

it('feeds the test page with the device\'s lines, 4 by default and at most 10 (P-48)', function (string $query, string $tail) {
    $staff = User::factory()->forBranches(Branch::factory()->create())->create();

    $bytes = base64_decode($this->actingAs($staff)->getJson(gestion('/impresion/prueba?formato=escpos'.$query))->assertOk()->json('escpos'), true);

    expect($bytes)->toEndWith($tail);
})->with([
    'default' => ['', "\x1bd\x04\x1dVA\x03"],
    'seven' => ['&avance=7', "\x1bd\x07\x1dVA\x03"],
    'none' => ['&avance=0', "\x1ba\x00\x1dVA\x03"],
    'clamped' => ['&avance=99', "\x1bd\x0a\x1dVA\x03"],
]);

it('shows the pause and the paper feed settings', function () {
    $this->actingAs(adminUser())->get(gestion('/impresion'))->assertOk()
        ->assertSee('Pausa entre ticket y copia')->assertSee('Avance de papel (líneas)')
        ->assertSee('x-on:click="togglePause"', false)->assertSee('x-model="feed"', false);
});
