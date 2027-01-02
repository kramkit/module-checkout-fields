<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Test\Unit;

use KramKit\CheckoutFields\Model\Files\Sanitizer;
use KramKit\CheckoutFields\Model\Files\Vault;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AttachmentLookupTest extends TestCase
{
    #[DataProvider('lookupModes')]
    public function testAttachmentsUseOneScopedLookupAndRemainBoundToTheirFields(bool $strict): void
    {
        $token = str_repeat('ab', 32);
        $expiredToken = str_repeat('cd', 32);
        $hash = hash('sha256', $token);
        $expiredHash = hash('sha256', $expiredToken);
        $row = ['type' => 'file', 'value' => $token, 'display' => ''];
        $valid = $row + ['code' => 'proof', 'label' => 'Proof'];
        $wrongField = $row + ['code' => 'design', 'label' => 'Design'];
        $expired = ['value' => $expiredToken] + $row + ['code' => 'extra', 'label' => 'Extra'];
        $note = ['type' => 'text', 'value' => 'Note'];

        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(10);
        $quote->method('getStoreId')->willReturn(2);
        $quote->method('__call')->willReturn(4);
        $cipher = $this->createMock(EncryptorInterface::class);
        $cipher->expects(self::once())->method('decrypt')->with('encrypted filename')->willReturn('Proof.txt');

        $scope = [];
        $select = $this->createMock(Select::class);
        $select->expects(self::once())->method('from')->with(
            'kramkit_field_file',
            ['token_hash', 'field_code', 'filename']
        )->willReturnSelf();
        $select->method('where')->willReturnCallback(
            static function (string $condition, mixed $value = null) use (&$scope, $select): Select {
                $scope[$condition] = $value;
                return $select;
            }
        );
        $db = $this->createMock(AdapterInterface::class);
        $db->method('select')->willReturn($select);
        $db->expects(self::once())->method('fetchAll')->with($select)->willReturnCallback(
            static function () use (&$scope, $hash, $expiredHash): array {
                self::assertSame([$hash, $expiredHash], $scope['token_hash IN (?)']);
                self::assertSame(10, $scope['quote_id = ?']);
                self::assertSame(4, $scope['customer_id = ?']);
                self::assertSame(2, $scope['store_id = ?']);
                self::assertArrayHasKey('order_id IS NULL', $scope);
                self::assertNotEmpty($scope['created_at >= ?']);
                return [['token_hash' => $hash, 'field_code' => 'proof', 'filename' => 'encrypted filename']];
            }
        );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::once())->method('getConnection')->with('sales')->willReturn($db);
        $resource->method('getTableName')->willReturnArgument(0);

        $vault = new Vault($resource, $cipher, new Sanitizer());
        if ($strict) {
            $this->expectException(LocalizedException::class);
            $this->expectExceptionMessage('Upload the file for Design again.');
        }
        $resolved = $vault->resolve($quote, [$valid, $wrongField, $note, $expired], $strict);
        self::assertSame([array_replace($valid, ['display' => 'Proof.txt']), $note], $resolved);
    }

    public static function lookupModes(): array
    {
        return ['display filters unavailable files' => [false], 'submission requires available files' => [true]];
    }
}
