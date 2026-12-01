<?php

namespace App\Livewire\Facturacion;

use App\Concerns\ConAlertas;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\User;
use App\Services\Facturacion\AccesoFacturacion;
use App\Services\Facturacion\EnviarComprobante;
use App\Services\Facturacion\FalloSunat;
use App\Services\Facturacion\ModalidadBoletas;
use App\Services\Facturacion\ProgramarEnvioSunat;
use App\Services\Facturacion\XmlFiscal;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Comprobante electrónico')]
class ComprobantePantalla extends Component
{
    use ConAlertas;

    #[Locked]
    public int $comprobanteId;

    #[Locked]
    public bool $envioConfirmado = false;

    #[Locked]
    public ?int $reprocesarEnvioId = null;

    public bool $showWhatsapp = false;

    public string $telefonoWhatsapp = '';

    #[Locked]
    public ?string $enlaceWhatsapp = null;

    public function abrirWhatsapp(): void
    {
        $comprobante = $this->comprobante();
        $receptor = $comprobante->receptor;
        $telefono = (string) $receptor['tipo'] === '0'
            ? $comprobante->cobro->cliente?->telefono
            : Cliente::query()->where('numero_documento', $receptor['numero'])
                ->whereHas('tipoDocumento', fn ($query) => $query->where('codigo', $receptor['tipo']))
                ->value('telefono');

        $this->resetValidation('telefonoWhatsapp');
        $this->telefonoWhatsapp = (string) $telefono;
        $this->enlaceWhatsapp = null;
        $this->showWhatsapp = true;
    }

    public function prepararWhatsapp(): void
    {
        $comprobante = $this->comprobante();
        $this->telefonoWhatsapp = trim($this->telefonoWhatsapp);
        $this->validate([
            'telefonoWhatsapp' => ['required', 'string', 'max:40', 'regex:/^(?:\+|00)?[0-9 ()-]+$/D'],
        ], attributes: ['telefonoWhatsapp' => 'número de WhatsApp']);

        $numero = preg_replace('/[ ()-]/', '', $this->telefonoWhatsapp);
        if (str_starts_with($numero, '+')) {
            $numero = substr($numero, 1);
        } elseif (str_starts_with($numero, '00')) {
            $numero = substr($numero, 2);
        } elseif (preg_match('/^9[0-9]{8}$/D', $numero)) {
            $numero = '51'.$numero;
        } elseif (! preg_match('/^519[0-9]{8}$/D', $numero)) {
            $this->addError('telefonoWhatsapp', 'Ingresa un celular peruano de 9 dígitos o un número internacional con + y código de país.');

            return;
        }

        if (! preg_match('/^[1-9][0-9]{7,14}$/D', $numero)) {
            $this->addError('telefonoWhatsapp', 'Ingresa un número internacional válido con código de país.');

            return;
        }

        $mensaje = 'Hola, adjuntamos tu comprobante '.XmlFiscal::numero($comprobante).'. Gracias por tu compra.';
        if (XmlFiscal::dato($comprobante, 'entorno') === 'beta') {
            $mensaje .= ' Documento de prueba sin validez tributaria.';
        }

        $this->telefonoWhatsapp = '+'.$numero;
        $this->enlaceWhatsapp = 'https://wa.me/'.$numero.'?text='.rawurlencode($mensaje);
    }

    public function cambiarTelefonoWhatsapp(): void
    {
        $this->enlaceWhatsapp = null;
    }

    private function actor(): User
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function comprobante(): Comprobante
    {
        $c = Comprobante::with(['detalles', 'envios', 'cobro'])->findOrFail($this->comprobanteId);
        AccesoFacturacion::cobro($this->actor(), $c->cobro()->firstOrFail());

        return $c;
    }

    public function mount(Comprobante $comprobante): void
    {
        $this->comprobanteId = $comprobante->id;
        $this->comprobante();
        app(EnviarComprobante::class)->recuperarInterrumpido($this->actor(), $this->comprobanteId);
    }

    public function actualizar(): void
    {
        app(EnviarComprobante::class)->recuperarInterrumpido($this->actor(), $this->comprobanteId);
    }

    public function solicitarEnvio(): void
    {
        $c = $this->comprobante();
        AccesoFacturacion::usuario($this->actor(), 'comprobantes.emitir');
        $this->envioConfirmado = true;
        $this->confirmar('Enviar a SUNAT', mb_strtoupper(XmlFiscal::dato($c, 'entorno')).' · '.XmlFiscal::numero($c).'. '.(ModalidadBoletas::resumen($c) ? 'Se informará esta boleta mediante un resumen y luego podrás consultar su ticket.' : 'Se enviará el XML firmado y se guardará la constancia de recepción.'), 'enviar', 'Enviar documento');
    }

    public function enviar(): void
    {
        abort_unless($this->envioConfirmado, 403);
        $this->envioConfirmado = false;
        app(EnviarComprobante::class)->enviar($this->actor(), $this->comprobanteId);
        $this->notificar('Revisa el estado de SUNAT y el historial de envío.', 'info', toast: false);
    }

    public function solicitarEnvioCola(): void
    {
        $c = $this->comprobante();
        AccesoFacturacion::usuario($this->actor(), 'comprobantes.emitir');
        abort_if(ModalidadBoletas::resumen($c), 403);
        $this->envioConfirmado = true;
        $this->confirmar('Enviar en segundo plano', XmlFiscal::numero($c).' · Se pondrá en la cola SUNAT. El cobro no cambia; revisa el resultado cuando termine el trabajador.', 'enviarEnCola', 'Encolar envío');
    }

    public function enviarEnCola(): void
    {
        abort_unless($this->envioConfirmado, 403);
        $this->envioConfirmado = false;
        $c = $this->comprobante();
        AccesoFacturacion::usuario($this->actor(), 'comprobantes.emitir');
        abort_if(ModalidadBoletas::resumen($c) || $c->envios()->exists() || $c->resumenActivo()->exists(), 403);
        app(ProgramarEnvioSunat::class)->encolar($this->actor(), $c->id);
        $this->notificar('Envío en cola SUNAT. Mantén activo el trabajador y actualiza este detalle para conocer el resultado.', 'info', toast: false);
    }

    public function consultar(): void
    {
        app(EnviarComprobante::class)->consultar($this->actor(), $this->comprobanteId);
        $this->notificar('Consulta terminada. Revisa la respuesta registrada.', 'info');
    }

    public function solicitarReprocesamiento(int $envioId): void
    {
        $c = $this->comprobante();
        AccesoFacturacion::usuario($this->actor(), 'comprobantes.emitir');
        $c->envios()->findOrFail($envioId);
        $this->reprocesarEnvioId = $envioId;
        $this->confirmar('Reprocesar CDR almacenado', XmlFiscal::numero($c).' · Se verificará el SHA-256 y se registrará el resultado del CDR guardado. Esta operación es local: no envía ni consulta SUNAT y conserva el diagnóstico original.', 'reprocesarCdr', 'Reprocesar localmente');
    }

    public function reprocesarCdr(): void
    {
        abort_if($this->reprocesarEnvioId === null, 403);
        $envioId = $this->reprocesarEnvioId;
        $this->reprocesarEnvioId = null;
        try {
            $c = app(EnviarComprobante::class)->reprocesarCdr($this->actor(), $this->comprobanteId, $envioId);
            $this->notificar('CDR reprocesado localmente. Estado: '.$c->estado_sunat->value.'.', 'success', toast: false);
        } catch (FalloSunat $error) {
            $this->addError('facturacion', $error->getMessage());
        }
    }

    public function render(): View
    {
        return view('livewire.facturacion.comprobante', ['comprobante' => $this->comprobante()]);
    }
}
