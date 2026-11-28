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
        $php = PHP_BINARY;
        $directorio = base_path();
        try {
            $contenido = self::contenido($php, $directorio);
        } catch (\InvalidArgumentException) {
            $this->error('La ruta del proyecto o de PHP no es válida para systemd.');

            return self::FAILURE;
        }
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
            $anterior = File::get($ruta);
            if (! self::esVersionAnterior($anterior, $php, $directorio)) {
                $this->error('Ya existe un servicio diferente en '.$ruta.'. Revísalo antes de reemplazarlo.');

                return self::FAILURE;
            }
            $copia = $ruta.'.bak-'.date('YmdHis').'-'.bin2hex(random_bytes(3));
            if (! File::copy($ruta, $copia)) {
                $this->error('No se pudo respaldar la unidad anterior. No se modificó el servicio.');

                return self::FAILURE;
            }
            $this->info('Se corregirá la unidad generada por la versión anterior. Copia: '.$copia);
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

    public static function contenido(string $php, string $directorio): string
    {
        return self::generar($php, $directorio, false);
    }

    public static function esVersionAnterior(string $contenido, string $php, string $directorio): bool
    {
        return hash_equals(self::generar($php, $directorio, true), $contenido);
    }

    private static function generar(string $php, string $directorio, bool $anterior): string
    {
        foreach ([$php, $directorio] as $ruta) {
            if (! str_starts_with($ruta, '/') || preg_match('/[\r\n\x00]/', $ruta) || in_array('..', explode('/', $ruta), true) || trim($ruta) !== $ruta || str_ends_with($ruta, '\\')) {
                throw new \InvalidArgumentException('Ruta no válida para la unidad.');
            }
        }
        // ExecStart tokenizes/unescapes arguments; WorkingDirectory takes a literal path.
        // Spaces must remain literal there: quotes and \x20 would become filename characters.
        $argumento = static fn (string $v): string => '"'.str_replace(['\\', '"', '%'], ['\\\\', '\\"', '%%'], $v).'"';
        $trabajo = $anterior ? $argumento($directorio) : str_replace('%', '%%', $directorio);
        $ejecutable = $argumento($php).' '.$argumento($directorio.'/artisan');
        if (! $anterior) {
            // Quoting does not disable systemd's environment expansion in ExecStart.
            $ejecutable = str_replace('$', '$$', $ejecutable);
        }

        return "[Unit]\nDescription=SisRest - envios SUNAT\nAfter=network.target\n\n[Service]\nType=simple\nWorkingDirectory=".$trabajo."\nExecStart=".$ejecutable." queue:work sunat --queue=sunat --sleep=2 --tries=1 --timeout=60 --max-time=3600\nRestart=always\nRestartSec=5\nKillSignal=SIGTERM\nTimeoutStopSec=75\n\n[Install]\nWantedBy=default.target\n";
    }
}
