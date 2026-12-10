import { createHash, timingSafeEqual } from 'node:crypto';

const KEY = 'otp:messages';

export const LABELS = { register: 'Đăng ký', password_reset: 'Quên mật khẩu', password_change: 'Đổi mật khẩu' };

export function sameSecret(given, expected) {
    if (!expected) {
        return false;
    }
    const a = createHash('sha256').update(String(given ?? '')).digest();
    const b = createHash('sha256').update(expected).digest();
    return timingSafeEqual(a, b);
}

async function redis(commands) {
    const url = process.env.KV_REST_API_URL || process.env.UPSTASH_REDIS_REST_URL;
    const token = process.env.KV_REST_API_TOKEN || process.env.UPSTASH_REDIS_REST_TOKEN;
    const response = await fetch(`${url}/pipeline`, {
        method: 'POST',
        headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
        body: JSON.stringify(commands),
    });
    if (!response.ok) {
        throw new Error(`redis ${response.status}`);
    }
    return response.json();
}

export async function saveMessage(message) {
    await redis([['LPUSH', KEY, JSON.stringify(message)], ['LTRIM', KEY, '0', '49'], ['EXPIRE', KEY, '900']]);
}

export async function recentMessages(now = Date.now()) {
    const [{ result }] = await redis([['LRANGE', KEY, '0', '49']]);
    return (result ?? [])
        .map((item) => JSON.parse(item))
        .filter((m) => now - m.at <= 600000)
        .slice(0, 20);
}
