<?php

namespace App\Support;

use App\Models\PriceQuote;

/** Content shared by the A4 print view and editable Word export of one quote revision. */
class QuoteDocument
{
    public const DEFAULT_LOGOS = [1 => 'template:ciat.png', 2 => 'template:aladdin.png', 3 => 'template:riello.png'];
    public const STAMP = 'template:stamp.jpeg';
    public const EMAIL = 'info@asee-eng.com';

    public string $project;
    public string $reference;
    public string $author;
    public string $phone;
    public ?string $signature;
    public string $company;
    public string $currency;
    public array $contacts;
    public array $logos = [];
    public array $rows = [];
    public array $totals = [];
    public array $notes;

    public function __construct(public PriceQuote $quote)
    {
        $this->project = $quote->tender?->localized_title ?: $quote->customer?->localized_name ?: $quote->number;
        $this->reference = $quote->tender?->number ?: $quote->number;
        $this->author = trim((string) $quote->creator?->localized_name);
        $this->phone = trim((string) $quote->creator?->phone);
        $this->signature = $quote->creator?->signature_path;
        $this->company = __('quotations.supplier_name');
        $this->currency = (string) $quote->currency?->code;
        $this->contacts = $this->contactLines();
        $this->logos = $this->headerLogos();

        foreach ($quote->items as $item) {
            $unit = $quote->convertedUnitPrice($item);
            $this->rows[] = [
                'lines' => $item->descriptionLines(),
                'notes' => $item->notes ?? [],
                'original' => $item->item_currency_id && $item->item_currency_id != $quote->currency_id
                    ? __('quotations.original_price').' '.self::money($item->unit_price).' '.$item->itemCurrency?->code : null,
                'price' => self::money($unit),
                'quantity' => self::decimal($item->quantity),
                'total' => self::money($unit * $item->quantity),
            ];
        }

        if ($quote->discount_amount > 0) {
            $percent = $quote->discount_type === 'percent' ? ' ('.self::decimal($quote->discount_value).'%)' : '';
            $this->totals[] = [__('tenders.quote_subtotal'), self::money($quote->subtotal)];
            $this->totals[] = [__('tenders.quote_discount').$percent, '− '.self::money($quote->discount_amount)];
        }
        $this->totals[] = [__('quotations.total_price'), self::money($quote->total)];
        $this->notes = $quote->very_important_notes;
        if ($quote->installments->isNotEmpty()) {
            $allocated = 0;
            $payments = [];
            foreach ($quote->installments as $payment) {
                $amount = $payment === $quote->installments->last()
                    ? round($quote->total - $allocated, 3) : round($quote->total * $payment->percentage / 100, 3);
                $allocated += $amount;
                $payments[] = trim(self::decimal($payment->percentage).'% '.$payment->description)
                    .' ('.self::money($amount).' '.$this->currency.')';
            }
            $this->notes[] = __('quotations.payment_terms').': '.implode(app()->isLocale('ar') ? '، ' : ', ', $payments);
        }
        foreach (preg_split('/\R/u', (string) $quote->notes) as $line) {
            if (filled($line)) {
                $this->notes[] = trim($line);
            }
        }
    }

    public static function imageUrl(string $path): string
    {
        if ($path === self::STAMP || in_array($path, self::DEFAULT_LOGOS, true)) {
            $mime = $path === self::STAMP ? 'image/jpeg' : 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode(self::imageContents($path));
        }

        return FileStorage::url($path);
    }

    public static function imageContents(string $path): string
    {
        if ($path === self::STAMP || in_array($path, self::DEFAULT_LOGOS, true)) {
            return file_get_contents(resource_path('quotations/'.substr($path, strlen('template:'))));
        }

        return FileStorage::contents($path);
    }

    /** Coordinates in points on A4, including the original transparent margins on the centre logo. */
    private function headerLogos(): array
    {
        $paths = $this->quote->logoPaths();
        $positions = [
            1 => [49.2, 47.4, 107.3, 54.1],
            2 => [159, 4.5, 253, 126.7],
            3 => [417.8, 49.7, 136.9, 47],
        ];
        $logos = [];
        foreach ($paths as $slot => $path) {
            $default = $path === self::DEFAULT_LOGOS[$slot];
            [$x, $y, $width, $height] = $positions[$slot];
            if (! $default) {
                $width = count($paths) === 3 ? 148 : 192;
                $height = 66;
                $x = [1 => 36, 2 => 223.6, 3 => 411.2][$slot];
                $y = 37;
            }
            if (count($paths) < 3) {
                $center = count($paths) === 1 ? 297.64 : (empty($logos) ? 169 : 426.28);
                $x = $center - $width / 2;
            }
            $logos[] = compact('path', 'x', 'y', 'width', 'height', 'default');
        }

        return $logos;
    }

    private function contactLines(): array
    {
        $branch = $this->quote->branch;
        $en = app()->isLocale('en');
        $city = ($en ? $branch?->city_en : $branch?->city) ?: ($en ? 'Amman' : 'عمّان');
        $country = ($en ? $branch?->country_en : $branch?->country) ?: ($en ? 'Jordan' : 'الأردن');
        $box = $branch?->po_box ?: '108';
        $postal = $branch?->postal_code ?: '11831';
        $phone = $branch?->phone ?: '+962 6 58 55 959';
        $fax = $branch?->fax ?: '+962 6 58 14 455';

        return [
            'city' => $city.($en ? '-' : ' - ').$country,
            'phone' => preg_replace('/\D/', '', $phone) === '96265855959' ? '+962 6 58 55 959' : $phone,
            'fax' => preg_replace('/\D/', '', $fax) === '96265814455' ? '+962 6 58 14 455' : $fax,
            'box' => ($en ? 'P.O.Box: ' : 'ص.ب. ').implode(' ', [$box, $city, $postal, $country]),
            'email' => self::EMAIL,
        ];
    }

    /** Match the two-decimal template while keeping a nonzero third decimal (fils). */
    private static function money(float $value): string
    {
        $rounded = round($value, 3);

        return number_format($rounded, round($rounded, 2) === $rounded ? 2 : 3);
    }

    private static function decimal(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
