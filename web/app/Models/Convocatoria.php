<?php

namespace App\Models;

use App\Support\TextoEnriquecido;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

use App\Models\Concerns\RegistraActividad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Convocatoria extends Model
{
    use RegistraActividad;

    protected $table = 'convocatorias';

    /** Columna generada para buscar (tsvector): no se muestra ni se envía al navegador. */
    protected $hidden = ['busqueda'];

    protected $fillable = [
                'convocatoria_padre_id',
'titulo',
        'descripcion',
        'objetivo',
        'fecha_publicacion',
        'fecha_inicio',
        'fecha_cierre',
        'monto_minimo',
        'monto_maximo',
        'moneda',
        'modalidad',
        'ubicacion',
        'categoria_id',
        'organismo_id',
        'fuente_id',
        'subido_por_user_id',
        'url_original',
        'url_hash',
        'contenido_hash',
        'origen',
        'estado',
        'fecha_extraccion',
        'tipo',
        'dirigido_a',
    ];

    /** Tipos visibles: etiqueta, icono corto y color (fondo, texto). */
    public const TIPOS = [
        'FINANCIAMIENTO' => ['Financiamiento', '💰', '#DBEAFE', '#1D4ED8'],
        'BECA' => ['Beca', '🎓', '#EDE9FE', '#6D28D9'],
        'PREMIO' => ['Premio / reconocimiento', '🏆', '#FEF3C7', '#B45309'],
        'CONCURSO' => ['Concurso o hackatón', '🥇', '#FCE7F3', '#BE185D'],
        'EVENTO' => ['Evento', '📅', '#CFFAFE', '#0E7490'],
        'FORMACION' => ['Formación', '📚', '#D1FAE5', '#047857'],
        'PROGRAMA' => ['Programa', '🧭', '#E0E7FF', '#4338CA'],
    ];

    /** A quién va dirigida o a quién puede ayudar. */
    public const AUDIENCIAS = [
        'INSTITUCION' => 'Institución',
        'DOCENTES' => 'Docentes e investigadores',
        'ESTUDIANTES' => 'Estudiantes',
    ];

    /** Icono y colores (fondo, texto, borde) de cada audiencia. */
    public const ESTILO_AUDIENCIAS = [
        'INSTITUCION' => ['🏛️', '#E0E7FF', '#3730A3', '#C7D2FE'],
        'DOCENTES' => ['👩‍🏫', '#CCFBF1', '#0F766E', '#99F6E4'],
        'ESTUDIANTES' => ['🎒', '#FFEDD5', '#C2410C', '#FED7AA'],
    ];

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4: string}> [etiqueta, icono, fondo, texto, borde] */
    public function audienciasConEstilo(): array
    {
        return array_values(array_filter(array_map(
            fn ($clave) => isset(self::AUDIENCIAS[$clave])
                ? [self::AUDIENCIAS[$clave], ...self::ESTILO_AUDIENCIAS[$clave]]
                : null,
            (array) ($this->dirigido_a ?? [])
        )));
    }

    /** [etiqueta, icono, fondo, texto] del tipo; las antiguas sin tipo cuentan como financiamiento. */
    public function infoTipo(): array
    {
        return self::TIPOS[$this->tipo ?? 'FINANCIAMIENTO'] ?? self::TIPOS['FINANCIAMIENTO'];
    }

    /**
     * Variables CSS con los colores del tipo, para que la tarjeta tome su
     * color (clase «con-tipo», regla en itsva/estilos-vidrio).
     */
    public function estiloTipo(): string
    {
        [, , $fondo, $color] = $this->infoTipo();

        return "--tipo: {$color}; --tipo-suave: {$fondo};";
    }

    /** Etiquetas de a quién va dirigida (vacío si no se sabe). */
    public function etiquetasDirigidoA(): array
    {
        return array_values(array_filter(array_map(
            fn ($clave) => self::AUDIENCIAS[$clave] ?? null,
            (array) ($this->dirigido_a ?? [])
        )));
    }

	public function usuariosSeguimiento(): HasMany
{
    return $this->hasMany(
        UsuarioConvocatoria::class,
        'convocatoria_id'
    );
}

    /**
     * Excluye las convocatorias cuya fecha de cierre ya pasó.
     * Las que no tienen fecha se conservan (filtro "sin fecha").
     */
    /**
     * Lo que ven todos los usuarios como convocatoria abierta (docente,
     * directivo y admin usan el mismo criterio): publicada y no vencida.
     */
    /** Descripción para mostrar: con formato si se escribió en el editor; el texto del motor, en párrafos. */
    public function descripcionHtml(string $siVacio = 'Sin descripción.'): HtmlString
    {
        return TextoEnriquecido::mostrar($this->descripcion, $siVacio);
    }

    public function objetivoHtml(string $siVacio = 'Sin objetivo.'): HtmlString
    {
        return TextoEnriquecido::mostrar($this->objetivo, $siVacio);
    }

    /** Solo el texto (extractos, búsquedas, exportaciones, calendario). */
    public function descripcionTexto(): string
    {
        return TextoEnriquecido::texto($this->descripcion);
    }

    public function objetivoTexto(): string
    {
        return TextoEnriquecido::texto($this->objetivo);
    }

    /*
    |--------------------------------------------------------------------------
    | Regla única de visibilidad
    |--------------------------------------------------------------------------
    | Qué convocatorias ve la gente. Úsala siempre por estos scopes; no
    | repitas los estados a mano. El extractor tiene la misma regla en
    | extractor/app/reglas_visibilidad.py y la prueba
    | ReglaVisibilidadTest comprueba que ambas digan lo mismo.
    |
    |  - publicadas(): alguna vez publicadas = vigentes + historial.
    |  - visibles():   vigentes (lo que se puede aprovechar hoy).
    |  - historial():  publicadas cuya fecha de cierre ya pasó, o cerradas.
    |
    | Nunca se muestran las de tipo NO_APLICA (resultados, vacantes, no
    | elegibles para el ITSVA).
    */

    /** Estados de una convocatoria abierta para participar. */
    public const ESTADOS_VIGENTES = ['PUBLICADA', 'ACTIVA'];

    /** Estados de una convocatoria que se publicó (abierta o ya cerrada). */
    public const ESTADOS_PUBLICADOS = ['PUBLICADA', 'ACTIVA', 'CERRADA'];

    /**
     * Las mismas condiciones para consultas con DB::table() (sin modelo),
     * por ejemplo en Estadísticas. $alias es el alias de la tabla, si tiene.
     */
    public static function soloPublicadas(QueryBuilder|Builder $query, string $alias = ''): QueryBuilder|Builder
    {
        $columna = fn (string $nombre) => $alias !== '' ? "{$alias}.{$nombre}" : $nombre;

        return $query
            ->whereIn($columna('estado'), self::ESTADOS_PUBLICADOS)
            ->where(fn ($q) => $q->whereNull($columna('tipo'))->orWhere($columna('tipo'), '<>', 'NO_APLICA'));
    }

    public function scopeNoOcultas(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('tipo')->orWhere('tipo', '<>', 'NO_APLICA'));
    }

    public function scopePublicadas(Builder $query): Builder
    {
        return self::soloPublicadas($query);
    }

    public function scopeVisibles(Builder $query): Builder
    {
        return $query
            ->whereIn('estado', self::ESTADOS_VIGENTES)
            ->noOcultas()
            ->noVencidas();
    }

    /** Historial: cerradas o publicadas cuya fecha de cierre ya pasó. */
    public function scopeHistorial(Builder $query): Builder
    {
        return $query->noOcultas()->where(
            fn (Builder $q) => $q
                ->where('estado', 'CERRADA')
                ->orWhere(
                    fn (Builder $p) => $p
                        ->whereIn('estado', self::ESTADOS_VIGENTES)
                        ->whereDate('fecha_cierre', '<', today())
                )
        );
    }

    /** Vigentes que cierran entre hoy y dentro de $dias días. */
    public function scopeCierranEn(Builder $query, int $dias): Builder
    {
        return $query
            ->visibles()
            ->whereNotNull('fecha_cierre')
            ->whereDate('fecha_cierre', '<=', today()->addDays($dias));
    }

    /** Filtra por tipo (FINANCIAMIENTO incluye las antiguas sin tipo) y por audiencia. */
    public function scopeDeTipo(Builder $query, ?string $tipo): Builder
    {
        if (! $tipo || ! isset(self::TIPOS[$tipo])) {
            return $query;
        }

        return $tipo === 'FINANCIAMIENTO'
            ? $query->where(fn (Builder $q) => $q->whereNull('tipo')->orWhere('tipo', 'FINANCIAMIENTO'))
            : $query->where('tipo', $tipo);
    }

    public function scopeDirigidaA(Builder $query, ?string $audiencia): Builder
    {
        if (! $audiencia || ! isset(self::AUDIENCIAS[$audiencia])) {
            return $query;
        }

        return $query->whereJsonContains('dirigido_a', $audiencia);
    }

    /**
     * Búsqueda en español sin importar acentos ni mayúsculas:
     * «investigacion» encuentra «Investigación» y «becas» encuentra «beca»
     * (columna busqueda, migración 2026_12_04_100000). También busca en el
     * título como texto parcial y en el nombre del organismo y la categoría.
     */
    public function scopeBuscarTexto(Builder $query, ?string $texto): Builder
    {
        $texto = Str::lower(Str::ascii(trim((string) $texto)));

        if ($texto === '') {
            return $query;
        }

        $palabras = array_values(array_filter(
            preg_split('/[^a-z0-9]+/', $texto) ?: [],
            fn (string $palabra) => strlen($palabra) >= 2
        ));

        $patron = '%' . addcslashes($texto, '%_\\') . '%';

        return $query->where(function (Builder $q) use ($palabras, $patron): void {
            if ($palabras !== []) {
                $q->whereRaw(
                    "busqueda @@ to_tsquery('spanish', ?)",
                    [implode(' & ', array_map(fn (string $palabra) => $palabra . ':*', $palabras))]
                );
            }

            $q->orWhereRaw('itsva_sin_acentos(titulo) ilike ?', [$patron])
                ->orWhereHas('organismo', fn (Builder $o) => $o->whereRaw('itsva_sin_acentos(nombre) ilike ?', [$patron]))
                ->orWhereHas('categoria', fn (Builder $c) => $c->whereRaw('itsva_sin_acentos(nombre) ilike ?', [$patron]));
        });
    }

    public function scopeNoVencidas(Builder $query): Builder
    {
        return $query->where(
            fn (Builder $consulta) => $consulta
                ->whereNull('fecha_cierre')
                ->orWhereDate('fecha_cierre', '>=', today())
        );
    }

    protected function casts(): array
    {
        return [
            'fecha_publicacion' => 'date',
            'fecha_inicio' => 'date',
            'fecha_cierre' => 'date',
            'dirigido_a' => 'array',
            'clasificacion_motivo' => 'array',
            'fecha_extraccion' => 'datetime',

            'monto_minimo' => 'decimal:2',
            'monto_maximo' => 'decimal:2',
        ];
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(
            self::class,
            'convocatoria_padre_id'
        );
    }

    public function capitulos(): HasMany
    {
        return $this->hasMany(
            self::class,
            'convocatoria_padre_id'
        )->orderBy('id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function organismo(): BelongsTo
    {
        return $this->belongsTo(Organismo::class);
    }

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }

    public function requisitos(): HasMany
    {
        return $this->hasMany(ConvocatoriaRequisito::class)
            ->orderBy('orden');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(ConvocatoriaArchivo::class);
    }

    public function revisiones(): HasMany
    {
        return $this->hasMany(ConvocatoriaRevision::class)
            ->orderByDesc('fecha_revision');
    }

    public function modalidadesFinanciamiento(): HasMany
    {
        return $this->hasMany(
            ConvocatoriaModalidad::class,
            'convocatoria_id'
        );
    }

    public function apoyosFinancieros(): HasMany
    {
        return $this->hasMany(
            ConvocatoriaApoyo::class,
            'convocatoria_id'
        );
    }

    public function revisionesAdministrativas(): HasMany
    {
        return $this->hasMany(
            ConvocatoriaRevisionAdministrativa::class,
            'convocatoria_id'
        )
            ->orderByDesc('fecha_decision')
            ->orderByDesc('id');
    }

    protected static function booted(): void
    {
        static::saving(function (self $convocatoria): void {
            $url = trim(
                (string) $convocatoria->url_original
            );

            if ($url === '') {
                $convocatoria->url_original = null;
                $convocatoria->url_hash = null;

                return;
            }

            $convocatoria->url_original = $url;

            $convocatoria->url_hash = static::hashUrl($url);
        });
    }

    /**
     * Misma normalización que extractor/app/urls.py: esquema y host en
     * minúsculas, sin "www.", sin puerto ni fragmento, sin barra final
     * (salvo la raíz) y conservando la query. Ambos lados deben producir
     * el mismo url_hash para que el índice único detecte duplicados.
     */
    public static function normalizarUrl(string $url): string
    {
        $partes = parse_url(trim($url));

        if ($partes === false || ! isset($partes['host'])) {
            return rtrim(trim($url), '/');
        }

        $host = strtolower($partes['host']);

        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        $ruta = ($partes['path'] ?? '') !== '' ? $partes['path'] : '/';

        if ($ruta !== '/') {
            $ruta = rtrim($ruta, '/');
        }

        $resultado = strtolower($partes['scheme'] ?? 'https')
            . '://' . $host . $ruta;

        if (($partes['query'] ?? '') !== '') {
            $resultado .= '?' . $partes['query'];
        }

        return $resultado;
    }

    public static function hashUrl(string $url): string
    {
        return hash('sha256', static::normalizarUrl($url));
    }
public function propuestas(): HasMany
{
    return $this->hasMany(Propuesta::class);
}

public function propuestasBase(): HasMany
{
    return $this->hasMany(PropuestaBase::class);
}
public function financiamientos(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(
        ConvocatoriaFinanciamiento::class,
        'convocatoria_id'
    );
}

    public function subidoPor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'subido_por_user_id'
        );
    }

    public function seguimiento(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ConvocatoriaSeguimiento::class);
    }

    protected function accionActividad(): array
    {
        return ['CONVOCATORIA', 'la convocatoria'];
    }

    protected function nombreActividad(): string
    {
        return (string) $this->titulo;
    }
}
