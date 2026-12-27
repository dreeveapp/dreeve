<?php

declare(strict_types=1);

namespace App\Tests\Controller\Page\Activity\Collection;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Collection\ActivityCollectionId;
use App\Domain\Activity\Collection\ActivityCollectionRepository;
use App\Domain\Activity\Collection\ActivityCollectionType;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Media\MediaItemId;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\Admin\AdminWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\Collection\ActivityCollectionBuilder;
use App\Tests\MatchesVersionlessSnapshots;
use App\Tests\ProvideTestData;

class ActivityCollectionsRequestHandlerTest extends AdminWebTestCase
{
    use MatchesVersionlessSnapshots;
    use ProvideTestData;

    public function testRender(): void
    {
        $this->provideFullTestSet();
        $activityCollectionRepository = $this->getContainer()->get(ActivityCollectionRepository::class);
        $activityCollectionRepository->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('1'))
            ->withName('Summer trip')
            ->withType(ActivityCollectionType::TRIP)
            ->withUseRouteMapAsCover(true)
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('9756441741'),
                ActivityId::fromUnprefixed('9542782314'),
                ActivityId::fromUnprefixed('deleted'),
            ]))
            ->build());
        $activityCollectionRepository->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('2'))
            ->withName('Gran fondo')
            ->withType(ActivityCollectionType::EVENT)
            ->withUseRouteMapAsCover(true)
            ->withActivityIds(ActivityIds::fromArray([ActivityId::fromUnprefixed('9830227112')]))
            ->withCoverMediaItemId(MediaItemId::fromUnprefixed('cover'))
            ->build());
        $activityRepository = $this->getContainer()->get(ActivityRepository::class);
        $activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('snowboard'))
                ->withSportType(SportType::SNOWBOARD)
                ->withStartDateTime(SerializableDateTime::fromString('2023-01-14 09:00:00'))
                ->withDescent(Meter::from(3049))
                ->build(),
            rawData: [],
        ));
        $activityRepository->add(ActivityWithRawData::fromState(
            activity: ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed('alpine-ski'))
                ->withSportType(SportType::ALPINE_SKI)
                ->withStartDateTime(SerializableDateTime::fromString('2023-01-15 09:00:00'))
                ->withDescent(null)
                ->build(),
            rawData: [],
        ));
        $activityCollectionRepository->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('4'))
            ->withName('Ski week')
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('snowboard'),
                ActivityId::fromUnprefixed('alpine-ski'),
            ]))
            ->build());
        $activityCollectionRepository->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('3'))
            ->withName('Not started yet')
            ->build());
        $activityCollectionRepository->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('5'))
            ->withName('Local 7.3k')
            ->withType(ActivityCollectionType::RACE)
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('9830227167'),
                ActivityId::fromUnprefixed('9830232182'),
            ]))
            ->build());
        $activityCollectionRepository->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('6'))
            ->withName('Marathon')
            ->withType(ActivityCollectionType::RACE)
            ->withRaceDistance(Kilometer::from(42.195))
            ->withActivityIds(ActivityIds::fromArray([ActivityId::fromUnprefixed('9830227167')]))
            ->build());

        $this->client->request('GET', '/collections');

        $this->assertResponseIsSuccessful();
        $this->assertStringEndsWith(
            'activity-collections.tiles.auth=anon',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertResponseHeaderSame(
            'X-Dreeve-Cache-Tags',
            'settings.appearance, activity.collections, activities, activity.images, activity.route',
        );
        $this->assertStringNotContainsString('Not started yet', (string) $this->client->getResponse()->getContent());
        $this->assertMatchesPageSnapshot((string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/collections?view=compact');

        $this->assertResponseIsSuccessful();
        $this->assertStringEndsWith(
            'activity-collections.compact.auth=anon',
            (string) $this->client->getResponse()->headers->get('X-Dreeve-Cache-Key'),
        );
        $this->assertMatchesPageSnapshot((string) $this->client->getResponse()->getContent());
    }

    public function testItReturnsNotFoundWithoutCollectionsToShow(): void
    {
        $this->client->request('GET', '/collections');
        $this->assertResponseStatusCodeSame(404);

        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityIds(ActivityIds::fromArray([ActivityId::fromUnprefixed('deleted')]))
            ->build());

        $this->client->request('GET', '/collections');
        $this->assertResponseStatusCodeSame(404);
    }
}
