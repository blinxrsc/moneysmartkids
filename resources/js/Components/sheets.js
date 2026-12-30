/**
 * Spreadsheet helpers for the module builder (URS FR-011 "spreadsheet import").
 * Files are read in the browser; only the resulting rows go into the draft, and the
 * server validates the draft when it is saved.
 */
import { readSheet } from 'read-excel-file/browser';

/** RFC 4180 CSV: quotes, doubled quotes, commas and new lines inside quotes. */
export function parseCsv(text) {
    const rows = [];
    let row = [], cell = '', quoted = false;
    const src = text.replace(/^\uFEFF/, '');
    for (let i = 0; i < src.length; i++) {
        const ch = src[i];
        if (quoted) {
            if (ch === '"' && src[i + 1] === '"') { cell += '"'; i++; }
            else if (ch === '"') quoted = false;
            else cell += ch;
        } else if (ch === '"') quoted = true;
        else if (ch === ',') { row.push(cell); cell = ''; }
        else if (ch === '\n' || ch === '\r') {
            if (ch === '\r' && src[i + 1] === '\n') i++;
            row.push(cell); rows.push(row); row = []; cell = '';
        } else cell += ch;
    }
    if (cell !== '' || row.length) { row.push(cell); rows.push(row); }
    return rows.filter((r) => r.some((c) => String(c).trim() !== ''));
}

/** @returns {Promise<string[][]>} rows of cell text, header row first */
export async function readTable(file) {
    if (file.size > 5 * 1024 * 1024) throw new Error('That file is over 5 MB. Spreadsheets for a module should be much smaller.');
    const name = file.name.toLowerCase();
    let rows;
    if (name.endsWith('.csv')) rows = parseCsv(await file.text());
    else if (name.endsWith('.xlsx')) rows = await readSheet(file);
    else throw new Error('Please choose an .xlsx or .csv file.');
    return rows.map((r) => r.map((c) => (c === null || c === undefined ? '' : String(c).trim())))
        .filter((r) => r.some((c) => c !== ''));
}

/** Turns rows into objects using the header row (case and spaces ignored). */
export function rowsToObjects(rows) {
    const [head = [], ...body] = rows;
    const keys = head.map((h) => h.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, ''));
    return body.map((r) => Object.fromEntries(keys.map((k, i) => [k, r[i] ?? ''])));
}

const csvCell = (v) => {
    let s = String(v ?? '');
    if (/^[=+\-@]/.test(s)) s = "'" + s;    // don't let a spreadsheet run it as a formula
    return /[",\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
};

export function downloadCsv(filename, rows) {
    const blob = new Blob(['\uFEFF' + rows.map((r) => r.map(csvCell).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: filename });
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}

/** Quiz sheet: Question, Option A–D, Correct (A–D, 1–4 or the option text), Explanation. */
export const QUIZ_HEADER = ['Question', 'Option A', 'Option B', 'Option C', 'Option D', 'Correct', 'Explanation'];

export function quizFromRows(rows) {
    const errors = [];
    const questions = rowsToObjects(rows).map((r, i) => {
        const options = ['option_a', 'option_b', 'option_c', 'option_d'].map((k) => r[k]).filter((o) => o !== '' && o !== undefined);
        const c = String(r.correct ?? '').trim();
        let idx = /^[A-Da-d]$/.test(c) ? c.toUpperCase().charCodeAt(0) - 65 : /^[1-4]$/.test(c) ? Number(c) - 1 : options.findIndex((o) => o.toLowerCase() === c.toLowerCase());
        const line = i + 2;
        if (!r.question) errors.push(`Row ${line}: the question is empty.`);
        if (options.length < 2) errors.push(`Row ${line}: needs at least two options.`);
        if (idx < 0 || idx >= options.length) { errors.push(`Row ${line}: "Correct" must be A–D, 1–4 or the text of one option.`); idx = 0; }
        return { question: r.question ?? '', options, correct_index: idx, explanation: r.explanation ?? '' };
    });
    if (!rows.length || !rows[0].some((h) => h.toLowerCase().trim() === 'question')) errors.unshift('The first row must be the headings: ' + QUIZ_HEADER.join(', ') + '.');
    return { questions, errors };
}

/** Cell text back to a typed value, following an example value from the engine's sample settings. */
export function coerce(text, example) {
    if (typeof example === 'number') { const n = Number(String(text).replace(/,/g, '')); return Number.isFinite(n) ? n : 0; }
    if (typeof example === 'boolean') return /^(true|yes|y|1|scam)$/i.test(String(text).trim());
    if (Array.isArray(example)) return String(text).split('|').map((x) => x.trim()).filter(Boolean);
    return String(text);
}
