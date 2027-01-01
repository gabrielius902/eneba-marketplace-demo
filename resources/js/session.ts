import { useEffect, useRef, useState } from 'react';

export type User = { id: number; name: string; email: string };
export type Item = {
    id: number; title: string; seller: string; edition: string; region: string; platform: string;
    cover: string; price: number; quantity: number; available: boolean; limit: number; reason: string | null;
};
export type Cart = { items: Item[]; ready: boolean; total: number; remaining: number; notice: string | null };
export type Order = { id: number; status: string; total: number; created_at: string | null };

export class SessionError extends Error {
    constructor(public status: number, message: string) { super(message); }
}

export async function api<T>(path: string, method = 'GET', body?: object): Promise<T> {
    const cookie = document.cookie.split('; ').find(part => part.startsWith('XSRF-TOKEN='));
    const response = await fetch('/api/' + path, {
        method, cache: 'no-store',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? ''),
        },
        body: body && JSON.stringify(body),
    });
    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        const message = response.status === 419 ? 'Session expired. Refresh the page and try again.'
            : response.status === 429 ? 'Too many attempts. Try again in a minute.'
            : response.status === 422 ? Object.values(data.errors ?? {}).flat().join(' ')
            : response.status === 401 ? 'Please log in again.'
            : 'Could not complete the request. Refresh and try again.';
        throw new SessionError(response.status, message);
    }
    return response.json();
}

export function useCart(checkout: boolean) {
    const [cart, setCart] = useState<Cart>();
    const [error, setError] = useState('');
    const changed = useRef(false);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        let current = true;
        changed.current = false;
        api<Cart>(checkout ? 'checkout' : 'cart').then(value => {
            if (current && !changed.current) setCart(value);
        }).catch(reason => {
            if (!current || changed.current) return;
            if (checkout && reason instanceof SessionError && reason.status === 401) {
                window.location.replace('/login?next=/checkout');
                return;
            }
            setError('Cart unavailable. Refresh to try again.');
        });
        return () => { current = false; };
    }, [checkout]);

    async function change(method: 'POST' | 'PATCH' | 'DELETE', id: number, quantity?: number) {
        if (busy) return;
        changed.current = true;
        setBusy(true);
        setError('');
        try {
            const path = method === 'POST' ? 'cart/items' : 'cart/items/' + id;
            setCart(await api<Cart>(path, method, { offer_id: id, quantity }));
        } catch (reason) {
            setError(reason instanceof SessionError ? reason.message : 'Unable to update your cart.');
            const fresh = await api<Cart>('cart').catch(() => undefined);
            setCart(fresh);
        } finally {
            setBusy(false);
        }
    }

    return { cart, change, error, busy };
}
