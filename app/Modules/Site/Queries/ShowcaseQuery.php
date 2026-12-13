<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Site\Contracts\Showcase;
use App\Modules\Site\Data\SiteImageView;
use App\Modules\Site\Enums\ImageSlot;

final readonly class ShowcaseQuery implements Showcase
{
    public function __construct(private SiteImages $images, private SiteTexts $texts) {}

    public function loginImage(): ?SiteImageView
    {
        return $this->images->get(ImageSlot::Login);
    }

    public function loginQuote(?string $locale = null): string
    {
        return $this->texts->get('login_quote', $locale);
    }
}
