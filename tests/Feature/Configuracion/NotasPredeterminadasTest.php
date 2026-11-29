<?php

use App\Livewire\Configuracion\MotivosAnulacion;
use App\Livewire\Configuracion\NotasPredeterminadas;
use App\Models\NotaPredeterminada;
use App\Models\User;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class);
});

test('restaurant configuration can create edit and deactivate a preset note', function () {
    $actor = User::factory()->create();
    $actor->givePermissionTo('configuracion.restaurante');
    $this->actingAs($actor);

    $component = Livewire::test(NotasPredeterminadas::class)
        ->call('editar')
        ->set('texto', ' Picante ')
        ->call('guardar')
        ->assertHasErrors(['texto' => 'unique'])
        ->set('texto', ' Sin azúcar ')
        ->call('guardar')
        ->assertHasNoErrors();

    $nota = NotaPredeterminada::where('texto', 'Sin azúcar')->firstOrFail();
    $component->call('editar', $nota->id)
        ->set('texto', 'Poca azúcar')
        ->set('activo', false)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSee('Poca azúcar');
    expect($nota->fresh()->activo)->toBeFalse();
});

test('restaurant configuration exposes its two catalogues under the existing permission', function () {
    $actor = User::factory()->create();
    $this->actingAs($actor);

    $this->get(route('configuracion.notas-predeterminadas'))->assertForbidden();
    $this->get(route('configuracion.motivos-anulacion'))->assertForbidden();

    $actor->givePermissionTo('configuracion.restaurante');
    $this->get(route('configuracion.notas-predeterminadas'))->assertOk()->assertSee('Picante');
    $this->get(route('configuracion.motivos-anulacion'))->assertOk()->assertSee('Motivos de anulación');
    Livewire::test(MotivosAnulacion::class)
        ->call('nuevoMotivo')
        ->set('codigo', 'solicitud-cliente')
        ->set('nombre', 'Solicitud del cliente')
        ->call('guardarMotivo')
        ->assertHasNoErrors()
        ->assertSee('Solicitud del cliente');
    $this->get(route('configuracion.seguridad-anulaciones'))->assertOk()->assertDontSee('Solicitud del cliente');
});

test('common validation rules display Spanish messages', function () {
    $errores = Validator::make(['motivo' => '', 'claveConfirmacion' => '111111', 'claveNueva' => '222222'], [
        'motivo' => ['required'],
        'claveConfirmacion' => ['same:claveNueva'],
    ])->errors();

    expect($errores->first('motivo'))->toBe('El campo motivo es obligatorio.');
    expect($errores->first('claveConfirmacion'))->toBe('El campo confirmación de la clave debe coincidir con clave nueva.');
});
