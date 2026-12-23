import {calculateSuperheat, reportSuperheat, refrigerants} from './superheat.js';

let calculator = {refrigerant:'R-410A',temperature:'',pressure:'',tempUnit:'C',pressureUnit:'bar',reference:'gauge',atmosphere:'1.01325'};
const escape = value => String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function message(reason,t) {
    return ({
        missing_readings:t('يلزم نوع الغاز وضغط السحب وحرارة خط السحب.','Refrigerant, suction pressure and suction line temperature are required.'),
        invalid_readings:t('تحقق من القراءات ووحداتها.','Check readings and units.'),
        invalid_pressure:t('الضغط المطلق يجب أن يكون أكبر من صفر.','Absolute pressure must be greater than zero.'),
        unsupported_refrigerant:t('نوع الغاز غير مدعوم في الجدول القياسي.','Refrigerant is not supported in the standard table.'),
        out_of_range:t('الضغط خارج نطاق جدول التشبع لهذا الغاز.','Pressure is outside this refrigerant’s saturation table.')
    })[reason] || '';
}
function resultHtml(result,t) {
    if(result.superheat===null)return '<p class="muted">'+escape(message(result.reason,t))+'</p>';
    return '<strong dir="ltr" style="font-size:24px;color:#0d766e">'+escape(result.superheat)+' K</strong><p>'
        +t('حرارة تشبع البخار','Vapour dew temperature')+': <bdi>'+escape(result.saturation_temp)+' °C</bdi></p>'
        +(result.superheat<0?'<p>'+t('النتيجة سالبة؛ راجع القراءات ونقطة القياس.','Negative result; check readings and measurement location.')+'</p>':'');
}
export function superheatSummary(report,t,band=[],saved=null) {
    const circuits=saved||reportSuperheat(report,band);
    if(!circuits.length)return '';
    return '<h3>'+t('قراءة السوبر هيت','Superheat reading')+'</h3>'
        +circuits.map(c=>'<div class="card"><span class="badge">'+t('الدائرة','Circuit')+' '+c.circuit+' · '+escape(c.refrigerant)+'</span>'+resultHtml(c.result,t)+'</div>').join('')
        +'<p class="muted">'+t('القيمة المستهدفة تعتمد على الجهاز وظروف التشغيل.','Target values depend on equipment and operating conditions.')+'</p>';
}
export function renderCalculator(main,t) {
    const select=(key,label,rows)=>'<div><label for="sh-'+key+'">'+label+'</label><select id="sh-'+key+'" data-calculator="'+key+'">'
        +rows.map(row=>{const id=typeof row==='string'?row:row.id,name=typeof row==='string'?row:row.name;
            return '<option value="'+id+'" '+(calculator[key]===id?'selected':'')+'>'+name+'</option>';}).join('')+'</select></div>';
    const number=(key,label)=>'<div><label for="sh-'+key+'">'+label+'</label><input id="sh-'+key+'" data-calculator="'+key+'" type="number" step="any" value="'+escape(calculator[key])+'"></div>';
    main.innerHTML='<h1>'+t('حاسبة السوبر هيت','Superheat calculator')+'</h1><p>'
        +t('حاسبة عامة تعمل بدون إنترنت، مستقلة عن الأجهزة المسجّلة.','A general offline calculator, independent of registered equipment.')+'</p><section class="card"><div class="grid">'
        +select('refrigerant',t('نوع الغاز','Refrigerant'),refrigerants)
        +number('temperature',t('حرارة خط السحب','Suction line temperature'))
        +select('tempUnit',t('وحدة الحرارة','Temperature unit'),['C','F','K'])
        +number('pressure',t('ضغط السحب','Suction pressure'))
        +select('pressureUnit',t('وحدة الضغط','Pressure unit'),['bar','psi','kpa','mpa'])
        +select('reference',t('مرجع الضغط','Pressure reference'),[{id:'gauge',name:t('ضغط العداد','Gauge')},{id:'absolute',name:t('ضغط مطلق','Absolute')}])
        +number('atmosphere',t('الضغط الجوي المحلي (bar مطلق)','Local atmosphere (bar absolute)'))
        +'</div><div id="calculator-result" aria-live="polite" style="margin-top:20px"></div></section><p class="muted">'
        +t('السوبر هيت = حرارة خط السحب − حرارة تشبع البخار عند ضغط السحب. تُستخدم نقطة الندى لخلطات الغازات. الضغط الجوي الافتراضي 1.01325 bar؛ عدّله حسب الموقع.',
            'Superheat = suction line temperature − vapour saturation temperature at suction pressure. Uses blend dew points. Default atmosphere: 1.01325 bar; adjust for the site.')
        +'</p><p class="muted">'+t('لا يوجد نطاق طبيعي موحد لكل الأجهزة.','There is no universal normal range for all equipment.')+' · CoolProp 7.2.0</p>';
    updateCalculator(main,t);
}
export function updateCalculator(main,t,element=null) {
    if(element)calculator[element.dataset.calculator]=element.value;
    const target=main.querySelector('#calculator-result');
    if(target)target.innerHTML=calculator.temperature===''||calculator.pressure===''?'<p class="muted">'+message('missing_readings',t)+'</p>':resultHtml(calculateSuperheat(calculator),t);
}
