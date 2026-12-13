/**
 * Cloudflare Email Worker → Zonely built-in mail.
 *
 * Use when your host cannot pipe mail into the app (e.g. Hostinger hPanel).
 * 1. Cloudflare dashboard → Workers & Pages → Create → "Hello World" worker → paste this file → Deploy.
 * 2. Worker → Settings → Variables and Secrets:
 *      ZONELY_URL     = https://your-site.com/api/v1/inbound/raw/<mail-provider-profile-id>
 *      ZONELY_SECRET  = <Inbound signing secret of that profile>   (type: Secret)
 *      FALLBACK_EMAIL = (optional) a verified address to forward to when the app is unreachable
 * 3. Each customer domain zone → Email → Email Routing → enable → Routing rules → Catch-all → "Send to a Worker" → this worker.
 *    Cloudflare adds its own MX/SPF records for Email Routing when you enable it.
 */
export default {
  async email(message, env) {
    const raw = await new Response(message.raw).arrayBuffer();
    if (raw.byteLength > 25 * 1024 * 1024) {
      message.setReject('Message too large');
      return;
    }
    const ts = Math.floor(Date.now() / 1000).toString();
    const enc = new TextEncoder();
    const key = await crypto.subtle.importKey('raw', enc.encode(env.ZONELY_SECRET), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
    const prefix = enc.encode(ts + '.');
    const signed = new Uint8Array(prefix.length + raw.byteLength);
    signed.set(prefix, 0);
    signed.set(new Uint8Array(raw), prefix.length);
    const sig = [...new Uint8Array(await crypto.subtle.sign('HMAC', key, signed))].map((b) => b.toString(16).padStart(2, '0')).join('');

    let ok = false;
    for (let attempt = 0; attempt < 3 && !ok; attempt++) {
      try {
        const res = await fetch(env.ZONELY_URL, {
          method: 'POST',
          headers: { 'Content-Type': 'message/rfc822', 'Accept': 'application/json', 'X-Zonely-Timestamp': ts, 'X-Zonely-Signature': sig, 'X-Zonely-Recipient': message.to },
          body: raw,
        });
        ok = res.status === 202;
        if (res.status === 401 || res.status === 413) break; // configuration problem / too big: retrying will not help
      } catch (e) { /* network error: retry */ }
    }
    if (!ok) {
      if (env.FALLBACK_EMAIL) await message.forward(env.FALLBACK_EMAIL);
      else message.setReject('Temporary delivery problem, please retry later');
    }
  },
};
