<?php

namespace App\Filament\Concerns;

use App\Services\CargaInicial;
use App\Services\InterruptorMotor;
use Filament\Notifications\Notification;

/**
 * Tarjeta «Carga inicial 2025-2026» del Dashboard del administrador: se
 * muestra mientras la carga no se haya hecho ni omitido. La autorización
 * se vuelve a comprobar en App\Services\CargaInicial.
 */
trait GestionaCargaInicial
{
    /** @var list<int|string> Ids de fuentes marcadas. */
    public array $cargaFuentes = [];

    public bool $cargaNoticias = true;

    /** @var list<int|string> Años marcados (2025, 2026 o los dos). */
    public array $cargaAnios = CargaInicial::ANIOS;

    public function mountGestionaCargaInicial(): void
    {
        // Todas marcadas de inicio; el administrador quita las que no quiera.
        $this->cargaFuentes = CargaInicial::fuentesDisponibles()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function iniciarCargaSeleccionada(): void
    {
        $fuentes = array_map('intval', $this->cargaFuentes);
        $anios = array_map('intval', $this->cargaAnios);

        if ($anios === []) {
            Notification::make()->title('Elige al menos un año')->body('Marca 2025, 2026 o los dos.')->warning()->send();

            return;
        }

        if ($fuentes === [] && ! $this->cargaNoticias) {
            Notification::make()->title('Elige qué descargar')->body('Marca al menos una fuente o las noticias.')->warning()->send();

            return;
        }

        if (! InterruptorMotor::activo()) {
            Notification::make()->title('Motor apagado')->body('Enciende el motor para hacer la carga inicial.')->warning()->send();

            return;
        }

        try {
            $respuesta = CargaInicial::iniciar($fuentes, $this->cargaNoticias, auth()->user(), $anios);
        } catch (\Illuminate\Http\Client\ConnectionException $error) {
            report($error);
            Notification::make()->title('Motor de extracción no disponible')->body('Verifica que la API del extractor esté en línea.')->danger()->send();

            return;
        }

        if ($respuesta->status() !== 202) {
            Notification::make()->title('No se pudo iniciar la carga')->body(CargaInicial::mensajeError($respuesta))->warning()->send();

            return;
        }

        Notification::make()
            ->title('Carga inicial en marcha')
            ->body('Descargando convocatorias de ' . CargaInicial::textoAnios(CargaInicial::aniosValidos($anios)) . '. Corre en segundo plano, una fuente a la vez. Recibirás una notificación al terminar.')
            ->success()
            ->send();
    }

    public function omitirCargaInicial(): void
    {
        CargaInicial::omitir(auth()->user());

        Notification::make()
            ->title('Carga inicial omitida')
            ->body('El ciclo automático de cada 6 horas seguirá trayendo las convocatorias nuevas.')
            ->success()
            ->send();
    }

    /** Datos para el parcial filament.admin.carga-inicial. */
    protected function datosCargaInicial(): array
    {
        $estado = CargaInicial::estado();

        return [
            'cargaInicial' => $estado + [
                // Pendiente, o en curso aunque sea una repetición lanzada desde
                // Motor de extracción; al terminar desaparece y solo queda allá.
                'mostrar' => ! $estado['completada'] || $estado['en_curso'],
                'fuentes' => $estado['completada'] ? collect() : CargaInicial::fuentesDisponibles(),
            ],
        ];
    }
}
