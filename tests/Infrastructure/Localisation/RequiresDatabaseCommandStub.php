<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Localisation;

use App\Infrastructure\Doctrine\Migrations\RequiresUpToDateDatabaseSchema;
use Symfony\Component\Console\Command\Command;

#[RequiresUpToDateDatabaseSchema]
final class RequiresDatabaseCommandStub extends Command
{
}
