import { amountInput } from '../../services/amountInput.js';

export function expenseInput({ request_key, event_id, payee, amount, expense_date, method, category, notes }) {
    return {
        request_key,
        event_id: event_id || null,
        payee,
        amount: amountInput(amount),
        expense_date,
        method,
        category,
        notes: notes || null,
    };
}
