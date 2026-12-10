<?php

declare(strict_types=1);

use App\Modules\Licensing\Enums\Module;
use App\Modules\Licensing\LicenceVerifier;

/**
 * @param  list<string>  $args
 * @return array{0: int, 1: string}
 */
function runLicenceTool(array $args): array
{
    $command = array_merge([PHP_BINARY, base_path('tools/licence/nogym-licence.php')], $args);
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    $code = proc_close($process);

    return [$code, (string) $out];
}

it('crée une paire de clés puis signe une licence que l\'application accepte', function (): void {
    $dir = sys_get_temp_dir().'/nogym-licence-'.bin2hex(random_bytes(4));

    [$code, $out] = runLicenceTool(['keygen', $dir]);
    expect($code)->toBe(0)->and(decoct(fileperms($dir.'/editeur.secret') & 0777))->toBe('600');
    preg_match('/LICENCE_PUBLIC_KEY=(\S+)/', $out, $public);

    // Une seconde génération est refusée : elle invaliderait toutes les licences.
    expect(runLicenceTool(['keygen', $dir])[0])->toBe(1);

    [$code, $out] = runLicenceTool([
        'sign', '--secret', $dir.'/editeur.secret', '--installation', 'demo-prod', '--domain', 'Club.Example.test',
        '--branches', '2', '--expires', '2027-12-31', '--modules', 'online_payments,referral',
    ]);
    expect($code)->toBe(0);
    preg_match('/LICENCE_KEY=(\S+)/', $out, $key);

    $payload = (new LicenceVerifier($public[1]))->verify($key[1]);
    expect($payload->installationId)->toBe('demo-prod')
        ->and($payload->domain)->toBe('club.example.test')
        ->and($payload->maxBranches)->toBe(2)
        ->and($payload->modules)->toBe([Module::OnlinePayments, Module::Referral]);

    expect(runLicenceTool(['sign', '--secret', $dir.'/editeur.secret', '--installation', 'x', '--domain', 'x',
        '--branches', '1', '--expires', '2027-12-31', '--modules', 'inconnu'])[0])->toBe(1);

    array_map('unlink', glob($dir.'/*') ?: []);
    rmdir($dir);
});

it('connaît exactement les modules optionnels de l\'application', function (): void {
    $source = (string) file_get_contents(base_path('tools/licence/nogym-licence.php'));
    preg_match('/OPTIONAL_MODULES = \[(.*?)\];/s', $source, $m);
    preg_match_all("/'([a-z_]+)'/", $m[1], $listed);

    $optional = array_values(array_map(
        fn (Module $module): string => $module->value,
        array_filter(Module::cases(), fn (Module $module): bool => ! $module->isCore()),
    ));

    expect($listed[1])->toBe($optional);
});
