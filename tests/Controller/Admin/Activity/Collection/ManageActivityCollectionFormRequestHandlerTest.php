<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin\Activity\Collection;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Collection\ActivityCollectionId;
use App\Domain\Activity\Collection\ActivityCollectionRepository;
use App\Domain\Activity\Collection\ActivityCollectionType;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Media\MediaItemId;
use App\Domain\Media\MediaItemPath;
use App\Domain\Media\MediaItemRepository;
use App\Infrastructure\Measurement\Length\Mile;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\Admin\AdminWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\Collection\ActivityCollectionBuilder;
use App\Tests\Domain\Media\MediaItemBuilder;
use Symfony\Component\DomCrawler\Crawler;

class ManageActivityCollectionFormRequestHandlerTest extends AdminWebTestCase
{
    public function testRendersTheAddForm(): void
    {
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/collections/add');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Add collection', $crawler->filter('h3')->text());

        $form = $crawler->filter('form[data-dispatch-command="add-activity-collection"]');
        $this->assertCount(1, $form);
        $activityCollectionId = (string) $form->filter('input[type="hidden"][name="activityCollectionId"]')->attr('value');
        $this->assertStringStartsWith('activityCollection-', $activityCollectionId);
        $this->assertSame('/admin/collections/'.$activityCollectionId.'/edit', $form->attr('data-redirect'));
        $this->assertSame('', $form->filter('input[name="name"]')->attr('value'));
        $this->assertSame(['other', 'trip', 'event', 'race'], $form->filter('select[name="type"] option')->extract(['value']));
        $this->assertCount(0, $form->filter('select[name="type"] option[selected]'));
        $this->assertSame('', $form->filter('input[name="raceDistance"]')->attr('value'));
        $this->assertSame('km', $form->filter('select[name="raceDistanceUnit"] option[selected]')->attr('value'));
        $this->assertSame('', $form->filter('textarea[name="description"]')->text());
        $this->assertCount(0, $crawler->filter('a.btn--danger'));
        $this->assertCount(0, $form->filter('input[name="activityIds[]"]'));
        $this->assertCount(0, $form->filter('input[name="activityIdToAdd"]'));
        $this->assertCount(0, $form->filter('input[name="addActivitiesFrom"]'));
        $this->assertSame('[]', $form->filter('[data-image-dropzone]')->attr('data-existing-images'));
        $this->assertCount(1, $form->filter('input[data-images-field][name="coverMediaItem"]'));
        $this->assertCount(1, $form->filter('input[type="checkbox"][name="useRouteMapAsCover"]:not([checked])'));
        $this->assertStringContainsString("Without a cover image, the first photo of the collection's activities is used.", $form->text());
        $this->assertSame('Save and add activities', trim($form->filter('button[type="submit"] .label')->text()));
        $this->assertCount(1, $crawler->filter('.max-w-2xl'));
    }

    public function testRendersTheEditFormPrefilledWithTheCollection(): void
    {
        $this->getContainer()->get(MediaItemRepository::class)->add(MediaItemBuilder::fromDefaults()
            ->withMediaItemId(MediaItemId::fromUnprefixed('cover'))
            ->withPath(MediaItemPath::fromString('activity-collections/cover.jpg'))
            ->build());
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('1'))
            ->withName('Transalp 2025')
            ->withDescription('Four days across the Alps')
            ->withCoverMediaItemId(MediaItemId::fromUnprefixed('cover'))
            ->withType(ActivityCollectionType::RACE)
            ->withRaceDistance(Mile::from(26.2))
            ->withUseRouteMapAsCover(true)
            ->withActivityIds(ActivityIds::fromArray([
                ActivityId::fromUnprefixed('3'),
                ActivityId::fromUnprefixed('2'),
                ActivityId::fromUnprefixed('deleted'),
            ]))
            ->build());
        $activityRepository = $this->getContainer()->get(ActivityRepository::class);
        $activityRepository->add(ActivityWithRawData::fromState(ActivityBuilder::fromDefaults()
            ->withActivityId(ActivityId::fromUnprefixed('2'))
            ->withName('Stage 1')
            ->withSportType(SportType::RIDE)
            ->withStartDateTime(SerializableDateTime::fromString('2025-06-22 08:00:00'))
            ->build(), []));
        $activityRepository->add(ActivityWithRawData::fromState(ActivityBuilder::fromDefaults()
            ->withActivityId(ActivityId::fromUnprefixed('3'))
            ->withName('Stage 2')
            ->withSportType(SportType::GRAVEL_RIDE)
            ->withStartDateTime(SerializableDateTime::fromString('2025-06-23 08:00:00'))
            ->build(), []));
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/collections/activityCollection-1/edit');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Edit collection', $crawler->filter('h3')->text());

        $form = $crawler->filter('form[data-dispatch-command="update-activity-collection"]');
        $this->assertCount(1, $form);
        $this->assertSame('/admin/collections', $form->attr('data-redirect'));
        $this->assertSame('activityCollection-1', $form->filter('input[type="hidden"][name="activityCollectionId"]')->attr('value'));
        $this->assertSame('Transalp 2025', $form->filter('input[name="name"]')->attr('value'));
        $this->assertSame('race', $form->filter('select[name="type"] option[selected]')->attr('value'));
        $this->assertSame('26.2', $form->filter('input[name="raceDistance"]')->attr('value'));
        $this->assertSame('mi', $form->filter('select[name="raceDistanceUnit"] option[selected]')->attr('value'));
        $this->assertSame('Four days across the Alps', $form->filter('textarea[name="description"]')->text());
        $this->assertSame(
            [['url' => '/files/activity-collections/cover.jpg', 'name' => 'cover.jpg', 'id' => 'mediaItem-cover']],
            json_decode((string) $form->filter('[data-image-dropzone]')->attr('data-existing-images'), true),
        );
        $this->assertCount(1, $form->filter('input[type="checkbox"][name="useRouteMapAsCover"][checked]'));
        $this->assertSame('/admin/collections/activityCollection-1/delete', $form->filter('a.btn--danger')->attr('href'));

        $this->assertCount(1, $crawler->filter('.modal-like-form .btn--primary'));
        $this->assertSame(
            [['', 'Stage 1', 'Ride', '22-06-25'], ['', 'Stage 2', 'Gravel Ride', '23-06-25']],
            $form->filter('table.data-table tbody tr')->each(
                static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text())),
            ),
        );
        $this->assertSame(
            ['activity-2', 'activity-3'],
            $form->filter('table.data-table input[type="checkbox"][name="activityIds[]"][checked]')->extract(['value']),
        );
        $this->assertSame(
            ['activity', 'dateRange'],
            $form->filter('input[type="radio"][name="addActivitiesBy"]')->extract(['value']),
        );
        $this->assertSame('activity', $form->filter('input[type="radio"][name="addActivitiesBy"][checked]')->attr('value'));
        $this->assertSame('/admin/activities/search', $form->filter('input[type="text"][name="activityIdToAdd"]')->attr('data-autocomplete-url'));
        $this->assertCount(1, $form->filter('input[type="date"][name="addActivitiesFrom"]'));
        $this->assertCount(1, $form->filter('input[type="date"][name="addActivitiesTill"]'));
        $this->assertSame(
            [
                '/admin/collections/activityCollection-1/edit?redirectTo=%2Fadmin%2Fcollections',
                '/admin/collections/activityCollection-1/edit?redirectTo=%2Fadmin%2Fcollections',
            ],
            $form->filter('button[type="submit"].btn--secondary')->extract(['data-redirect']),
        );
        $this->assertSame('Save', trim($form->filter('button[type="submit"].btn--primary .label')->text()));
    }

    public function testRendersTheEditFormWithTheRedirectToItWasOpenedFrom(): void
    {
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('1'))
            ->build());
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/collections/activityCollection-1/edit?redirectTo='.urlencode('/collections/activityCollection-1'));
        $this->assertSame('/collections/activityCollection-1', $crawler->filter('form[data-dispatch-command="update-activity-collection"]')->attr('data-redirect'));
        $this->assertSame('/collections/activityCollection-1', $crawler->filter('a.btn--secondary')->attr('href'));
        $this->assertSame(
            [
                '/admin/collections/activityCollection-1/edit?redirectTo=%2Fcollections%2FactivityCollection-1',
                '/admin/collections/activityCollection-1/edit?redirectTo=%2Fcollections%2FactivityCollection-1',
            ],
            $crawler->filter('button[type="submit"].btn--secondary')->extract(['data-redirect']),
        );
    }

    public function testRendersTheEditFormWithoutCoverWhenTheCoverMediaItemIsMissing(): void
    {
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('missing-cover'))
            ->withCoverMediaItemId(MediaItemId::fromUnprefixed('missing'))
            ->build());
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/collections/activityCollection-missing-cover/edit');
        $this->assertResponseIsSuccessful();
        $this->assertSame('[]', $crawler->filter('[data-image-dropzone]')->attr('data-existing-images'));
    }

    public function testEditFormIsNotFoundForAnUnknownCollection(): void
    {
        $this->client->loginUser($this->adminUser());

        $this->client->request('GET', '/admin/collections/activityCollection-unknown/edit');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testRendersTheDeleteConfirmation(): void
    {
        $this->getContainer()->get(ActivityCollectionRepository::class)->add(ActivityCollectionBuilder::fromDefaults()
            ->withActivityCollectionId(ActivityCollectionId::fromUnprefixed('1'))
            ->withName('Mallorca')
            ->build());
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/collections/activityCollection-1/delete');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Delete collection', $crawler->filter('h3')->text());

        $form = $crawler->filter('form[data-dispatch-command="delete-activity-collection"]');
        $this->assertSame('/admin/collections', $form->attr('data-redirect'));
        $this->assertSame('activityCollection-1', $form->filter('input[type="hidden"][name="activityCollectionId"]')->attr('value'));
        $this->assertCount(1, $form->filter('button[type="submit"].btn--danger'));
        $this->assertStringContainsString('Are you sure you want to delete Mallorca?', $form->text());

        $this->client->request('GET', '/admin/collections/activityCollection-unknown/delete');
        $this->assertResponseStatusCodeSame(404);
    }
}
