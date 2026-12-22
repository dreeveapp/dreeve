<?php

declare(strict_types=1);

namespace App\Tests\Domain\Automation;

use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\WorkoutType;
use App\Domain\Automation\Action\Actions;
use App\Domain\Automation\Action\ActionType;
use App\Domain\Automation\Action\ConfiguredAction\ConfiguredAction;
use App\Domain\Automation\Action\ConfiguredAction\ConfiguredActions;
use App\Domain\Automation\Action\SetDescriptionAction;
use App\Domain\Automation\Action\SetNameAction;
use App\Domain\Automation\AutomationRuleEngine;
use App\Domain\Automation\AutomationRuleId;
use App\Domain\Automation\AutomationRuleMatcher;
use App\Domain\Automation\Condition\ConditionType;
use App\Domain\Automation\Condition\ConfiguredCondition\ConfiguredCondition;
use App\Domain\Automation\Condition\ConfiguredCondition\ConfiguredConditions;
use App\Domain\Automation\Counter\AutomationCounter;
use App\Domain\Automation\Counter\AutomationCounterId;
use App\Domain\Automation\Counter\AutomationCounterRepository;
use App\Domain\Automation\Counter\AutomationCounterSessionFactory;
use App\Domain\Automation\Counter\AutomationCounterTokenProvider;
use App\Domain\Automation\DbalAutomationRuleRepository;
use App\Domain\Automation\RuleConfiguration;
use App\Domain\Gear\GearId;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\Tokenizer\Tokenizer;
use App\Infrastructure\ValueObject\Geography\EncodedPolyline;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;

class AutomationRuleEngineTest extends ContainerTestCase
{
    private AutomationRuleEngine $engine;
    private DbalAutomationRuleRepository $repository;

    public function testAppliesEveryActionOfTheMatchedRule(): void
    {
        $this->saveRule(
            id: '1',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::MARK_AS_COMMUTE, RuleConfiguration::fromConfig(['isCommute' => true])),
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Morning commute'])),
                new ConfiguredAction(ActionType::SET_DESCRIPTION, RuleConfiguration::fromConfig(['description' => 'Auto-tagged'])),
                new ConfiguredAction(ActionType::SET_WORKOUT_TYPE, RuleConfiguration::fromConfig(['workoutType' => 'race'])),
            ]),
        );

        $result = $this->engine->apply(
            ActivityBuilder::fromDefaults()->withSportType(SportType::RIDE)->build(),
            $this->repository->findAll()
        );

        $this->assertTrue($result->isCommute());
        $this->assertSame('Morning commute', $result->getName());
        $this->assertSame('Auto-tagged', $result->getDescription());
        $this->assertSame(WorkoutType::RACE, $result->getWorkoutType());
    }

    public function testProcessingStopsAtAMatchedRuleThatStopsProcessing(): void
    {
        $this->saveRule(
            id: 'first',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'First'])),
            ]),
        );
        $this->saveRule(
            id: 'second',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Second'])),
                new ConfiguredAction(ActionType::MARK_AS_COMMUTE, RuleConfiguration::fromConfig(['isCommute' => true])),
            ]),
            sortOrder: 1,
        );

        $activity = ActivityBuilder::fromDefaults()->withSportType(SportType::RIDE)->withIsCommute(false)->build();
        $result = $this->engine->apply($activity, $this->repository->findAll());

        $this->assertSame('First', $result->getName());
        $this->assertFalse($result->isCommute(), 'The second rule must never run once a matched rule stopped processing.');
        $this->assertEquals(
            [AutomationRuleId::fromUnprefixed('first')],
            $this->engine->applyWithReport($activity, $this->repository->findAll())->getAppliedRuleIds(),
            'A rule that stopped processing is the last one reported as applied.'
        );
    }

    public function testAllMatchingRulesApplyWhenTheyDoNotStopProcessing(): void
    {
        $this->saveRule(
            id: 'first',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'First'])),
                new ConfiguredAction(ActionType::MARK_AS_COMMUTE, RuleConfiguration::fromConfig(['isCommute' => true])),
            ]),
            stopProcessing: false,
        );
        $this->saveRule(
            id: 'second',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Second'])),
                new ConfiguredAction(ActionType::SET_DESCRIPTION, RuleConfiguration::fromConfig(['description' => 'From second rule'])),
            ]),
            sortOrder: 1,
            stopProcessing: false,
        );

        $activity = ActivityBuilder::fromDefaults()->withSportType(SportType::RIDE)->withIsCommute(false)->build();
        $result = $this->engine->apply($activity, $this->repository->findAll());

        $this->assertSame('Second', $result->getName(), 'A later rule overwrites the value set by an earlier rule.');
        $this->assertTrue($result->isCommute());
        $this->assertSame('From second rule', $result->getDescription());
        $this->assertEquals(
            [AutomationRuleId::fromUnprefixed('first'), AutomationRuleId::fromUnprefixed('second')],
            $this->engine->applyWithReport($activity, $this->repository->findAll())->getAppliedRuleIds(),
            'Every rule that applied is reported, in the order they ran.'
        );
    }

    public function testConditionsAreEvaluatedAgainstTheOriginalActivity(): void
    {
        $this->saveRule(
            id: 'changes-sport-type',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_SPORT_TYPE, RuleConfiguration::fromConfig(['sportType' => 'GravelRide'])),
            ]),
            stopProcessing: false,
        );
        $this->saveRule(
            id: 'targets-original-sport-type',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Matched original sport type'])),
            ]),
            sortOrder: 1,
            stopProcessing: false,
        );
        $this->saveRule(
            id: 'targets-new-sport-type',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['GravelRide']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::MARK_AS_COMMUTE, RuleConfiguration::fromConfig(['isCommute' => true])),
            ]),
            sortOrder: 2,
            stopProcessing: false,
        );

        $result = $this->engine->apply(
            ActivityBuilder::fromDefaults()->withSportType(SportType::RIDE)->withIsCommute(false)->build(),
            $this->repository->findAll()
        );

        $this->assertSame(SportType::GRAVEL_RIDE, $result->getSportType());
        $this->assertSame('Matched original sport type', $result->getName(), 'Later rules must still match on the original sport type.');
        $this->assertFalse($result->isCommute(), 'A rule targeting the sport type set by an earlier rule must not match.');
    }

    public function testANonMatchingRuleDoesNotStopProcessing(): void
    {
        $this->saveRule(
            id: 'non-matching',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Run']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Should not apply'])),
            ]),
        );
        $this->saveRule(
            id: 'matching',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Applied'])),
            ]),
            sortOrder: 1,
        );

        $result = $this->engine->apply(
            ActivityBuilder::fromDefaults()->withSportType(SportType::RIDE)->build(),
            $this->repository->findAll()
        );

        $this->assertSame('Applied', $result->getName(), 'Only a rule that actually matched can stop processing.');
    }

    public function testEveryRuleHandedInIsApplied(): void
    {
        $this->saveRule(
            id: 'disabled',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'From disabled rule'])),
            ]),
            enabled: false,
        );

        $result = $this->engine->apply(
            ActivityBuilder::fromDefaults()->withSportType(SportType::RIDE)->build(),
            $this->repository->findAll()
        );

        $this->assertSame('From disabled rule', $result->getName(), 'Filtering out disabled rules is the callers job, not the engines.');
    }

    public function testRuleAppliesOnlyWhenAllConditionsMatch(): void
    {
        $this->saveRule(
            id: '1',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
                new ConfiguredCondition(ConditionType::DISTANCE, RuleConfiguration::fromConfig(['operator' => 'gte', 'value' => 50.0])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Long ride'])),
            ]),
        );

        $shortRide = ActivityBuilder::fromDefaults()
            ->withName('Untouched')
            ->withSportType(SportType::RIDE)
            ->withDistance(Kilometer::from(10.0))
            ->build();
        $longRide = ActivityBuilder::fromDefaults()
            ->withSportType(SportType::RIDE)
            ->withDistance(Kilometer::from(80.0))
            ->build();

        $this->assertSame('Untouched', $this->engine->apply($shortRide, $this->repository->findAll())->getName(), 'One condition failing means the rule does not apply.');
        $this->assertSame('Long ride', $this->engine->apply($longRide, $this->repository->findAll())->getName());
    }

    public function testActivityIsUnchangedWhenNoRuleMatches(): void
    {
        $this->saveRule(
            id: '1',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Run']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Should not apply'])),
            ]),
        );

        $ride = ActivityBuilder::fromDefaults()->withName('Original')->withSportType(SportType::RIDE)->build();
        $result = $this->engine->apply($ride, $this->repository->findAll());

        $this->assertEquals($ride, $result);
        $this->assertSame('Original', $result->getName());
    }

    public function testMatchesOnPolylineProximityAndAssignsGearAndSportType(): void
    {
        $this->saveRule(
            id: '1',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::PASSES_NEAR, RuleConfiguration::fromConfig(['operator' => 'within', 'latitude' => 51.05, 'longitude' => 4.0, 'radius' => 1000.0])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::ASSIGN_GEAR, RuleConfiguration::fromConfig(['gearId' => 'gear-my-bike'])),
                new ConfiguredAction(ActionType::SET_SPORT_TYPE, RuleConfiguration::fromConfig(['sportType' => 'GravelRide'])),
            ]),
        );

        $activity = ActivityBuilder::fromDefaults()
            ->withSportType(SportType::RIDE)
            ->withPolyline((string) EncodedPolyline::fromCoordinates([[48.0, 2.0], [51.055, 4.0], [45.0, 1.0]]))
            ->build();
        $result = $this->engine->apply($activity, $this->repository->findAll());

        $this->assertEquals(GearId::fromString('gear-my-bike'), $result->getGearId());
        $this->assertSame(SportType::GRAVEL_RIDE, $result->getSportType());
    }

    public function testActivityIsReturnedUnchangedWhenNoRulesExist(): void
    {
        $activity = ActivityBuilder::fromDefaults()->withName('Untouched')->build();

        $this->assertEquals($activity, $this->engine->apply($activity, $this->repository->findAll()));
    }

    public function testRuleWithoutConditionsIsSkipped(): void
    {
        // A rule that matches nothing on purpose must never apply to every activity.
        $this->saveRule(
            id: '1',
            conditions: ConfiguredConditions::empty(),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Should not apply'])),
            ]),
        );

        $result = $this->engine->apply(
            ActivityBuilder::fromDefaults()->withName('Untouched')->build(),
            $this->repository->findAll()
        );

        $this->assertSame('Untouched', $result->getName());
    }

    public function testStaleStoredComponentTypesAreToleratedAndKnownComponentsStillApply(): void
    {
        $this->getConnection()->insert('AutomationRule', [
            'automationRuleId' => 'automationRule-1',
            'label' => 'Raw rule',
            'isEnabled' => 1,
            'stopProcessing' => 1,
            'sortOrder' => 0,
            'conditions' => Json::encode([
                ['type' => 'someRemovedCondition', 'config' => []],
                ['type' => 'sportType', 'config' => ['operator' => 'isOneOf', 'sportTypes' => ['Ride']]],
            ]),
            'actions' => Json::encode([
                ['type' => 'someRemovedAction', 'config' => []],
                ['type' => 'setName', 'config' => ['name' => 'Applied']],
            ]),
            'createdOn' => '2023-10-17 16:15:04',
        ]);

        $result = $this->engine->apply(
            ActivityBuilder::fromDefaults()->withName('Untouched')->withSportType(SportType::RIDE)->build(),
            $this->repository->findAll()
        );

        $this->assertSame('Applied', $result->getName());
    }

    public function testActionsWithoutARegisteredServiceAreSkipped(): void
    {
        $this->saveRule(
            id: '1',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::MARK_AS_COMMUTE, RuleConfiguration::fromConfig(['isCommute' => true])),
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Applied'])),
            ]),
        );

        $engine = new AutomationRuleEngine(
            $this->getContainer()->get(AutomationRuleMatcher::class),
            new Actions([new SetNameAction(new Tokenizer([]))]),
        );

        $result = $engine->apply(
            ActivityBuilder::fromDefaults()->withSportType(SportType::RIDE)->withIsCommute(false)->build(),
            $this->repository->findAll()
        );

        $this->assertSame('Applied', $result->getName());
        $this->assertFalse($result->isCommute());
    }

    public function testCounterTokenIsSharedAcrossNameAndDescriptionActions(): void
    {
        $counterId = AutomationCounterId::fromString('counter-123');
        $counterRepository = $this->createMock(AutomationCounterRepository::class);
        $counterRepository->method('findAll')
            ->willReturn([AutomationCounter::fromState($counterId, 'Trips', 0)]);
        $counterRepository->expects($this->exactly(2))
            ->method('findByName')
            ->with('Trips')
            ->willReturn(AutomationCounter::fromState($counterId, 'Trips', 0));
        $counterRepository->expects($this->once())
            ->method('incrementAndGetNextValue')
            ->with($counterId)
            ->willReturn(1);
        $tokenizer = new Tokenizer([
            new AutomationCounterTokenProvider($counterRepository),
        ]);
        $this->saveRule(
            id: 'counter-rule',
            conditions: ConfiguredConditions::fromArray([
                new ConfiguredCondition(ConditionType::SPORT_TYPE, RuleConfiguration::fromConfig(['operator' => 'isOneOf', 'sportTypes' => ['Ride']])),
            ]),
            actions: ConfiguredActions::fromArray([
                new ConfiguredAction(ActionType::SET_NAME, RuleConfiguration::fromConfig(['name' => 'Ride [counter:Trips]'])),
                new ConfiguredAction(ActionType::SET_DESCRIPTION, RuleConfiguration::fromConfig(['description' => 'Counter [counter:Trips]'])),
            ]),
        );
        $engine = new AutomationRuleEngine(
            $this->getContainer()->get(AutomationRuleMatcher::class),
            new Actions([
                new SetNameAction($tokenizer),
                new SetDescriptionAction($tokenizer),
            ]),
            new AutomationCounterSessionFactory($counterRepository),
        );

        $result = $engine->apply(
            ActivityBuilder::fromDefaults()->withSportType(SportType::RIDE)->build(),
            $this->repository->findAll(),
        );

        $this->assertSame('Ride 1', $result->getName());
        $this->assertSame('Counter 1', $result->getDescription());
    }

    private function saveRule(
        string $id,
        ConfiguredConditions $conditions,
        ConfiguredActions $actions,
        int $sortOrder = 0,
        bool $enabled = true,
        bool $stopProcessing = true,
    ): void {
        $this->repository->add(
            AutomationRuleBuilder::fromDefaults()
                ->withAutomationRuleId(AutomationRuleId::fromUnprefixed($id))
                ->withSortOrder($sortOrder)
                ->withIsEnabled($enabled)
                ->withStopProcessing($stopProcessing)
                ->withConditions($conditions)
                ->withActions($actions)
                ->build()
        );
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->engine = $this->getContainer()->get(AutomationRuleEngine::class);
        $this->repository = new DbalAutomationRuleRepository($this->getConnection());
    }
}
