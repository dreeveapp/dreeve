<?php

declare(strict_types=1);

namespace App\Domain\Gear;

use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use Money\Currencies\ISOCurrencies;
use Money\Currency;
use Money\Money;
use Money\Parser\DecimalMoneyParser;

trait ProvidePurchasePriceFromPayload
{
    private static function parsePurchasePrice(Input $input): ?Money
    {
        $amount = $input->string('purchasePriceAmount');
        if (null === $amount) {
            if ($input->has('purchasePriceAmount')) {
                throw CouldNotDeserializeCommand::invalidPayload('The purchase price is invalid.');
            }

            return null;
        }

        try {
            return new DecimalMoneyParser(new ISOCurrencies())->parse($amount, new Currency($input->string('purchasePriceCurrency') ?? 'EUR'));
        } catch (\Throwable) {
            throw CouldNotDeserializeCommand::invalidPayload('The purchase price is invalid.');
        }
    }
}
