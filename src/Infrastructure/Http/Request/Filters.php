<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request;

use App\Infrastructure\Serialization\Input;
use Symfony\Component\HttpFoundation\Request;

abstract readonly class Filters
{
    /**
     * @param array<array-key, mixed> $filters
     */
    final protected function __construct(
        private array $filters,
    ) {
    }

    public static function fromRequest(Request $request): static
    {
        return new static($request->query->all('filters'));
    }

    protected function getString(string $name): ?string
    {
        return Input::from($this->filters)->string($name);
    }
}
