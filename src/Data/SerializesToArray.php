<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

use BackedEnum;

/**
 * Turns a DTO into a plain array, converting nested DTOs and backed enums too.
 */
trait SerializesToArray
{
    /**
     * The output includes secrets when the DTO holds one (WebhookEndpointData::$signingSecret,
     * WebhookEndpointData::$signingSecret, LiveIngestData::$streamKey, HlsLinkData::$url, which plays
     * the list for anyone who has it, and TestAccountData::$token, $claimUrl and $claudeMcpAdd). Never log
     * the array for those DTOs.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_map(self::normalizeValue(...), get_object_vars($this));
    }

    private static function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if (is_object($value) && method_exists($value, 'toArray')) {
            return $value->toArray();
        }

        if (is_array($value)) {
            return array_map(self::normalizeValue(...), $value);
        }

        return $value;
    }
}
