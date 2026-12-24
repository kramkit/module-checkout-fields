<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Test\Unit;

use KramKit\CheckoutFields\Model\Document\AppendAnswers;
use KramKit\CheckoutFields\Model\Records;
use KramKit\CheckoutFields\Plugin\DocumentPdf;
use KramKit\CheckoutFields\Plugin\Email;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Sales\Block\Order\Email\Shipment\Items;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Pdf\Invoice as InvoicePrinter;
use PHPUnit\Framework\TestCase;

class DocumentAnswersTest extends TestCase
{
    public function testBulkPdfKeepsOptedInAnswersWithTheCorrectDocument(): void
    {
        $firstOrder = $this->createStub(Order::class);
        $secondOrder = $this->createStub(Order::class);
        $first = $this->createStub(Invoice::class);
        $first->method('getOrder')->willReturn($firstOrder);
        $second = $this->createStub(Invoice::class);
        $second->method('getOrder')->willReturn($secondOrder);
        $printer = $this->createStub(InvoicePrinter::class);
        $answers = [['label' => 'Reference', 'display' => '123']];
        $records = $this->createStub(Records::class);
        $records->method('rows')->willReturnMap([
            [$firstOrder, 'documents', []],
            [$secondOrder, 'documents', $answers],
        ]);
        $append = $this->createMock(AppendAnswers::class);
        $append->expects(self::exactly(2))->method('print')->willReturnCallback(
            static function (InvoicePrinter $printer, \Zend_Pdf $pdf, array $rows) use ($answers): void {
                if ($rows) {
                    self::assertSame($answers, $rows);
                    $pdf->pages[] = $pdf->newPage(\Zend_Pdf_Page::SIZE_A4);
                }
            }
        );
        $state = $this->createStub(State::class);
        $state->method('getAreaCode')->willReturn(Area::AREA_ADMINHTML);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnMap([['KramKit_CheckoutFields::answers', null, true]]);
        $plugin = new DocumentPdf($records, $append, $state, $authorization);
        $calls = [];
        $pdf = $plugin->aroundGetPdf($printer, static function (array $documents) use (&$calls): \Zend_Pdf {
            $calls[] = $documents;
            $pdf = new \Zend_Pdf();
            $pdf->pages[] = $pdf->newPage(\Zend_Pdf_Page::SIZE_A4);

            return $pdf;
        }, [$first, $second]);

        self::assertSame([[$first], [$second]], $calls);
        self::assertCount(3, $pdf->pages);
        self::assertStringStartsWith('%PDF-', $pdf->render());
    }

    public function testOldOrderConfirmationIsNotSharedWithShipmentEmails(): void
    {
        $order = $this->createStub(Order::class);
        $items = $this->createStub(Items::class);
        $items->method('getOrder')->willReturn($order);
        $records = $this->createStub(Records::class);
        $records->method('rows')->willReturn([['label' => 'Greeting', 'display' => 'Legacy greeting']]);
        $email = new Email($records, new Escaper());
        self::assertSame('<p>Items</p>', $email->afterToHtml($items, '<p>Items</p>'));
        $confirmation = $this->createStub(\Magento\Sales\Block\Order\Email\Items::class);
        $confirmation->method('getOrder')->willReturn($order);
        self::assertStringContainsString('Legacy greeting', $email->afterToHtml($confirmation, '<p>Items</p>'));
    }

    public function testShipmentEmailUsesOptedInAnswersAndEscapesMarkup(): void
    {
        $order = $this->createStub(Order::class);
        $items = $this->createStub(Items::class);
        $items->method('getOrder')->willReturn($order);
        $records = $this->createMock(Records::class);
        $records->expects(self::once())->method('rows')->with($order, 'email')->willReturn([
            ['documents' => false, 'label' => 'Reference & delivery', 'display' => "Gift & card\nSecond line"],
        ]);
        $html = (new Email($records, new Escaper()))->afterToHtml($items, '<p>Items</p>');

        self::assertStringContainsString('Reference &amp; delivery', $html);
        self::assertStringContainsString('Gift &amp; card<br', $html);
    }
}
