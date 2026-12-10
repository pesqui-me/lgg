<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire;

use App\Modules\Notifications\Actions\UpdatePreference;
use App\Modules\Notifications\Actions\UpdateQuietHours;
use App\Modules\Notifications\Data\PreferenceRow;
use App\Modules\Notifications\Exceptions\InvalidRule;
use App\Modules\Notifications\Queries\PersonalPreferences;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Exceptions\InvalidSetting;
use App\Support\I18n\Translate;
use App\Support\Notifications\Channel;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * « Mes notifications » : ce que chaque personne reçoit, par quel canal, et ses heures calmes.
 */
#[Layout('layouts::admin')]
final class Preferences extends Component
{
    public bool $quietEnabled = false;

    public string $quietStart = '22:00';

    public string $quietEnd = '06:00';

    public bool $saved = false;

    public function mount(Settings $settings): void
    {
        $id = $this->staffId();
        $this->quietEnabled = (bool) $settings->get('notifications.quiet_enabled', null, $id);
        $this->quietStart = (string) $settings->get('notifications.quiet_start', null, $id);
        $this->quietEnd = (string) $settings->get('notifications.quiet_end', null, $id);
    }

    public function toggleMuted(string $code, PersonalPreferences $preferences, UpdatePreference $update): void
    {
        $row = $this->row($preferences, $code);
        if ($row === null || $row->mandatory) {
            return;
        }

        $update->handle($this->staffId(), $code, $row->chosen, muted: ! $row->muted);
    }

    public function toggleChannel(string $code, string $channel, PersonalPreferences $preferences, UpdatePreference $update): void
    {
        $row = $this->row($preferences, $code);
        $target = Channel::tryFrom($channel);
        if ($row === null || $row->mandatory || $target === null || ! in_array($target, $row->available, true)) {
            return;
        }

        $chosen = in_array($target, $row->chosen, true)
            ? array_values(array_filter($row->chosen, fn (Channel $c): bool => $c !== $target))
            : [...$row->chosen, $target];

        try {
            // Plus aucun canal = la règle est coupée pour cette personne.
            $update->handle($this->staffId(), $code, $chosen === [] ? $row->available : $chosen, muted: $chosen === []);
        } catch (InvalidRule) {
            return;
        }
    }

    public function saveQuietHours(UpdateQuietHours $update): void
    {
        $this->saved = false;
        $this->validate([
            'quietStart' => ['required', 'date_format:H:i'],
            'quietEnd' => ['required', 'date_format:H:i', 'different:quietStart'],
        ]);

        try {
            $update->handle($this->staffId(), $this->quietEnabled, $this->quietStart, $this->quietEnd);
        } catch (InvalidSetting $e) {
            $this->addError('quietStart', $e->getMessage());

            return;
        }

        $this->saved = true;
    }

    public function render(PersonalPreferences $preferences): View
    {
        return view('notifications::livewire.preferences', [
            'rows' => $preferences->rows($this->staffId()),
        ])->title(Translate::text('notifications::notifications.preferences.title'));
    }

    private function row(PersonalPreferences $preferences, string $code): ?PreferenceRow
    {
        foreach ($preferences->rows($this->staffId()) as $row) {
            if ($row->code === $code) {
                return $row;
            }
        }

        return null;
    }

    private function staffId(): int
    {
        $id = auth()->id();

        return is_int($id) ? $id : 0;
    }
}
