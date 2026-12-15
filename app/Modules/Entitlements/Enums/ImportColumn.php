<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

use App\Support\Spreadsheet\CellText;

/**
 * Les colonnes qu'un fichier d'abonnements peut contenir, et les en-têtes qui les désignent dans
 * les 5 langues de l'application, plus ceux des exports de nogymv2 (« Client », « Modèle »,
 * « Début », « Fin », « Statut », « En pause », « En pause depuis », « Reprise le », « Motif pause »).
 */
enum ImportColumn: string
{
    /** Nom complet, dans un ordre ou dans l'autre (nogymv2 : « Client »). */
    case Name = 'name';
    case FirstName = 'first_name';
    case LastName = 'last_name';
    /** Code NOGYM, ou ancien code repris avec les clients. */
    case Code = 'code';
    case Phone = 'phone';
    /** Formule telle que l'ancien logiciel la nomme (nogymv2 : « Modèle »). */
    case Offer = 'offer';
    case StartsOn = 'starts_on';
    case EndsOn = 'ends_on';
    /** Séances restantes d'un carnet. */
    case Sessions = 'sessions';
    case PausedFrom = 'paused_from';
    /** Jour où le client revient (nogymv2 : « Reprise le ») : la pause s'arrête la veille. */
    case ResumesOn = 'resumes_on';
    case PauseReason = 'pause_reason';
    /** « Oui » / « Non » : en pause, sans les dates (export des abonnements actifs de nogymv2). */
    case Paused = 'paused';
    case Status = 'status';

    /**
     * En-têtes reconnus, déjà simplifiés (minuscules, sans accents ni ponctuation).
     *
     * @return list<string>
     */
    public function synonyms(): array
    {
        return match ($this) {
            self::Name => ['client', 'nom complet', 'nom et prenom', 'nom et prenoms', 'noms et prenoms', 'prenom et nom', 'prenoms et nom', 'membre', 'abonne', 'adherent', 'name', 'full name', 'member', 'customer', 'vollstandiger name', 'kunde', 'mitglied', 'nombre completo', 'cliente', 'socio', '姓名', '客户', '会员'],
            self::FirstName => ['prenom', 'prenoms', 'first name', 'firstname', 'given name', 'vorname', 'nombre', 'nombres', '名', '名字'],
            self::LastName => ['nom', 'nom de famille', 'last name', 'lastname', 'surname', 'family name', 'nachname', 'apellido', 'apellidos', '姓', '姓氏'],
            self::Code => ['code', 'code client', 'ancien code', 'matricule', 'numero client', 'numero de carte', 'carte', 'code barre', 'code barres', 'badge', 'id client', 'member id', 'member code', 'client code', 'customer code', 'card number', 'barcode', 'kundennummer', 'mitgliedsnummer', 'codigo', 'codigo de cliente', 'numero de socio', '会员号', '卡号'],
            self::Phone => ['telephone', 'tel', 'mobile', 'portable', 'gsm', 'numero', 'numero de telephone', 'whatsapp', 'phone', 'phone number', 'telefon', 'telefonnummer', 'handy', 'telefono', 'movil', 'celular', '电话', '手机'],
            self::Offer => ['modele', 'modele d abonnement', 'formule', 'abonnement', 'type d abonnement', 'offre', 'forfait', 'tarif', 'produit', 'carnet', 'plan', 'membership', 'subscription', 'offer', 'package', 'product', 'mitgliedschaft', 'abo', 'abonnement typ', 'vertrag', 'plan de suscripcion', 'suscripcion', 'membresia', 'tarifa', '套餐', '会员卡类型', '订阅'],
            self::StartsOn => ['debut', 'date de debut', 'date debut', 'du', 'commence le', 'start', 'start date', 'from', 'starts', 'beginn', 'startdatum', 'ab', 'inicio', 'fecha de inicio', 'desde', '开始', '开始日期'],
            self::EndsOn => ['fin', 'date de fin', 'date fin', 'au', 'jusqu au', 'expire le', 'expiration', 'echeance', 'valable jusqu au', 'end', 'end date', 'to', 'until', 'expires', 'expiry', 'ende', 'enddatum', 'bis', 'gultig bis', 'fecha de fin', 'hasta', 'vence', 'vencimiento', '结束', '结束日期', '到期日'],
            self::Sessions => ['seances restantes', 'seances', 'nombre de seances', 'reste', 'sessions left', 'remaining sessions', 'sessions', 'visits left', 'verbleibende einheiten', 'einheiten', 'sesiones restantes', 'sesiones', '剩余次数', '次数'],
            self::PausedFrom => ['en pause depuis', 'pause depuis', 'pause du', 'debut de pause', 'debut pause', 'paused since', 'paused from', 'pause start', 'pause from', 'pausiert seit', 'pause ab', 'pausa desde', 'inicio de pausa', '暂停开始'],
            self::ResumesOn => ['reprise le', 'reprise', 'retour le', 'fin de pause', 'fin pause', 'resumes on', 'resume on', 'resumes', 'pause end', 'wiederaufnahme', 'pause bis', 'reanuda el', 'fin de pausa', '恢复日期'],
            self::PauseReason => ['motif pause', 'motif de pause', 'motif de la pause', 'raison de la pause', 'pause reason', 'reason', 'motif', 'pausengrund', 'grund', 'motivo de pausa', 'motivo', '暂停原因'],
            self::Paused => ['en pause', 'pause', 'paused', 'on hold', 'pausiert', 'en pausa', '暂停'],
            self::Status => ['statut', 'etat', 'status', 'state', 'estado', '状态'],
        };
    }

    /** Champ qu'un en-tête désigne, ou null. */
    public static function fromHeader(string $header): ?self
    {
        $simple = CellText::simplify($header);
        if ($simple === '') {
            return null;
        }
        foreach (self::cases() as $field) {
            if (in_array($simple, $field->synonyms(), true)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Colonnes du modèle à télécharger, dans l'ordre.
     *
     * @return list<self>
     */
    public static function template(): array
    {
        return [self::Code, self::Name, self::Phone, self::Offer, self::StartsOn, self::EndsOn, self::Sessions, self::PausedFrom, self::ResumesOn, self::PauseReason];
    }
}
