<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Actions\RecordCardDelivery;
use App\Modules\Clients\Data\MemberCardView;
use App\Modules\Clients\Enums\CardMethod;
use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Models\CardDelivery;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\ClientPhoto;
use App\Modules\Clients\Support\ClientToday;
use App\Modules\Clients\Support\WhatsApp;
use App\Modules\Organization\Contracts\Branding;
use App\Support\I18n\Translate;
use App\Support\Ui\Code128;
use App\Support\Ui\Ink;

/**
 * Les cartes de membre prêtes à dessiner : couleurs du modèle (marque, ou convention du client),
 * code-barres, lien de la carte sur téléphone et message WhatsApp. Propose aussi le format et
 * l'emplacement de planche à reprendre, d'après les dernières impressions de la succursale.
 */
final readonly class MemberCards
{
    /** Cartes préparées en une fois : cinq planches A4. */
    public const int MAX = 50;

    public function __construct(
        private Branding $branding,
        private ClientToday $today,
        private ClientConsents $consents,
    ) {}

    /**
     * Les identifiants publics d'une adresse (« ?c=id,id »), sans doublon ni valeur étrangère,
     * limités à MAX ; le second élément dit si la sélection a été coupée.
     *
     * @return array{0: list<string>, 1: bool}
     */
    public static function ids(string $csv): array
    {
        $ids = array_values(array_unique(array_filter(
            explode(',', $csv),
            fn (string $id): bool => preg_match('/^[0-9a-z]{26}$/i', $id) === 1,
        )));

        return [array_slice($ids, 0, self::MAX), count($ids) > self::MAX];
    }

    /**
     * Les fiches choisies, dans l'ordre de la sélection ; fusionnées et archivées écartées.
     *
     * @param  list<string>  $ids
     * @return list<Person>
     */
    public static function people(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $order = array_flip($ids);

        return array_values(Person::query()->with('convention')->whereIn('public_id', $ids)->whereNull('merged_into_id')->get()
            ->sortBy(fn (Person $p): int => $order[$p->public_id] ?? PHP_INT_MAX)->all());
    }

    /**
     * @param  list<Person>  $people
     * @return list<MemberCardView>
     */
    public function for(array $people): array
    {
        $ids = array_map(fn (Person $p): int => $p->id, $people);
        $last = [];
        foreach (CardDelivery::query()->whereIn('person_id', $ids)->orderByDesc('id')->get() as $delivery) {
            $last[$delivery->person_id] ??= $delivery;
        }
        $consents = $this->consents->many($ids);

        return array_map(fn (Person $p): MemberCardView => $this->view($p, $last[$p->id] ?? null, $consents[$p->id][ConsentKind::CardPhoto->value]['granted']), $people);
    }

    public function one(Person $person): MemberCardView
    {
        return $this->for([$person])[0];
    }

    /**
     * Le format proposé d'abord (celui de la dernière impression de la succursale, sinon la
     * planche A4) et l'emplacement où reprendre une planche entamée.
     *
     * @return array{format: CardMethod, remembered: bool, slot: int, after: int|null}
     */
    public function defaults(?int $branchId): array
    {
        $last = CardDelivery::query()
            ->where('branch_id', $branchId)
            ->whereIn('method', [CardMethod::Card->value, CardMethod::Sheet->value])
            ->orderByDesc('id')
            ->first();
        $after = $last?->method === CardMethod::Sheet && $last->slot !== null && $last->slot < RecordCardDelivery::SLOTS ? $last->slot : null;

        return [
            'format' => $last->method ?? CardMethod::Sheet,
            'remembered' => $last !== null,
            'slot' => $after === null ? 1 : $after + 1,
            'after' => $after,
        ];
    }

    /**
     * @param  bool  $photo  le client accepte sa photo sur la carte (oui tant qu'il ne l'a pas refusée)
     */
    private function view(Person $person, ?CardDelivery $last, bool $photo): MemberCardView
    {
        $brand = $this->branding->current();
        $convention = ClientDirectory::badge($person);
        $band = $convention->color ?? $brand->color;
        $ink = Ink::on($band);
        $code = (string) $person->code;
        $barcode = Code128::of($code === '' ? '-' : $code);
        $phoneUrl = $person->card_token === null ? null : route('clients.card.phone', $person->card_token);
        $message = $phoneUrl === null ? '' : Translate::text('clients::clients.cards.whatsapp_message', [
            'first' => $person->first_name,
            'club' => $brand->name,
            'url' => $phoneUrl,
        ]);

        return new MemberCardView(
            $person->id,
            $person->public_id,
            $person->first_name,
            $person->fullName(),
            $code,
            $person->created_at->setTimezone($this->today->zone())->settings(['locale' => app()->getLocale()])->isoFormat('MMMM YYYY'),
            $photo ? ClientPhoto::url($person) : null,
            $band,
            $ink,
            // Un trait de la couleur du texte ; inversé pour une convention, qui se distingue d'un coup d'œil.
            $convention === null ? $ink : ($ink === Ink::DARK ? Ink::LIGHT : Ink::DARK),
            $convention?->name,
            $barcode->path(),
            $barcode->width(),
            $phoneUrl,
            $phoneUrl === null ? null : WhatsApp::link($person->phone, $message),
            $last?->method,
            $last?->created_at,
        );
    }
}
