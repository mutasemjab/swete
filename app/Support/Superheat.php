<?php

namespace App\Support;

use App\Models\EquipmentUnit;
use App\Models\MaintenanceReport;

class Superheat
{
    public const ATMOSPHERE_BAR = 1.01325;
    private const TO_BAR = ['bar' => 1.0, 'psi' => 0.06894757293168, 'kpa' => 0.01, 'mpa' => 10.0];

    public static function reference(): array
    {
        static $data;
        return $data ??= json_decode(file_get_contents(resource_path('maintenance/reference/refrigerant-pt.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function availableRefrigerants(): array
    {
        return array_keys(self::reference()['fluids']);
    }

    public static function normalizeRefrigerant(string $value): string
    {
        $key = strtoupper(preg_replace('/[\s-]+/', '', $value));
        foreach (self::availableRefrigerants() as $name) {
            if (strtoupper(str_replace('-', '', $name)) === $key) {
                return $name;
            }
        }
        return trim($value);
    }

    public static function convertToBar(float $pressure, string $unit): float
    {
        $factor = self::TO_BAR[strtolower($unit)] ?? null;
        if ($factor === null) {
            throw new \InvalidArgumentException("Unknown pressure unit: {$unit}");
        }
        return $pressure * $factor;
    }

    public static function saturationTemp(string $refrigerant, float $pressureBarAbsolute): ?float
    {
        if (! is_finite($pressureBarAbsolute) || $pressureBarAbsolute <= 0) {
            return null;
        }
        $points = self::reference()['fluids'][self::normalizeRefrigerant($refrigerant)] ?? [];
        $lower = null;
        foreach ($points as [$temperature, $pressure]) {
            if (abs($pressure - $pressureBarAbsolute) < 1e-9) {
                return (float) $temperature;
            }
            if ($pressure > $pressureBarAbsolute) {
                if ($lower === null) {
                    return null;
                }
                [$lowTemperature, $lowPressure] = $lower;
                $ratio = (log($pressureBarAbsolute) - log($lowPressure)) / (log($pressure) - log($lowPressure));
                return $lowTemperature + $ratio * ($temperature - $lowTemperature);
            }
            $lower = [$temperature, $pressure];
        }
        return null; // Never extrapolate outside the published range.
    }

    /** Equipment-specific limits are optional. There is no universal normal band. */
    public static function bandForUnit(?EquipmentUnit $unit): array
    {
        foreach ([$unit?->reading_limits['superheat'] ?? null, $unit?->model?->reading_limits['superheat'] ?? null] as $band) {
            if (is_array($band) && isset($band['low'], $band['high'])
                && is_numeric($band['low']) && is_numeric($band['high']) && $band['high'] > $band['low']) {
                return [(float) $band['low'], (float) $band['high']];
            }
        }
        return [];
    }

    public static function toCelsius(float $value, string $unit): float
    {
        return match (strtoupper($unit)) {
            'C' => $value,
            'F' => ($value - 32) * 5 / 9,
            'K' => $value - 273.15,
            default => throw new \InvalidArgumentException('Unknown temperature unit.'),
        };
    }

    public static function unavailable(string $reason): array
    {
        return ['superheat' => null, 'zone' => null, 'saturation_temp' => null,
            'reason' => $reason, 'message' => __('superheat.'.$reason)];
    }

    public static function calculate(string $refrigerant, float $suctionTempC, float $suctionPressure, string $pressureUnit, array $band = [], string $pressureReference = 'gauge', float $atmosphereBar = self::ATMOSPHERE_BAR): array
    {
        if (! is_finite($suctionTempC) || $suctionTempC < -273.15 || ! is_finite($suctionPressure)
            || ! isset(self::TO_BAR[strtolower($pressureUnit)])
            || ! in_array($pressureReference, ['gauge', 'absolute'], true)
            || ! is_finite($atmosphereBar) || $atmosphereBar <= 0) {
            return self::unavailable('invalid_readings');
        }
        $absolute = self::convertToBar($suctionPressure, $pressureUnit)
            + ($pressureReference === 'gauge' ? $atmosphereBar : 0);
        if ($absolute <= 0) {
            return self::unavailable('invalid_pressure');
        }
        $refrigerant = self::normalizeRefrigerant($refrigerant);
        if (! in_array($refrigerant, self::availableRefrigerants(), true)) {
            return self::unavailable('unsupported_refrigerant');
        }
        $saturation = self::saturationTemp($refrigerant, $absolute);
        if ($saturation === null) {
            return self::unavailable('out_of_range');
        }
        $value = $suctionTempC - $saturation;
        $zone = count($band) === 2 ? ($value < $band[0] ? 'low' : ($value > $band[1] ? 'high' : 'normal')) : null;
        return ['superheat' => round($value, 2), 'zone' => $zone, 'saturation_temp' => round($saturation, 2),
            'reason' => null, 'message' => null, 'refrigerant' => $refrigerant,
            'pressure_bar_absolute' => round($absolute, 5), 'source' => 'CoolProp '.self::reference()['version'].' · dew'];
    }

    public static function circuitsForReport(MaintenanceReport $report): array
    {
        return self::circuitsForFields($report->fields->all(), self::bandForUnit($report->equipmentUnit));
    }

    public static function circuitsForFields(array $fields, array $band = []): array
    {
        $answers = [];
        $aliases = [
            'suction pressure' => 'suction_pressure', 'ضغط السحب' => 'suction_pressure',
            'suction temperature' => 'suction_temp', 'suction line temperature' => 'suction_temp', 'suction temp' => 'suction_temp',
            'درجة حرارة السحب' => 'suction_temp', 'حرارة خط السحب' => 'suction_temp', 'حرارة السحب' => 'suction_temp',
            'refrigerant type' => 'refrigerant', 'نوع الفريون' => 'refrigerant',
            'temperature unit' => 'temp_unit', 'pressure unit' => 'pressure_unit',
        ];
        foreach ($fields as $field) {
            $key = data_get($field, 'field_key');
            if (! $key || str_starts_with($key, 'template_') || str_starts_with($key, 'custom_')) {
                $key = $aliases[mb_strtolower(trim(data_get($field, 'question_en') ?: data_get($field, 'question', '')))] ?? $key;
            }
            if ($key) {
                $answers[$key] = data_get($field, 'answer');
            }
        }
        $refrigerant = $answers['refrigerant'] ?? $answers['refrigerant_type'] ?? '';
        $tempUnit = strtoupper($answers['temp_unit'] ?? 'C');
        $pressureUnit = strtolower($answers['pressure_unit'] ?? 'bar');
        $reference = $answers['pressure_reference'] ?? 'gauge';
        $atmosphere = $answers['atmosphere_bar'] ?? self::ATMOSPHERE_BAR;
        $keys = [];
        foreach (array_keys($answers) as $key) {
            if (preg_match('/^circuit_(\d+)_(suction_pressure|suction_temp|discharge_pressure)$/', $key, $match)) {
                $keys[(int) $match[1]] = ['circuit_'.$match[1].'_suction_pressure', 'circuit_'.$match[1].'_suction_temp'];
            }
        }
        if (! $keys && (array_key_exists('suction_pressure', $answers) || array_key_exists('low_pressure', $answers))) {
            $keys[1] = [array_key_exists('suction_pressure', $answers) ? 'suction_pressure' : 'low_pressure',
                array_key_exists('suction_temp', $answers) ? 'suction_temp' : 'suction_temperature'];
        }
        ksort($keys);
        $circuits = [];
        foreach ($keys as $n => [$pressureKey, $temperatureKey]) {
            $pressure = $answers[$pressureKey] ?? null;
            $temperature = $answers[$temperatureKey] ?? null;
            if (! filled($pressure) && ! filled($temperature) && ! filled($refrigerant)) {
                continue;
            }
            if (! filled($pressure) || ! filled($temperature) || ! filled($refrigerant)) {
                $result = self::unavailable('missing_readings');
            } elseif (! is_numeric($pressure) || ! is_numeric($temperature) || ! is_numeric($atmosphere)
                || ! in_array($tempUnit, ['C', 'F', 'K'], true)) {
                $result = self::unavailable('invalid_readings');
            } else {
                $result = self::calculate($refrigerant, self::toCelsius((float) $temperature, $tempUnit),
                    (float) $pressure, $pressureUnit, $band, $reference, (float) $atmosphere);
            }
            $circuits[] = ['circuit' => $n, 'result' => $result, 'refrigerant' => $refrigerant,
                'suction_temp' => $temperature, 'temp_unit' => $tempUnit, 'suction_pressure' => $pressure,
                'pressure_unit' => $pressureUnit, 'pressure_reference' => $reference];
        }
        return $circuits;
    }
}
