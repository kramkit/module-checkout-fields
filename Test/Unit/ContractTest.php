<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Test\Unit;

use KramKit\CheckoutFields\Model\Answers;
use KramKit\CheckoutFields\Model\CatalogConditions;
use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Config;
use KramKit\CheckoutFields\Model\Definitions;
use KramKit\CheckoutFields\Model\Files\Vault;
use KramKit\CheckoutFields\Model\Records;
use KramKit\CheckoutFields\Model\Schema;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class ContractTest extends TestCase
{
    public function testRoundTripAndPrivateDefaults(): void
    {
        $definitions = new Definitions(new Schema());
        $json = $definitions->serialize('[{"code":"note","label":"Café","type":"textarea"}]');
        self::assertSame($json, $definitions->serialize($json));
        $field = $definitions->parse($json)[0];
        foreach (['grid', 'email', 'customer', 'documents'] as $channel) {
            self::assertFalse($field[$channel]);
        }
        self::assertSame([], $definitions->parse(''));
    }

    public function testStaticRulesAndInactiveAncestors(): void
    {
        $fields = (new Schema())->normalize([
            [
                'code' => 'gift', 'type' => 'checkbox', 'label' => 'Gift',
                'conditions' => ['cart' => 'physical', 'groups' => ['0'], 'minSubtotal' => '20.50', 'skus' => ['BOX']],
            ],
            [
                'code' => 'note', 'label' => 'Gift note', 'type' => 'text',
                'conditions' => ['parent' => 'gift', 'equals' => '1'],
            ],
        ]);
        $available = ['virtual' => false, 'group' => '0', 'subtotal' => 20.50, 'skus' => ['BOX']];
        $answers = new Answers();
        self::assertCount(2, $answers->eligible($fields, $available));
        foreach (['virtual' => true, 'group' => '1', 'subtotal' => 20.49, 'skus' => ['BAG']] as $key => $value) {
            self::assertSame([], $answers->eligible($fields, [$key => $value] + $available));
        }
        self::assertCount(1, $answers->visible($fields, $available, ['gift' => ['1']]));
    }

    #[DataProvider('payloads')]
    public function testInvalidRestPayload(string $json): void
    {
        $config = new Config($this->createStub(ScopeConfigInterface::class), new Definitions(new Schema()));
        $records = new Records($this->createStub(EncryptorInterface::class), new NullLogger());
        $checkout = new Checkout(
            $config,
            new Answers(),
            $records,
            $this->createStub(CatalogConditions::class),
            $this->createStub(Vault::class)
        );
        self::assertSame(['code' => ['a']], $checkout->decode('{"code":["a"]}'));
        $this->expectException(LocalizedException::class);
        $checkout->decode($json);
    }

    public static function payloads(): array
    {
        return [['[]'], ['null'], ['{}[]'], ['{'], ['{"code":"' . str_repeat('x', 524288) . '"}']];
    }

    #[DataProvider('formats')]
    public function testFormats(string $type, string $valid, string $invalid): void
    {
        $fields = (new Schema())->normalize([['code' => 'value', 'type' => $type, 'label' => 'Field']]);
        $answers = new Answers();
        self::assertSame($valid, $answers->snapshot($fields, [], ['value' => $valid])[0]['value']);
        $this->expectException(LocalizedException::class);
        $answers->snapshot($fields, [], ['value' => $invalid]);
    }

    public static function formats(): array
    {
        return [
            ['email', 'buyer@example.com', 'no-at-sign'],
            ['number', '-2.50', '1e10'],
            ['date', '2024-02-29', '2025-02-29'],
            ['date', '2026-01-01', '0000-01-01'],
            ['tel', '+1 (555) 125-5566', '12xx'],
            ['text', '0', str_repeat('x', 256)],
            ['textarea', "First line\n世界", "a\x00b"],
        ];
    }
}
