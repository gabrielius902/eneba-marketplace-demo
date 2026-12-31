import { Link } from 'react-router';
import SearchBox from './SearchBox';
import { useEffect, useRef, useState } from 'react';
import { Heart, Menu, Search, ShoppingCart, UserRound, X } from 'lucide-react';
import '../css/header.css';

type HeaderProps = {
    query: string;
    count: number;
    signedIn: boolean;
    onPanel: (panel: 'cart' | 'account' | 'favorites') => void;
    onCategory: (name: string) => void;
    categories: string[];
};

function Brand() {
    return (
        <Link className="market-brand" to="/" aria-label="Eneba demo home">
            <svg viewBox="0 0 50 50" aria-hidden="true">
                <path fill="#ffb135" d="M1 30C-2 15 10 5 21 5c5 0 8-2 9-5 5 10 0 22-10 21S5 20 1 30Z" />
                <path fill="#ff4183" d="M34 4c11 4 12 16 16 21l-4 3c-3 15-18 17-21 4-2-8 13-13 9-28Z" />
                <path fill="#52e6bf" d="M4 35c1-11 13-14 17-6 4 12 10 14 16 15-9 10-24 6-29-4l-6-1Z" />
            </svg>
            eneba<strong>Demo</strong>
        </Link>
    );
}

export default function Header({ query, count, signedIn, onPanel, onCategory, categories }: HeaderProps) {
    const [open, setOpen] = useState<'categories' | 'search' | null>(null);
    const header = useRef<HTMLElement>(null);
    const input = useRef<HTMLInputElement>(null);
    const trigger = useRef<HTMLButtonElement | null>(null);

    useEffect(() => {
        if (!open) return;
        if (open === 'categories') input.current?.blur();
        if (open === 'search') input.current?.focus();
        function dismiss(event: Event) {
            if (event.target instanceof Node && !header.current?.contains(event.target)) setOpen(null);
        }
        document.addEventListener('pointerdown', dismiss);
        document.addEventListener('focusin', dismiss);
        return () => {
            document.removeEventListener('pointerdown', dismiss);
            document.removeEventListener('focusin', dismiss);
        };
    }, [open]);

    function chooseCategory(name: string) {
        setOpen(null);
        onCategory(name);
    }

    function toggle(target: 'search' | 'categories', button: HTMLButtonElement) {
        trigger.current = button;
        setOpen(open === target ? null : target);
    }

    return (
        <header className="market-header" ref={header} onKeyDown={event => {
            if (event.key === 'Escape' && open) {
                setOpen(null);
                trigger.current?.focus();
            }
        }}>
            <div className="wrap market-tools">
                <Brand />
                <button className="market-mobile-search" aria-label="Search" aria-controls="market-search"
                    aria-expanded={open === 'search'} onClick={e => toggle('search', e.currentTarget)}>
                    {open === 'search' ? <X /> : <Search />}
                </button>
                <SearchBox initial={query} input={input} expanded={open === 'search'} close={() => setOpen(null)}/>
                <span className="market-locale"><i /> English EU <span>|</span> EUR</span>
                <div className="market-actions">
                    <button aria-label="Favorites" onClick={() => { setOpen(null); onPanel('favorites'); }}><Heart /></button>
                    <button aria-label="Cart" onClick={() => { setOpen(null); onPanel('cart'); }}><ShoppingCart />{count > 0 && <b className="cart-count">{count}</b>}</button>
                    <button aria-label="Account" onClick={() => { setOpen(null); onPanel('account'); }}>
                        <UserRound /><span>{signedIn ? 'My account' : 'Log in | Register'}</span>
                    </button>
                </div>
            </div>
            <nav aria-label="Product categories">
                <div className="wrap market-links">
                    <button aria-label="Categories" aria-expanded={open === 'categories'} aria-controls="market-categories"
                        onClick={e => toggle('categories', e.currentTarget)}>
                        {open === 'categories' ? <X /> : <Menu />}<span>Categories</span>
                    </button>
                    {open === 'categories' && (
                        <div id="market-categories">
                            {categories.map(name => <button key={name} onClick={() => chooseCategory(name)}>{name}</button>)}
                        </div>
                    )}
                    <div className="market-shortcuts">
                        {categories.slice(0, 7).map(name => (
                            <button key={name} onClick={() => chooseCategory(name)}>{name}</button>
                        ))}
                    </div>
                </div>
            </nav>
        </header>
    );
}
