<?php

declare(strict_types=1);

namespace App\Modules\Shell\Livewire;

use App\Modules\Shell\Queries\ScanLookup;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Le scan, partout : une carte passée à la douchette (sur n'importe quel écran) ou devant la
 * caméra ouvre la fiche du client en moins d'une seconde, avec un son différent selon le verdict.
 * Sur l'accueil du comptoir, la fiche est posée dans la page ; ailleurs, elle flotte en haut à
 * droite sans bloquer l'écran. Les derniers scans de la session restent visibles.
 */
final class Scan extends Component
{
    /** Scans gardés dans la session. */
    public const int KEEP = 5;

    /** Sur l'accueil, la dernière fiche reste affichée tant qu'elle a moins de 15 minutes. */
    public const int INLINE_SECONDS = 900;

    private const string SESSION = 'shell.scans';

    public bool $inline = false;

    /** Code de la fiche affichée ('' = aucune). */
    public string $code = '';

    public function mount(): void
    {
        $last = self::history()[0] ?? null;
        if ($this->inline && $last !== null && now()->getTimestamp() - $last['at'] < self::INLINE_SECONDS) {
            $this->code = $last['code'];
        }
    }

    /**
     * Un code lu par la douchette ou la caméra ; rend le verdict pour le son.
     */
    public function scan(string $code, ScanLookup $lookup): string
    {
        abort_unless(Gate::allows('clients.view'), 403);

        $card = $lookup->lookup($code);
        if ($card->code === '') {
            return 'unknown';
        }

        $history = self::history();
        array_unshift($history, [
            'code' => $card->code,
            'name' => $card->name,
            'headline' => $card->headline,
            'result' => $card->result->value,
            'at' => now()->getTimestamp(),
        ]);
        session()->put(self::SESSION, array_slice($history, 0, self::KEEP));
        $this->code = $card->code;

        return $card->result->value;
    }

    public function close(): void
    {
        $this->code = '';
    }

    public function render(ScanLookup $lookup): View
    {
        $history = self::history();
        $current = $this->code !== '' && ($history[0]['code'] ?? null) === $this->code;

        return view('shell::livewire.scan', [
            'card' => $this->code === '' ? null : $lookup->lookup($this->code),
            'at' => $current ? $history[0]['at'] : null,
            // Les lignes au-dessus de la fiche : les scans d'avant celui qui est affiché.
            'earlier' => $this->inline && $current ? array_slice($history, 1, 2) : [],
        ]);
    }

    /**
     * @return list<array{code: string, name: string|null, headline: string, result: string, at: int}>
     */
    private static function history(): array
    {
        $stored = session()->get(self::SESSION, []);
        $history = [];
        foreach (is_array($stored) ? $stored : [] as $entry) {
            if (is_array($entry) && is_string($entry['code'] ?? null) && is_string($entry['headline'] ?? null)
                && is_string($entry['result'] ?? null) && is_int($entry['at'] ?? null)) {
                $history[] = [
                    'code' => $entry['code'],
                    'name' => is_string($entry['name'] ?? null) ? $entry['name'] : null,
                    'headline' => $entry['headline'],
                    'result' => $entry['result'],
                    'at' => $entry['at'],
                ];
            }
        }

        return $history;
    }
}
