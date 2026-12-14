<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

use Normalizer;

/**
 * Les champs d'une fiche qu'un fichier peut remplir, et les en-têtes de colonne qui les désignent
 * dans les 5 langues de l'application (plus les noms de colonnes de nogymv2).
 */
enum ImportField: string
{
    case FirstName = 'first_name';
    case LastName = 'last_name';
    /** « Nom et prénoms » dans une seule colonne : NOM d'abord (usage administratif béninois). */
    case FullName = 'full_name';
    /** « Prénom et nom » dans une seule colonne. */
    case FullNameReversed = 'full_name_reversed';
    case Phone = 'phone';
    /** Indicatif du pays dans sa propre colonne (nogymv2 le range à part). */
    case PhonePrefix = 'phone_prefix';
    case Email = 'email';
    case BirthDate = 'birth_date';
    case Gender = 'gender';
    case LegacyCode = 'legacy_code';
    case Branch = 'branch';
    case EmergencyName = 'emergency_name';
    case EmergencyPhone = 'emergency_phone';
    case Convention = 'convention';
    case Tags = 'tags';
    case Note = 'note';
    case JoinedOn = 'joined_on';

    /**
     * En-têtes reconnus, déjà simplifiés (minuscules, sans accents ni ponctuation).
     *
     * @return list<string>
     */
    public function synonyms(): array
    {
        return match ($this) {
            self::FirstName => ['prenom', 'prenoms', 'first name', 'firstname', 'given name', 'forename', 'vorname', 'vornamen', 'nombre', 'nombres', '名', '名字'],
            self::LastName => ['nom', 'nom de famille', 'noms', 'last name', 'lastname', 'surname', 'family name', 'nachname', 'familienname', 'apellido', 'apellidos', '姓', '姓氏'],
            self::FullName => ['nom et prenom', 'nom et prenoms', 'nom prenom', 'nom prenoms', 'noms et prenoms', 'nom complet', 'full name', 'fullname', 'name', 'client', 'membre', 'member', 'vollstandiger name', 'nombre completo', 'apellidos y nombre', '姓名'],
            self::FullNameReversed => ['prenom et nom', 'prenoms et nom', 'prenom nom', 'prenoms nom', 'first and last name', 'vorname und nachname', 'vorname nachname', 'nombre y apellido', 'nombre y apellidos', '名和姓'],
            self::Phone => ['telephone', 'tel', 'telephone 1', 'tel 1', 'mobile', 'portable', 'gsm', 'cellulaire', 'numero', 'numero de telephone', 'contact', 'whatsapp', 'phone', 'phone number', 'mobile phone', 'cell', 'cellphone', 'telefon', 'telefonnummer', 'handy', 'handynummer', 'telefono', 'movil', 'celular', '电话', '手机', '电话号码', '手机号'],
            self::PhonePrefix => ['indicatif', 'indicatif pays', 'indicatif telephone', 'country code', 'phone code', 'dial code', 'calling code', 'phone prefix', 'landesvorwahl', 'vorwahl', 'prefijo', 'codigo de pais', 'codigo pais', '国家代码', '区号'],
            self::Email => ['email', 'e mail', 'mail', 'courriel', 'adresse email', 'adresse e mail', 'adresse mail', 'email address', 'e mail adresse', 'correo', 'correo electronico', '邮箱', '电子邮件', '电子邮箱'],
            self::BirthDate => ['date de naissance', 'naissance', 'ne le', 'nee le', 'ne e le', 'date naissance', 'ddn', 'birth date', 'birthdate', 'date of birth', 'birthday', 'dob', 'geburtsdatum', 'geburtstag', 'fecha de nacimiento', 'nacimiento', '出生日期', '生日'],
            self::Gender => ['genre', 'sexe', 'sex', 'gender', 'geschlecht', 'sexo', 'genero', '性别'],
            self::LegacyCode => ['code', 'code client', 'ancien code', 'matricule', 'numero client', 'numero de carte', 'numero carte', 'carte', 'code barre', 'code barres', 'code a barres', 'badge', 'id client', 'member id', 'member code', 'member number', 'client code', 'customer code', 'card number', 'barcode', 'old code', 'code carte', 'code de la carte', 'kundennummer', 'mitgliedsnummer', 'alter code', 'alte nummer', 'codigo', 'codigo de cliente', 'codigo antiguo', 'numero de socio', '会员号', '会员编号', '卡号', '旧编号', '旧会员号'],
            self::Branch => ['succursale', 'club', 'salle', 'agence', 'site', 'branch', 'location', 'gym', 'filiale', 'standort', 'studio', 'sucursal', 'sede', '门店', '分店'],
            self::EmergencyName => ['contact d urgence', 'personne a prevenir', 'personne a contacter', 'urgence', 'en cas d urgence', 'emergency contact', 'emergency name', 'notfallkontakt', 'contacto de emergencia', '紧急联系人'],
            self::EmergencyPhone => ['telephone d urgence', 'tel urgence', 'tel d urgence', 'telephone urgence', 'numero d urgence', 'emergency phone', 'notfallnummer', 'notfalltelefon', 'telefono de emergencia', '紧急电话'],
            self::Convention => ['convention', 'partenaire', 'entreprise', 'employeur', 'agreement', 'partner', 'company', 'employer', 'partnership', 'partnerschaft', 'firma', 'arbeitgeber', 'convenio', 'empresa', '协议', '合作协议', '合作单位'],
            self::Tags => ['etiquettes', 'etiquette', 'tags', 'tag', 'categorie', 'categories', 'groupe', 'labels', 'etiketten', 'schlagworter', 'etiquetas', '标签'],
            self::Note => ['note', 'notes', 'remarque', 'remarques', 'observation', 'observations', 'commentaire', 'commentaires', 'comment', 'comments', 'remarks', 'bemerkung', 'bemerkungen', 'notiz', 'notizen', 'nota', 'notas', 'comentario', 'comentarios', '备注'],
            self::JoinedOn => ['date d inscription', 'inscrit le', 'inscrite le', 'inscrit e le', 'inscription', 'date d adhesion', 'adhesion', 'membre depuis', 'date de creation', 'cree le', 'created at', 'created', 'joined', 'join date', 'member since', 'registration date', 'signup date', 'mitglied seit', 'anmeldedatum', 'eintrittsdatum', 'fecha de alta', 'fecha de inscripcion', 'alta', '注册日期', '入会日期'],
        };
    }

    /** Champ qu'un en-tête désigne, ou null s'il n'en désigne aucun. */
    public static function fromHeader(string $header): ?self
    {
        $simple = self::simplify($header);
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

    /** « Date de naissance (JJ/MM/AAAA) » → « date de naissance jj mm aaaa » → sans la parenthèse. */
    public static function simplify(string $header): string
    {
        $text = mb_strtolower(trim($header));
        // Ce qui est entre parenthèses précise le format : on ne le compare pas.
        $text = (string) preg_replace('/\(.*?\)|\[.*?\]|（.*?）/u', ' ', $text);
        $decomposed = class_exists(Normalizer::class) ? Normalizer::normalize($text, Normalizer::FORM_D) : $text;
        $text = (string) preg_replace('/\p{Mn}+/u', '', (string) $decomposed);
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim($text);
    }

    /**
     * Colonnes du modèle à télécharger, dans l'ordre.
     *
     * @return list<self>
     */
    public static function template(): array
    {
        return [
            self::FirstName, self::LastName, self::Phone, self::Email, self::BirthDate, self::Gender,
            self::LegacyCode, self::Branch, self::EmergencyName, self::EmergencyPhone, self::Convention,
            self::Tags, self::Note, self::JoinedOn,
        ];
    }

    /** Un champ qui donne le nom (seul, ou avec le prénom). */
    public function isName(): bool
    {
        return in_array($this, [self::FirstName, self::LastName, self::FullName, self::FullNameReversed], true);
    }
}
