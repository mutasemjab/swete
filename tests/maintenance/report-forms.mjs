import assert from 'node:assert/strict';
import fs from 'node:fs';
import {buildReportFields,resolveUnitTemplate,startingMaterialFields} from '../../assets/maintenance/report-forms.js';
import {buildChecklist,defaultUnitConfig} from '../../assets/maintenance/reference/checklists.js';
const catalog=JSON.parse(fs.readFileSync(new URL('../../resources/maintenance/reference/report-forms.json',import.meta.url))).types;
const definition=type=>({machine_type:type,rows:structuredClone(catalog[type].rows),materials:null});

for(const type of Object.keys(catalog)) {
    const form=definition(type), fields=buildReportFields(type,{},form);
    assert.deepEqual(fields.map(f=>f.field_key),buildChecklist(type,defaultUnitConfig(type)).map(f=>f.key),type+' preserves default field order');
}
const maximum={unit_phase:'Three Phase (3Ph)',compressor_count:'5',circuit_count:'3',supply_fan_count:'2',extract_fan_count:'3',return_fan_count:'0'};
const rtu=buildReportFields('rtu',maximum,definition('rtu'));
assert(rtu.some(f=>f.field_key==='compressor_5_amps_l3'));
assert(rtu.some(f=>f.field_key==='circuit_3_suction_pressure'));
assert(rtu.some(f=>f.field_key==='supply_fan_2_amps_l2'));
assert(rtu.some(f=>f.field_key==='extract_fan_3_amps_l3'));
assert(!rtu.some(f=>f.field_key.startsWith('return_fan_')&&f.field_key!=='return_fan_count'));
const single=buildReportFields('rtu',{...maximum,unit_phase:'Single Phase (1Ph)'},definition('rtu'));
assert(single.some(f=>f.field_key==='compressor_5_amps'));
assert(!single.some(f=>/_l[123]$|_l[123]l[123]$|_ln$/.test(f.field_key)));
for(const type of ['ahu','vrf','cooling_tower','boiler']) {
    const fields=buildReportFields(type,maximum,definition(type));
    assert(!fields.some(f=>/^(compressor|circuit)_/.test(f.field_key)),type+' has no compressors/circuits');
}
const custom=definition('rtu');
const amps=custom.rows.find(row=>row.key==='compressor_#_amps_l1');
amps.label_en='Unit compressor # current L1';amps.label_ar='تيار ضاغط الجهاز # L1';
custom.rows.find(row=>row.key==='compressor_#_amps_l2').hidden=true;
custom.rows.unshift({key:'custom_belt0001',label_en:'Belt condition',label_ar:'حالة السير',hidden:false,custom:true});
const customized=buildReportFields('rtu',{...maximum,custom_belt0001:'Checked',compressor_3_amps_l1:'12.5'},custom);
assert.equal(customized[0].field_key,'custom_belt0001');assert.equal(customized[0].answer,'Checked');
assert.equal(customized.filter(f=>f.field_key==='custom_belt0001').length,1);
assert(!customized.some(f=>/^compressor_\d+_amps_l2$/.test(f.field_key)));
assert.equal(customized.find(f=>f.field_key==='compressor_3_amps_l1').answer,'12.5');
assert.equal(customized.find(f=>f.field_key==='compressor_3_amps_l1').question_en,'Unit compressor 3 current L1');
const templates=[{id:1,equipment_category_id:10,definition:definition('ahu')},{id:2,equipment_category_id:20,definition:definition('rtu')}];
assert.equal(resolveUnitTemplate(templates,{category_id:20}).id,2);
assert.equal(resolveUnitTemplate(templates,{category_id:20,report_template_id:1}).id,1);
assert.equal(resolveUnitTemplate(templates,{category_id:30}),null);
assert.deepEqual(startingMaterialFields(null),[]);
assert.deepEqual(startingMaterialFields([{description:'Filter',unit:'pcs'}]).map(f=>f.answer),['Filter','','pcs']);
console.log('Report forms: 10 source layouts, maximum counts, both phases, hidden/custom rows, labels, category inheritance and materials passed.');
