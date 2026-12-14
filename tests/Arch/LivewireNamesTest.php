<?php

declare(strict_types=1);

use Livewire\Component;
use Symfony\Component\Finder\Finder;

// Dans le navigateur, $wire.x renvoie la propriété x avant la méthode x : un bouton
// wire:click="x(…)" ne fait alors plus rien, sans erreur côté serveur ni dans les tests.
it('ne donne jamais à une méthode publique le nom d\'une propriété publique (composants Livewire)', function (): void {
    $clashes = [];
    foreach (Finder::create()->files()->in(dirname(__DIR__, 2).'/app/Modules')->path('Livewire')->name('*.php') as $file) {
        $class = 'App\\Modules\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
        if (! class_exists($class) || ! is_subclass_of($class, Component::class)) {
            continue;
        }
        $reflection = new ReflectionClass($class);
        $properties = array_map(
            fn (ReflectionProperty $p): string => $p->getName(),
            array_filter($reflection->getProperties(ReflectionProperty::IS_PUBLIC), fn (ReflectionProperty $p): bool => $p->getDeclaringClass()->getName() === $class),
        );
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() === $class && in_array($method->getName(), $properties, true)) {
                $clashes[] = $class.'::'.$method->getName();
            }
        }
    }

    expect($clashes)->toBe([]);
});
