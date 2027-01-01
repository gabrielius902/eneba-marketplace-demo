import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Link, useSearchParams } from 'react-router';
import { ChevronLeft, ChevronRight, SlidersHorizontal, X } from 'lucide-react';
import { Price, SellerRow } from './ProductCard';
import type { Game, Offer, Results } from './catalog';
import '../css/catalog.css';

function useResource<T>(url: string): { data?: T; error?: number } {
    const [result, setResult] = useState<{ url: string; data?: T; error?: number }>();
    useEffect(() => {
        const controller = new AbortController();
        fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' } })
            .then(async response => {
                if (!response.ok) {
                    if (!controller.signal.aborted) setResult({ url, error: response.status });
                    return;
                }
                const data = await response.json();
                if (!controller.signal.aborted) setResult({ url, data });
            })
            .catch(() => { if (!controller.signal.aborted) setResult({ url, error: 500 }); });
        return () => controller.abort();
    }, [url]);
    return result?.url === url ? result : {};
}

function Feedback({ error }: { error?: number }) {
    if (!error) return <p role="status" className="empty">Loading…</p>;
    return <div role="alert" className="empty">
        {error === 404 ? 'Product not found.' : error === 422 ? 'Check your filters and price range.' : 'Unable to load games.'}
        {' '}<Link className="underline" to="/store">Browse all games</Link>
        {error >= 500 && <button className="primary" onClick={() => location.reload()}>Retry</button>}
    </div>;
}

function euros(cents: string | null) {
    return cents === null ? '' : (Number(cents) / 100).toFixed(2);
}

export function CatalogPage({ games, renderCard }: { games: Game[]; renderCard: (game: Game) => ReactNode }) {
    const [params, setParams] = useSearchParams();
    const { data, error } = useResource<Results>('/api/products?' + params);
    const [expanded, setExpanded] = useState(false);
    const prices = useRef<HTMLFormElement>(null);
    const activeFilters = [
        ['platform', params.get('platform')],
        ['region', params.get('region')],
        ['min', params.get('min') && 'From €' + euros(params.get('min'))],
        ['max', params.get('max') && 'Up to €' + euros(params.get('max'))],
        ['discount', params.get('discount') === '1' ? 'Deals only' : null],
    ] as const;

    function update(changes: Record<string, string>) {
        const next = new URLSearchParams(params);
        next.delete('page');
        for (const [key, value] of Object.entries(changes)) {
            if (value) next.set(key, value);
            else next.delete(key);
        }
        setParams(next);
    }

    return <div className="wrap shop">
        <p className="crumbs"><Link to="/">Home</Link> / Store</p>
        <h1>{params.get('q') ? 'Results for “' + params.get('q') + '”' : 'Games'}</h1>
        <div className="browse-layout">
            <button className="toggle-filters" aria-expanded={expanded} onClick={() => setExpanded(!expanded)}>
                <SlidersHorizontal size={18}/> Filters
            </button>
            <aside className={expanded ? 'filters expanded' : 'filters'}>
                <div className="flex items-center justify-between"><strong>Filters</strong>
                    <button className="underline" onClick={() => {
                        prices.current?.reset();
                        update({ platform: '', region: '', min: '', max: '', discount: '' });
                    }}>Clear filters</button>
                </div>
                {(['platform', 'region'] as const).map(field => <label key={field}>
                    {field === 'platform' ? 'Platform' : 'Region'}
                    <select value={params.get(field) ?? ''} onChange={event => update({ [field]: event.target.value })}>
                        <option value="">All</option>
                        {[...new Set(games.map(game => game[field]))].sort().map(value =>
                            <option key={value}>{value}</option>)}
                    </select>
                </label>)}
                <form ref={prices} key={JSON.stringify([params.get('min'), params.get('max')])} onSubmit={event => {
                    event.preventDefault();
                    const values = new FormData(event.currentTarget);
                    const cents = (field: string) => values.get(field) ? String(Math.round(Number(values.get(field)) * 100)) : '';
                    update({ min: cents('min'), max: cents('max') });
                }}>
                    <fieldset><legend>Price (€)</legend>
                        <div className="flex gap-2">
                            {['min', 'max'].map(name => <input key={name} type="number" step="0.01" min="0" max="21474836.47"
                                aria-label={name === 'min' ? 'Minimum price' : 'Maximum price'}
                                name={name} defaultValue={euros(params.get(name))} placeholder={name === 'min' ? 'Min' : 'Max'} />)}
                        </div>
                    </fieldset>
                    <button className="primary">Apply price</button>
                </form>
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={params.get('discount') === '1'}
                        onChange={event => update({ discount: event.target.checked ? '1' : '' })}/> Deals only
                </label>
            </aside>
            <section className="min-w-0">
                {activeFilters.some(([, label]) => label) && <div className="active-filters">
                    {activeFilters.map(([field, label]) => label && <button key={field}
                        aria-label={'Remove filter ' + label} onClick={() => update({ [field]: '' })}>
                        {label}<X size={15} aria-hidden="true"/>
                    </button>)}
                </div>}
                <div className="sort-bar">
                    <strong aria-live="polite">{data ? data.total + (data.total === 1 ? ' result' : ' results') : 'Games'}</strong>
                    <select aria-label="Sort games" value={params.get('sort') ?? 'relevance'}
                        onChange={event => update({ sort: event.target.value })}>
                        <option value="relevance">Relevance</option>
                        <option value="price_asc">Price low to high</option>
                        <option value="price_desc">Price high to low</option>
                        <option value="title">Title A–Z</option>
                        <option value="newest">Newest releases</option>
                    </select>
                </div>
                {!data ? <Feedback error={error}/> : <>
                    {!data.products.length && <p role="status">No games found. <Link className="underline" to="/store">Reset all</Link></p>}
                    <div className="games">{data.products.map(renderCard)}</div>
                    {data.pages > 1 && <nav aria-label="Pagination" className="pagination">
                        <button aria-label="Previous page" disabled={data.page <= 1}
                            onClick={() => update({ page: String(data.page - 1) })}><ChevronLeft/></button>
                        <span>Page {data.page} of {data.pages}</span>
                        <button aria-label="Next page" disabled={data.page >= data.pages}
                            onClick={() => update({ page: String(data.page + 1) })}><ChevronRight/></button>
                    </nav>}
                </>}
            </section>
        </div>
    </div>;
}

export function ProductPage({ slug, add }: { slug: string; add: (game: Game, offer: Offer) => void }) {
    const { data: game, error } = useResource<Game>('/api/products/' + encodeURIComponent(slug));
    return <div className="wrap shop">
        <p className="crumbs"><Link to="/">Home</Link> / <Link to="/store">Store</Link> / Product</p>
        {!game ? <Feedback error={error}/> : <div className="game-detail">
            <img src={game.cover} alt="" />
            <section>
                <h1>{game.title}</h1>
                <p className="game-meta">{game.platform} · {game.region} · {game.edition}</p>
                <p>{game.description}</p>
                <p className="mt-4">Release date · {game.release_date}</p>
                <div className="offers">
                    <h2>Seller offers</h2>
                    {game.price === null ? <p>Sold out</p> : <p>Best price <Price price={game.price}/></p>}
                    {game.offers.map(offer => <SellerRow key={offer.id} {...offer} onAdd={() => add(game, offer)}/>)}
                </div>
            </section>
        </div>}
    </div>;
}
