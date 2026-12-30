<?php

namespace App\Support;

use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use Throwable;

class QuoteWordDocument
{
    // Word persists lengths in twentieths of a point.
    private const INSET = 842;
    private const COLUMNS = [7230, 1107, 992, 1303];
    private bool $rtl;

    public function create(QuoteDocument $doc): string
    {
        $escaping = Settings::isOutputEscapingEnabled();
        Settings::setOutputEscapingEnabled(true);
        $path = tempnam(sys_get_temp_dir(), 'pq-');
        try {
            $this->rtl = app()->isLocale('ar');
            $document = new PhpWord;
            $document->setDefaultFontName('Arial');
            $document->setDefaultFontSize(10);
            $document->setDefaultParagraphStyle(['spaceBefore' => 0, 'spaceAfter' => 0]);
            $document->getDocInfo()->setTitle(__('quotations.quotation').' '.$doc->quote->number);
            $section = $document->addSection([
                'paperSize' => 'A4', 'marginTop' => 2280, 'marginBottom' => 720,
                'marginLeft' => 598, 'marginRight' => 598, 'headerHeight' => 708,
                'borderSize' => 4, 'borderColor' => '000000',
            ]);
            $this->letterhead($section, $doc);
            $this->cover($section, $doc);
            $section->addPageBreak();
            $this->proposal($section, $doc);
            $this->items($section, $doc);
            $this->closing($section, $doc);
            IOFactory::createWriter($document, 'Word2007')->save($path);

            return $path;
        } catch (Throwable $e) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $e;
        } finally {
            Settings::setOutputEscapingEnabled($escaping);
        }
    }

    private function letterhead(Section $section, QuoteDocument $doc): void
    {
        $header = $section->addHeader()->addTextRun();
        foreach ($doc->logos as $logo) {
            try {
                $bytes = QuoteDocument::imageContents($logo['path']);
                $size = @getimagesizefromstring($bytes);
                if (! $size) {
                    continue;
                }
                if ($size[2] === IMAGETYPE_WEBP) {
                    $bytes = $this->webpToPng($bytes);
                }
                $scale = min($logo['width'] / $size[0], $logo['height'] / $size[1]);
                $width = $logo['default'] ? $logo['width'] : $size[0] * $scale;
                $height = $logo['default'] ? $logo['height'] : $size[1] * $scale;
                $header->addImage($bytes, [
                    'width' => $width, 'height' => $height, 'unit' => 'pt',
                    'pos' => 'absolute', 'hPos' => 'absolute', 'vPos' => 'absolute',
                    'hPosRelTo' => 'page', 'vPosRelTo' => 'page', 'wrap' => 'behind',
                    'left' => $logo['x'] + ($logo['width'] - $width) / 2,
                    'top' => $logo['y'] + ($logo['height'] - $height) / 2,
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function webpToPng(string $bytes): string
    {
        $source = imagecreatefromstring($bytes);
        imagesavealpha($source, true);
        ob_start();
        try {
            imagepng($source);

            return ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($source);
        }
    }

    private function cover(Section $section, QuoteDocument $doc): void
    {
        $title = ['name' => 'Times New Roman', 'size' => 22, 'bold' => true, 'rtl' => $this->rtl];
        $center = ['alignment' => 'center', 'bidi' => $this->rtl];
        $line = $center + ['spacingLineRule' => 'exact', 'spacing' => 540];
        $this->spacer($section, 105);
        $section->addText(__('quotations.prepared_by').':', $title, $line);
        $section->addText(__('quotations.cover_company'), $title + ['underline' => 'single'], $line);
        $this->spacer($section, 81);
        $section->addText(__('quotations.project_title').':', $title, $line);
        $section->addText($doc->project, ['underline' => 'single', 'rtl' => false] + $title, $line);

        $contact = $doc->contacts;
        $font = ['name' => 'Times New Roman', 'size' => 11];
        $this->spacer($section, max(25, 250 - 27 * intdiv(mb_strlen($doc->project), 45)));
        $section->addText($contact['city'], ['size' => 12] + $font, $center);
        $section->addText(__('quotations.tel').': '.$this->ltr($contact['phone']).'   '.__('quotations.fax').': '.$this->ltr($contact['fax']), $font, $center);
        $section->addText($contact['box'], $font, $center);
        $email = $section->addTextRun($center);
        $email->addText(__('quotations.email').': ', $font);
        $email->addLink('mailto:'.$contact['email'], $contact['email'], $font + ['color' => '0563C1', 'underline' => 'single']);
    }

    private function proposal(Section $section, QuoteDocument $doc): void
    {
        $paragraph = $this->paragraph();
        $reference = ['alignment' => 'end'] + $paragraph;
        foreach (['doc_date' => $doc->quote->date->format('d/m/Y'), 'doc_reference' => $doc->reference] as $key => $value) {
            $run = $section->addTextRun($reference);
            $run->addText(__('quotations.'.$key).($this->rtl ? ': ' : ':- '), ['size' => 12, 'rtl' => $this->rtl]);
            $run->addText($this->ltr($value), ['size' => 12]);
        }
        $subject = $section->addTextRun($paragraph + ['spaceBefore' => 180]);
        $subject->addText(__('quotations.subject_project').': ', ['size' => 12, 'bold' => true, 'rtl' => $this->rtl]);
        $subject->addText($doc->project, ['size' => 12, 'bold' => true]);
        $section->addText(__('quotations.proposal', ['company' => $doc->company]), ['size' => 10], $paragraph + ['spaceBefore' => 280]);
        $this->spacer($section, 31);
    }

    private function items(Section $section, QuoteDocument $doc): void
    {
        $table = $section->addTable([
            'alignment' => 'center', 'layout' => 'fixed', 'bidiVisual' => $this->rtl,
            'borderSize' => 6, 'borderColor' => '000000', 'cellMarginLeft' => 52, 'cellMarginRight' => 52,
        ]);
        $font = ['name' => $this->rtl ? 'Arial' : 'Calibri', 'size' => 11];
        $center = ['alignment' => 'center', 'bidi' => $this->rtl];
        $currency = '('.$doc->currency.')';
        $headings = [
            [__('quotations.unit_reference')],
            $this->rtl ? [__('quotations.unit_price'), $currency] : [...explode(' ', __('quotations.unit_price')), $currency],
            [__('quotations.quantity')], [__('quotations.total_price'), $currency],
        ];
        $table->addRow(820, ['tblHeader' => true, 'cantSplit' => true]);
        foreach ($headings as $i => $lines) {
            $cell = $table->addCell(self::COLUMNS[$i], ['bgColor' => 'D9DADA', 'valign' => 'center']);
            foreach ($lines as $title) {
                $cell->addText($title, $font + ['bold' => true], $center + ['keepNext' => true]);
            }
        }
        foreach ($doc->rows as $row) {
            $table->addRow(740, ['cantSplit' => true]);
            $cell = $table->addCell(self::COLUMNS[0], ['valign' => 'center']);
            foreach ($row['lines'] as $line) {
                $cell->addText($line, ['size' => 10, 'bold' => true] + $font, $center);
            }
            if ($row['notes']) {
                $cell->addText(__('quotations.with_following_options').':', ['size' => 9, 'bold' => true] + $font, $center);
                foreach ($row['notes'] as $note) {
                    $cell->addText($note, ['size' => 9, 'bold' => true] + $font, $center);
                }
            }
            if ($row['original']) {
                $cell->addText($row['original'], ['size' => 9] + $font, $center);
            }
            foreach (['price', 'quantity', 'total'] as $i => $key) {
                $table->addCell(self::COLUMNS[$i + 1], ['valign' => 'center'])
                    ->addText($row[$key], $font, ['alignment' => 'center']);
            }
        }
        foreach ($doc->totals as $i => [$label, $value]) {
            $last = $i === array_key_last($doc->totals);
            $table->addRow(450, ['cantSplit' => true]);
            $table->addCell(array_sum(self::COLUMNS) - self::COLUMNS[3], ['gridSpan' => 3, 'valign' => 'center'])
                ->addText($label, ['bold' => true, 'size' => $last ? 14 : 11] + $font, $center + ['keepNext' => ! $last]);
            $table->addCell(self::COLUMNS[3], ['valign' => 'center'])
                ->addText($value, $font + ['bold' => true], ['alignment' => 'center', 'keepNext' => ! $last]);
        }
    }

    private function closing(Section $section, QuoteDocument $doc): void
    {
        $notes = ['size' => 9, 'bold' => true];
        $section->addText(__('quotations.important_notes').':', $notes + ['underline' => 'single', 'rtl' => $this->rtl],
            $this->paragraph() + ['spaceBefore' => 540, 'spaceAfter' => 140, 'keepNext' => true]);
        foreach ($doc->notes as $note) {
            $line = $section->addTextRun($this->paragraph() + ['spaceAfter' => 45, 'keepLines' => true]);
            $line->addText('•     ', $notes + ['rtl' => $this->rtl]);
            $line->addText($note, $notes);
        }

        $closing = ['keepNext' => true, 'spaceAfter' => 160];
        $section->addText(__('quotations.regards'), ['size' => 10], $this->paragraph() + $closing + ['spaceBefore' => 400]);
        if ($doc->signature) {
            $section->addTextRun($this->paragraph() + ['spaceAfter' => 80])
                ->addImage(QuoteDocument::imageContents($doc->signature), ['height' => 34, 'unit' => 'pt']);
        }
        if ($doc->author !== '') {
            $section->addText($doc->author, ['size' => 12], $this->paragraph() + $closing);
        }
        $section->addText(mb_strtoupper($doc->company), ['size' => 12], $this->paragraph() + $closing);
        if ($doc->phone !== '') {
            $section->addText($this->ltr($doc->phone), ['size' => 12], $this->paragraph(37) + $closing);
        }
        $section->addTextRun($this->paragraph(102) + ['spaceBefore' => 200])
            ->addImage(QuoteDocument::imageContents(QuoteDocument::STAMP), ['width' => 130, 'height' => 51, 'unit' => 'pt']);
    }

    private function paragraph(int $indent = 0): array
    {
        return ['bidi' => $this->rtl, 'alignment' => 'start',
            'indentation' => ['left' => self::INSET + $indent * 20, 'right' => self::INSET]];
    }

    private function spacer(Section $section, int $points): void
    {
        $section->addText('', ['size' => 1], ['spacingLineRule' => 'exact', 'spacing' => $points * 20]);
    }

    private function ltr(string $text): string
    {
        return $this->rtl ? "\u{200E}".$text."\u{200E}" : $text;
    }
}
