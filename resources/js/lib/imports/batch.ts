export type ImportRow = { name: string; amount_cents: number; billing_cycle_id: number; first_due_date: string };
export type ImportBatch = { batch_id: string; rows: ImportRow[] };

// The reviewed rows (not the bank file, filename, or original transactions) determine
// the lot ID. Retain intentional duplicate rows and normalize key ordering.
export async function canonicalBatch(reviewed: ImportRow[]): Promise<ImportBatch> {
    if (!globalThis.crypto?.subtle) throw new Error('Use uma conexão HTTPS (ou localhost) para confirmar a importação com segurança.');
    const rows = reviewed.map((row) => ({
        name: row.name.trim().normalize('NFC'),
        amount_cents: row.amount_cents,
        billing_cycle_id: row.billing_cycle_id,
        first_due_date: row.first_due_date,
    }));
    rows.sort((a, b) => {
        const x = JSON.stringify(a); const y = JSON.stringify(b);
        return x < y ? -1 : x > y ? 1 : 0;
    });
    const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(JSON.stringify(rows))));
    const bytes = digest.slice(0, 16);
    bytes[6] = (bytes[6] & 0x0f) | 0x50;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    return { batch_id: `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`, rows };
}
