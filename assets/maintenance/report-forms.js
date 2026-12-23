import {buildChecklist, unitConfigFromValues, unitConfigValues} from './reference/checklists.js';

export const patternKey = key => key.replace(/^(compressor|circuit|supply_fan|extract_fan|return_fan)_\d+_/, '$1_#_');
const repeatGroup = key => key.match(/^(compressor|circuit|supply_fan|extract_fan|return_fan)_#_/)?.[1];

export function templatesForUnit(templates, unit) {
    return templates.filter(template => unit ? template.id === unit.report_template_id
        || (template.equipment_category_id && template.equipment_category_id === unit.category_id)
        : !!template.equipment_category_id);
}

export function resolveUnitTemplate(templates, unit) {
    if (!unit) return null;
    const candidates = templatesForUnit(templates, unit);
    return candidates.find(template => template.id === unit.report_template_id)
        || candidates.filter(template => template.definition).sort((a,b)=>a.id-b.id)[0]
        || candidates.sort((a,b)=>a.id-b.id)[0] || null;
}

export function buildReportFields(type, values = {}, definition = null) {
    const setup = unitConfigFromValues(type, values), defaults = unitConfigValues(setup);
    const base = buildChecklist(type, setup), byKey = new Map(base.map(field => [field.key, field]));
    let ordered = base;
    if (definition) {
        if (definition.machine_type !== type) throw new Error('Report form and equipment type differ.');
        ordered = [];
        const rows = definition.rows;
        const append = (row, number = null) => {
            if (row.hidden) return;
            const key = number === null ? row.key : row.key.replaceAll('#', String(number));
            const field = row.custom ? {key,type:'text',section:'checklist'} : byKey.get(key);
            if (!field) return; // This phase/count/type does not have this standard field.
            ordered.push({...field, labelEn:number===null?row.label_en:row.label_en.replaceAll('#',String(number)),
                labelAr:number===null?row.label_ar:row.label_ar.replaceAll('#',String(number))});
        };
        for (let index=0; index<rows.length;) {
            const group=repeatGroup(rows[index].key);
            if (!group) { append(rows[index++]); continue; }
            const repeated=[];
            while(index<rows.length && repeatGroup(rows[index].key)===group)repeated.push(rows[index++]);
            const count=group==='compressor'?setup.compressors:group==='circuit'?setup.circuits:setup.fans[group.replace('_fan','')];
            for(let number=1;number<=count;number++)for(const row of repeated)append(row,number);
        }
    }
    // Older VRF templates predate the suction temperature needed for superheat.
    if (ordered.some(field=>field.key==='low_pressure') && !ordered.some(field=>field.key==='suction_temp')
        && !definition?.rows.some(row=>row.key==='suction_temp')) {
        const measurement=byKey.get('suction_temp');
        if(measurement)ordered.push(measurement);
    }
    return ordered.map(field => ({field_key:field.key,question:field.labelAr||field.labelEn,question_en:field.labelEn,
        type:['dropdown','count'].includes(field.type)?'choice':['number','temperature','pressure'].includes(field.type)?'number':'text',
        options:field.options||[],answer:values[field.key]??defaults[field.key]??'',section:field.section||'checklist',
        unit:['temperature','pressure'].includes(field.type)?field.type:field.unit}));
}

export function startingMaterialFields(materials) {
    return (materials||[]).flatMap((material,index)=>[
        ['description','وصف المادة','Material description'],['quantity','الكمية','Quantity'],['unit','الوحدة','Unit'],
    ].map(([part,ar,en])=>({field_key:`material_default_${index}_${part}`,question:ar,question_en:en,
        type:part==='quantity'?'number':'text',answer:material[part]||'',section:'materials'})));
}
