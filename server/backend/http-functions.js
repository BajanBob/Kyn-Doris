/**
 * KYN Passport Registry API  (Wix Velo backend: backend/http-functions.js)
 *
 * Endpoints (POST, JSON), served at https://<your-site>/_functions/<name>:
 *   enrol/claim  {nrn, role, plan, familyOf?}  -> {code, plan, tier}
 *   invite/redeem {code, nrn}                  -> {code, plan, tier}   (codes sent by Names Miner)
 *   activated    {code, tier, plan, role, familyOf?, at, app} -> {ok:true}
 *   stats        (header X-KYN-Admin: <admin key>) -> counts for the dashboard
 *
 * Privacy design
 *  - The 10-digit National Registration Number (NRN) is NEVER stored.
 *    It is turned into an HMAC-SHA256 with a secret key held in Wix Secrets
 *    ("KYN_NRN_KEY"), and only that HMAC is saved. Without the key the HMAC
 *    cannot be turned back into an NRN, even by someone who copies the database.
 *  - No health readings ever reach this server.
 *
 * Wix CMS collections (create these, permissions: Admin only):
 *   KynCodes     code (text, unique), status (available|invited|assigned|activated|void),
 *                nrnHash, role, familyOf, plan, tier, policy, invitedAt, expiresAt, tries (number),
 *                assignedAt, activatedAt, app
 *   KynEligible  nrnHash (text, unique), plan, tier, policy
 *   KynRate      key (text), count (number), windowStart (date)
 *
 * Load KynCodes from the KYN Passport Registry CSV (code column), status = available.
 * Load KynEligible with tools/hash-eligibility.js (the insurer's member list).
 * Invitations: tools/make-invitations.js writes KynCodes rows with status "invited", each
 * already tied to one person's NRN hash, plus the send list for Names Miner.
 */
import { ok, badRequest, forbidden, serverError, response } from 'wix-http-functions';
import wixData from 'wix-data';
import { getSecret } from 'wix-secrets-backend';
import crypto from 'crypto';

const OPT = { suppressAuth: true };
const AL = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
const CORS = { 'Content-Type': 'application/json', 'Access-Control-Allow-Origin': '*',
  'Access-Control-Allow-Headers': 'Content-Type, X-KYN-App, X-KYN-Admin', 'Access-Control-Allow-Methods': 'POST, OPTIONS' };
const out = (fn, body) => fn({ headers: CORS, body });

function codeOK(code) {
  const s = String(code || '').replace(/^KYN-/, '').replace(/-/g, '');
  if (s.length !== 12 || ![...s].every(c => AL.includes(c))) return false;
  let t = 0; for (let i = 0; i < 11; i++) t += (i + 1) * AL.indexOf(s[i]);
  return AL[t % 31] === s[11];
}
async function nrnHash(nrn) {
  const key = await getSecret('KYN_NRN_KEY');
  return crypto.createHmac('sha256', key).update(String(nrn).replace(/\D/g, '')).digest('hex');
}
async function body(request) { try { return await request.body.json(); } catch (e) { return null; } }

/* Simple rate limit: at most `max` calls per key per hour */
async function limited(key, max) {
  const now = Date.now(); const hit = (await wixData.query('KynRate').eq('key', key).limit(1).find(OPT)).items[0];
  if (!hit || now - new Date(hit.windowStart).getTime() > 3600e3) {
    if (hit) await wixData.update('KynRate', { ...hit, count: 1, windowStart: new Date() }, OPT);
    else await wixData.insert('KynRate', { key, count: 1, windowStart: new Date() }, OPT);
    return false;
  }
  if (hit.count >= max) return true;
  await wixData.update('KynRate', { ...hit, count: hit.count + 1 }, OPT); return false;
}

export function options_enrol(request) { return response({ status: 204, headers: CORS }); }
export function options_activated(request) { return response({ status: 204, headers: CORS }); }
export function options_invite(request) { return response({ status: 204, headers: CORS }); }

function sameHash(a, b) {
  const x = Buffer.from(String(a || ''), 'utf8'), y = Buffer.from(String(b || ''), 'utf8');
  return x.length === y.length && crypto.timingSafeEqual(x, y);
}

/* POST /_functions/invite/redeem : a code sent by Names Miner only opens with its own NRN */
export async function post_invite(request) {
  try {
    if (request.path[0] !== 'redeem') return out(badRequest, { error: 'unknown' });
    const b = await body(request);
    const code = String(b && b.code || '').trim().toUpperCase();
    const nrn = String(b && b.nrn || '').replace(/\D/g, '');
    if (!codeOK(code)) return out(badRequest, { error: 'bad code', code: 'bad_code' });
    if (nrn.length !== 10) return out(badRequest, { error: 'NRN must have 10 digits', code: 'bad_nrn' });
    const ip = (request.headers['x-forwarded-for'] || 'ip').split(',')[0];
    if (await limited('ip:' + ip, 20) || await limited('code:' + code, 5)) return out(forbidden, { error: 'Too many tries. Please call 230-6120.', code: 'rate' });

    const c = (await wixData.query('KynCodes').eq('code', code).limit(1).find(OPT)).items[0];
    if (!c || !['invited', 'assigned'].includes(c.status)) {
      return out(forbidden, { error: c && c.status === 'activated' ? 'activated' : 'bad_code', code: c && c.status === 'activated' ? 'activated' : 'bad_code' });
    }
    if (c.status === 'invited' && c.expiresAt && new Date(c.expiresAt).getTime() < Date.now()) return out(forbidden, { error: 'expired', code: 'expired' });
    if (!sameHash(c.nrnHash, await nrnHash(nrn))) {
      const tries = (c.tries || 0) + 1;
      await wixData.update('KynCodes', { ...c, tries, status: tries >= 5 ? 'void' : c.status }, OPT);
      return out(forbidden, { error: 'mismatch', code: tries >= 5 ? 'locked' : 'mismatch' });
    }
    if (c.status === 'invited') await wixData.update('KynCodes', { ...c, status: 'assigned', assignedAt: new Date(), tries: 0 }, OPT);
    return out(ok, { code: c.code, plan: c.plan, tier: c.tier });
  } catch (e) { console.error(e); return out(serverError, { error: 'server' }); }
}

/* POST /_functions/enrol/claim */
export async function post_enrol(request) {
  try {
    if (request.path[0] !== 'claim') return out(badRequest, { error: 'unknown' });
    const b = await body(request);
    const nrn = String(b && b.nrn || '').replace(/\D/g, '');
    if (nrn.length !== 10) return out(badRequest, { error: 'NRN must have 10 digits', code: 'bad_nrn' });
    const ip = (request.headers['x-forwarded-for'] || 'ip').split(',')[0];
    if (await limited('ip:' + ip, 20)) return out(forbidden, { error: 'Too many tries. Please call 230-6120.', code: 'rate' });

    const h = await nrnHash(nrn);
    // 1. Already enrolled?
    const existing = (await wixData.query('KynCodes').eq('nrnHash', h).limit(1).find(OPT)).items[0];
    if (existing) return out(forbidden, { error: 'exists', code: 'exists' });
    // 2. On an eligible plan? (insurer's member list, hashed)
    const elig = (await wixData.query('KynEligible').eq('nrnHash', h).limit(1).find(OPT)).items[0];
    if (!elig) return out(forbidden, { error: 'not_eligible', code: 'not_eligible' });
    // 3. A family member must be added by a main member who is already enrolled
    if (b.familyOf) {
      const head = (await wixData.query('KynCodes').eq('code', b.familyOf).limit(1).find(OPT)).items[0];
      if (!head || !['assigned', 'activated'].includes(head.status)) return out(forbidden, { error: 'bad_family', code: 'bad_family' });
    }
    // 4. Take the next available code. Re-read after writing to guard against two phones taking the same code.
    for (let attempt = 0; attempt < 5; attempt++) {
      const pick = (await wixData.query('KynCodes').eq('status', 'available').limit(5).find(OPT)).items;
      if (!pick.length) return out(serverError, { error: 'No codes left in the pool', code: 'empty_pool' });
      const c = pick[Math.floor(Math.random() * pick.length)];
      const stamp = crypto.randomBytes(8).toString('hex');
      await wixData.update('KynCodes', { ...c, status: 'assigned', nrnHash: h, role: String(b.role || 'main').slice(0, 40),
        familyOf: b.familyOf || null, plan: elig.plan, tier: elig.tier, assignedAt: new Date(), claimStamp: stamp }, OPT);
      const check = await wixData.get('KynCodes', c._id, OPT);
      if (check && check.claimStamp === stamp) return out(ok, { code: c.code, plan: elig.plan, tier: elig.tier });
    }
    return out(serverError, { error: 'busy', code: 'busy' });
  } catch (e) { console.error(e); return out(serverError, { error: 'server' }); }
}

/* POST /_functions/activated : background notice from the app */
export async function post_activated(request) {
  try {
    const b = await body(request);
    if (!b || !codeOK(b.code)) return out(badRequest, { error: 'bad code' });
    const c = (await wixData.query('KynCodes').eq('code', b.code).limit(1).find(OPT)).items[0];
    if (!c) return out(badRequest, { error: 'unknown code' });
    if (c.status === 'void') return out(forbidden, { error: 'void' });
    if (c.status !== 'activated') {
      await wixData.update('KynCodes', { ...c, status: 'activated', activatedAt: new Date(b.at || Date.now()), app: String(b.app || '').slice(0, 20) }, OPT);
    }
    return out(ok, { ok: true });   // repeat notices are harmless
  } catch (e) { console.error(e); return out(serverError, { error: 'server' }); }
}

/* POST /_functions/stats : for the agent dashboard (admin key required) */
export async function post_stats(request) {
  const key = await getSecret('KYN_ADMIN_KEY');
  if (request.headers['x-kyn-admin'] !== key) return out(forbidden, { error: 'no' });
  const count = s => wixData.query('KynCodes').eq('status', s).count(OPT);
  const [available, invited, assigned, activated] = await Promise.all([count('available'), count('invited'), count('assigned'), count('activated')]);
  const since = new Date(Date.now() - 48 * 3600e3);
  const overdue = await wixData.query('KynCodes').eq('status', 'assigned').lt('assignedAt', since).count(OPT);
  const expired = await wixData.query('KynCodes').eq('status', 'invited').lt('expiresAt', new Date()).count(OPT);
  return out(ok, { available, invited, invitedExpired: expired, assigned, activated, overdue48h: overdue });
}
