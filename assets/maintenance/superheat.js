import {PT_DATA} from './reference/refrigerant-pt.js';

const factors = {bar:1, psi:0.06894757293168, kpa:0.01, mpa:10};
export const refrigerants = Object.keys(PT_DATA.fluids);
export function normalizeRefrigerant(value) {
    const key = String(value||'').toUpperCase().replace(/[\s-]+/g,'');
    return refrigerants.find(name=>name.toUpperCase().replace(/-/g,'')===key) || String(value||'').trim();
}
const unavailable = reason => ({superheat:null,saturation_temp:null,zone:null,reason});
const numeric = value => value!==null && value!==undefined && String(value).trim()!=='' && Number.isFinite(Number(value));
export function calculateSuperheat({refrigerant,temperature,pressure,tempUnit='C',pressureUnit='bar',reference='gauge',atmosphere=1.01325,band=[]}) {
    if (![temperature,pressure,atmosphere].every(numeric) || !['C','F','K'].includes(tempUnit)
        || !factors[String(pressureUnit).toLowerCase()] || !['gauge','absolute'].includes(reference) || Number(atmosphere)<=0) return unavailable('invalid_readings');
    const c = tempUnit==='F' ? (Number(temperature)-32)*5/9 : tempUnit==='K' ? Number(temperature)-273.15 : Number(temperature);
    if(c < -273.15)return unavailable('invalid_readings');
    const absolute = Number(pressure)*factors[String(pressureUnit).toLowerCase()] + (reference==='gauge'?Number(atmosphere):0);
    if(absolute<=0)return unavailable('invalid_pressure');
    const points = PT_DATA.fluids[normalizeRefrigerant(refrigerant)];
    if(!points)return unavailable('unsupported_refrigerant');
    let saturation=null,lower=null;
    for(const [temperature,p] of points){
        if(Math.abs(p-absolute)<1e-9){saturation=temperature;break;}
        if(p>absolute){
            if(lower)saturation=lower[0]+(Math.log(absolute)-Math.log(lower[1]))/(Math.log(p)-Math.log(lower[1]))*(temperature-lower[0]);
            break;
        }
        lower=[temperature,p];
    }
    if(saturation===null)return unavailable('out_of_range');
    const value=c-saturation,round=value=>Math.round((value+Number.EPSILON)*100)/100;
    return {superheat:round(value),saturation_temp:round(saturation),reason:null,zone:band.length===2?(value<band[0]?'low':value>band[1]?'high':'normal'):null};
}
export function reportSuperheat(report,band=[]) {
    const aliases = {
        'suction pressure':'suction_pressure', 'ضغط السحب':'suction_pressure',
        'suction temperature':'suction_temp', 'suction line temperature':'suction_temp', 'suction temp':'suction_temp',
        'درجة حرارة السحب':'suction_temp', 'حرارة خط السحب':'suction_temp', 'حرارة السحب':'suction_temp',
        'refrigerant type':'refrigerant', 'نوع الفريون':'refrigerant',
        'temperature unit':'temp_unit', 'pressure unit':'pressure_unit',
    };
    const answers = {};
    for(const field of report.fields||[]){
        let key=field.field_key;
        if(!key||key.startsWith('template_')||key.startsWith('custom_')){
            key=aliases[String(field.question_en||field.question||'').trim().toLowerCase()]||key;
        }
        if(key)answers[key]=field.answer;
    }
    const refrigerant = answers.refrigerant || answers.refrigerant_type || '';
    const tempUnit=String(report.temp_unit||answers.temp_unit||'C').toUpperCase(),pressureUnit=report.pressure_unit||answers.pressure_unit||'bar';
    const reference=report.pressure_reference||answers.pressure_reference||'gauge',atmosphere=report.atmosphere_bar??answers.atmosphere_bar??1.01325;
    const keys=new Map();
    for(const key of Object.keys(answers)){
        const match=key.match(/^circuit_(\d+)_(suction_pressure|suction_temp|discharge_pressure)$/);
        if(match)keys.set(Number(match[1]),['circuit_'+match[1]+'_suction_pressure','circuit_'+match[1]+'_suction_temp']);
    }
    if(!keys.size&&('suction_pressure' in answers||'low_pressure' in answers))keys.set(1,['suction_pressure' in answers?'suction_pressure':'low_pressure','suction_temp' in answers?'suction_temp':'suction_temperature']);
    return [...keys].sort(([a],[b])=>a-b).flatMap(([circuit,[p,t]])=>{
        const pressure=answers[p],temperature=answers[t],filled=value=>value!==null&&value!==undefined&&String(value).trim()!=='';
        if(![pressure,temperature,refrigerant].some(filled))return [];
        return [{circuit,refrigerant,suction_pressure:pressure,suction_temp:temperature,temp_unit:tempUnit,pressure_unit:pressureUnit,pressure_reference:reference,
            result:[pressure,temperature,refrigerant].every(filled)?calculateSuperheat({refrigerant,pressure,temperature,tempUnit,pressureUnit,reference,atmosphere,band}):unavailable('missing_readings')}];
    });
}
