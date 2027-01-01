import { useLocation, useMatch, useNavigate, useSearchParams } from 'react-router';
import { CatalogPage, ProductPage } from './CatalogPage';
import { useEffect, useRef, useState } from 'react';
import { Info, X } from 'lucide-react';
import Header from './Header';
import { AccountMenu, AuthPage, CartContents, DemoLogin, PrivatePage } from './Account';
import { OrderDetails } from './Payment';
import { api, useCart, type User } from './session';
import ProductCard from './ProductCard';
import { Showcase } from './Showcase';
import { categoryUrl, type Game, type Home, type Offer } from './catalog';

type Panel = 'cart' | 'account' | 'favorites' | 'info';


export default function Storefront() {
    const [home, setHome] = useState<Home>();
    const [failed, setFailed] = useState(false);
    const navigate = useNavigate();
    const location = useLocation();
    const [params] = useSearchParams();
    const product = useMatch('/products/:slug');
    const order = useMatch('/orders/:id');
    const browsing = useMatch('/store');
    const [panel, setPanel] = useState<Panel | null>(null);
    const [favorites, setFavorites] = useState<number[]>(() => {
        try {
            const ids: unknown = JSON.parse(sessionStorage.getItem('favoriteProducts') ?? '[]');
            return Array.isArray(ids) ? ids.filter(Number.isSafeInteger) : [];
        } catch { return []; }
    });
    useEffect(() => {
        try { sessionStorage.setItem('favoriteProducts', JSON.stringify(favorites)); }
        catch { /* Keep in-memory favorites when browser storage is disabled. */ }
    }, [favorites]);
    const cart = useCart(location.pathname === '/checkout');
    const [user, setUser] = useState<User | null>(null);
    const path = location.pathname;
    const authForm = path === '/login' || path === '/register';
    const privatePage = path === '/checkout' || path === '/orders';
    const dialog = useRef<HTMLDialogElement>(null);

    useEffect(() => {
        if (document.getElementById('root')?.dataset.authenticated === '1') {
            api<User>('me').then(setUser).catch(() => setUser(null));
        }
        function restore(event: PageTransitionEvent) {
            if (event.persisted) window.location.reload();
        }
        window.addEventListener('pageshow', restore);
        return () => window.removeEventListener('pageshow', restore);
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        fetch('/api/home', { signal: controller.signal })
            .then(response => {
                if (!response.ok) throw new Error();
                return response.json();
            })
            .then(setHome)
            .catch(() => { if (!controller.signal.aborted) setFailed(true); });
        return () => controller.abort();
    }, []);

    useEffect(() => {
        if (panel) dialog.current?.showModal();
        else dialog.current?.close();
    }, [panel]);

    useEffect(() => {
        setPanel(null);
        window.scrollTo(0, 0);
    }, [location]);

    function choose(name: string) {
        navigate(categoryUrl(home?.filters.find(filter => filter.name === name)));
    }

    function open(game: Game) {
        setPanel(null);
        navigate('/products/' + game.slug);
    }

    function add(_game: Game, offer: Offer) {
        void cart.change('POST', offer.id, 1);
        setPanel('cart');
    }

    const games = home?.products ?? [];
    const byId = new Map(games.map(game => [game.id, game]));
    const panelTitle = panel && { cart: 'Cart', favorites: 'Favorites', account: 'Account', info: 'About this demo' }[panel];

    function renderCard(game: Game) {
        return <ProductCard key={game.id} product={game}
            onOpen={() => open(game)} onAdd={() => add(game, game.offers[0])}
            favorite={favorites.includes(game.id)}
            onFavorite={() => setFavorites(ids => ids.includes(game.id)
                ? ids.filter(id => id !== game.id) : [...ids, game.id])} />;
    }

    function productGrid(key: string, heading: string, items: Game[]) {
        if (!items.length) return null;
        return (
            <section key={key} className="wrap catalog">
                <div className="catalog-heading">
                    <h2>{heading}</h2>
                    {key === 'recommended' && <button aria-label="About recommendations" onClick={() => setPanel('info')}><Info size={17}/></button>}
                </div>
                <div className="games">{items.map(renderCard)}</div>
            </section>
        );
    }

    return <>
        <Header categories={home?.categories ?? []} query={params.get('q') ?? ''} onCategory={choose}
            signedIn={Boolean(user)} count={cart.cart?.items.reduce((sum, item) => sum + item.quantity, 0) ?? 0}
            onPanel={setPanel} />
        <main className="storefront">
            {user && location.hash === '#welcome' && <aside className="wrap demo-welcome">
                <DemoLogin login={user.email} label="Save your demo login"/>
                <p>You’ll need this login and your password to return. You can find it under Account while signed in.</p>
            </aside>}
            {authForm ? <AuthPage key={path} register={path === '/register'} next={params.get('next')}/>
                : order?.params.id ? <OrderDetails key={path} id={order.params.id}/>
                : privatePage ? <PrivatePage key={path} orders={path === '/orders'} cart={cart.cart} cartError={cart.error}
                    busy={cart.busy} edit={() => setPanel('cart')}/>
                : failed ? <section role="alert" className="wrap empty">
                Could not load games. <button className="primary" onClick={() => window.location.reload()}>Retry</button>
            </section> : !home ? <div className="wrap empty" role="status">Loading games…</div> : product?.params.slug
                ? <ProductPage slug={product.params.slug} add={add}/>
                : browsing ? <CatalogPage games={games} renderCard={renderCard}/>
                : home.blocks.map(block => {
                    if (block.productIds.length) {
                        const items = block.productIds.map(id => byId.get(id)).filter(game => game !== undefined);
                        return productGrid(block.type, block.heading, items);
                    }
                    return <Showcase key={block.type} home={home} block={block}
                        choose={choose} open={id => { const game = byId.get(id); if (game) open(game); }} />;
                })}
        </main>
        <footer className="market-footer">
            <div className="wrap">
                <strong>Eneba · Internship demo</strong>
                <span>English EU | EUR</span>
                <button onClick={() => setPanel('info')}>About this demo</button>
                <button onClick={() => window.scrollTo(0, 0)}>Back to top ↑</button>
            </div>
        </footer>
        <dialog ref={dialog} className="market-dialog" aria-labelledby="dialog-title" onClose={() => setPanel(null)}>
            <button className="dismiss" aria-label="Close" onClick={() => setPanel(null)}><X/></button>
            <h2 id="dialog-title">{panelTitle}</h2>
            {panel === 'info' && <p>This internship demo uses sample games, offers and recommendations. Prices and cashback are illustrative. No real purchases or keys.</p>}
            {panel === 'account' && <AccountMenu user={user}/>}
            {panel === 'favorites' && (failed ? <p>Unable to load favorites. Please refresh.</p>
                : !home ? <p>Loading favorites…</p>
                : !favorites.some(id => byId.has(id)) ? <p>No favorites yet.</p>
                : games.filter(g => favorites.includes(g.id)).map(g =>
                    <div className="flex items-center gap-2" key={g.id}>
                        <button className="saved" onClick={() => open(g)}>{g.title}</button>
                        <button className="p-3" aria-label={'Remove favorite ' + g.title}
                            onClick={() => setFavorites(ids => ids.filter(id => id !== g.id))}><X size={18}/></button>
                    </div>))}
            {panel === 'cart' && <CartContents {...cart}/>}
        </dialog>
    </>;
}
