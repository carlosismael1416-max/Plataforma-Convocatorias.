<?php

namespace App\Filament\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Ordena una columna que guarda claves (PUBLICADA, BECA, CORRIENTE…) por el
 * texto que ve el usuario, en orden alfabético. Sin esto, PostgreSQL ordena
 * por la clave y el resultado no coincide con lo que se lee en la tabla.
 *
 * Sirve igual para ->sortable(query: …) de una columna y para
 * ->orderQueryUsing(…) de un grupo: los dos reciben $query y $direction.
 */
final class OrdenPorEtiqueta
{
    /**
     * @param  array<string, string>  $etiquetas  clave => texto visible
     * @param  string|null  $siNulo  clave que se usa cuando la columna es NULL
     */
    public static function de(string $columna, array $etiquetas, ?string $siNulo = null): Closure
    {
        return static function (Builder $query, string $direction) use ($columna, $etiquetas, $siNulo): Builder {
            [$sql, $valores] = self::sql($query->qualifyColumn($columna), $etiquetas, $siNulo);

            return $query->orderByRaw($sql.' '.(strtolower($direction) === 'desc' ? 'desc' : 'asc'), $valores);
        };
    }

    /**
     * CASE que convierte cada clave en su posición alfabética.
     *
     * @param  array<string, string>  $etiquetas
     * @return array{0: string, 1: list<mixed>}
     */
    public static function sql(string $columna, array $etiquetas, ?string $siNulo = null): array
    {
        $orden = collect($etiquetas)
            ->sortBy(fn (string $texto): string => Str::lower(Str::ascii($texto)))
            ->keys()
            ->values();

        $expresion = $siNulo !== null ? "COALESCE({$columna}, ?)" : $columna;
        $valores = $siNulo !== null ? [$siNulo] : [];
        $casos = '';

        foreach ($orden as $posicion => $clave) {
            $casos .= ' WHEN ? THEN '.($posicion + 1);
            $valores[] = $clave;
        }

        return ["CASE {$expresion}{$casos} ELSE ".($orden->count() + 1).' END', $valores];
    }
}
