<?php

declare(strict_types=1);

/*
 * Outil de l'éditeur NOGYM pour les clés de licence. Il ne fait pas partie de l'application et ne
 * doit jamais être lancé sur un serveur client : la clé privée reste sur le poste de l'éditeur.
 *
 *   php tools/licence/nogym-licence.php keygen ~/.nogym
 *       Crée la paire de clés de l'éditeur (une seule fois) et affiche la clé publique
 *       à mettre dans LICENCE_PUBLIC_KEY de chaque installation.
 *
 *   php tools/licence/nogym-licence.php sign --secret ~/.nogym/editeur.secret \
 *       --installation letsgogym-prod --domain letsgogyms.com --branches 2 \
 *       --expires 2027-12-31 --modules online_payments,referral
 *       Affiche la clé à mettre dans LICENCE_KEY (et l'identifiant dans LICENCE_INSTALLATION_ID).
 *
 *   php tools/licence/nogym-licence.php show <clé>
 *       Affiche le contenu d'une clé (sans vérifier la signature).
 */

/** Modules optionnels vendus à part (le cœur est toujours actif). Doit suivre l'enum Module. */
const OPTIONAL_MODULES = [
    'online_payments', 'referral', 'shop', 'commissions', 'invoicing', 'campaigns', 'messaging',
    'biometrics', 'class_booking',
];

function fail(string $message): never
{
    fwrite(STDERR, "Erreur : {$message}\n");
    exit(1);
}

function b64url(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

/**
 * @param  list<string>  $args
 * @return array<string, string>
 */
function options(array $args): array
{
    $options = [];
    for ($i = 0; $i < count($args); $i++) {
        if (str_starts_with($args[$i], '--')) {
            $options[substr($args[$i], 2)] = $args[$i + 1] ?? '';
            $i++;
        }
    }

    return $options;
}

function expandHome(string $path): string
{
    $home = getenv('HOME');

    return str_starts_with($path, '~/') && is_string($home) ? $home.substr($path, 1) : $path;
}

/**
 * @param  list<string>  $args
 */
function keygen(array $args): void
{
    $dir = expandHome($args[0] ?? fail('indiquez le dossier où ranger la clé privée, ex. ~/.nogym'));
    $file = rtrim($dir, '/').'/editeur.secret';
    if (file_exists($file)) {
        fail("{$file} existe déjà. Une seule paire de clés par éditeur : la remplacer invaliderait toutes les licences.");
    }
    if (! is_dir($dir) && ! mkdir($dir, 0700, true)) {
        fail("impossible de créer {$dir}");
    }

    $pair = sodium_crypto_sign_keypair();
    file_put_contents($file, base64_encode(sodium_crypto_sign_secretkey($pair)));
    chmod($file, 0600);

    echo "Clé privée enregistrée dans {$file} (gardez-en une copie hors ligne, ne la partagez jamais).\n";
    echo 'LICENCE_PUBLIC_KEY='.base64_encode(sodium_crypto_sign_publickey($pair))."\n";
}

/**
 * @param  list<string>  $args
 */
function sign(array $args): void
{
    $o = options($args);
    foreach (['secret', 'installation', 'domain', 'branches', 'expires'] as $required) {
        if (($o[$required] ?? '') === '') {
            fail("--{$required} est obligatoire");
        }
    }

    $secret = base64_decode(trim((string) @file_get_contents(expandHome($o['secret']))), true);
    if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        fail('clé privée illisible : '.$o['secret']);
    }
    if (! ctype_digit($o['branches']) || (int) $o['branches'] < 1) {
        fail('--branches doit être un entier positif');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $o['expires']);
    if ($date === false || $date->format('Y-m-d') !== $o['expires']) {
        fail('--expires doit être une date AAAA-MM-JJ');
    }

    $modules = array_values(array_filter(array_map('trim', explode(',', $o['modules'] ?? ''))));
    $unknown = array_diff($modules, OPTIONAL_MODULES);
    if ($unknown !== []) {
        fail('modules inconnus : '.implode(', ', $unknown).'. Possibles : '.implode(', ', OPTIONAL_MODULES));
    }

    $payload = json_encode([
        'installation_id' => $o['installation'],
        'domain' => strtolower($o['domain']),
        'modules' => $modules,
        'max_branches' => (int) $o['branches'],
        'expires_on' => $o['expires'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

    echo 'LICENCE_INSTALLATION_ID='.$o['installation']."\n";
    echo 'LICENCE_KEY='.b64url($payload).'.'.b64url(sodium_crypto_sign_detached($payload, $secret))."\n";
}

/**
 * @param  list<string>  $args
 */
function show(array $args): void
{
    $parts = explode('.', trim($args[0] ?? fail('indiquez la clé')));
    $json = base64_decode(strtr($parts[0], '-_', '+/'), true);
    echo ($json === false ? fail('clé illisible') : $json)."\n";
}

$args = array_slice($argv, 1);
match (array_shift($args)) {
    'keygen' => keygen($args),
    'sign' => sign($args),
    'show' => show($args),
    default => fail('commande attendue : keygen, sign ou show (voir l\'en-tête du fichier)'),
};
