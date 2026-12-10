<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * Entrée du catalogue : un événement notifiable, son message et ses règles par défaut.
 *
 * Message : traductions « <namespace>::notifications.<clé>.title » et « .body », avec les
 * variables de notificationData().
 */
final readonly class EventDefinition
{
    /**
     * @param  class-string<NotifiableEvent>  $eventClass
     * @param  list<string>  $variables  variables utilisables dans le message
     * @param  list<string>  $conditionFields  valeurs entières sur lesquelles poser un seuil
     * @param  list<Rule>  $defaultRules
     */
    public function __construct(
        public string $key,
        public string $eventClass,
        public string $translationNamespace,
        public array $variables = [],
        public array $conditionFields = [],
        public array $defaultRules = [],
    ) {}

    /** Nom de l'événement dans les écrans de réglages. */
    public function labelKey(): string
    {
        return $this->translationNamespace.'::notifications.'.$this->key.'.label';
    }

    public function titleKey(): string
    {
        return $this->translationNamespace.'::notifications.'.$this->key.'.title';
    }

    public function bodyKey(): string
    {
        return $this->translationNamespace.'::notifications.'.$this->key.'.body';
    }
}
