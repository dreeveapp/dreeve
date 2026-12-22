<?php

declare(strict_types=1);

namespace App\Domain\Automation;

use App\Domain\Activity\Activity;
use App\Domain\Automation\Action\Actions;
use App\Domain\Automation\Action\ContextualAction;
use App\Domain\Automation\Counter\AutomationCounterSessionFactory;
use App\Infrastructure\Tokenizer\TokenizerContext;

final readonly class AutomationRuleEngine
{
    public function __construct(
        private AutomationRuleMatcher $matcher,
        private Actions $actions,
        private ?AutomationCounterSessionFactory $counterSessionFactory = null,
    ) {
    }

    public function apply(Activity $activity, AutomationRules $rules): Activity
    {
        return $this->applyWithReport($activity, $rules)->getActivity();
    }

    public function applyWithReport(Activity $activity, AutomationRules $rules): AutomationRuleApplication
    {
        // Conditions are always evaluated against the activity as it entered the engine,
        // so earlier rules cannot influence which later rules match.
        $originalActivity = $activity;
        $appliedRuleIds = [];
        $context = TokenizerContext::empty();
        if (null !== $this->counterSessionFactory) {
            $context = $context->with($this->counterSessionFactory->create(persistIncrements: true));
        }

        foreach ($rules as $rule) {
            if (!$this->matcher->matches($rule, $originalActivity)) {
                continue;
            }
            $appliedRuleIds[] = $rule->getId();
            foreach ($rule->getActions() as $configuredAction) {
                if (!$this->actions->has($configuredAction->getType())) {
                    continue;
                }
                $action = $this->actions->get($configuredAction->getType());
                $activity = $action instanceof ContextualAction
                    ? $action->applyToWithContext($activity, $configuredAction->getConfiguration(), $context)
                    : $action->applyTo($activity, $configuredAction->getConfiguration());
            }

            if ($rule->stopProcessing()) {
                break;
            }
        }

        return new AutomationRuleApplication($activity, $appliedRuleIds);
    }
}
