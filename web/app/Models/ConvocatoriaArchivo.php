<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConvocatoriaArchivo extends Model
{
    /** tipo_archivo => [texto visible, color del badge, verbo del botón]. */
    public const TIPOS = [
        'PDF' => ['PDF', 'danger', 'Abrir PDF'],
        'WORD' => ['Word', 'info', 'Descargar Word'],
        'EXCEL' => ['Excel', 'success', 'Descargar Excel'],
        'IMAGEN' => ['Imagen', 'warning', 'Ver imagen'],
        'ENLACE' => ['Página web', 'gray', 'Abrir página'],
    ];

    /**
     * Dirección que abre el documento: la ruta protegida si el archivo se
     * guardó en la plataforma, o la dirección oficial si es externo.
     */
    public function enlace(): ?string
    {
        if (filled($this->ruta_archivo)) {
            return route('convocatorias.archivo', $this);
        }

        return filled($this->url_archivo) ? $this->url_archivo : null;
    }

    /** «PDF», «Word», «Página web»…; si no se conoce, se deduce del formato. */
    public function tipoTexto(): string
    {
        return self::TIPOS[$this->tipoClave()][0] ?? 'Documento';
    }

    public function tipoColor(): string
    {
        return self::TIPOS[$this->tipoClave()][1] ?? 'gray';
    }

    public function textoBoton(): string
    {
        return self::TIPOS[$this->tipoClave()][2] ?? 'Abrir documento';
    }

    /** Sitio de donde viene el documento (yucatan.gob.mx), sin la ruta completa. */
    public function sitio(): ?string
    {
        if (filled($this->ruta_archivo)) {
            return 'Guardado en la plataforma';
        }

        $host = parse_url((string) $this->url_archivo, PHP_URL_HOST);

        return $host ? preg_replace('/^www\./', '', $host) : null;
    }

    private function tipoClave(): ?string
    {
        $tipo = strtoupper((string) $this->tipo_archivo);

        if (isset(self::TIPOS[$tipo])) {
            return $tipo;
        }

        $mime = (string) $this->mime_type;

        return match (true) {
            $mime === 'application/pdf' => 'PDF',
            str_starts_with($mime, 'image/') => 'IMAGEN',
            str_contains($mime, 'word') => 'WORD',
            str_contains($mime, 'sheet') || str_contains($mime, 'excel') => 'EXCEL',
            $mime === 'text/html' => 'ENLACE',
            default => null,
        };
    }
}
