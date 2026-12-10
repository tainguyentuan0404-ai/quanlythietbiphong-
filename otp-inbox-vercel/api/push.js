import { LABELS, sameSecret, saveMessage } from './_store.js';

export async function POST(request) {
    const auth = request.headers.get('authorization') ?? '';
    if (!sameSecret(auth.replace(/^Bearer /, ''), process.env.OTP_PUSH_TOKEN)) {
        return new Response('Not Found', { status: 404 });
    }

    const body = await request.json().catch(() => ({}));
    const email = String(body.email ?? '').toLowerCase();
    const purpose = String(body.purpose ?? '');
    const code = String(body.code ?? '');
    if (!/^dh(sv|gv)\d+@gmail\.com$/.test(email) || email.length > 254 || !(purpose in LABELS) || !/^\d{6}$/.test(code)) {
        return new Response('Unprocessable', { status: 422 });
    }

    await saveMessage({ email, purpose, code, at: Date.now() });
    return new Response(null, { status: 204 });
}
