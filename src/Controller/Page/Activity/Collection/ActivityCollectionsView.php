<?php

declare(strict_types=1);

namespace App\Controller\Page\Activity\Collection;

enum ActivityCollectionsView: string
{
    case TILES = 'tiles';
    case COMPACT = 'compact';
}
