@if(!empty($superheatCircuits))
<div class="card overflow-hidden mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('maintenance.report_superheat_title') }}</h3>
    </div>
    <div class="divide-y divide-slate-100">
        @foreach($superheatCircuits as $circuit)
        <div class="px-6 py-4 grid grid-cols-1 sm:grid-cols-3 gap-2">
            <dt class="text-slate-500 font-medium sm:col-span-2">{{ __('maintenance.report_superheat_circuit', ['n' => $circuit['circuit']]) }}</dt>
            <dd class="font-bold text-slate-800">
                @if($circuit['result']['superheat'] !== null)
                    {{ $circuit['result']['superheat'] }} K
                    @if($circuit['result']['zone'])<span class="text-xs font-normal px-2 py-0.5 rounded-full
                        @if($circuit['result']['zone'] === 'normal') bg-emerald-50 text-emerald-700
                        @elseif($circuit['result']['zone'] === 'low') bg-amber-50 text-amber-700
                        @else bg-rose-50 text-rose-700 @endif">
                        {{ __('equipment.superheat_zone_'.$circuit['result']['zone']) }}
                    </span>@endif
                    <span class="block text-xs font-normal text-slate-400 mt-1">{{ __('equipment.superheat_saturation_temp') }}: {{ $circuit['result']['saturation_temp'] }} °C</span>
                    <span class="block text-xs font-normal text-slate-500"><bdi>{{ $circuit['refrigerant'] }} · {{ $circuit['suction_pressure'] }} {{ $circuit['pressure_unit'] }} · {{ $circuit['suction_temp'] }} {{ $circuit['temp_unit'] === 'K' ? 'K' : '°'.$circuit['temp_unit'] }}</bdi></span>
                @else
                    <span class="font-normal text-slate-400">{{ $circuit['result']['message'] }}</span>
                @endif
            </dd>
        </div>
        @endforeach
    </div>
    <p class="px-6 py-3 text-xs text-slate-500">{{ __('superheat.limits_note') }}</p>
</div>
@endif
