@if(!empty($superheatCircuits))
<h2 dir="rtl">السوبر هيت / Superheat</h2>
<table><thead><tr><th>Circuit / الدائرة</th><th>Refrigerant / الغاز</th><th>Superheat (K)</th><th>Dew temperature (°C)</th></tr></thead><tbody>
@foreach($superheatCircuits as $circuit)
<tr><td>{{ $circuit['circuit'] }}</td><td>{{ $circuit['refrigerant'] }}</td>
@if($circuit['result']['superheat'] !== null)<td>{{ $circuit['result']['superheat'] }} K</td><td>{{ $circuit['result']['saturation_temp'] }} °C</td>
@else<td colspan="2">{{ $circuit['result']['message'] }}</td>@endif</tr>
@endforeach
</tbody></table><small>{{ __('superheat.limits_note') }}</small>
@endif
