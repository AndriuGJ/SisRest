<?php

use App\Services\Facturacion\FalloSunat;
use App\Services\Facturacion\LeerCdr;

afterEach(fn () => Mockery::close());

it('does not persist arbitrary exception classes messages paths or codes', function () {
    $error = FalloSunat::desde(new RuntimeException('/private/path SOL-SECRET', 12345));
    expect($error->tipo)->toBe('error_no_clasificado')->and($error->codigoSunat)->toBeNull()
        ->and(json_encode($error->seguro()))->not->toContain('SOL-SECRET', '/private/path', '12345');
});

it('diagnoses unsafe or malformed CDR files without exposing their bytes', function (string $contenido, string $tipo) {
    try {
        (new LeerCdr)->leer($contenido, '20131312955-01-F001-1', '20131312955');
        test()->fail('Se esperaba un error de CDR.');
    } catch (FalloSunat $error) {
        expect($error->tipo)->toBe($tipo)->and($error->seguro()['categoria'])->toBe('cdr_local');
    }
})->with([
    ['NOT-A-ZIP SECRET', 'cdr_zip'],
    [str_repeat('x', 2 * 1024 * 1024 + 1), 'cdr_tamano'],
]);

it('keeps strict CDR XML reference code and ZIP entry protections with distinct diagnostics', function (string $caso, string $tipo) {
    $nombre = '20131312955-01-F001-1';
    $xml = '<ApplicationResponse xmlns="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"><cac:ReceiverParty><cac:PartyIdentification><cbc:ID>20131312955</cbc:ID></cac:PartyIdentification></cac:ReceiverParty><cac:DocumentResponse><cac:Response><cbc:ReferenceID>F001-1</cbc:ReferenceID><cbc:ResponseCode>SECRET</cbc:ResponseCode></cac:Response></cac:DocumentResponse></ApplicationResponse>';
    $xml = match ($caso) {
        'xml' => '<broken SECRET',
        'doctype' => '<!DOCTYPE x [<!ENTITY secret SYSTEM "file:///private/key">]>'.$xml,
        'referencia' => str_replace('F001-1</cbc:ReferenceID>', 'F001-2</cbc:ReferenceID>', $xml),
        default => $xml,
    };
    $file = tempnam(sys_get_temp_dir(), 'cdr-test');
    try {
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE);
        $zip->addFromString('R-'.$nombre.'.xml', $xml);
        if ($caso === 'zip_extra') {
            $zip->addFromString('unexpected.xml', '<SECRET/>');
        }
        if ($caso === 'zip_nombre') {
            $zip->renameName('R-'.$nombre.'.xml', 'R-other.xml');
        }
        $zip->close();
        try {
            (new LeerCdr)->leer(file_get_contents($file), $nombre, '20131312955');
            test()->fail('Se esperaba rechazo del CDR inválido.');
        } catch (FalloSunat $error) {
            expect($error->tipo)->toBe($tipo)->and(json_encode($error->seguro()))->not->toContain('SECRET', '/private/key');
        }
    } finally {
        unlink($file);
    }
})->with([
    ['xml', 'cdr_xml'], ['doctype', 'cdr_xml'], ['referencia', 'cdr_referencia'], ['codigo', 'cdr_codigo'], ['zip_extra', 'cdr_nombre'], ['zip_nombre', 'cdr_nombre'],
]);
