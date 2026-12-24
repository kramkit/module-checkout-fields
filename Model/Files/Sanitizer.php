<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Files;

use Magento\Framework\Exception\LocalizedException;

class Sanitizer
{
    public const MAX_BYTES = 2097152;
    private const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'txt' => 'text/plain'];

    /** Accept plain UTF-8 text or freshly encoded raster images. Never persist the original image. */
    public function clean(string $name, string $bytes): array
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$extension]) || strlen($bytes) > self::MAX_BYTES || $bytes === ''
            || !preg_match('/\A[\p{L}\p{N} _()-]{1,100}\.[a-zA-Z]{3,4}\z/u', $name)
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== self::TYPES[$extension]
        ) {
            $this->reject();
        }
        if ($extension === 'txt') {
            if (!mb_check_encoding($bytes, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $bytes)) {
                $this->reject();
            }
        } else {
            $image = $this->decode($bytes, self::TYPES[$extension]);
            ob_start();
            try {
                imagesavealpha($image, true);
                $ok = $extension === 'png' ? imagepng($image, null, 6) : imagejpeg($image, null, 90);
                $bytes = (string)ob_get_contents();
            } finally {
                ob_end_clean();
            }
            if (!$ok || $bytes === '' || strlen($bytes) > self::MAX_BYTES) {
                $this->reject();
            }
        }
        return ['name' => $name, 'bytes' => $bytes];
    }

    /** Normalize decoder warnings as input errors and restore Magento's error handler on every path. */
    private function decode(string $bytes, string $mime): \GdImage
    {
        set_error_handler(function (): never {
            $this->reject();
        }, E_WARNING | E_NOTICE);
        try {
            $size = getimagesizefromstring($bytes);
            if (!$size || $size['mime'] !== $mime || $size[0] * $size[1] > 8000000
                || $size[0] > 8192 || $size[1] > 8192
            ) {
                $this->reject();
            }
            $image = imagecreatefromstring($bytes);
            if (!$image) {
                $this->reject();
            }
            return $image;
        } finally {
            restore_error_handler();
        }
    }

    private function reject(): never
    {
        throw new LocalizedException(__(
            'Choose a JPG, PNG or UTF-8 TXT file up to 2 MiB. Use a simple name and images up to 8 megapixels.'
        ));
    }
}
