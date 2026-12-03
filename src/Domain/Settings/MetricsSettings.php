<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Activity\Eddington\Config\EddingtonConfiguration;
use App\Infrastructure\Serialization\Input;

final readonly class MetricsSettings
{
    private function __construct(
        private EddingtonConfiguration $eddingtonConfiguration,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $eddington = array_values(array_map(
            static function (mixed $item): mixed {
                if (!is_array($item)) {
                    return $item; // @codeCoverageIgnore
                }
                $input = Input::from($item);
                $item['showInDashboardWidget'] = $input->bool('showInDashboardWidget') ?? false;
                $item['sportTypesToInclude'] = array_values($input->array('sportTypesToInclude') ?? []);

                return $item;
            },
            Input::from($data ?? [])->array('eddington') ?? []
        ));

        return new self(
            eddingtonConfiguration: EddingtonConfiguration::fromScalarArray($eddington),
        );
    }

    public function getEddingtonConfiguration(): EddingtonConfiguration
    {
        return $this->eddingtonConfiguration;
    }
}
