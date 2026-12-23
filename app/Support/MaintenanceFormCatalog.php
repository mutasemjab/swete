<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MaintenanceFormCatalog
{
    public const CONFIG_KEYS = ['unit_phase', 'compressor_count', 'circuit_count', 'supply_fan_count', 'extract_fan_count', 'return_fan_count'];
    private static ?array $catalog = null;

    public static function ready(): bool
    {
        return Schema::hasColumn('maintenance_report_templates', 'form_rows');
    }

    public static function all(): array
    {
        return self::$catalog ??= json_decode(file_get_contents(resource_path('maintenance/reference/report-forms.json')), true, 512, JSON_THROW_ON_ERROR)['types'];
    }

    public static function defaults(string $type): array
    {
        return array_map(fn ($row) => array_intersect_key($row, array_flip(['key', 'label_en', 'label_ar', 'hidden', 'custom'])), self::all()[$type]['rows']);
    }

    /** Preserve canonical omitted rows at their default positions. The editor always saves a complete form. */
    public static function normalize(string $type, array $rows, ?array $materials): array
    {
        if (! isset(self::all()[$type])) self::invalid('machine_type', 'نوع نموذج الجهاز غير معرّف.');
        $standard = array_column(self::all()[$type]['rows'], null, 'key');
        $seen = [];
        $result = [];
        foreach ($rows as $index => $row) {
            $key = $row['key'] ?? '';
            if (isset($seen[$key])) self::invalid('rows.'.$index.'.key', 'مفتاح البند مكرر.');
            $custom = (bool) ($row['custom'] ?? false);
            if ($custom) {
                if (! preg_match('/^custom_[a-z0-9]{8}$/D', $key)) self::invalid('rows.'.$index.'.key', 'مفتاح البند المخصص يجب أن يكون custom_ ثم 8 أحرف إنجليزية صغيرة أو أرقام.');
                if (str_contains(($row['label_en'] ?? '').($row['label_ar'] ?? ''), '#')) self::invalid('rows.'.$index, 'البند المخصص نص حر ولا يتكرر؛ لا تستخدم #.');
            } elseif (! isset($standard[$key])) {
                self::invalid('rows.'.$index.'.key', 'هذا المفتاح غير موجود في حقول هذا النوع من الأجهزة.');
            }
            if (in_array($key, self::CONFIG_KEYS, true) && ! empty($row['hidden'])) self::invalid('rows.'.$index.'.hidden', 'لا يمكن إخفاء إعدادات الفاز أو عدد الضواغط أو الدوائر أو المراوح.');
            if (str_contains($key, '#') && (! str_contains($row['label_en'] ?? '', '#') || ! str_contains($row['label_ar'] ?? '', '#'))) {
                self::invalid('rows.'.$index, 'احتفظ بعلامة # في الاسمين لإظهار رقم الضاغط أو الدائرة أو المروحة.');
            }
            $seen[$key] = true;
            $result[] = ['key' => $key, 'label_en' => trim($row['label_en']), 'label_ar' => trim($row['label_ar']),
                'hidden' => (bool) ($row['hidden'] ?? false), 'custom' => $custom];
        }
        foreach (self::defaults($type) as $index => $row) {
            if (! isset($seen[$row['key']])) array_splice($result, min($index, count($result)), 0, [$row]);
        }
        return ['rows' => $result, 'materials' => $materials ? array_values($materials) : null];
    }

    /** Default concrete fields for the existing office/legacy report creation paths. */
    public static function initialFields(string $type, array $rows, ?array $materials): array
    {
        return self::fieldsForValues($type, $rows, $materials, []);
    }

    public static function fieldsForValues(string $type, array $rows, ?array $materials, array $answers): array
    {
        if ($type === 'vrf' && in_array('low_pressure', array_column($rows, 'key'), true)
            && ! in_array('suction_temp', array_column($rows, 'key'), true)) {
            $rows[] = collect(self::defaults($type))->firstWhere('key', 'suction_temp');
        }
        $phase = str_contains($answers['unit_phase'] ?? '', '1Ph') ? '1Ph'
            : (str_contains($answers['unit_phase'] ?? '', '3Ph') ? '3Ph' : (in_array($type, ['split', 'fcu'], true) ? '1Ph' : '3Ph'));
        $values = $answers + ['unit_phase' => $phase === '1Ph' ? 'Single Phase (1Ph)' : 'Three Phase (3Ph)',
            'compressor_count' => '1', 'circuit_count' => '1', 'supply_fan_count' => '1', 'extract_fan_count' => '0', 'return_fan_count' => '0'];
        $definitions = array_column(self::all()[$type]['rows'], null, 'key');
        $fields = [];
        $append = function ($row, $number = null) use (&$fields, $definitions, $phase, $values) {
            if ($row['hidden']) return;
            $definition = $row['custom'] ? ['input_type' => 'text', 'section' => 'checklist', 'options' => []] : $definitions[$row['key']];
            if (isset($definition['only_on']) && $definition['only_on'] !== $phase) return;
            $replace = fn ($text) => $number === null ? $text : str_replace('#', (string) $number, $text);
            $key = $replace($row['key']);
            $fields[] = ['field_key' => $key, 'question' => $replace($row['label_ar']),
                'question_en' => $replace($row['label_en']),
                'type' => in_array($definition['input_type'], ['dropdown', 'count'], true) ? 'choice'
                    : (in_array($definition['input_type'], ['number', 'temperature', 'pressure'], true) ? 'number' : 'text'),
                'options' => $definition['options'] ?: null, 'section' => $replace($definition['section']),
                'default_answer' => $values[$key] ?? null];
        };
        $group = function ($key) { preg_match('/^(compressor|circuit|supply_fan|extract_fan|return_fan)_#_/', $key, $matches); return $matches[1] ?? null; };
        for ($index = 0; $index < count($rows);) {
            $kind = $group($rows[$index]['key']);
            if (! $kind) { $append($rows[$index++]); continue; }
            $repeated = [];
            while ($index < count($rows) && $group($rows[$index]['key']) === $kind) $repeated[] = $rows[$index++];
            $maximum = $kind === 'circuit' ? 3 : 5;
            $minimum = in_array($kind, ['compressor', 'circuit'], true) ? 1 : 0;
            $count = min($maximum, max($minimum, (int) $values[$kind.'_count']));
            for ($number = 1; $number <= $count; $number++) foreach ($repeated as $row) $append($row, $number);
        }
        foreach ($materials ?? [] as $index => $material) {
            foreach (['description' => ['وصف المادة', 'Material description'], 'quantity' => ['الكمية', 'Quantity'], 'unit' => ['الوحدة', 'Unit']] as $part => [$ar, $en]) {
                $key = 'material_default_'.$index.'_'.$part;
                $fields[] = ['field_key' => $key, 'question' => $ar, 'question_en' => $en,
                    'type' => $part === 'quantity' ? 'number' : 'text', 'options' => null, 'section' => 'materials', 'default_answer' => $answers[$key] ?? $material[$part] ?? null];
            }
        }
        return $fields;
    }

    private static function invalid(string $key, string $message): void
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
