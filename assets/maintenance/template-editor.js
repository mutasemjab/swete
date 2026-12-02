window.maintenanceTemplateEditor = function (config) {
    const protectedKeys = new Set(['unit_phase','compressor_count','circuit_count','supply_fan_count','extract_fan_count','return_fan_count']);
    const clean = row => ({key:row.key,label_en:row.label_en,label_ar:row.label_ar,hidden:!!row.hidden,custom:!!row.custom});
    return {
        catalog:config.catalog, machineType:config.machine_type || '', rows:config.rows || [], materials:config.materials || [],
        name:config.name || '', nameEn:config.name_en || '', pasted:'', error:'',
        protectedRow(row) { return protectedKeys.has(row.key); },
        phase(row) { return this.catalog[this.machineType]?.rows.find(item => item.key === row.key)?.only_on || ''; },
        definition() { return JSON.stringify({rows:this.rows.map(clean),materials:this.materials.length ? this.materials : null}); },
        changeType() {
            const item = this.catalog[this.machineType];
            this.rows = item ? item.rows.map(clean) : [];
            if (item && !this.name) this.name = item.label_ar;
            if (item && !this.nameEn) this.nameEn = item.label_en;
        },
        addCustom() {
            let key;
            do { key='custom_'+Array.from(crypto.getRandomValues(new Uint8Array(4)), n=>n.toString(16).padStart(2,'0')).join(''); }
            while(this.rows.some(row=>row.key===key));
            this.rows.push({key,label_en:'',label_ar:'',hidden:false,custom:true});
        },
        move(index, delta) { const next=index+delta; if(next<0||next>=this.rows.length)return; const [row]=this.rows.splice(index,1);this.rows.splice(next,0,row); },
        importJson() {
            try {
                const input=JSON.parse(this.pasted), keys=Object.keys(input);
                if(keys.length!==1 || !this.catalog[keys[0]])throw new Error('اختر تعريف نوع واحد من أنواع الأجهزة المتاحة.');
                const type=keys[0], form=input[type];
                if(!Array.isArray(form.rows) || (form.materials!==null && !Array.isArray(form.materials)))throw new Error('التعريف يجب أن يحتوي rows وmaterials.');
                const standard=new Map(this.catalog[type].rows.map(row=>[row.key,row]));
                const seen=new Set(), rows=form.rows.map(row=>{
                    if(seen.has(row.key))throw new Error('مفتاح مكرر: '+row.key);
                    if(row.custom ? !/^custom_[a-z0-9]{8}$/.test(row.key) : !standard.has(row.key))throw new Error('مفتاح غير صالح لهذا النوع: '+row.key);
                    if(this.protectedRow(row)&&row.hidden)throw new Error('لا يمكن إخفاء إعدادات الفاز والأعداد.');
                    if(typeof row.label_en!=='string'||typeof row.label_ar!=='string')throw new Error('أدخل الاسمين العربي والإنجليزي لكل بند.');
                    seen.add(row.key);return clean(row);
                });
                this.catalog[type].rows.forEach((row,index)=>{if(!seen.has(row.key))rows.splice(Math.min(index,rows.length),0,clean(row));});
                this.machineType=type;this.rows=rows;this.materials=form.materials || [];this.error='';
            } catch(error) { this.error=error.message; }
        },
        exportJson() {
            if(!this.machineType)return;
            const body=JSON.stringify({[this.machineType]:JSON.parse(this.definition())},null,2);
            const link=document.createElement('a');link.href=URL.createObjectURL(new Blob([body],{type:'application/json'}));
            link.download=this.machineType+'-report-form.json';link.click();setTimeout(()=>URL.revokeObjectURL(link.href),1000);
        },
    };
};
