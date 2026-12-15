<?php

declare(strict_types=1);

namespace App\Modules\Clients\Contracts;

use App\Modules\Clients\Data\ClientCard;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\PreRegistrationCard;
use App\Modules\Clients\Exceptions\ClientRefused;
use Carbon\CarbonImmutable;

/**
 * Accès des autres modules aux clients.
 */
interface Clients
{
    /** Par code client ou identifiant public ; un doublon fusionné renvoie la fiche gardée. */
    public function find(string $codeOrPublicId): ?ClientCard;

    public function findById(int $id): ?ClientCard;

    /**
     * Le client d'un lien de carte sur téléphone (/carte/{jeton}) ; une fiche fusionnée renvoie la
     * fiche gardée, une fiche archivée ou un jeton remplacé ne renvoie rien.
     */
    public function byCardToken(string $token): ?ClientCard;

    /**
     * Plusieurs fiches en une requête, par identifiant ; les fiches archivées ou fusionnées
     * sont absentes du résultat.
     *
     * @param  list<int>  $ids
     * @return array<int, ClientCard>
     */
    public function findMany(array $ids): array;

    /**
     * Fiches qui ressemblent à ce contact (même téléphone ou même e-mail), pour éviter un doublon.
     *
     * @return list<ClientCard>
     */
    public function lookalikes(?string $phone, ?string $email): array;

    /**
     * Crée une fiche après que la personne a vérifié les ressemblances (lookalikes).
     *
     * @throws ClientRefused
     */
    public function register(ClientInput $input, ?int $by = null): ClientCard;

    /**
     * @return list<ClientCard>
     */
    public function search(string $term, int $limit = 10): array;

    /**
     * Pré-inscription encore valable de la succursale courante, d'après le code lu au scan
     * (« PRE-7K4QMX ») ; null sinon.
     */
    public function preRegistration(string $scanned): ?PreRegistrationCard;

    /**
     * Les notes « à savoir » du client que la personne connectée peut lire (épinglées et rappels
     * du jour), à montrer au scan et à la caisse.
     *
     * @return list<string>
     */
    public function toKnow(int $personId): array;

    /**
     * Les pièces du client à renouveler (« Carte étudiant expirée le 3 déc. »), si la personne
     * connectée gère les clients : à montrer au scan et à la caisse, avant un tarif étudiant.
     *
     * @return list<string>
     */
    public function documentWarnings(int $personId): array;

    /**
     * Lien WhatsApp (wa.me) vers le numéro du client avec ce message déjà écrit ; null sans numéro
     * au format international.
     */
    public function whatsApp(int $personId, string $message): ?string;

    /**
     * Le lien de la carte du client sur son téléphone (/carte/{jeton}, « Mon abonnement »), créé
     * s'il n'en a pas encore ; null pour une fiche inconnue, archivée ou fusionnée.
     */
    public function phoneLink(int $personId): ?string;

    /**
     * Le jour où le certificat médical encore valable du client a été ajouté à sa fiche, ou null
     * s'il n'y en a pas : une pause pour raison médicale au-delà des règles habituelles en dépend.
     */
    public function medicalCertificate(int $personId, CarbonImmutable $on): ?CarbonImmutable;
}
