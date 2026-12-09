<?php

namespace App\Providers;

use App\Http\Responses\SalidaUnificada;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Message\RequestInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            LogoutResponse::class,
            SalidaUnificada::class
        );

        // Todas las llaves son enteras: sin esto, /recurso/create (o
        // cualquier texto) caía en la ruta de detalle y PostgreSQL
        // respondía 500 en lugar de 404. Va en register() porque
        // Filament crea sus rutas antes del boot() de la aplicación.
        $this->app['router']->pattern('record', '[0-9]+');
    }

    public function boot(): void
    {
        // Toda llamada de Laravel al control del motor (FastAPI en
        // 127.0.0.1:8001) lleva el token interno, sin tocar cada llamada.
        Http::globalRequestMiddleware(function (RequestInterface $peticion): RequestInterface {
            $token = (string) config('services.extractor.token');

            if ($token === '' || ! self::vaAlExtractor((string) $peticion->getUri())) {
                return $peticion;
            }

            return $peticion->withHeader('X-Token-Interno', $token);
        });

        ResetPassword::toMailUsing(
            function (object $usuario, string $token): MailMessage {
                $minutos = config('auth.passwords.users.expire', 60);

                return (new MailMessage)
                    ->subject('Restablecer tu contraseña | Proyec Radar')
                    ->greeting('Hola')
                    ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta en la Plataforma de Gestión de Convocatorias del ITSVA.')
                    ->action(
                        'Crear nueva contraseña',
                        route('password.reset', [
                            'token' => $token,
                            'email' => $usuario->getEmailForPasswordReset(),
                        ])
                    )
                    ->line("El enlace vence en {$minutos} minutos.")
                    ->line('Si no lo solicitaste, ignora este correo: tu contraseña no cambiará.')
                    ->salutation('Instituto Tecnológico Superior de Valladolid');
            }
        );
    }

    /** ¿La URL apunta a la API del extractor (mismo esquema, host y puerto)? */
    public static function vaAlExtractor(string $url): bool
    {
        $base = parse_url((string) config('services.extractor.url', 'http://127.0.0.1:8001'));
        $destino = parse_url($url);

        if (! $base || ! $destino) {
            return false;
        }

        $puerto = fn (array $u) => $u['port'] ?? (($u['scheme'] ?? 'http') === 'https' ? 443 : 80);

        return ($base['scheme'] ?? 'http') === ($destino['scheme'] ?? null)
            && ($base['host'] ?? null) === ($destino['host'] ?? null)
            && $puerto($base) === $puerto($destino);
    }
}
