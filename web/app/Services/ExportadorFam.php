<?php

namespace App\Services;

use App\Models\Propuesta;
use App\Models\ProyectoInfraestructura;
use App\Support\TextoEnriquecido;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Archivos de una propuesta de infraestructura para llevar al SISAD:
 *
 *  - Oficio de solicitud (PDF), con la tabla CONCEPTO / MONTO del ejemplo
 *    del TecNM, para imprimir y firmar.
 *  - Documento del proyecto (PDF), con las secciones de la Etapa 2.
 *  - Libro de Excel: registro de metas (Etapa 1), integración (Etapa 2) y
 *    una hoja por prioridad como base de las especificaciones.
 */
class ExportadorFam
{
    public static function cargar(Propuesta $propuesta): Propuesta
    {
        return $propuesta->load([
            'convocatoria',
            'usuario',
            'proyectosInfraestructura.itemsPresupuesto',
            'proyectosInfraestructura.laminas',
        ]);
    }

    public static function oficioPdf(Propuesta $propuesta): StreamedResponse
    {
        $propuesta = self::cargar($propuesta);

        $pdf = Pdf::loadView('pdf.fam-oficio', [
            'propuesta' => $propuesta,
            'proyectos' => $propuesta->proyectosInfraestructura,
            'anio' => self::anioFiscal($propuesta),
        ])->setPaper('letter', 'portrait');

        return self::descargar($pdf->output(), 'oficio_solicitud_fam_' . $propuesta->id . '.pdf', 'application/pdf');
    }

    public static function proyectoPdf(Propuesta $propuesta): StreamedResponse
    {
        $propuesta = self::cargar($propuesta);

        $pdf = Pdf::loadView('pdf.fam-proyecto', [
            'propuesta' => $propuesta,
            'anio' => self::anioFiscal($propuesta),
        ])->setPaper('letter', 'portrait');

        return self::descargar($pdf->output(), 'proyecto_fam_' . $propuesta->id . '.pdf', 'application/pdf');
    }

    public static function excel(Propuesta $propuesta): StreamedResponse
    {
        $propuesta = self::cargar($propuesta);
        $proyectos = $propuesta->proyectosInfraestructura;

        $directorio = storage_path('app/tmp');
        File::ensureDirectoryExists($directorio);
        $ruta = $directorio . '/fam_' . $propuesta->id . '_' . Str::uuid() . '.xlsx';

        $negrita = (new Style())->setFontBold();
        $writer = new Writer();

        try {
            $writer->openToFile($ruta);
            $fila = fn (array $valores, ?Style $estilo = null) => $writer->addRow(
                Row::fromValues(array_map(self::celda(...), $valores), $estilo)
            );

            // 1. Registro de metas (Etapa 1).
            $writer->getCurrentSheet()->setName('Registro de metas');
            $fila(['FAM ' . self::anioFiscal($propuesta) . ' · REGISTRO DE METAS (ETAPA 1)'], $negrita);
            $fila(['Plantel', $propuesta->fam_plantel]);
            $fila(['Número de oficio', $propuesta->fam_numero_oficio]);
            $fila([]);
            $fila([
                'Prioridad', 'Rubro', 'Tipo de proyecto', 'Nombre', 'Responsable', 'Cargo', 'Teléfono', 'Correo',
                'Tipo de obra', 'Etapa de la obra', 'Descripción', 'Uso', 'Impacto', 'Impacto negativo',
                'Costo total con IVA', 'Criterios', 'Matrícula 2024-2025', 'Incremento de matrícula',
            ], $negrita);

            foreach ($proyectos as $p) {
                $fila([
                    $p->prioridad, $p->rubroTexto(), $p->tipoTexto(), $p->nombre, $p->responsable_nombre,
                    $p->responsable_cargo, $p->responsable_telefono, $p->responsable_correo,
                    $p->esObra() ? $p->tipoObraTexto() : '', $p->esObra() ? $p->etapaObraTexto() : '',
                    $p->descripcion, $p->esObra() ? $p->uso : '', $p->esObra() ? '' : $p->impacto,
                    $p->impacto_negativo, $p->costo_total, implode('; ', $p->criteriosTexto()), $p->matricula,
                    $p->incremento_matricula,
                ]);
            }

            $fila(['', '', '', 'TOTAL', '', '', '', '', '', '', '', '', '', '', $proyectos->sum(fn ($p) => $p->montoSolicitado())], $negrita);

            // 2. Integración de proyecto (Etapa 2).
            $writer->addNewSheetAndMakeItCurrent()->setName('Integración');
            $fila(['FAM ' . self::anioFiscal($propuesta) . ' · INTEGRACIÓN DE PROYECTO (ETAPA 2)'], $negrita);
            $fila(['Número de oficio', $propuesta->fam_numero_oficio]);
            $fila(['Introducción', TextoEnriquecido::texto($propuesta->fam_introduccion)]);
            $fila(['Diagnóstico institucional', TextoEnriquecido::texto($propuesta->diagnostico)]);
            $fila(['Objetivo general', TextoEnriquecido::texto($propuesta->fam_objetivo_general)]);
            $fila(['Conclusión', TextoEnriquecido::texto($propuesta->fam_conclusion)]);
            $fila([]);
            $fila(['Prioridad', 'Proyecto', 'Introducción del proyecto', 'Justificación', 'Objetivos específicos', 'Matrícula', 'Incremento'], $negrita);

            foreach ($proyectos as $p) {
                $fila([
                    $p->prioridad, $p->nombre, $p->introduccion, $p->justificacion,
                    implode("\n", array_map(fn ($o, $i) => ($i + 1) . '. ' . $o, $p->objetivosEspecificos(), array_keys($p->objetivosEspecificos()))),
                    $p->matricula, $p->incremento_matricula,
                ]);
            }

            // 3. Una hoja por prioridad: base para el Excel de especificaciones.
            foreach ($proyectos as $p) {
                $writer->addNewSheetAndMakeItCurrent()->setName('Prioridad ' . $p->prioridad);
                $fila(['Plantel', $propuesta->fam_plantel], $negrita);
                $fila(['Número de oficio', $propuesta->fam_numero_oficio], $negrita);
                $fila(['Prioridad', $p->prioridad], $negrita);
                $fila(['Nombre del proyecto', $p->nombre], $negrita);
                $fila(['Rubro', $p->rubroTexto()]);
                $fila([]);
                $fila(['Concepto', 'Descripción / especificación', 'Partida', 'Cantidad', 'Precio unitario', 'Importe'], $negrita);

                foreach ($p->itemsPresupuesto as $item) {
                    $fila([
                        $item->concepto, TextoEnriquecido::texto($item->descripcion), $item->categoria_gasto,
                        (float) $item->cantidad, (float) $item->precio_unitario,
                        round((float) $item->cantidad * (float) $item->precio_unitario, 2),
                    ]);
                }

                $fila(['', '', '', '', 'Total presupuestado', round($p->montoFam(), 2)], $negrita);
                $fila(['', '', '', '', 'Costo con IVA registrado', $p->costo_total]);
            }

            $writer->close();
        } catch (\Throwable $e) {
            File::delete($ruta);

            throw $e;
        }

        return response()->streamDownload(function () use ($ruta): void {
            readfile($ruta);
            File::delete($ruta);
        }, 'fam_' . $propuesta->id . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** El FAM que se solicita es el del año siguiente al de la convocatoria. */
    public static function anioFiscal(Propuesta $propuesta): int
    {
        $base = $propuesta->convocatoria?->fecha_cierre ?? $propuesta->created_at ?? now();

        return (int) $base->format('Y') + 1;
    }

    /** Evita fórmulas al abrir el Excel (=, +, -, @ al inicio). */
    private static function celda(mixed $valor): string|int|float
    {
        if ($valor === null) {
            return '';
        }

        if (is_int($valor) || is_float($valor)) {
            return $valor;
        }

        $texto = (string) $valor;

        return preg_match('/^[=+\-@\t\r]/', $texto) ? "'" . $texto : $texto;
    }

    private static function descargar(string $contenido, string $nombre, string $tipo): StreamedResponse
    {
        // Livewire solo admite descargas en stream (ver VistaPreviaPropuesta).
        return response()->streamDownload(fn () => print($contenido), $nombre, ['Content-Type' => $tipo]);
    }
}
