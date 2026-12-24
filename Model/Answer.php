<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use KramKit\CheckoutFields\Api\Data\AnswerInterface;

class Answer implements AnswerInterface
{
    public function __construct(private readonly array $row)
    {
    }

    public function getCode(): string
    {
        return $this->row['code'];
    }

    public function getLabel(): string
    {
        return $this->row['label'];
    }

    public function getType(): string
    {
        return $this->row['type'];
    }

    public function getValues(): array
    {
        return $this->row['type'] === 'file' ? [] : (array)$this->row['value'];
    }

    public function getDisplay(): string
    {
        return Records::display($this->row);
    }
}
