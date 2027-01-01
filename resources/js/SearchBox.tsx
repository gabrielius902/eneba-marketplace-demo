import { useEffect, useState, type RefObject } from 'react';
import { useNavigate } from 'react-router';
import { Search } from 'lucide-react';
import type { Game, Results } from './catalog';
import { Price } from './ProductCard';

type Props = {
    input: RefObject<HTMLInputElement | null>;
    initial: string;
    expanded: boolean;
    close: () => void;
};

export default function SearchBox({ input, initial, expanded, close }: Props) {
    const navigate = useNavigate();
    const [draft, setDraft] = useState(initial);
    const [active, setActive] = useState(false);
    const [items, setItems] = useState<Game[]>([]);
    const [index, setIndex] = useState(-1);
    const term = draft.trim();

    useEffect(() => {
        if (index >= 0) document.getElementById('suggestion-' + index)?.scrollIntoView({ block: 'nearest' });
    }, [index]);

    useEffect(() => {
        setDraft(initial);
        setActive(false);
    }, [initial]);

    useEffect(() => {
        setIndex(-1);
        setItems([]);
        if (!term || !active) return;
        const controller = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const response = await fetch('/api/products?' + new URLSearchParams({ q: term, per_page: '5' }),
                    { signal: controller.signal });
                if (!response.ok) return;
                const results: Results = await response.json();
                if (!controller.signal.aborted) setItems(results.products);
            } catch {
                // Enter still opens the full store with retry and error feedback.
            }
        }, 250);
        return () => { clearTimeout(timer); controller.abort(); };
    }, [term, active]);

    function submit(game?: Game) {
        setActive(false);
        close();
        input.current?.blur();
        navigate(game ? '/products/' + game.slug : '/store' + (term ? '?' + new URLSearchParams({ q: term }) : ''));
    }

    const visible = active && items.length > 0;
    return <search id="market-search" className={expanded ? 'is-open' : ''}>
        <Search aria-hidden="true"/>
        <input ref={input} type="search" maxLength={100} aria-label="Search products" value={draft}
            aria-autocomplete="list" aria-controls="suggestions"
            aria-activedescendant={visible && index >= 0 ? 'suggestion-' + index : undefined}
            placeholder="Search for games"
            onFocus={() => setActive(true)} onBlur={() => setActive(false)}
            onChange={event => { setDraft(event.target.value); setActive(true); }}
            onKeyDown={event => {
                if (event.nativeEvent.isComposing) return;
                if (event.key === 'Enter') submit(visible ? items[index] : undefined);
                if (event.key === 'Escape') { event.preventDefault(); setActive(false); setDraft(initial); }
                if (visible && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
                    event.preventDefault();
                    setIndex(event.key === 'ArrowDown' ? (index + 1) % items.length : index <= 0 ? items.length - 1 : index - 1);
                }
            }}/>
        {visible && <ul id="suggestions" role="listbox" aria-label="Suggested games">
            {items.map((game, i) => <li key={game.id} id={'suggestion-' + i} role="option"
                aria-selected={index === i} onMouseDown={event => event.preventDefault()} onClick={() => submit(game)}>
                <img alt="" src={game.cover}/><span>{game.title}</span>
                {game.price === null ? 'Sold out' : <Price price={game.price}/>}
            </li>)}
        </ul>}
    </search>;
}
