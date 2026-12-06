#!/usr/bin/env node
/**
 * KYN Passport invitations for Names Miner
 *
 * Cross-references the TriSecure application list with the KYN registry list by
 * National Registration Number (NRN), gives each matched person their own passport
 * code, and writes:
 *
 *   KynCodes-invites.csv    import into the Wix collection KynCodes (no NRNs: HMAC only)
 *   KynEligible-invites.csv import into KynEligible (no NRNs: HMAC only)
 *   NamesMiner-send.csv     name, phone, email, code, link: load into Names Miner (no NRNs)
 *   problems.csv            rows that need a person to look at them (NRN masked)
 *
 * The code is tied to that person's NRN. To activate, the person opens their link and
 * enters their NRN; the registry (or, offline, the check value in the link) refuses any
 * other NRN.
 *
 * Usage
 *   KYN_NRN_KEY=<same secret as Wix Secrets> node make-invitations.js \
 *       --applications trisecure.csv [--registry registry.csv] [--out invites] \
 *       [--days 14] [--link https://www.kynpharmacy.com/join] [--id-length 10]
 *
 * Column names are matched loosely (any case):
 *   NRN:   nrn, national registration number, nr number, national id …
 *   Name:  name / full name, or first name + last name (surname)
 *   Phone: mobile, cell, phone, whatsapp, telephone …
 *   Email: email, e-mail
 *   Plan, Tier, Policy: optional
 *
 * Run it on a trusted office computer and delete the input files afterwards.
 */
'use strict';
const fs = require('fs'), path = require('path'), crypto = require('crypto');

const AL = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

function arg(name, def) {
  const i = process.argv.indexOf('--' + name);
  return i > 0 && process.argv[i + 1] ? process.argv[i + 1] : def;
}

function parseCSV(text) {
  const rows = []; let row = [], cur = '', q = false;
  text = text.replace(/^﻿/, '');
  for (let i = 0; i < text.length; i++) {
    const ch = text[i];
    if (q) {
      if (ch === '"') { if (text[i + 1] === '"') { cur += '"'; i++; } else q = false; } else cur += ch;
    } else if (ch === '"') q = true;
    else if (ch === ',') { row.push(cur); cur = ''; }
    else if (ch === '\n' || ch === '\r') { if (ch === '\r' && text[i + 1] === '\n') i++; row.push(cur); rows.push(row); row = []; cur = ''; }
    else cur += ch;
  }
  if (cur || row.length) { row.push(cur); rows.push(row); }
  return rows.filter(r => r.some(x => String(x).trim()));
}

function readTable(file) {
  const data = parseCSV(fs.readFileSync(file, 'utf8'));
  if (data.length < 2) return { head: [], rows: [] };
  const head = data[0].map(h => h.trim().toLowerCase());
  return { head, rows: data.slice(1) };
}

function col(head, patterns, avoid) {
  for (const p of patterns) {
    const i = head.findIndex(h => p.test(h) && !(avoid && avoid.test(h)));
    if (i >= 0) return i;
  }
  return -1;
}

const NRN_COL = [/^nrn$/, /national\s*reg/, /^nr\b/, /\bnrn\b/, /national\s*id/, /^id\s*(no|number)?$/, /identity/];
const csvCell = v => '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"';
const csvLine = a => a.map(csvCell).join(',');

function genCode() {
  let x = '';
  for (let i = 0; i < 11; i++) x += AL[crypto.randomInt(31)];
  let t = 0; for (let i = 0; i < 11; i++) t += (i + 1) * AL.indexOf(x[i]);
  const f = x + AL[t % 31];
  return `KYN-${f.slice(0, 4)}-${f.slice(4, 8)}-${f.slice(8)}`;
}

/** Offline check value carried in the link: 4 hex characters of SHA-256(code|nrn). */
function linkCheck(code, nrn) {
  return crypto.createHash('sha256').update(code + '|' + nrn).digest('hex').slice(0, 4);
}

function main() {
  const key = process.env.KYN_NRN_KEY;
  if (!key || key.length < 32) { console.error('Set KYN_NRN_KEY (32+ characters, the same secret as in Wix Secrets).'); process.exit(1); }
  const appsFile = arg('applications');
  if (!appsFile) { console.error('Give --applications <TriSecure CSV>. See the top of this file for details.'); process.exit(1); }
  const regFile = arg('registry');
  const outDir = arg('out', 'invites');
  const days = Math.max(1, parseInt(arg('days', '14'), 10) || 14);
  const link = arg('link', 'https://www.kynpharmacy.com/join');
  const idLen = parseInt(arg('id-length', '10'), 10) || 10;

  const hmac = d => crypto.createHmac('sha256', key).update(d).digest('hex');
  const digits = v => String(v || '').replace(/\D/g, '');
  const mask = d => d.length > 4 ? '•'.repeat(d.length - 4) + d.slice(-4) : d;

  // Registry list (optional): NRNs known to the registry.
  let registry = null;
  if (regFile) {
    const t = readTable(regFile);
    const ci = col(t.head, NRN_COL);
    if (ci < 0) { console.error(`No NRN column found in ${regFile}. Headers: ${t.head.join(', ')}`); process.exit(1); }
    registry = new Set(t.rows.map(r => digits(r[ci])).filter(d => d.length === idLen));
  }

  const t = readTable(appsFile);
  const h = t.head;
  const c = {
    nrn: col(h, NRN_COL),
    name: col(h, [/^name$/, /full\s*name/, /member\s*name/, /client\s*name/, /applicant/]),
    first: col(h, [/first/, /given/, /forename/]),
    last: col(h, [/last/, /surname/, /family/]),
    phone: col(h, [/mobile/, /cell/, /whatsapp/, /phone/, /tel/], /fax|work|office/),
    email: col(h, [/e-?mail/]),
    plan: col(h, [/^plan/, /product/]),
    tier: col(h, [/tier/, /level/, /option/]),
    policy: col(h, [/policy/, /member\s*(no|number|id)/, /certificate/])
  };
  if (c.nrn < 0) { console.error(`No NRN column found in ${appsFile}. Headers: ${h.join(', ')}`); process.exit(1); }

  const now = new Date(), expires = new Date(now.getTime() + days * 864e5);
  const seen = new Map();       // nrn -> first row number
  const codes = [], eligible = [], send = [], problems = [];
  let rowNo = 1;

  for (const r of t.rows) {
    rowNo++;
    const get = i => (i >= 0 ? String(r[i] || '').trim() : '');
    const nrn = digits(get(c.nrn));
    const name = get(c.name) || [get(c.first), get(c.last)].filter(Boolean).join(' ');
    const phone = get(c.phone), email = get(c.email);
    const problem = why => problems.push([rowNo, name, mask(nrn), phone, email, why]);

    if (nrn.length !== idLen) { problem(`NRN is not ${idLen} digits`); continue; }
    if (seen.has(nrn)) { problem(`Same NRN as row ${seen.get(nrn)}`); continue; }
    seen.set(nrn, rowNo);
    if (registry && !registry.has(nrn)) { problem('NRN not found in the registry'); continue; }
    if (!phone && !email) { problem('No phone or email to send the code to'); continue; }

    const code = genCode();
    const nh = hmac(nrn);
    const plan = get(c.plan) || 'TriSecure';
    const tier = /plus/i.test(get(c.tier)) ? 'plus' : 'basic';
    const policy = get(c.policy);
    const url = `${link}${link.includes('?') ? '&' : '?'}code=${encodeURIComponent(code)}&v=${linkCheck(code, nrn)}`;
    codes.push([code, 'invited', nh, 'main', plan, tier, policy, now.toISOString(), expires.toISOString(), 0]);
    eligible.push([nh, plan, tier, policy]);
    send.push([name, phone, email, code, url, expires.toISOString().slice(0, 10)]);
  }

  fs.mkdirSync(outDir, { recursive: true });
  const write = (f, head, rows) => fs.writeFileSync(path.join(outDir, f), '﻿' + [csvLine(head), ...rows.map(csvLine)].join('\r\n') + '\r\n');
  write('KynCodes-invites.csv', ['code', 'status', 'nrnHash', 'role', 'plan', 'tier', 'policy', 'invitedAt', 'expiresAt', 'tries'], codes);
  write('KynEligible-invites.csv', ['nrnHash', 'plan', 'tier', 'policy'], eligible);
  write('NamesMiner-send.csv', ['Name', 'Phone', 'Email', 'Code', 'Link', 'Expires'], send);
  write('problems.csv', ['Row', 'Name', 'NRN (masked)', 'Phone', 'Email', 'Problem'], problems);

  console.log(`Applications read: ${t.rows.length}`);
  if (registry) console.log(`Registry NRNs read: ${registry.size}`);
  console.log(`Invitations made: ${send.length} (codes expire ${expires.toISOString().slice(0, 10)})`);
  console.log(`Need checking: ${problems.length} (see problems.csv)`);
  console.log(`Files written to ${path.resolve(outDir)}`);
  console.log('Next: import KynCodes-invites.csv and KynEligible-invites.csv into Wix, then load NamesMiner-send.csv into Names Miner.');
}

main();
