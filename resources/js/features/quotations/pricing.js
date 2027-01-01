import { amountInput } from '../../services/amountInput.js';

export function quotationInput(d) {
    return {
        ...d,
        package_price: amountInput(d.package_price),
        discount: amountInput(d.discount),
        tax_rate: amountInput(d.tax_rate),
        services: d.services.map(row => ({
            ...row,
            quantity: amountInput(row.quantity) || null,
            rate: amountInput(row.rate) || null,
        })),
    };
}

export function quotationSection(key) {
    switch (key.replace(/^definition\./, '').split('.')[0]) {
        case 'services': return 'Days and crew';
        case 'pricing_mode': case 'package_price': case 'discount_mode': case 'discount':
        case 'tax_mode': case 'tax_rate': case 'payments': return 'Pricing';
        case 'deliverables': return 'Deliverables';
        case 'terms': return 'Terms';
        case 'branding': return 'Cover and About Us';
        case 'name': case 'privacy_reviewed': case 'financial_reviewed':
        case 'mappings': case 'pdf_mode': case 'source_document_id': return 'Template preferences';
        default: return 'Client and event';
    }
}

export const blankQuotation = (currency='INR',today=new Date().toISOString().slice(0,10)) => ({
        title:'Quotation',
        currency,
        event_name:'',
        event_date:null,
        issue_date:today,
        location:'',
        pricing_mode:'package',
        package_price:'0',
        discount_mode:'fixed',
        discount:'0',
        tax_mode:'exclusive',
        tax_rate:'0',
        services:[],
        deliverables:[],
        payment_mode:'percent',
        payments:[],
        terms:[],
        branding:{
            cover_title:'',
            greeting:'',
            intro:'',
            about:'',
            color:'#191919',
            font:'Arial'
        },
        pdf_mode:'native',
        source_document_id:null,
        mappings:[],
        privacy_reviewed:false,
        financial_reviewed:false
    });
function decimal(value,digits,maxWhole=9){
    if(!new RegExp(`^[0-9]{1,${maxWhole}}${digits?`(?:\\.[0-9]{1,${digits}})?`:''}$`).test(String(value)))throw Error('Enter nonnegative amounts with supported precision.');
    const [a,b='']=String(value).split('.');
    return BigInt(a)*10n**BigInt(digits)+BigInt(b.padEnd(digits,'0')||'0');
}
const round=(n,d)=>(n+d/2n)/d;
const percent=value=>{
    const p=decimal(value,2,3);
    if(p>10000n)throw Error('Percentage cannot exceed 100.');
    return p;
}
;
export function calculateQuotation(input){
    const d = quotationInput(input);
    try{
        const digits=2;
        const lines=d.services.map(row=>round(decimal(d.pricing_mode==='package'&&(row.quantity==null||row.quantity==='')?'1':row.quantity,3,3)*decimal(d.pricing_mode==='package'&&(row.rate==null||row.rate==='')?'0':row.rate,digits),1000n));
        let subtotal=d.pricing_mode==='package'?decimal(d.package_price,digits):lines.reduce((a,b)=>a+b,0n);
        const discount=d.discount_mode==='percent'?round(subtotal*percent(d.discount),10000n):decimal(d.discount,digits);
        if(discount>subtotal)throw Error('Discount cannot exceed subtotal.');
        const discounted=subtotal-discount,rate=percent(d.tax_rate),inclusive=d.tax_mode==='inclusive';
        const tax=round(discounted*rate,inclusive?10000n+rate:10000n);
        const total=inclusive?discounted:discounted+tax;
        if(subtotal>99999999999n||total>99999999999n)throw Error('Quotation amount exceeds the supported bound.');
        return {
            amount_words:quotationWords(total,d.currency),
            subtotal_minor:Number(subtotal),
            discount_minor:Number(discount),
            net_minor:Number(inclusive?discounted-tax:discounted),
            tax_minor:Number(tax),
            total_minor:Number(total),
            line_amounts:lines.map(Number),
            instalments:[],
            schedule_valid:true
        };
    }
    catch(e){
        return {error:e.message};
    }
}
export function quotationMoney(minor,currency='INR'){
    const signed=BigInt(String(minor||0));
    const value=signed<0n?-signed:signed;
    const digits=2;
    const scale=digits?100n:1n;
    let whole=(value/scale).toString();
    if(currency==='INR'&&whole.length>3){
        const tail=whole.slice(-3);
        whole=whole.slice(0,-3).replace(/\B(?=(\d{2})+(?!\d))/g,',')+','+tail;
    }
    else whole=whole.replace(/\B(?=(\d{3})+(?!\d))/g,',');
    return (signed<0n?'-₹':'₹')+whole+(digits?'.'+(value%100n).toString().padStart(2,'0'):'');
}
export {quotationPath} from './routes.js';
function integerWords(n){
    const small=['zero','one','two','three','four','five','six','seven','eight','nine','ten','eleven','twelve','thirteen','fourteen','fifteen','sixteen','seventeen','eighteen','nineteen'];
    const tens=['','','twenty','thirty','forty','fifty','sixty','seventy','eighty','ninety'];
    if(n<20n)return small[Number(n)];
    if(n<100n)return tens[Number(n/10n)]+(n%10n?' '+small[Number(n%10n)]:'');
    for(const[div,label]of [[10000000n,'crore'],[100000n,'lakh'],[1000n,'thousand'],[100n,'hundred']]){
        if(n>=div)return integerWords(n/div)+' '+label+(n%div?' '+integerWords(n%div):'');
    }
    return '';
}
function quotationWords(value,currency){
    const scale=100n;
    const text=integerWords(value/scale)+' '+(currency==='INR'?'rupees':currency)+(value%scale?' and '+integerWords(value%scale)+' '+(currency==='INR'?'paise':'minor units'):'')+' only';
    return text[0].toUpperCase()+text.slice(1);
}
export function mappingValues(d,contact={},number='Draft'){
    const t=calculateQuotation(d);
    if(t.error)return {};
    const money=n=>quotationMoney(n,d.currency);
    const values={
        'client.name':contact?.name||'',
        'client.phone':contact?.phone||'',
        'client.email':contact?.email||'',
        title:d.title,
        event_date:d.event_date||'',
        valid_until:d.valid_until||'',
        number,
        package_price:money(t.subtotal_minor),
        subtotal:money(t.subtotal_minor),
        discount:money(t.discount_minor),
        tax:money(t.tax_minor),
        total:money(t.total_minor),
        amount_words:t.amount_words,
        deliverables:d.deliverables.map(r=>r.heading+': '+(r.description||'')).join('\n'),
        terms:d.terms.join('\n')
    };
    d.services.forEach((row,i)=>{
            for(const key of ['quantity','rate','description'])values['services.'+i+'.'+key]=row[key]||'';
            values['services.'+i+'.amount']=money(t.line_amounts[i]);
        }
    );
    return values;
}
