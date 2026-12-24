<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Test\Unit;

use KramKit\CheckoutFields\Model\Answers;
use KramKit\CheckoutFields\Model\Schema;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AnswersTest extends TestCase
{
    private function fields(): array
    {
        return (new Schema())->normalize([
            ['code' => 'choice','label' => 'Choice','type' => 'select','position' => 'shipping','options' => [['value' => 'a','label' => 'First'],['value' => 'b','label' => 'Second']]],
            ['code' => 'detail','label' => 'Detail','type' => 'text','required' => true,'conditions' => ['parent' => 'choice','equals' => 'a','countries' => ['US'],'payment' => ['card']]],
            ['code' => 'flag','label' => 'Flag','type' => 'checkbox','customer' => true],
            ['code' => 'tags','label' => 'Tags','type' => 'multiselect','options' => [['value' => 'x','label' => 'Café'],['value' => 'y','label' => '配送']]],
            ['code' => 'disabled','label' => 'Disabled','type' => 'text','enabled' => false],
        ]);
    }

    public function testStaticEligibilityRetainsDynamicFieldsAndMovesVirtual(): void
    {
        $fields = (new Answers())->eligible($this->fields(), ['virtual' => true]);
        self::assertSame(['choice','detail','flag','tags'], array_column($fields, 'code'));
        self::assertSame('payment', $fields[0]['position']);
    }

    public function testSnapshotEnforcesVisibilityAndProducesLabels(): void
    {
        $answers = new Answers();
        $values = ['choice' => 'a','detail' => 'Hello 世界','flag' => '1','tags' => ['x','y'],'disabled' => 'ignored'];
        $snapshot = $answers->snapshot($this->fields(), ['country' => 'US','payment' => 'card'], $values);
        self::assertSame(['choice','detail','flag','tags'], array_column($snapshot, 'code'));
        self::assertSame('First', $snapshot[0]['display']);
        self::assertSame(['Café','配送'], $snapshot[3]['display']);
        self::assertTrue($snapshot[2]['customer']);
        self::assertSame(['choice','flag','tags'], array_column($answers->snapshot($this->fields(), ['country' => 'CA'], $values), 'code'));
    }

    public function testRequiredOnlyRelaxedForNonStrict(): void
    {
        $answers = new Answers();
        self::assertCount(1, $answers->snapshot($this->fields(), ['country' => 'US','payment' => 'card'], ['choice' => 'a'], false));
        $this->expectException(LocalizedException::class);
        $answers->snapshot($this->fields(), ['country' => 'US','payment' => 'card'], ['choice' => 'a']);
    }

    public function testStaticConditionsAndParentAvailability(): void
    {
        $fields = (new Schema())->normalize([
            ['code' => 'parent','label' => 'Parent','type' => 'checkbox','conditions' => ['groups' => ['2'],'skus' => ['sku-1'],'minSubtotal' => '10.50','cart' => 'physical']],
            ['code' => 'child','label' => 'Child','type' => 'text','conditions' => ['parent' => 'parent','equals' => '1']],
        ]);
        $answers = new Answers();
        self::assertSame([], $answers->eligible($fields, ['group' => '1','skus' => ['sku-1'],'subtotal' => 20]));
        self::assertSame([], $answers->eligible($fields, ['group' => '2','skus' => ['sku-1'],'subtotal' => 10]));
        $context = ['group' => '2','skus' => ['sku-1'],'subtotal' => 10.5];
        self::assertCount(2, $answers->eligible($fields, $context));
        self::assertSame(['parent'], array_column($answers->visible($fields, $context, ['parent' => '0','child' => 'ignored']), 'code'));
        self::assertSame(['parent','child'], array_column($answers->visible($fields, $context, ['parent' => '1']), 'code'));
    }

    public function testTelephoneRequiresADigit(): void
    {
        $fields = (new Schema())->normalize([['code' => 'phone', 'label' => 'Phone', 'type' => 'tel']]);
        $this->expectException(LocalizedException::class);
        (new Answers())->snapshot($fields, [], ['phone' => '+ ( )']);
    }

    public function testInvalidHiddenParentCannotActivateChild(): void
    {
        $values = ['choice' => 'b','detail' => '<invalid>'];
        self::assertSame(['choice'], array_column((new Answers())->snapshot($this->fields(), ['country' => 'US','payment' => 'card'], $values), 'code'));
    }

    #[DataProvider('invalidValues')]
    public function testRejectsInvalidSubmittedValues(array $values): void
    {
        $this->expectException(LocalizedException::class);
        (new Answers())->snapshot($this->fields(), ['country' => 'US','payment' => 'card'], $values, false);
    }

    public static function invalidValues(): array
    {
        return [
            'unknown code' => [['unknown' => 'x']],
            'invalid choice' => [['choice' => 'bad']],
            'markup' => [['choice' => 'a','detail' => '<script>']],
            'array instead of string' => [['flag' => ['1']]],
            'duplicate selections' => [['tags' => ['x','x']]],
        ];
    }
}
