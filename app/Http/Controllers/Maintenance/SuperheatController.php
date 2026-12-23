<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\ModuleController;
use App\Models\EquipmentUnit;
use App\Support\Superheat;
use Illuminate\Http\Request;

class SuperheatController extends ModuleController
{
    protected string $module = 'maintenance';

    public function index(Request $request)
    {
        $refrigerants = Superheat::availableRefrigerants();
        $unit = $request->filled('equipment_unit_id') ? EquipmentUnit::find($request->input('equipment_unit_id')) : null;
        $band = Superheat::bandForUnit($unit);

        $result = null;

        if ($request->hasAny(['refrigerant', 'suction_temp_c', 'suction_pressure'])) {
            $validated = $request->validate([
                'refrigerant'       => ['required', 'string', 'max:50'],
                'suction_temp_c'    => ['required', 'numeric'],
                'suction_pressure'  => ['required', 'numeric'],
                'pressure_unit'     => ['required', 'in:bar,psi,kpa,mpa'],
                'temp_unit'         => ['sometimes', 'required', 'in:C,F,K'],
                'pressure_reference' => ['sometimes', 'required', 'in:gauge,absolute'],
                'atmosphere_bar'    => ['sometimes', 'required', 'numeric', 'gt:0', 'max:2'],
            ]);

            $result = Superheat::calculate(
                $validated['refrigerant'],
                Superheat::toCelsius((float) $validated['suction_temp_c'], $validated['temp_unit'] ?? 'C'),
                (float) $validated['suction_pressure'],
                $validated['pressure_unit'],
                $band,
                $validated['pressure_reference'] ?? 'gauge',
                (float) ($validated['atmosphere_bar'] ?? Superheat::ATMOSPHERE_BAR),
            );
        }

        return $this->moduleView('maintenance.superheat.index', [
            'refrigerants' => $refrigerants,
            'unit'         => $unit,
            'band'         => $band,
            'result'       => $result,
        ]);
    }
}
