<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class ConfigurarWorkerSunat extends Command
{
    protected $signature = 'facturacion:worker {--instalar : Instala y activa un servicio systemd del usuario en Linux}';

    protected $description = 'Muestra o instala el trabajador de la cola SUNAT, sin enviar documentos directamente';

    public function handle(): int
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            $this->error('El instalador automático requiere Linux con systemd. Ejecuta php artisan queue:work sunat --queue=sunat --sleep=2 --tries=1 --timeout=60 en tu sistema.');

            return self::FAILURE;
        }
        $escapar = static fn (string $valor): string => '"'.str_replace(['\\', '"', '%'], ['\\\\', '\\"', '%%'], $valor).'"';
        $php = PHP_BINARY;
        $directorio = base_path();
        if (preg_match('/[\r\n\x00]/', $php.$directorio)) {
            $this->error('La ruta del proyecto o de PHP no es válida para systemd.');

            return self::FAILURE;
        }
        $contenido = "[Unit]\nDescription=SisRest - envios SUNAT\nAfter=network.target\n\n[Service]\nType=simple\nWorkingDirectory=".$escapar($directorio)."\nExecStart=".$escapar($php).' '.$escapar($directorio.'/artisan')." queue:work sunat --queue=sunat --sleep=2 --tries=1 --timeout=60 --max-time=3600\nRestart=always\nRestartSec=5\nKillSignal=SIGTERM\nTimeoutStopSec=75\n\n[Install]\nWantedBy=default.target\n";
        if (! $this->option('instalar')) {
            $this->line($contenido);
            $this->info('Vista previa. Usa --instalar para guardar y activar el servicio del usuario.');

            return self::SUCCESS;
        }
        $config = getenv('XDG_CONFIG_HOME') ?: ((getenv('HOME') ?: '').'/.config');
        if (! str_starts_with($config, '/') || $config === '/.config') {
            $this->error('No se encontró la configuración del usuario. Ejecuta este comando con tu usuario habitual, sin sudo.');

            return self::FAILURE;
        }
        // Fail before writing if no user systemd session is available.
        $comprobar = new Process(['systemctl', '--user', 'show-environment']);
        $comprobar->run();
        if (! $comprobar->isSuccessful()) {
            $this->error('No hay una sesión systemd de usuario disponible. Ejecuta el comando desde tu sesión de Ubuntu, sin sudo.');

            return self::FAILURE;
        }
        $ruta = $config.'/systemd/user/sisrest-sunat.service';
        if (File::exists($ruta) && File::get($ruta) !== $contenido) {
            $this->error('Ya existe un servicio diferente en '.$ruta.'. Revísalo antes de reemplazarlo.');

            return self::FAILURE;
        }
        File::ensureDirectoryExists(dirname($ruta));
        File::put($ruta, $contenido);
        foreach ([['daemon-reload'], ['enable', '--now', 'sisrest-sunat.service']] as $args) {
            $proceso = new Process(['systemctl', '--user', ...$args]);
            $proceso->run();
            if (! $proceso->isSuccessful()) {
                $this->error('El archivo quedó guardado, pero systemd no completó la activación. Revisa systemctl --user status sisrest-sunat.');

                return self::FAILURE;
            }
        }
        $this->info('Servicio SUNAT activado. Iniciará con tu sesión de usuario. Estado: systemctl --user status sisrest-sunat');

        return self::SUCCESS;
    }
}
