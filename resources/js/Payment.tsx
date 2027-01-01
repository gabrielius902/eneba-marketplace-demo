import { useEffect, useState } from 'react';
import { CircleCheck, Copy } from 'lucide-react';
import { Link } from 'react-router';
import { api, SessionError, type Cart, type Order } from './session';
import { Price } from './ProductCard';

type Receipt = Order & {
    items: { title: string; seller_name: string; quantity: number; price: number; keys: string[] }[];
};

export function Payment({ cart, busy }: { cart: Cart; busy: boolean }) {
    const [pending, setPending] = useState(false);
    const [message, setMessage] = useState('');
    const [stale, setStale] = useState(false);
    const [retry, setRetry] = useState<string>();

    async function pay(outcome: 'approve' | 'decline') {
        if (pending || busy) return;
        setPending(true);
        setMessage('');
        const items = cart.items.map(({ id, quantity, price }) => ({ offer_id: id, quantity, price }));
        try {
            const token = retry ?? crypto.randomUUID();
            if (outcome === 'approve') setRetry(token);
            const receipt = await api<{ id: number }>('checkout', 'POST', { token, outcome, items });
            window.location.replace('/orders/' + receipt.id);
        } catch (reason) {
            if (reason instanceof SessionError && reason.status === 401) {
                window.location.replace('/login?next=/checkout');
                return;
            }
            if (reason instanceof SessionError && reason.status === 402) {
                setMessage('Simulated payment declined. Your cart is unchanged.');
            } else if (reason instanceof SessionError && [422, 429].includes(reason.status)) {
                if (reason.status === 422) setRetry(undefined);
                setMessage(reason.message);
            } else if (reason instanceof SessionError && reason.status === 419) {
                setStale(true);
                setMessage(reason.message);
            } else if (reason instanceof SessionError && reason.status === 409) {
                setStale(true);
                setMessage('Your cart, prices or stock changed. Refresh to review the latest offer.');
            } else {
                setMessage('Payment could not be confirmed. Retry or check your order history.');
            }
            setPending(false);
        }
    }

    return <div className="payment">
        <h2>Simulated payment</h2>
        <p>No money will be charged. Demo keys cannot be redeemed.</p>
        <p>Per account, you can buy 2 keys per seller offer and 5 in total over any 24 hours.</p>
        {message && <p role="alert">{message}</p>}
        {stale ? <button className="primary" onClick={() => window.location.reload()}>Refresh review</button> : <>
            <button disabled={pending || busy} className="primary" onClick={() => pay('approve')}>
                {pending ? 'Processing…' : retry ? 'Retry payment' : 'Simulate successful payment'}
            </button>
            {!retry && <button className="decline" disabled={pending || busy} onClick={() => pay('decline')}>
                Simulate decline
            </button>}
        </>}
        <Link to="/orders">Order history</Link>
    </div>;
}

function DigitalKey({ code, number }: { code: string; number: number }) {
    const [feedback, setFeedback] = useState('');
    async function copy() {
        try {
            await navigator.clipboard.writeText(code);
            setFeedback('Copied');
        } catch {
            setFeedback('Select the key and copy it manually.');
        }
    }

    return <div className="digital-key">
        <code>{code}</code>
        <button type="button" aria-label={'Copy key ' + number} onClick={copy}><Copy size={18}/></button>
        <span role="status">{feedback}</span>
    </div>;
}

export function OrderDetails({ id }: { id: string }) {
    const [order, setOrder] = useState<Receipt>();
    const [error, setError] = useState('');
    useEffect(() => {
        let current = true;
        api<Receipt>('orders/' + id).then(data => { if (current) setOrder(data); }).catch(reason => {
            if (!current) return;
            if (reason instanceof SessionError && reason.status === 401) {
                window.location.replace('/login?next=/orders/' + id);
                return;
            }
            setError(reason instanceof SessionError && reason.status === 404
                ? 'Order not found.' : 'Unable to load your order. Please refresh.');
        });
        return () => { current = false; };
    }, [id]);

    return <section className="wrap private-page">
        <Link to="/orders">← Order history</Link>
        {!order ? <p role="status">{error || 'Loading order…'}</p> : <>
            <h1 className="receipt-heading"><CircleCheck aria-hidden="true"/>Order #{order.id} complete</h1>
            <p>Simulated payment · No real charge. These demo keys cannot be redeemed.</p>
            {order.items.map((item, index) => <div className="receipt-line" key={index}>
                <strong>{item.title}</strong>
                <p>{item.seller_name} · {item.quantity} × <Price price={item.price}/></p>
                <h2>Digital keys</h2>
                {item.keys.map((code, unit) => <DigitalKey key={unit} code={code} number={unit + 1}/>)}
            </div>)}
            <p className="order-heading order-total">Total <Price price={order.total}/></p>
            <Link to="/store">Continue shopping</Link>
        </>}
    </section>;
}
