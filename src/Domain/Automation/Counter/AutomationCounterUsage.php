<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

use App\Domain\Automation\AutomationRuleRepository;

final readonly class AutomationCounterUsage
{
    public function __construct(
        private AutomationRuleRepository $automationRuleRepository,
    ) {
    }

    public function isUsed(AutomationCounterId $id): bool
    {
        $token = sprintf('[counter:%s]', $id->toUnprefixedString());
        foreach ($this->automationRuleRepository->findAll() as $rule) {
            foreach ($rule->getActions() as $action) {
                if ($this->containsToken($action->getConfiguration()->toArray(), $token)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<mixed> $values
     */
    private function containsToken(array $values, string $token): bool
    {
        foreach ($values as $value) {
            if (is_string($value) && str_contains($value, $token)) {
                return true;
            }
            if (is_array($value) && $this->containsToken($value, $token)) {
                return true;
            }
        }

        return false;
    }
}
