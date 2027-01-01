import { quotationMoney } from '../quotations/pricing.js';
export const paymentSections = [['overview','Overview'],['all','All Payments'],['pending','Pending Payments'],['overdue','Overdue Payments'],['receipts','Receipts']];
export const paymentMethods = [['cash','Cash'],['upi','UPI (GPay)'],['bank_transfer','Bank transfer (NEFT)'],['card','Card'],['cheque','Cheque'],['other','Other']];
export const paymentSection = path => new URL(path,'http://pixera.local').pathname.split('/')[2] || 'overview';
export const settlementStatus = row => Number(row.pending_minor) === 0 ? 'Fully Paid' : Number(row.received_minor) > 0 ? 'Partially Paid' : 'Unpaid';
export const financialAmount = (groups,key,currency='INR') => groups.length ? groups.map(row=>quotationMoney(Number(row[key]),row.currency)).join(' · ') : quotationMoney(0,currency);
export async function downloadPayment(api,path,agency,name) {
    const blob = await api.paymentsBlob(path,agency);
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a'); link.href=url; link.download=name; link.click();
    setTimeout(()=>URL.revokeObjectURL(url),1000);
}
