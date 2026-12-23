<?php

namespace Tests\Feature;

use App\Support\Superheat;
use Tests\TestCase;

class SuperheatTest extends TestCase
{
    public function test_standard_gases_work_without_database_or_company_configuration(): void
    {
        $this->assertContains('R-410A', Superheat::availableRefrigerants());
        $this->assertSame([], Superheat::bandForUnit(null));
        // Published reference: R134a at 0 C is approximately 2.928 bar absolute.
        $value = Superheat::calculate('R134a', 10, 2.92803, 'bar', [], 'absolute');
        $this->assertEqualsWithDelta(10, $value['superheat'], .02);
        $this->assertNull($value['zone']);
    }

    public function test_gauge_absolute_pressure_units_temperature_units_and_blend_dew_point(): void
    {
        foreach (Superheat::reference()['fluids'] as $gas => $points) {
            $point = collect($points)->first(fn ($point) => $point[0] == 0);
            if (! $point) continue;
            [$temperature, $pressure] = $point;
            foreach (['bar' => 1, 'psi' => 1/0.06894757293168, 'kpa' => 100, 'mpa' => .1] as $unit => $factor) {
                $result = Superheat::calculate($gas, 8, ($pressure - 1.01325) * $factor, $unit);
                $this->assertEqualsWithDelta(8, $result['superheat'], .01, $gas.' '.$unit);
            }
        }
        $this->assertEqualsWithDelta(10, Superheat::toCelsius(50, 'F'), 1e-9);
        $this->assertEqualsWithDelta(10, Superheat::toCelsius(283.15, 'K'), 1e-9);
        $point = collect(Superheat::reference()['fluids']['R-407C'])->first(fn ($point) => $point[0] == 0);
        $this->assertSame(0.0, Superheat::saturationTemp('r407c', $point[1]));
    }

    public function test_invalid_or_missing_readings_are_explained_and_not_fabricated(): void
    {
        $this->assertSame('invalid_pressure', Superheat::calculate('R22', 10, -5, 'bar')['reason']);
        $this->assertSame('unsupported_refrigerant', Superheat::calculate('Other', 10, 5, 'bar')['reason']);
        $this->assertSame('out_of_range', Superheat::calculate('R22', 10, 5000, 'bar')['reason']);
        $this->assertSame('invalid_readings', Superheat::calculate('R22', NAN, 5, 'bar')['reason']);
        $this->assertSame('invalid_readings', Superheat::calculate('R22', 10, 5, 'unknown')['reason']);
        $fields = $this->fields(['refrigerant' => 'R134a', 'circuit_4_suction_pressure' => '1.91478']);
        $circuits = Superheat::circuitsForFields($fields);
        $this->assertSame(4, $circuits[0]['circuit']);
        $this->assertSame('missing_readings', $circuits[0]['result']['reason']);
    }

    public function test_report_needs_only_suction_readings_and_supports_zero_and_legacy_fields(): void
    {
        $p = collect(Superheat::reference()['fluids']['R-134a'])->first(fn ($point) => $point[0] == 0)[1];
        $circuits = Superheat::circuitsForFields($this->fields([
            'refrigerant_type' => 'R134a', 'circuit_4_suction_pressure' => (string) ($p-1.01325),
            'circuit_4_suction_temp' => '0', 'temp_unit' => 'C', 'pressure_unit' => 'bar',
        ]));
        $this->assertEqualsWithDelta(0, $circuits[0]['result']['superheat'], .01);
        $this->assertSame(4, $circuits[0]['circuit']);
        $legacy = Superheat::circuitsForFields($this->fields(['refrigerant' => 'R-134a',
            'low_pressure' => (string) $p, 'suction_temperature' => '50', 'temp_unit' => 'F', 'pressure_reference' => 'absolute']));
        $this->assertEqualsWithDelta(10, $legacy[0]['result']['superheat'], .01);
        $invalid = Superheat::circuitsForFields($this->fields(['refrigerant' => 'R22','suction_pressure' => 'not a number','suction_temp' => '10']));
        $this->assertSame('invalid_readings', $invalid[0]['result']['reason']);
        $namedFields = Superheat::circuitsForFields([
            ['field_key' => 'custom_1', 'question' => 'نوع الفريون', 'answer' => 'R134a'],
            ['question_en' => 'Suction pressure', 'answer' => (string) ($p - 1.01325)],
            ['field_key' => 'template_3', 'question' => 'حرارة خط السحب', 'answer' => '10'],
        ]);
        $this->assertEqualsWithDelta(10, $namedFields[0]['result']['superheat'], .01);
    }

    private function fields(array $answers): array
    {
        return collect($answers)->map(fn ($answer, $key) => ['field_key' => $key, 'answer' => $answer])->values()->all();
    }
}
