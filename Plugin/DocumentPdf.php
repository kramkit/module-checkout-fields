<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Plugin;

use KramKit\CheckoutFields\Model\Document\AppendAnswers;
use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Pdf\AbstractPdf;

class DocumentPdf
{
    public function __construct(
        private readonly Records $records,
        private readonly AppendAnswers $append,
        private readonly State $state,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function aroundGetPdf(AbstractPdf $subject, callable $proceed, $documents = []): \Zend_Pdf
    {
        if (!$this->canPrintAnswers()) {
            return $proceed($documents);
        }
        $work = [];
        $hasAnswers = false;
        foreach ($documents as $document) {
            $order = $document->getOrder();
            $answers = $order instanceof Order ? $this->records->rows($order, 'documents') : [];
            $work[] = [$document, $answers];
            $hasAnswers = $hasAnswers || (bool)$answers;
        }
        if (!$hasAnswers) {
            return $proceed($documents instanceof \Iterator ? array_column($work, 0) : $documents);
        }

        // Keep each answer section with the corresponding document in native bulk exports.
        $pdf = null;
        $pages = [];
        foreach ($work as [$document, $answers]) {
            $printed = $proceed([$document]);
            $this->append->print($subject, $printed, $answers);
            $pdf ??= $printed;
            $pages[] = $printed->pages;
        }
        $pdf->pages = array_merge(...$pages);

        return $pdf;
    }

    private function canPrintAnswers(): bool
    {
        try {
            $area = $this->state->getAreaCode();
        } catch (LocalizedException) {
            return true;
        }

        return $area !== Area::AREA_ADMINHTML || $this->authorization->isAllowed('KramKit_CheckoutFields::answers');
    }
}
