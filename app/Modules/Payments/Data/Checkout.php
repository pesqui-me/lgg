<?php

declare(strict_types=1);

namespace App\Modules\Payments\Data;

/**
 * Comment le client continue vers le fournisseur : une page de paiement (redirection)
 * ou un module ouvert dans notre page (widget) avec ses paramètres.
 */
final readonly class Checkout
{
    /**
     * @param  array<string, string|int|bool>  $widget
     */
    private function __construct(
        public ?string $redirectUrl,
        public array $widget,
    ) {}

    public static function redirect(string $url): self
    {
        return new self($url, []);
    }

    /**
     * @param  array<string, string|int|bool>  $params
     */
    public static function widget(array $params): self
    {
        return new self(null, $params);
    }

    public function isRedirect(): bool
    {
        return $this->redirectUrl !== null;
    }
}
