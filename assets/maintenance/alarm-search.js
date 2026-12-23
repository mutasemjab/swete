// Search expansion only: every result remains an existing, source-backed catalogue entry.
export function normalizeSearch(value) {
    return String(value ?? '').normalize('NFKC').toLowerCase()
        .replace(/[٠-٩۰-۹]/g, c => String(c.charCodeAt(0) >= 1776 ? c.charCodeAt(0)-1776 : c.charCodeAt(0)-1632))
        .replace(/[\u0610-\u061a\u064b-\u065f\u0670\u06d6-\u06edـ]/g, '')
        .replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
        .replace(/[^\p{L}\p{N}]+/gu, ' ').trim().replace(/\s+/g, ' ')
        .split(' ').map(word => word.startsWith('ال') && word.length > 3 ? word.slice(2) : word).join(' ');
}

const groups = [
    ['ضغط عالي','ضغط مرتفع','ارتفاع الضغط','high pressure','high discharge pressure'],
    ['ضغط منخفض','ضغط واطي','انخفاض الضغط','low pressure','low suction pressure'],
    ['حرارة عالية','حرارة مرتفعة','ارتفاع الحرارة','ارتفاع درجة الحرارة','overtemperature','over temperature','high temperature','overheating'],
    ['ما ببرد','مش عم يبرد','لا يبرد','ضعف التبريد','تبريد ضعيف','insufficient cooling','poor cooling','not cooling','cooling failure'],
    ['ما بشتغل','مش شغال','لا يعمل','لا يشتغل','not running','not starting','does not start','failed to start'],
    ['نقص فريون','نقص غاز','نقص شحنة','low refrigerant','refrigerant shortage','undercharge'],
    ['تسريب فريون','تسرب فريون','تسريب غاز','تسرب غاز','refrigerant leak','gas leak'],
    ['حساس','مستشعر','مجس','sensor','probe','transducer'],
    ['ضاغط','كمبروسر','كمبريسر','كومبريسر','كومبروسر','compressor'],
    ['مروحة','fan'],
    ['تدفق مياه','تدفق ماء','سريان الماء','water flow'],
    ['ضعف تدفق','انخفاض التدفق','low flow','insufficient flow'],
    ['فقدان فاز','فقدان طور','phase loss','missing phase'],
    ['عكس الفازات','عكس الاطوار','phase reversal','phase sequence'],
    ['حمل زائد','زيادة الحمل','overload'],
    ['عطل اتصال','فشل الاتصال','communication failure','communication error','communication fault'],
    ['صمام تمدد','expansion valve'],
    ['ثلج','تجمد','freezing','freeze','frost','icing'],
    ['فلتر','مرشح','filter'],
    ['متسخ','وسخ','dirty'],
    ['عطل','خلل','fault','failure','error'],
].map(group => group.map(normalizeSearch));
const stopWords = new Set(['في','من','علي','عن','عند','عندي','جهاز','مكيف','تكييف','مشكله','يوجد','the','a','an','is','in','of','with','unit','ac']);

function termsFor(query) {
    let text = normalizeSearch(query);
    const concepts = [];
    // Longest phrases first; a matched phrase is one concept, preserving high/low distinctions.
    const aliases = groups.flatMap((group, id) => group.map(alias => ({alias, id}))).sort((a,b)=>b.alias.length-a.alias.length);
    for (const {alias,id} of aliases) {
        if ((' '+text+' ').includes(' '+alias+' ')) {
            text = (' '+text+' ').split(' '+alias+' ').join(' ').trim();
            if (!concepts.includes(id)) concepts.push(id);
        }
    }
    return {concepts, words:text.split(' ').filter(word=>word&&!stopWords.has(word))};
}

export function matchesSearch(text, query) {
    const haystack = normalizeSearch(text);
    const {concepts,words} = termsFor(query);
    return (concepts.length+words.length)>0
        && words.every(word=>haystack.includes(word))
        && concepts.every(id=>groups[id].some(alias=>haystack.includes(alias)));
}

export function searchAlarms(rows, query) {
    const normalized = normalizeSearch(query), code = normalized.replace(/\s/g,'');
    if (!normalized) return [];
    return rows.map((row,index)=>{
        const name = [row.name_ar,row.name_en].filter(Boolean).join(' ');
        const body = ['controller','code','key','name_ar','name_en','causes_ar','causes_en','checks_ar','checks_en','effect_ar','effect_en','action_ar','action_en','reset_ar','reset_en'].map(key=>row[key]||'').join(' ');
        const exact = ['code','key'].some(key=>normalizeSearch(row[key]).replace(/\s/g,'')===code);
        const score = exact ? 1000 : matchesSearch(body,query) ? (matchesSearch(name,query)?100:10) : 0;
        return {row,score,index};
    }).filter(match=>match.score>0).sort((a,b)=>b.score-a.score||a.index-b.index).map(match=>match.row);
}
