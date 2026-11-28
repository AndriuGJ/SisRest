<?php

use App\Console\Commands\ConfigurarWorkerSunat;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

it('uses an unquoted literal working directory and separately quotes executable arguments', function () {
    $dir = '/home/andriu/Documentos/PROYECTOS LARAVEL/TID/SisRest';
    $unidad = ConfigurarWorkerSunat::contenido('/usr/bin/php8.5', $dir);
    expect($unidad)->toContain('WorkingDirectory=/home/andriu/Documentos/PROYECTOS LARAVEL/TID/SisRest')
        ->not->toContain('WorkingDirectory="')
        ->toContain('ExecStart="/usr/bin/php8.5" "'.$dir.'/artisan" queue:work sunat');
    $anterior = str_replace('WorkingDirectory=/home/andriu/Documentos/PROYECTOS LARAVEL/TID/SisRest', 'WorkingDirectory="'.$dir.'"', $unidad);
    expect(ConfigurarWorkerSunat::esVersionAnterior($anterior, '/usr/bin/php8.5', $dir))->toBeTrue()
        ->and(ConfigurarWorkerSunat::esVersionAnterior(str_replace('RestartSec=5', 'RestartSec=9', $anterior), '/usr/bin/php8.5', $dir))->toBeFalse()
        ->and(ConfigurarWorkerSunat::esVersionAnterior($unidad, '/usr/bin/php8.5', $dir))->toBeFalse();
});

it('rejects relative traversal and control characters instead of writing executable unit directives', function (string $dir) {
    expect(fn () => ConfigurarWorkerSunat::contenido('/bin/true', $dir))->toThrow(InvalidArgumentException::class);
})->with(['relative/project', "/tmp/test\nExecStart=/bin/false", "/tmp/test\0", '/tmp/../other']);

it('protects percent specifiers and dollar expansion without quoting the working directory', function () {
    $unidad = ConfigurarWorkerSunat::contenido('/bin/true', '/tmp/SisRest %n $HOME');
    expect($unidad)->toContain('WorkingDirectory=/tmp/SisRest %%n $HOME')
        ->toContain('"/tmp/SisRest %%n $$HOME/artisan"');
});

it('passes the native systemd unit parser for space and special-character paths without starting a service', function (string $dir) {
    $analyze = (new ExecutableFinder)->find('systemd-analyze');
    if (PHP_OS_FAMILY !== 'Linux' || $analyze === null) {
        $this->markTestSkipped('Native systemd validator is not installed on this platform.');
    }
    $base = sys_get_temp_dir().'/sisrest-unit-'.bin2hex(random_bytes(6));
    mkdir($base, 0700);
    $archivo = $base.'/sisrest-sunat.service';
    try {
        file_put_contents($archivo, ConfigurarWorkerSunat::contenido('/bin/true', $dir));
        $p = new Process([$analyze, 'verify', '--man=no', $archivo], env: ['SYSTEMD_LOG_LEVEL' => 'debug']);
        $p->run();
        expect($p->getErrorOutput())->not->toContain('path is not absolute', 'bad unit file setting', 'fatal error')
            ->and($p->isSuccessful())->toBeTrue($p->getErrorOutput())
            ->and($p->getOutput().$p->getErrorOutput())->toContain('WorkingDirectory: '.$dir);
    } finally {
        unlink($archivo);
        rmdir($base);
    }
})->with(['/tmp/SisRest', '/home/andriu/Documentos/PROYECTOS LARAVEL/TID/SisRest', '/tmp/SisRest %n $HOME', '/tmp/SisRest "quoted" \\folder']);
