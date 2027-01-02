<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Test\Unit;

use KramKit\CheckoutFields\Controller\File\Upload;
use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Files\Vault;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

final class UploadTest extends TestCase
{
    public function testIncompleteUploadIsRejectedBeforeBuildingCheckoutForm(): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturn('proof');
        $request->method('getFiles')->willReturn(['error' => UPLOAD_ERR_OK]);
        $keys = $this->createStub(Validator::class);
        $keys->method('validate')->willReturn(true);
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(10);
        $quote->method('getIsActive')->willReturn(true);
        $quote->method('getItemsCount')->willReturn(1);
        $session = $this->createStub(Session::class);
        $session->method('getQuote')->willReturn($quote);
        $checkout = $this->createMock(Checkout::class);
        $checkout->expects(self::never())->method('form');
        $vault = $this->createMock(Vault::class);
        $vault->expects(self::never())->method('store');

        $result = $this->createMock(Json::class);
        $result->expects(self::once())->method('setHeader')->with('Cache-Control', 'private, no-store', true)
            ->willReturnSelf();
        $result->expects(self::once())->method('setHttpResponseCode')->with(400)->willReturnSelf();
        $result->expects(self::once())->method('setData')->with([
            'success' => false,
            'message' => 'Check the file and cart. The upload limit is 2 MiB.',
        ])->willReturnSelf();
        $factory = $this->createStub(JsonFactory::class);
        $factory->method('create')->willReturn($result);

        self::assertSame($result, (new Upload($request, $keys, $factory, $session, $checkout, $vault))->execute());
    }
}
