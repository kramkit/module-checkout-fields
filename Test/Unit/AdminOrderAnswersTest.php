<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Test\Unit;

use KramKit\CheckoutFields\Model\Admin\CreateAnswers;
use KramKit\CheckoutFields\Model\Admin\OrderAnswers;
use KramKit\CheckoutFields\Model\Answers;
use KramKit\CheckoutFields\Model\CatalogConditions;
use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Config;
use KramKit\CheckoutFields\Model\Records;
use KramKit\CheckoutFields\Model\Schema;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;

class AdminOrderAnswersTest extends TestCase
{
    public function testEditPreservesOriginalDisclosureAndLegacyAnswers(): void
    {
        $fields = (new Schema())->normalize([
            ['code' => 'option', 'label' => 'New label', 'type' => 'checkbox', 'documents' => true],
            ['code' => 'detail', 'label' => 'Details', 'type' => 'text', 'conditions' => [
                'parent' => 'option', 'equals' => '1',
            ]],
            ['code' => 'note', 'label' => 'Note', 'type' => 'text', 'grid' => true],
            ['code' => 'attachment', 'label' => 'Attachment', 'type' => 'file'],
        ]);
        $answers = new Answers();
        $before = $answers->snapshot($fields, [], ['option' => '1', 'detail' => 'Original']);
        $before[0]['documents'] = false;
        $before[0]['label'] = 'Original label';
        $file = ['code' => 'attachment', 'label' => 'Attachment', 'type' => 'file', 'value' => str_repeat('a', 64)];
        $legacy = ['code' => 'removed', 'label' => 'Legacy answer', 'type' => 'text', 'value' => 'Historical'];
        $before[] = $file;
        $before[] = $legacy;

        $order = $this->createStub(Order::class);
        $order->method('getAllItems')->willReturn([]);
        $admin = $this->editor($fields, $answers);
        $after = $admin->replace($order, $before, ['option' => '1', 'detail' => 'Revised', 'note' => 'New']);
        self::assertSame($before[0], $after[0]);
        self::assertSame('Revised', $after[1]['display']);
        self::assertSame([$file, $legacy], array_slice($after, 2, 2));
        self::assertTrue($after[4]['grid']);

        $after = $admin->replace($order, $before, ['option' => '', 'detail' => 'Invisible']);
        self::assertSame([$file, $legacy], $after);
    }

    public function testEditRejectsMissingRequiredAnswer(): void
    {
        $fields = (new Schema())->normalize([
            ['code' => 'required_note', 'label' => 'Required note', 'type' => 'text', 'required' => true],
        ]);
        $order = $this->createStub(Order::class);
        $order->method('getAllItems')->willReturn([]);
        $admin = $this->editor($fields, new Answers());

        $this->expectException(LocalizedException::class);
        $admin->replace($order, [], ['required_note' => '']);
    }

    public function testCreateRequiresVisibleAnswersButOmitsCheckoutAttachments(): void
    {
        $fields = (new Schema())->normalize([
            ['code' => 'note', 'label' => 'Note', 'type' => 'text', 'required' => true],
            ['code' => 'attachment', 'label' => 'Attachment', 'type' => 'file', 'required' => true],
        ]);
        $config = $this->createStub(Config::class);
        $config->method('fields')->willReturn($fields);
        $checkout = $this->createStub(Checkout::class);
        $checkout->method('context')->willReturn([]);
        $records = $this->createStub(Records::class);
        $records->method('read')->willReturn(['admin' => '51:2', 'values' => ['note' => 'Placed by Admin']]);
        $quote = $this->createStub(Quote::class);
        $quote->method('getStoreId')->willReturn(2);
        $quote->method('getId')->willReturn(51, 52);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $admin = new CreateAnswers($config, $checkout, new Answers(), $records, $authorization);

        self::assertSame(['note'], array_column($admin->snapshot($quote), 'code'));
        $this->expectException(LocalizedException::class);
        $admin->snapshot($quote);
    }

    public function testCreateIgnoresDraftWhenAdminOnlyHasViewPermission(): void
    {
        $config = $this->createMock(Config::class);
        $config->expects(self::never())->method('fields');
        $checkout = $this->createMock(Checkout::class);
        $checkout->expects(self::never())->method('decode');
        $records = $this->createMock(Records::class);
        $records->expects(self::never())->method('read');
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnMap([
            ['KramKit_CheckoutFields::answers', null, true],
            ['KramKit_CheckoutFields::edit', null, false],
        ]);
        $quote = $this->createStub(Quote::class);
        $admin = new CreateAnswers($config, $checkout, new Answers(), $records, $authorization);

        $admin->capture($quote, '51:2', '{"note":"Forged answer"}');
        self::assertSame([], $admin->snapshot($quote));
    }

    private function editor(array $fields, Answers $answers): OrderAnswers
    {
        $config = $this->createStub(Config::class);
        $config->method('fields')->willReturn($fields);
        $catalog = $this->createStub(CatalogConditions::class);
        $catalog->method('context')->willReturn([]);

        return new OrderAnswers($config, $catalog, $answers);
    }
}
