/**
 * Cloudflare Email Worker → Zonely built-in mail.
 *
 * The app deploys this Worker automatically (Admin → Mail server). Two ways to deliver:
 *  - push: when ZONELY_PUSH is "1", each message is POSTed (signed) to ZONELY_URL, the public
 *          https address of the site.
 *  - pull: the message is stored in the MAIL_QUEUE Workers KV namespace and the app fetches it
 *          through the Cloudflare API every minute. This works even when the site is not public
 *          (local PC, private network). Push falls back to pull when the site does not answer.
 *
 * Bindings: ZONELY_URL (text), ZONELY_SECRET (secret), ZONELY_PUSH (text, "1" or "0"),
 *           MAIL_QUEUE (KV namespace, optional), FALLBACK_EMAIL (text, optional).
 */
export default {
  async email(message, env) {
    const raw = await new Response(message.raw).arrayBuffer();
    if (raw.byteLength > 25 * 1024 * 1024) {
      message.setReject('Message too large');
      return;
    }

    let ok = false;
    if (env.ZONELY_PUSH === '1' && env.ZONELY_URL) {
      const ts = Math.floor(Date.now() / 1000).toString();
      const enc = new TextEncoder();
      const key = await crypto.subtle.importKey('raw', enc.encode(env.ZONELY_SECRET), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
      const prefix = enc.encode(ts + '.');
      const signed = new Uint8Array(prefix.length + raw.byteLength);
      signed.set(prefix, 0);
      signed.set(new Uint8Array(raw), prefix.length);
      const sig = [...new Uint8Array(await crypto.subtle.sign('HMAC', key, signed))].map((b) => b.toString(16).padStart(2, '0')).join('');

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
    }

    if (!ok && env.MAIL_QUEUE) {
      // Pull mode: keep the message until the app fetches it (kept 14 days at most).
      const id = 'msg:' + Date.now().toString().padStart(15, '0') + ':' + crypto.randomUUID();
      try {
        await env.MAIL_QUEUE.put(id, raw, { expirationTtl: 14 * 86400, metadata: { to: message.to, from: message.from } });
        ok = true;
      } catch (e) { /* KV unavailable */ }
    }

    if (!ok) {
      if (env.FALLBACK_EMAIL) await message.forward(env.FALLBACK_EMAIL);
      else message.setReject('Temporary delivery problem, please retry later');
    }
  },
};
