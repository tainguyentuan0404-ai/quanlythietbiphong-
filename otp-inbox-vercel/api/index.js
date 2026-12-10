import { LABELS, recentMessages, sameSecret } from './_store.js';

const e = (value) => String(value).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]);

const STYLE = 'body{margin:0;font:15px/1.4 system-ui,sans-serif;background:#f1f3f4;color:#202124}'
    + 'header{background:#fff;border-bottom:1px solid #dadce0;padding:14px 20px;font-size:18px;font-weight:600}'
    + 'main{max-width:640px;margin:20px auto;padding:0 12px}ul{list-style:none;margin:0;padding:0}'
    + 'li{background:#fff;border:1px solid #dadce0;border-radius:10px;padding:14px 16px;margin-bottom:10px}'
    + 'li div{display:flex;justify-content:space-between}time,span{color:#5f6368}'
    + 'code{display:block;margin-top:8px;font-size:28px;font-weight:700;letter-spacing:6px}';

const HEADERS = { 'Cache-Control': 'no-store', 'X-Robots-Tag': 'noindex' };

export async function GET(request) {
    const [, encoded = ''] = (request.headers.get('authorization') ?? '').split(' ');
    const password = Buffer.from(encoded, 'base64').toString().split(':').slice(1).join(':');
    if (!sameSecret(password, process.env.OTP_INBOX_PASSWORD)) {
        return new Response('Unauthorized', { status: 401, headers: { ...HEADERS, 'WWW-Authenticate': 'Basic realm="otp", charset="UTF-8"' } });
    }

    const items = (await recentMessages()).map((m) => {
        const time = new Date(m.at).toLocaleTimeString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', hour12: false });
        return `<li><div><strong>${e(LABELS[m.purpose] ?? m.purpose)}</strong><time>${time}</time></div><span>${e(m.email)}</span><code>${e(m.code)}</code></li>`;
    }).join('');
    const list = items === '' ? '<p>Chưa có mã nào.</p>' : `<ul>${items}</ul>`;

    return new Response('<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        + `<meta http-equiv="refresh" content="5"><title>Hộp thư OTP</title><style>${STYLE}</style></head>`
        + `<body><header>Hộp thư OTP</header><main>${list}</main></body></html>`, { headers: { ...HEADERS, 'Content-Type': 'text/html; charset=utf-8' } });
}
