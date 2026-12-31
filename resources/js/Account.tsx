import { useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { Minus, Plus, Trash2 } from 'lucide-react';
import { Price } from './ProductCard';
import { Payment } from './Payment';
import { api, SessionError, type Cart, type Order, type User, type useCart } from './session';
import '../css/account.css';

export function AuthPage({ register, next }: { register: boolean; next: string | null }) {
    const [error, setError] = useState('');
    const [pending, setPending] = useState(false);
    const destination = next && /^\/(checkout|orders(?:\/[1-9]\d{0,17})?)$/.test(next) ? next : '/';
    const target = destination === '/' ? '' : '?next=' + encodeURIComponent(destination);

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setPending(true);
        setError('');
        try {
            await api<User>(register ? 'register' : 'login', 'POST', Object.fromEntries(new FormData(event.currentTarget)));
            window.location.replace(destination);
        } catch (reason) {
            setError(reason instanceof SessionError ? reason.message : 'Unable to connect. Try again.');
            setPending(false);
        }
    }

    return <section className="auth-box">
        <h1>{register ? 'Create account' : 'Log in'}</h1>
        <p>Internship demo. Use a test email and a unique demo password.</p>
        <form onSubmit={submit}>
            {register && <label>Display name<input name="name" autoComplete="nickname" required maxLength={80}/></label>}
            <label>Email<input type="email" name="email" autoComplete="email" required maxLength={254}/></label>
            <label>Password<input type="password" name="password" autoComplete={register ? 'new-password' : 'current-password'}
                required minLength={register ? 8 : undefined} maxLength={72}/></label>
            {register && <label>Confirm password<input type="password" name="password_confirmation"
                autoComplete="new-password" required minLength={8} maxLength={72}/></label>}
            {error && <p role="alert">{error}</p>}
            <button disabled={pending} className="primary">{register ? 'Register' : 'Log in'}</button>
        </form>
        <Link to={(register ? '/login' : '/register') + target}>{register ? 'Already registered? Log in' : 'Create account'}</Link>
    </section>;
}

export function AccountMenu({ user }: { user: User | null }) {
    const [failed, setFailed] = useState(false);
    async function logout() {
        try {
            await api('logout', 'POST');
            window.location.replace('/');
        } catch { setFailed(true); }
    }
    return <div className="account-menu">{user ? <>
        <strong>{user.name}</strong>
        <Link className="primary" to="/orders">Order history</Link>
        <button onClick={logout}>Sign out</button>
        {failed && <p role="alert">Could not sign out. Refresh and try again.</p>}
    </> : <>
        <Link className="primary" to="/login">Log in</Link>
        <Link to="/register">Register</Link>
    </>}</div>;
}

export function CartContents({ cart, busy, error, change }: ReturnType<typeof useCart>) {
    return <>
        {error && <p role="alert">{error}</p>}
        {!cart ? !error && <p>Loading cart…</p> : !cart.items.length ? <p>Your cart is empty</p> : <>
            {cart.items.map(item => <div className="cart-item" key={item.id}>
                <img alt="" src={item.cover}/>
                <div className="grow">
                    <strong>{item.title} · {item.edition}</strong>
                    <div>{item.platform} · {item.region}</div>
                    <div>{item.seller} · <Price price={item.price}/></div>
                    {!item.available && <div role="alert">Unavailable quantity. {item.limit} available.</div>}
                    <div className="quantity">
                        <button aria-label="Decrease quantity" disabled={busy || item.quantity <= 1 || !item.limit}
                            onClick={() => change('PATCH', item.id, Math.min(item.limit, item.quantity - 1))}><Minus size={16}/></button>
                        {item.quantity}
                        <button aria-label="Increase quantity" disabled={busy || item.quantity >= item.limit}
                            onClick={() => change('PATCH', item.id, item.quantity + 1)}><Plus size={16}/></button>
                    </div>
                </div>
                <button disabled={busy} aria-label={'Remove ' + item.title} onClick={() => change('DELETE', item.id)}><Trash2 size={20}/></button>
            </div>)}
            <p>Total <Price price={cart.total}/></p>
            {cart.ready && !busy && <a className="primary block text-center" href="/checkout">Checkout</a>}
        </>}
    </>;
}

export function PrivatePage({ orders, cart, cartError, busy }: { orders: boolean; cart?: Cart; cartError: string; busy: boolean }) {
    const [history, setHistory] = useState<Order[]>();
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        if (!orders) return;
        api<Order[]>('orders').then(setHistory).catch(reason => {
            if (reason instanceof SessionError && reason.status === 401) {
                window.location.replace('/login?next=/orders');
            } else setFailed(true);
        });
    }, [orders]);

    return <section className="wrap private-page">
        <h1>{orders ? 'Order history' : 'Review your order'}</h1>
        {failed ? <p role="alert">Unable to load. Please refresh.</p> : orders ? (
            !history ? <p>Loading…</p> : history.length ? history.map(order =>
                <div key={order.id}>
                    <div className="order-heading"><strong>Order #{order.id}</strong><Price price={order.total}/></div>
                    <span className="order-status">{order.status}</span>
                    {order.status === 'completed' && <Link className="block mt-2" to={'/orders/' + order.id}>View digital keys</Link>}
                </div>
            ) : <p>No orders yet.</p>
        ) : !cart ? <p>{cartError || 'Loading…'}</p> : !cart.items.length ? <p>Your cart is empty</p> : <>
            {cart.items.map(item => <div className="review-item" key={item.id}>
                <img alt="" src={item.cover}/>
                <div>
                    <strong>{item.title} · {item.edition}</strong>
                    <p>{item.platform} · {item.region}</p>
                    <p>Sold by {item.seller}</p>
                    <div className="order-heading">
                        <span>{item.quantity} × <Price price={item.price}/></span>
                        {item.available ? <Price price={item.quantity * item.price}/> : 'Unavailable'}
                    </div>
                </div>
            </div>)}
            {cart.ready ? <p className="order-heading order-total">Total <Price price={cart.total}/></p> : <p>Check your cart before continuing.</p>}
            {cart.ready && <Payment key={JSON.stringify(cart.items)} cart={cart} busy={busy}/>}
        </>}
        <Link to="/store">Continue shopping</Link>
    </section>;
}
