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
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class CheckoutFormTest extends TestCase
{
    public function testLegacyDraftSurvivesTheDefaultDocumentsFlag(): void
    {
        $source = '[{"code":"note","label":"Note","type":"text"}]';
        $vault = $this->createStub(Vault::class);
        $vault->method('resolve')->willReturnArgument(1);
        [$checkout, $quote] = $this->checkout($source, ['note' => 'Existing answer'], $vault, true);
        self::assertSame(['note' => 'Existing answer'], $checkout->form($quote)['values']);
    }

    public function testFormOmitsExpiredUploadsAndAllPrivateMetadata(): void
    {
        $source = <<<'JSON'
        [
            {"code":"one","label":"First","type":"file"},
            {"code":"two","label":"Second","type":"file"},
            {"code":"note","label":"Note","type":"text","documents":true,"conditions":{
                "match":"any","rules":[{"match":"any","rules":[
                    {"type":"attribute","code":"private_code","values":["private_value"]},
                    {"type":"countries","values":["US"]}
                ]}]
            }}
        ]
        JSON;
        $token = str_repeat('ab', 32);
        $vault = $this->createMock(Vault::class);
        $vault->expects(self::once())->method('resolve')->willReturnCallback(
            static function (Quote $quote, array $rows, bool $strict): array {
                self::assertFalse($strict);
                self::assertCount(2, $rows);
                self::assertSame('', $rows[0]['display']);
                $rows[0]['display'] = 'Quote.pdf';
                return [$rows[0]];
            }
        );
        [$checkout, $quote] = $this->checkout($source, ['one' => $token, 'two' => str_repeat('cd', 32)], $vault);

        $form = $checkout->form($quote);
        self::assertSame(['one' => $token], $form['values']);
        self::assertSame(['one' => 'Quote.pdf'], $form['files']);
        self::assertSame(
            [['match' => 'any', 'rules' => [['type' => 'countries', 'values' => ['US']]]]],
            $form['fields'][2]['conditions']['rules']
        );
        self::assertArrayNotHasKey('documents', $form['fields'][2]);
        self::assertStringNotContainsString('private', json_encode($form, JSON_THROW_ON_ERROR));
    }

    private function checkout(string $source, array $values, Vault $vault, bool $legacy = false): array
    {
        $definitions = new Definitions(new Schema());
        $fields = $definitions->parse($source);
        if ($legacy) {
            foreach ($fields as &$field) {
                unset($field['documents']);
            }
            unset($field);
        }
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(true);
        $config->method('getValue')->willReturnCallback(
            static fn (string $key) => str_ends_with($key, '/fields') ? $source : 'Additional order details'
        );
        $cipher = $this->createStub(EncryptorInterface::class);
        $cipher->method('decrypt')->willReturn(json_encode([
            'revision' => hash('sha256', json_encode([1, 2, 3, $fields], JSON_THROW_ON_ERROR)),
            'values' => $values,
        ], JSON_THROW_ON_ERROR));
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(1);
        $quote->method('getStoreId')->willReturn(2);
        $quote->method('__call')->willReturnCallback(static fn (string $method) => $method === 'getCustomerId' ? 3 : null);
        $quote->method('getData')->willReturn('sealed draft');
        $quote->method('isVirtual')->willReturn(false);
        $quote->method('getAllItems')->willReturn([]);
        $quote->method('getShippingAddress')->willReturn($this->createStub(Quote\Address::class));
        $quote->method('getPayment')->willReturn($this->createStub(Quote\Payment::class));
        return [
            new Checkout(
                new Config($config, $definitions),
                new Answers(),
                new Records($cipher, new NullLogger()),
                $this->createStub(CatalogConditions::class),
                $vault
            ),
            $quote,
        ];
    }
}
