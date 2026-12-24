<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Test\Unit;

use KramKit\CheckoutFields\Model\Answers;
use KramKit\CheckoutFields\Model\Definitions;
use KramKit\CheckoutFields\Model\Schema;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConditionsTest extends TestCase
{
    public function testProjectsMixedGroupsWithoutDisclosingPrivateRules(): void
    {
        $fields = (new Schema())->normalize([
            ['code' => 'gift', 'label' => 'Gift', 'type' => 'checkbox',
                'conditions' => ['groups' => ['0']]],
            ['code' => 'detail', 'label' => 'Detail', 'type' => 'text', 'required' => true,
                'conditions' => [
                    'countries' => ['US', 'CA'],
                    'match' => 'any',
                    'rules' => [
                        ['match' => 'all', 'rules' => [
                            ['type' => 'categories', 'values' => ['42']],
                            ['type' => 'parent', 'field' => 'gift', 'value' => '1'],
                        ]],
                        ['match' => 'all', 'rules' => [
                            ['type' => 'attribute', 'code' => 'color', 'values' => ['18']],
                            ['type' => 'payment', 'values' => ['checkmo']],
                        ]],
                    ],
                ]],
        ]);
        $answers = new Answers();
        $context = [
            'group' => '0',
            'categories' => ['42'],
            'attributes' => ['color' => ['21', '18']],
            'country' => 'US',
            'payment' => 'checkmo',
        ];
        $expected = [
            'countries' => ['US', 'CA'], 'match' => 'any', 'rules' => [
                ['match' => 'all', 'rules' => [['type' => 'parent', 'field' => 'gift', 'value' => '1']]],
                ['match' => 'all', 'rules' => [['type' => 'payment', 'values' => ['checkmo']]]],
            ],
        ];
        self::assertSame($expected, $answers->eligible($fields, $context)[1]['conditions']);
        self::assertSame(['gift', 'detail'], array_column($answers->visible($fields, $context, []), 'code'));
        self::assertSame(['gift'], array_column(
            $answers->visible($fields, ['country' => 'GB'] + $context, ['gift' => '1']),
            'code'
        ));
        $cardContext = ['payment' => 'card'] + $context;
        self::assertSame(['gift'], array_column($answers->visible($fields, $cardContext, []), 'code'));
        self::assertSame(['gift', 'detail'], array_column(
            $answers->visible($fields, $cardContext, ['gift' => '1']),
            'code'
        ));
        $noMatch = ['group' => '1', 'attributes' => []] + $context;
        self::assertSame([], $answers->eligible($fields, $noMatch));
        self::assertSame([], $answers->snapshot($fields, $noMatch, ['detail' => 'hidden']));
        $this->expectException(LocalizedException::class);
        $answers->snapshot($fields, $cardContext, ['gift' => '1']);
    }

    public function testShortCircuitsAnyGroupsAndRoundTrips(): void
    {
        $raw = [[
            'code' => 'note', 'label' => 'Delivery note', 'type' => 'textarea', 'position' => 'shipping',
            'documents' => true,
            'conditions' => ['match' => 'all', 'rules' => [
                ['match' => 'any', 'rules' => [
                    ['type' => 'countries', 'values' => ['US']],
                    ['type' => 'skus', 'values' => ['PRIVATE']],
                ]],
                ['match' => 'all', 'rules' => [['type' => 'minSubtotal', 'value' => '20.25']]],
            ]],
        ]];
        $definitions = new Definitions(new Schema());
        $json = $definitions->serialize(json_encode($raw, JSON_THROW_ON_ERROR));
        self::assertSame($json, $definitions->serialize($json));
        $fields = $definitions->parse($json);
        $answers = new Answers();
        $context = ['subtotal' => 20.25, 'skus' => ['PRIVATE'], 'virtual' => true];
        self::assertSame([], $answers->eligible($fields, $context)[0]['conditions']);
        self::assertSame('payment', $answers->eligible($fields, $context)[0]['position']);
        self::assertTrue($answers->snapshot($fields, $context, ['note' => 'Accepted'])[0]['documents']);
        self::assertSame([], $answers->eligible($fields, ['subtotal' => 20.24] + $context));
        $dynamic = $answers->eligible($fields, ['skus' => []] + $context)[0]['conditions'];
        self::assertSame(
            [['match' => 'any', 'rules' => [['type' => 'countries', 'values' => ['US']]]]],
            $dynamic['rules']
        );
    }

    #[DataProvider('badRules')]
    public function testRejectsInvalidGroupedRules(array $grouped): void
    {
        $this->expectException(LocalizedException::class);
        (new Schema())->normalize([[
            'code' => 'field', 'type' => 'text', 'label' => 'Field', 'position' => 'shipping',
            'conditions' => $grouped,
        ]]);
    }

    public static function badRules(): array
    {
        $group = static fn (array $rule) => ['rules' => [['match' => 'all', 'rules' => [$rule]]]];
        return [
            'empty inner group' => [['rules' => [['match' => 'any', 'rules' => []]]]],
            'malformed group operator' => [['match' => null, 'rules' => []]],
            'unknown rule' => [$group(['type' => 'hidden'])],
            'unavailable shipping context' => [$group(['type' => 'payment', 'values' => ['checkmo']])],
            'later parent' => [$group(['type' => 'parent', 'field' => 'other', 'value' => '1'])],
            'unknown key' => [$group(['type' => 'countries', 'values' => ['US'], 'value' => 'US'])],
            'noncanonical category id' => [$group(['type' => 'categories', 'values' => ['08']])],
        ];
    }

    public function testFileTokensAreOpaqueAndFilesDefaultToPrivate(): void
    {
        $fields = (new Schema())->normalize([['code' => 'upload', 'type' => 'file', 'label' => 'File']]);
        $answers = new Answers();
        self::assertSame([], $answers->snapshot($fields, [], ['upload' => '']));
        $token = str_repeat('0a', 32);
        $row = $answers->snapshot($fields, [], ['upload' => $token])[0];
        self::assertSame($token, $row['value']);
        foreach (['customer', 'email', 'grid', 'documents'] as $channel) {
            self::assertFalse($row[$channel]);
        }
        $this->expectException(LocalizedException::class);
        $answers->snapshot($fields, [], ['upload' => strtoupper($token)]);
    }

    public function testCannotShareFilesWithOtherChannels(): void
    {
        $this->expectException(LocalizedException::class);
        (new Schema())->normalize([['code' => 'upload', 'type' => 'file', 'label' => 'File', 'documents' => true]]);
    }
}
