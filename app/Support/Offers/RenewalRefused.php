<?php

declare(strict_types=1);

namespace App\Support\Offers;

use RuntimeException;

/**
 * Le renouvellement en ligne ne peut pas s'ouvrir ; le message se lit tel quel par le client.
 */
final class RenewalRefused extends RuntimeException {}
