// Derive the canonical keys from the supplied mobile app; never invent standard fields.
import fs from 'node:fs';
import {buildChecklist} from '../assets/maintenance/reference/checklists.js';
import {MACHINE_TYPES} from '../assets/maintenance/reference/machine-types.js';

const pattern = key => key.replace(/^(compressor|circuit|supply_fan|extract_fan|return_fan)_\d+_/, '$1_#_');
const types = {};
for (const machine of MACHINE_TYPES.filter(row => row.id !== 'custom')) {
    const phases = ['3Ph', '1Ph'];
    const definitions = new Map();
    const order = [];
    for (const phase of phases) {
        const fields = buildChecklist(machine.id, {phase, compressors:1, circuits:1, fans:{supply:1,extract:1,return:1}});
        for (const field of fields) {
            const key = pattern(field.key);
            if (!definitions.has(key)) {
                const repeated = key.includes('#');
                const row = {key, label_en:repeated ? field.labelEn.replace(/\b1\b/g, '#') : field.labelEn,
                    label_ar:repeated ? field.labelAr.replace(/\b1\b/g, '#') : field.labelAr,
                    input_type:field.type, options:field.options || [], section:(field.section || 'checklist').replace(/^(compressor|circuit)_\d+$/, '$1_#'),
                    unit:field.unit || null, hidden:false, custom:false, phases:[]};
                definitions.set(key, row);
                // Place 1Ph alternatives beside the corresponding 3Ph rows, preserving each phase's original order.
                const counterpart = order.findIndex(item => item === key+'_l1' || item === key.replace(/_1ph$/, '')+'_l1l2');
                if (phase === '1Ph' && counterpart >= 0) order.splice(counterpart, 0, key);
                else order.push(key);
            }
            definitions.get(key).phases.push(phase);
        }
    }
    const rows = order.map(key => {
        const {phases, ...row} = definitions.get(key);
        if (phases.length === 1) row.only_on = phases[0];
        return row;
    });
    types[machine.id] = {label_en:machine.labelEn,label_ar:machine.labelAr,rows,materials:null};
}
const output = new URL('../resources/maintenance/reference/report-forms.json', import.meta.url);
fs.writeFileSync(output, JSON.stringify({version:1,source:'hvac-maintenance-app-2.zip',types},null,2)+'\n');
console.log(JSON.stringify(Object.fromEntries(Object.entries(types).map(([type, form]) => [type, form.rows.length]))));
