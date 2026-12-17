<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\AppVersion;
use Spatie\Snapshots\Drivers\HtmlDriver;
use Spatie\Snapshots\MatchesSnapshots;

trait MatchesVersionlessSnapshots
{
    use MatchesSnapshots;

    public function assertMatchesHtmlSnapshot(string $actual, ?string $id = null): void
    {
        $this->assertMatchesSnapshot(
            actual: str_replace(AppVersion::getSemanticVersion(), '[APP_VERSION]', $actual),
            driver: new HtmlDriver(),
            id: $id,
        );
    }

    public function assertMatchesPageSnapshot(string $html, ?string $id = null): void
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        $this->assertMatchesHtmlSnapshot(
            actual: mb_encode_numericentity(
                string: (string) $document->saveHTML($document->getElementsByTagName('main')->item(0)),
                map: [0x80, 0x10FFFF, 0, 0x1FFFFF],
                encoding: 'UTF-8',
            ),
            id: $id,
        );
    }
}
