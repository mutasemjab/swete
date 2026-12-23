import assert from 'node:assert/strict';
import {searchAlarms, matchesSearch, normalizeSearch} from '../../assets/maintenance/alarm-search.js';
import {calculateSuperheat, reportSuperheat} from '../../assets/maintenance/superheat.js';
import {PT_DATA} from '../../assets/maintenance/reference/refrigerant-pt.js';

const rows=[
    {code:'E01',key:'e01',name_en:'High pressure alarm',name_ar:'إنذار ارتفاع الضغط',causes_ar:'فلتر متسخ'},
    {code:'E02',name_en:'Low pressure alarm',name_ar:'إنذار انخفاض الضغط'},
    {code:'F05',name_en:'Compressor sensor fault',checks_en:'Check temperature sensor wiring'},
    {code:'C09',name_en:'Insufficient cooling',name_ar:''},
];
assert.equal(normalizeSearch('إِنْذَار الضَّغْط ٠١'),'انذار ضغط 01');
for(const query of ['E-01','e01','E٠١','ضغط عالي','إرتفاع الضّغط','فلتر وسخ']){
    assert.equal(searchAlarms(rows,query)[0]?.code,'E01',query);
}
assert.equal(searchAlarms(rows,'ضغط واطي')[0]?.code,'E02');
assert.deepEqual(searchAlarms(rows,'حساس الكمبريسر').map(r=>r.code),['F05']);
assert.equal(searchAlarms(rows,'مشكلة المكيف ما ببرد')[0]?.code,'C09');
assert.equal(searchAlarms(rows,'ما ببرد')[0]?.code,'C09');
assert(matchesSearch('Check compressor temperature sensor','حساس ضاغط'));
assert.equal(searchAlarms(rows,'zzzz-no-result').length,0);
assert.equal(searchAlarms(rows,'').length,0);
for(const [refrigerant,points] of Object.entries(PT_DATA.fluids)){
    const point=points.find(([temperature])=>temperature===0);if(!point)continue;
    for(const [pressureUnit,factor] of Object.entries({bar:1,psi:1/.06894757293168,kpa:100,mpa:.1})){
        assert.equal(calculateSuperheat({refrigerant,temperature:8,pressure:(point[1]-1.01325)*factor,pressureUnit}).superheat,8);
    }
    assert.equal(calculateSuperheat({refrigerant,temperature:46.4,tempUnit:'F',pressure:point[1],reference:'absolute'}).superheat,8);
}
const pressure=PT_DATA.fluids['R-134a'].find(([t])=>t===0)[1];
const fields=Object.entries({refrigerant:'R134a',circuit_4_suction_temp:'0',circuit_4_suction_pressure:String(pressure),pressure_reference:'absolute'}).map(([field_key,answer])=>({field_key,answer}));
assert.equal(reportSuperheat({fields})[0].result.superheat,0);
fields.find(f=>f.field_key==='circuit_4_suction_temp').answer='';
assert.equal(reportSuperheat({fields})[0].result.reason,'missing_readings');
assert.equal(reportSuperheat({fields:[
    {field_key:'custom_1',question:'نوع الفريون',answer:'R134a'},
    {question_en:'Suction pressure',answer:String(pressure-1.01325)},
    {field_key:'template_3',question:'حرارة خط السحب',answer:'10'},
]})[0].result.superheat,10);
assert.equal(calculateSuperheat({refrigerant:'R22',temperature:10,pressure:-5}).reason,'invalid_pressure');
assert.equal(calculateSuperheat({refrigerant:'R22',temperature:'abc',pressure:5}).reason,'invalid_readings');
console.log('Arabic/English symptom search, code normalization, dew tables, unit conversions and partial report readings: OK');
