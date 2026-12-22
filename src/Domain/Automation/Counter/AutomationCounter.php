<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

final readonly class AutomationCounter
{
    private function __construct(
        private AutomationCounterId $id,
        private string $name,
        private int $currentValue,
    ) {
    }

    public static function create(
        AutomationCounterId $id,
        string $name,
        int $currentValue,
    ): self {
        $name = trim($name);
        if ('' === $name) {
            throw new \InvalidArgumentException('A counter name is required.');
        }
        if (mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('Counter names cannot exceed 100 characters.');
        }
        if (1 !== preg_match('/\A[\p{L}\p{N} _$#@-]+\z/u', $name)) {
            throw new \InvalidArgumentException('Counter names may only contain letters, numbers, spaces, and the characters -, _, $, #, and @.');
        }
        if ($currentValue < 0) {
            throw new \InvalidArgumentException('A counter value cannot be negative.');
        }

        return new self($id, $name, $currentValue);
    }

    public static function fromState(
        AutomationCounterId $id,
        string $name,
        int $currentValue,
    ): self {
        return new self($id, $name, $currentValue);
    }

    public function getId(): AutomationCounterId
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCurrentValue(): int
    {
        return $this->currentValue;
    }

    public function withState(string $name, int $currentValue): self
    {
        return self::create($this->id, $name, $currentValue);
    }
}
