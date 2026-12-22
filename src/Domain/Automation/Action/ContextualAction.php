<?php

declare(strict_types=1);

namespace App\Domain\Automation\Action;

use App\Domain\Activity\Activity;
use App\Domain\Automation\RuleConfiguration;
use App\Infrastructure\Tokenizer\TokenizerContext;

interface ContextualAction extends Action
{
    public function applyToWithContext(
        Activity $activity,
        RuleConfiguration $configuration,
        TokenizerContext $context,
    ): Activity;
}
