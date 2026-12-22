import { test } from 'node:test';
import assert from 'node:assert/strict';
import { parseCsv, parseOfx, parseAmount, dateIso, candidatesFromTransactions, nextDate } from '../../resources/js/lib/imports/transactions.ts';
import { canonicalBatch } from '../../resources/js/lib/imports/batch.ts';

test('CSV BR expenses, dates, quoted separator, ignore credit, report invalid row without raw text', () => {
    const data = parseCsv('data;descrição;valor\r\n31/01/2026;"Café; Exemplo";-1.234,56\r\n28/02/2026;"Cafe; Exemplo";-1.234,56\r\n01/03/2026;Estorno;100,00\r\n31/02/2026;dado confidencial;-4,00', 'negative');
    assert.equal(data.transactions.length, 2);
    assert.equal(data.ignored, 1);
    assert.equal(data.issues.length, 1);
    assert.ok(!data.issues[0].includes('confidencial'));
    assert.equal(data.transactions[0].cents, 123456);
    const candidates = candidatesFromTransactions(data.transactions);
    assert.equal(candidates.length, 1);
    assert.equal(candidates[0].cycle, 'Mensal');
    assert.equal(candidates[0].first_due_date, '2026-03-28');
});

test('CSV English comma delimiter and quote escape', () => {
    const data = parseCsv('merchant,date,amount\n"Shop ""Test"", Ltd.",2026-12-01,"10,50"', 'positive');
    assert.equal(data.transactions[0].merchant, 'Shop "Test", Ltd.');
    assert.equal(data.transactions[0].cents, 1050);
});

test('Reject incomplete CSV, excessive rows/columns, non-UTF8 marker and malformed headers', () => {
    assert.throws(() => parseCsv('merchant,date,amount\n"unfinished,2026-01-01,10', 'positive'));
    assert.throws(() => parseCsv('merchant,date,amount\n' + 'x,2026-01-01,1\n'.repeat(1001), 'positive'));
    assert.throws(() => parseCsv(Array(33).fill('x').join(';'), 'positive'));
    assert.throws(() => parseCsv('merchant,date,amount\nA\uFFFD,2026-01-01,1','positive'));
    assert.throws(() => parseCsv('merchant,date,amount\n' + 'x'.repeat(1048576), 'positive'));
    assert.throws(() => parseCsv('merchant,merchant,date,amount\nx,y,2026-01-01,1','positive'));
});

test('OFX bounded subset supports SGML, signed amounts, escaped names, ignores credits', () => {
    const file = '<OFX><BANKTRANLIST><STMTTRN><DTPOSTED>20261015120000[-3:BRT]\n<TRNAMT>-19.90\n<NAME>A &amp; B\n</STMTTRN><STMTTRN><DTPOSTED>20261115<TRNAMT>-19.90<NAME>A &amp; B</STMTTRN><STMTTRN><DTPOSTED>20261201<TRNAMT>19.90<NAME>Credit</STMTTRN></BANKTRANLIST></OFX>';
    const parsed = parseOfx(file);
    assert.equal(parsed.transactions.length, 2);
    assert.equal(parsed.ignored, 1);
    assert.equal(parsed.transactions[0].merchant, 'A & B');
    assert.equal(candidatesFromTransactions(parsed.transactions)[0].cycle, 'Mensal');
});

test('OFX rejects external entity/DTD, nested records, extra statement/open tag, absent closure, oversized', () => {
    for (const file of [
        '<!DOCTYPE OFX [<!ENTITY x SYSTEM "https://example.test/a">]><OFX></OFX>',
        '<OFX><BANKTRANLIST><STMTTRN><STMTTRN><NAME>A</STMTTRN></STMTTRN></BANKTRANLIST></OFX>',
        '<OFX><BANKTRANLIST><STMTTRN><NAME>A</STMTTRN><STMTTRN x="1"></STMTTRN></BANKTRANLIST></OFX>',
        '<OFX><BANKTRANLIST><STMTTRN><NAME>A</STMTTRN></BANKTRANLIST><BANKTRANLIST></BANKTRANLIST></OFX>',
        '<OFX><BANKTRANLIST><STMTTRN><NAME>A</BANKTRANLIST></OFX>',
        '<OFX>' + 'x'.repeat(1048576) + '</OFX>',
    ]) assert.throws(() => parseOfx(file));
});

test('Irregular series/same-day duplicates never collapsed; variable values not guessed', () => {
    const data = parseCsv('data;descricao;valor\n01/01/2026;Loja;10\n01/01/2026;Loja;10\n01/02/2026;Loja;10\n01/03/2026;Loja;11', 'positive');
    const candidates = candidatesFromTransactions(data.transactions);
    assert.equal(candidates.length, 4);
    assert.ok(candidates.every((row) => !row.cycle && row.samples === 1));
    assert.equal(parseAmount('1,234'), null);
    assert.equal(parseAmount('1000000'), null);
    assert.equal(dateIso('29/02/2025'), null);
    assert.equal(nextDate('2026-01-31', 'Mensal'), '2026-02-28');
    assert.equal(nextDate('2026-01-31', 'Trimestral'), '2026-04-30');
});

test('canonical batch stable after order change, duplicates retained, changed amounts get new IDs', async () => {
    const a = { name: '  Exemplo ', amount_cents: 100, billing_cycle_id: 1, first_due_date: '2027-01-01' };
    const b = { ...a, name: 'Outro', amount_cents: 101 };
    const first = await canonicalBatch([a, b, a]);
    const again = await canonicalBatch([b, a, a]);
    assert.deepEqual(first, again);
    assert.equal(first.rows.length, 3);
    assert.match(first.batch_id, /^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    assert.notEqual(first.batch_id, (await canonicalBatch([a, b])).batch_id);
    assert.notEqual(first.batch_id, (await canonicalBatch([a, {...b, amount_cents: 102}, a])).batch_id);
});
