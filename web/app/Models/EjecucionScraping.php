<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EjecucionScraping extends Model
{
    protected $table = 'ejecuciones_scraping';

    protected $fillable = [
        'fecha_inicio',
        'fecha_fin',
        'estado',
        'total_fuentes',
        'fuentes_exitosas',
        'fuentes_fallidas',
        'total_encontradas',
        'nuevas_convocatorias',
        'convocatorias_actualizadas',
        'duplicados_detectados',
        'total_errores',
        'duracion_segundos',
    ];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'datetime',
            'fecha_fin' => 'datetime',
            'duracion_segundos' => 'decimal:2',
        ];
    }

    /**
     * Mismo límite que MINUTOS_MAX_EJECUCION del extractor (app/main.py).
     * Una ejecución más vieja que esto se quedó colgada (se reinició WSL, la
     * API o el equipo): el extractor la marca FALLIDO en la siguiente
     * ejecución, así que la web no debe tratarla como «en curso».
     */
    public const MINUTOS_MAX_EJECUCION = 60;

    public function scopeEnCurso(Builder $query): Builder
    {
        return $query
            ->whereIn('estado', ['INICIADO', 'EJECUTANDO'])
            ->where('fecha_inicio', '>=', now()->subMinutes(self::MINUTOS_MAX_EJECUCION));
    }

    public function ejecucionesFuentes(): HasMany
    {
        return $this->hasMany(
            EjecucionFuente::class,
            'ejecucion_scraping_id'
        );
    }

    public function errores(): HasMany
    {
        return $this->hasMany(
            BitacoraError::class,
            'ejecucion_scraping_id'
        );
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(
            ApiEvento::class,
            'ejecucion_scraping_id'
        );
    }
}
