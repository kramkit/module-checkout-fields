<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Document;

use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\Stdlib\StringUtils;
use Magento\Sales\Model\Order\Pdf\AbstractPdf;

class AppendAnswers
{
    public function __construct(private readonly StringUtils $strings)
    {
    }

    public function print(AbstractPdf $printer, \Zend_Pdf $pdf, array $answers): void
    {
        if (!$answers || !$pdf->pages) {
            return;
        }
        $page = end($pdf->pages);
        $page->setFillColor(new \Zend_Pdf_Color_GrayScale(0));
        $printer->y -= 20;
        $blocks = [$this->line((string)__('Additional order details'), 35, 'bold')];

        foreach ($answers as $row) {
            foreach ($this->wrap($row['label']) as $line) {
                $blocks[] = $this->line($line, 35, 'bold');
            }
            foreach ($this->wrap(Records::display($row)) as $line) {
                $blocks[] = $this->line($line, 46, 'regular');
            }
        }
        $printer->drawLineBlocks($page, $blocks);
    }

    private function wrap(string $text): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', str_replace("\t", ' ', $text)) as $paragraph) {
            $parts = $this->strings->split($paragraph, 50, true, true);
            array_push($lines, ...($parts ?: ['']));
        }
        return $lines;
    }

    private function line(string $text, int $feed, string $font): array
    {
        return ['lines' => [[['text' => $text, 'feed' => $feed, 'font' => $font]]], 'height' => 13];
    }
}
