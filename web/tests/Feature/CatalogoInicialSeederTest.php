<?php

namespace Tests\Feature;

use Database\Seeders\CatalogoInicialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogoInicialSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_siembra_categorias_organismos_y_fuentes_sin_duplicar(): void
    {
        $this->seed(CatalogoInicialSeeder::class);
        DB::table('fuentes')->where('nombre', 'TecNM - Convocatorias')->update(['activa' => false]);
        $this->seed(CatalogoInicialSeeder::class);

        $this->assertSame(count(CatalogoInicialSeeder::CATEGORIAS), DB::table('categorias')->count());
        $this->assertSame(count(CatalogoInicialSeeder::ORGANISMOS), DB::table('organismos')->count());
        $this->assertSame(count(CatalogoInicialSeeder::FUENTES), DB::table('fuentes')->count());
        // Respeta lo que el administrador cambió.
        $this->assertFalse((bool) DB::table('fuentes')->where('nombre', 'TecNM - Convocatorias')->value('activa'));
        $this->assertSame('FAM', json_decode(DB::table('fuentes')->where('url_base', 'like', '%dgesui%')->value('selector_config'), true)['programa_anual']);
    }
}
