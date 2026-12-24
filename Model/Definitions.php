<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use Magento\Framework\Exception\LocalizedException;

class Definitions
{
    public function __construct(private readonly Schema $schema)
    {
    }

    public function parse(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }
        try {
            $fields = json_decode($raw, true, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new LocalizedException(__('Check the checkout fields JSON and try again.'));
        }
        if (!is_array($fields) || !str_starts_with(ltrim($raw), '[')) {
            throw new LocalizedException(__('Enter a list of checkout fields.'));
        }
        return $this->schema->normalize($fields);
    }

    public function serialize(string $raw): string
    {
        $json = json_encode($this->parse($raw), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($json) > 64000) {
            throw new LocalizedException(__('Shorten the field configuration to fit in 64,000 bytes.'));
        }
        return $json;
    }
}
