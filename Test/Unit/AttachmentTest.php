<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Test\Unit;

use KramKit\CheckoutFields\Model\Files\Sanitizer;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttachmentTest extends TestCase
{
    public function testTextPreservesUnicodeAndLineBreaks(): void
    {
        $text = "Café\n東京\n";
        $file = (new Sanitizer())->clean('Guest note.txt', $text);
        self::assertSame($text, $file['bytes']);
    }

    public function testImagesAreDecodedAndReencoded(): void
    {
        foreach (['jpg', 'png'] as $type) {
            $image = imagecreatetruecolor(10, 6);
            ob_start();
            $type === 'png' ? imagepng($image) : imagejpeg($image);
            $input = ob_get_clean() . 'Discard trailing content';
            $file = (new Sanitizer())->clean('Design.' . $type, $input);
            self::assertStringNotContainsString('Discard trailing content', $file['bytes']);
            self::assertSame([10, 6], array_slice(getimagesizefromstring($file['bytes']), 0, 2));
        }
    }

    #[DataProvider('rejected')]
    public function testRejected(string $name, string $content): void
    {
        $this->expectException(LocalizedException::class);
        (new Sanitizer())->clean($name, $content);
    }

    public static function rejected(): array
    {
        return [
            ['photo.jpg', 'Plain text'], ['empty.txt', ''], ['notes.txt', "bad\0input"],
            ['../file.txt', 'Text'], ['script.php.txt', 'Text'], ["note\r\n.txt", 'Text'],
            ['large.txt', str_repeat('x', Sanitizer::MAX_BYTES + 1)], ['image.svg', '<svg/>'],
        ];
    }
}
