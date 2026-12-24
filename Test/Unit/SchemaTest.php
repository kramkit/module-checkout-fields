<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Test\Unit;

use KramKit\CheckoutFields\Model\Schema;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class SchemaTest extends TestCase
{
    public function testNormalizesUnicodeAndDefaults(): void
    {
        $fields = (new Schema())->normalize([['code' => 'note', 'label' => '配送 • Café', 'type' => 'textarea']]);
        self::assertSame('配送 • Café', $fields[0]['label']);
        self::assertSame(1000, $fields[0]['maxLength']);
        self::assertTrue($fields[0]['enabled']);
        self::assertSame('payment', $fields[0]['position']);
    }

    public function testAcceptsEarlierChoiceDependency(): void
    {
        $fields = (new Schema())->normalize([
            ['code' => 'choice','label' => 'Choice','type' => 'select','options' => [['value' => 'a','label' => 'A']]],
            ['code' => 'detail','label' => 'Detail','type' => 'text','conditions' => ['parent' => 'choice','equals' => 'a']]
        ]);
        self::assertCount(2, $fields);
    }

    public function testEmptyConditionsAreRemoved(): void
    {
        $fields = (new Schema())->normalize([['code' => 'x', 'label' => 'X', 'type' => 'text',
            'conditions' => ['countries' => [], 'parent' => '', 'equals' => '']]]);
        self::assertSame([], $fields[0]['conditions']);
    }

    #[DataProvider('invalidFields')]
    public function testRejectsInvalidConfiguration(array $fields): void
    {
        $this->expectException(LocalizedException::class);
        (new Schema())->normalize($fields);
    }

    public static function invalidFields(): array
    {
        $base = ['code' => 'x','label' => 'X','type' => 'text'];
        return [
            'duplicate' => [[$base, $base]],
            'reserved code' => [[array_replace($base, ['code' => 'constructor'])]],
            'bad code' => [[array_replace($base, ['code' => 'Bad'])]],
            'markup' => [[array_replace($base, ['label' => '<b>X</b>'])]],
            'bad bool' => [[array_replace($base, ['required' => '1'])]],
            'payment on shipping' => [[array_replace($base, ['position' => 'shipping','conditions' => ['payment' => ['card']]])]],
            'missing parent' => [[array_replace($base, ['conditions' => ['parent' => 'none','equals' => '1']])]],
            'forward parent' => [[array_replace($base, ['conditions' => ['parent' => 'next','equals' => '1']]), ['code' => 'next','label' => 'Next','type' => 'checkbox']]],
            'invalid options' => [[['code' => 'x','label' => 'X','type' => 'select','options' => [['value' => 'a','label' => 'A'],['value' => 'a','label' => 'Again']]]]],
            'too many fields' => [array_fill(0, 41, $base)],
            'null condition' => [[array_replace($base, ['conditions' => ['parent' => null,'equals' => '1']])]],
        ];
    }
}
