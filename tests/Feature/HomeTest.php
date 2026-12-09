<?php

declare(strict_types=1);

it("affiche la page d'accueil provisoire", function (): void {
    $this->withoutVite()->get('/')->assertOk()->assertSee(config('app.name'));
});

it('répond à la page de santé', function (): void {
    $this->get('/up')->assertOk();
});
