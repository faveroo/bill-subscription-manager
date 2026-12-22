export const MAX_BYTES = 1_048_576;
export const MAX_ROWS = 1_000;

export type Transaction = { row: number; merchant: string; date: string; cents: number };
export type ParsedTransactions = { transactions: Transaction[]; issues: string[]; ignored: number };
export type Candidate = {
    id: string;
    name: string;
    amount_cents: number;
    cycle: string;
    first_due_date: string;
    samples: number;
    evidence: string;
    dates: string[];
};

export function dateIso(raw: string): string | null {
    const iso = /^(\d{4})-(\d{2})-(\d{2})$/.exec(raw.trim());
    const br = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(raw.trim());
    const parts = iso ? [iso[1], iso[2], iso[3]] : br ? [br[3], br[2], br[1]] : null;
    if (!parts) return null;
    const [year, month, day] = parts.map(Number);
    if (year < 1900 || year > 2200 || month < 1 || month > 12 || day < 1) return null;
    const date = new Date(Date.UTC(year, month - 1, day));
    return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day
        ? parts.join('-') : null;
}

export function parseAmount(raw: string): number | null {
    let value = raw.trim().replace(/^R\$\s*/, '');
    // Do not guess grouping for 1.234 / 1,234 (may be a three-place decimal).
    if (/^[+-]?\d{1,3}(\.\d{3})+,\d{1,2}$/.test(value)) value = value.replace(/\./g, '').replace(',', '.');
    else if (/^[+-]?\d{1,3}(,\d{3})+\.\d{1,2}$/.test(value)) value = value.replace(/,/g, '');
    else value = value.replace(',', '.');
    if (!/^[+-]?\d{1,6}(?:\.\d{1,2})?$/.test(value)) return null;
    const sign = value.startsWith('-') ? -1 : 1;
    const [whole, decimal = ''] = value.replace(/^[+-]/, '').split('.');
    const cents = sign * (Number(whole) * 100 + Number(decimal.padEnd(2, '0')));
    return Number.isSafeInteger(cents) && Math.abs(cents) <= 99_999_999 ? cents : null;
}

function cleanMerchant(raw: string): string | null {
    if (/[\u0000-\u001f\u007f]/.test(raw)) return null;
    const name = raw.trim().replace(/\s+/g, ' ');
    return name.length > 0 && name.length <= 255 ? name : null;
}

function csvRows(source: string, delimiter: string): string[][] {
    const rows: string[][] = [];
    let row: string[] = [];
    let field = '';
    let quoted = false;
    let endedQuote = false;
    function pushField() {
        if (row.length >= 32) throw new Error('O CSV contém colunas demais.');
        row.push(field); field = ''; endedQuote = false;
    }
    function pushRow() {
        pushField();
        if (row.some((cell) => cell.trim() !== '')) {
            if (rows.length >= MAX_ROWS + 1) throw new Error('Limite de 1.000 transações por arquivo.');
            rows.push(row);
        }
        row = [];
    }
    for (let i = 0; i < source.length; i++) {
        const ch = source[i];
        if (quoted) {
            if (ch === '"') {
                if (source[i + 1] === '"') { field += '"'; ++i; }
                else { quoted = false; endedQuote = true; }
            } else field += ch;
        } else if (ch === delimiter) pushField();
        else if (ch === '\n' || ch === '\r') {
            if (ch === '\r' && source[i + 1] === '\n') ++i;
            pushRow();
        } else if (endedQuote) {
            if (ch !== ' ' && ch !== '\t') throw new Error('CSV inválido após campo entre aspas.');
        } else if (ch === '"') {
            if (field !== '') throw new Error('Aspas em posição inválida no CSV.');
            quoted = true;
        } else field += ch;
    }
    if (quoted) throw new Error('CSV inválido: campo entre aspas não foi fechado.');
    if (field || row.length || endedQuote) pushRow();
    return rows;
}

const aliases = {
    merchant: ['merchant', 'descricao', 'estabelecimento', 'name', 'nome'],
    date: ['date', 'data', 'dtposted'],
    amount: ['amount', 'valor', 'montante'],
};
function normalize(value: string) {
    return value.normalize('NFKD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('pt-BR').trim().replace(/\s+/g, ' ');
}
function boundedText(source: string) {
    if (new TextEncoder().encode(source).length > MAX_BYTES) throw new Error('Arquivo acima de 1 MiB.');
    if (source.includes('\u0000') || source.includes('\uFFFD')) throw new Error('Arquivo contém caracteres inválidos. Use UTF-8.');
    return source.replace(/^\uFEFF/, '');
}

export function parseCsv(source: string, expenseSign: 'positive' | 'negative'): ParsedTransactions {
    const text = boundedText(source);
    let rows: string[][] = [];
    let indices: Record<keyof typeof aliases, number> = { merchant: -1, date: -1, amount: -1 };
    for (const delimiter of [';', ',']) {
        try {
            const parsed = csvRows(text, delimiter);
            const header = (parsed[0] ?? []).map(normalize);
            const next = { merchant: -1, date: -1, amount: -1 };
            for (const field of Object.keys(aliases) as (keyof typeof aliases)[]) {
                const positions = header.flatMap((name, index) => aliases[field].includes(name) ? [index] : []);
                if (positions.length === 1) next[field] = positions[0];
            }
            if (Object.values(next).every((index) => index >= 0)) { rows = parsed; indices = next; break; }
        } catch (error) {
            if (delimiter === ',' || text.split(/\r?\n/, 1)[0].includes(delimiter)) throw error;
        }
    }
    if (!rows.length) throw new Error('Cabeçalho incompatível. Use data, descrição e valor (ou date, merchant, amount), separados por ponto e vírgula ou vírgula.');
    const result: ParsedTransactions = { transactions: [], issues: [], ignored: 0 };
    rows.slice(1).forEach((row, index) => {
        const line = index + 2;
        if (row.length !== rows[0].length) { result.issues.push(`Registro ${line}: quantidade de colunas diferente do cabeçalho.`); return; }
        const merchant = cleanMerchant(row[indices.merchant] ?? '');
        const date = dateIso(row[indices.date] ?? '');
        const cents = parseAmount(row[indices.amount] ?? '');
        if (!merchant || !date || cents === null) { result.issues.push(`Registro ${line}: nome, data ou valor inválido.`); return; }
        if (expenseSign === 'positive' ? cents <= 0 : cents >= 0) { result.ignored++; return; }
        result.transactions.push({ row: line, merchant, date, cents: Math.abs(cents) });
    });
    return result;
}

function decodeSafeEntities(value: string): string | null {
    // Only the five XML predefined entities, no DTD or entity expansion.
    const entityValues: Record<string, string> = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'" };
    if (/&(?:#|[a-zA-Z]+;)/.test(value.replace(/&(amp|lt|gt|quot|apos);/g, ''))) return null;
    return value.replace(/&(amp|lt|gt|quot|apos);/g, (_, name: string) => entityValues[name]);
}

export function parseOfx(source: string): ParsedTransactions {
    const text = boundedText(source);
    if (/<!\s*(?:DOCTYPE|ENTITY)|<!\[CDATA\[|<\s*script\b/i.test(text)) throw new Error('OFX incompatível: entidades externas, DTD, CDATA e scripts não são permitidos.');
    if ((text.match(/<OFX>/gi) ?? []).length !== 1 || (text.match(/<\/OFX>/gi) ?? []).length !== 1) throw new Error('OFX inválido: arquivo incompleto.');
    const statements = [...text.matchAll(/<BANKTRANLIST>([\s\S]*?)<\/BANKTRANLIST>/gi)];
    if (statements.length !== 1 || (text.match(/<BANKTRANLIST\b/gi) ?? []).length !== 1 || (text.match(/<\/BANKTRANLIST>/gi) ?? []).length !== 1) throw new Error('Importe um OFX com apenas um extrato de transações.');
    const body = statements[0][1];
    const matches = [...body.matchAll(/<STMTTRN>([\s\S]*?)<\/STMTTRN>/gi)];
    if (!matches.length || matches.length !== (body.match(/<STMTTRN\b/gi) ?? []).length || matches.length !== (body.match(/<\/STMTTRN>/gi) ?? []).length) throw new Error('OFX inválido: transações incompletas.');
    if (matches.length > MAX_ROWS) throw new Error('Limite de 1.000 transações por arquivo.');
    const result: ParsedTransactions = { transactions: [], issues: [], ignored: 0 };
    matches.forEach((match, index) => {
        const line = index + 1;
        const block = match[1];
        if (/<\/?STMTTRN\b/i.test(block)) throw new Error('OFX inválido: transações aninhadas.');
        const get = (tag: string) => {
            const fields = [...block.matchAll(new RegExp(`<${tag}>([^<\\r\\n]*)`, 'gi'))];
            return fields.length === 1 ? fields[0][1].trim() : '';
        };
        const rawDate = get('DTPOSTED');
        const date = /^\d{8}(?:\d{6}(?:\.\d+)?(?:\[[+-]?\d+(?::[^\]]{1,16})?\])?)?$/.test(rawDate)
            ? dateIso(`${rawDate.slice(0, 4)}-${rawDate.slice(4, 6)}-${rawDate.slice(6, 8)}`) : null;
        const amount = get('TRNAMT');
        const cents = /^[+-]?\d{1,6}(?:\.\d{1,2})?$/.test(amount) ? parseAmount(amount) : null;
        // Credits and zero amounts are not candidate expenses.
        if (cents !== null && cents >= 0) { result.ignored++; return; }
        const name = decodeSafeEntities(get('NAME'));
        const merchant = name === null ? null : cleanMerchant(name);
        if (!merchant || !date || cents === null) { result.issues.push(`Transação ${line}: nome, data ou valor ausente/incompatível.`); return; }
        result.transactions.push({ row: line, merchant, date, cents: Math.abs(cents) });
    });
    return result;
}

function dayOf(iso: string): number {
    return Date.parse(iso + 'T00:00:00Z') / 86_400_000;
}

export function nextDate(date: string, cycle: string): string {
    const base = new Date(date + 'T00:00:00Z');
    if (cycle === 'Semanal') base.setUTCDate(base.getUTCDate() + 7);
    else {
        const months = cycle === 'Mensal' ? 1 : cycle === 'Trimestral' ? 3 : cycle === 'Anual' ? 12 : 0;
        if (!months) return '';
        const day = base.getUTCDate();
        base.setUTCDate(1);
        base.setUTCMonth(base.getUTCMonth() + months);
        const last = new Date(Date.UTC(base.getUTCFullYear(), base.getUTCMonth() + 1, 0)).getUTCDate();
        base.setUTCDate(Math.min(day, last));
    }
    return base.toISOString().slice(0, 10);
}

export function candidatesFromTransactions(transactions: Transaction[]): Candidate[] {
    const groups = new Map<string, Transaction[]>();
    for (const transaction of transactions) {
        const key = JSON.stringify([normalize(transaction.merchant), transaction.cents]);
        groups.set(key, [...(groups.get(key) ?? []), transaction]);
    }
    const result: Candidate[] = [];
    for (const group of groups.values()) {
        const sorted = [...group].sort((a, b) => a.date.localeCompare(b.date) || a.row - b.row);
        const deltas = sorted.slice(1).map((row, i) => dayOf(row.date) - dayOf(sorted[i].date));
        const patterns = [
            { cycle: 'Semanal', min: 6, max: 8 },
            { cycle: 'Mensal', min: 26, max: 35 },
            { cycle: 'Trimestral', min: 84, max: 97 },
            { cycle: 'Anual', min: 350, max: 380 },
        ];
        const pattern = deltas.length ? patterns.find(({ min, max }) => deltas.every((days) => days >= min && days <= max)) : undefined;
        if (pattern) {
            const first = sorted[0];
            result.push({ id: `group-${first.row}`, name: first.merchant, amount_cents: first.cents, cycle: pattern.cycle, first_due_date: nextDate(sorted[sorted.length - 1].date, pattern.cycle), samples: sorted.length, evidence: `${sorted.length} datas com mesmo nome e valor; intervalo compatível com ciclo ${pattern.cycle.toLowerCase()}.`, dates: sorted.map((row) => row.date) });
        } else {
            for (const row of sorted) result.push({ id: `row-${row.row}`, name: row.merchant, amount_cents: row.cents, cycle: '', first_due_date: '', samples: 1, evidence: sorted.length > 1 ? 'Datas repetidas ou intervalos irregulares: revise individualmente.' : 'Uma ocorrência: recorrência não determinada.', dates: [row.date] });
        }
    }
    return result.sort((a, b) => Number(!!b.cycle) - Number(!!a.cycle) || a.name.localeCompare(b.name, 'pt-BR') || a.id.localeCompare(b.id));
}
