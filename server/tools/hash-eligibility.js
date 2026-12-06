#!/usr/bin/env node
/**
 * Turns the insurer's member list into a KynEligible import file WITHOUT NRNs.
 * Input CSV columns:  nrn,plan,tier,policy
 * Usage:  KYN_NRN_KEY=<same secret as in Wix Secrets> node hash-eligibility.js members.csv > KynEligible.csv
 * Run it on the insurer's own computer; delete the input file afterwards.
 */
const fs = require('fs'), crypto = require('crypto');
const key = process.env.KYN_NRN_KEY;
if (!key || key.length < 32) { console.error('Set KYN_NRN_KEY (32+ characters).'); process.exit(1); }
const rows = fs.readFileSync(process.argv[2], 'utf8').trim().split(/\r?\n/).slice(1);
console.log('nrnHash,plan,tier,policy');
let bad = 0;
for (const r of rows) {
  const [nrn, plan, tier, policy] = r.split(',').map(x => (x || '').trim());
  const d = nrn.replace(/\D/g, '');
  if (d.length !== 10) { bad++; continue; }
  const h = crypto.createHmac('sha256', key).update(d).digest('hex');
  console.log([h, plan || 'TriSecure', /plus/i.test(tier) ? 'plus' : 'basic', policy || ''].join(','));
}
if (bad) console.error(bad + ' rows skipped: NRN not 10 digits.');
