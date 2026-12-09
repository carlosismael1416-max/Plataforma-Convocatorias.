<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Las llamadas de Laravel al control del motor llevan X-Token-Interno; las demás no. */
class TokenInternoExtractorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.extractor.url' => 'http://127.0.0.1:8001', 'services.extractor.token' => 'interno-123']);
        Http::fake();
    }

    public function test_agrega_el_token_a_las_llamadas_al_extractor(): void
    {
        Http::post('http://127.0.0.1:8001/carga-inicial', ['fuentes' => [1]]);

        Http::assertSent(fn ($peticion) => $peticion->hasHeader('X-Token-Interno', 'interno-123'));
    }

    public function test_no_lo_manda_a_otros_sitios_ni_a_otro_puerto(): void
    {
        Http::get('https://www.secihti.mx/convocatorias/');
        Http::get('http://127.0.0.1:8002/health');

        Http::assertSentCount(2);
        Http::assertNotSent(fn ($peticion) => $peticion->hasHeader('X-Token-Interno'));
    }

    public function test_sin_token_configurado_no_agrega_nada(): void
    {
        config(['services.extractor.token' => null]);

        Http::get('http://127.0.0.1:8001/health');

        Http::assertNotSent(fn ($peticion) => $peticion->hasHeader('X-Token-Interno'));
    }
}
