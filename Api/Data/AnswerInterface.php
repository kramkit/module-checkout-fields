<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Api\Data;

/** @api */
interface AnswerInterface
{
    /** @return string */
    public function getCode(): string;

    /** @return string */
    public function getLabel(): string;

    /** @return string */
    public function getType(): string;

    /** @return string[] */
    public function getValues(): array;

    /** @return string */
    public function getDisplay(): string;
}
