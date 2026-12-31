import { useRef, type CSSProperties } from 'react';
import { BadgeEuro, ChevronRight, CircleDollarSign, CirclePercent, Gamepad2, Globe, Joystick, Monitor, Snowflake, Tag, Wallet, AppWindow, MapPin } from 'lucide-react';

import type { Block, Home } from './catalog';

const icons = new Map(Object.entries({
    gamepad: Gamepad2, tag: Tag, joystick: Joystick, monitor: Monitor, window: AppWindow,
    percent: CirclePercent, globe: Globe, pin: MapPin, wallet: Wallet, euro: BadgeEuro, snowflake: Snowflake,
}));

export function Showcase({ block, home, choose, open }: {
    block: Block;
    home: Home;
    choose: (value: string) => void;
    open: (id: number) => void;
}) {
    const rail = useRef<HTMLDivElement>(null);
    const { banners, filters, platforms } = home;

    if (block.type === 'banners' && banners.length) return (
        <section className="promos" aria-label={block.heading}>
            {banners.map(banner => <button key={banner.label} data-caption={banner.caption} type="button"
                onClick={() => 'product' in banner ? open(banner.product) : choose(banner.category)}>
                <img alt={banner.label} src={banner.image} />
                {'product' in banner && <img className="promo-title" alt="" src={banner.image} />}
            </button>)}
        </section>
    );

    if (block.type === 'categories' && filters.length) return (
        <nav className="wrap quick-links" aria-label={block.heading}>
            <div ref={rail}>
                {filters.map(({ name, icon }) => {
                    const Icon = icons.get(icon) ?? CircleDollarSign;
                    return <button key={name} onClick={() => choose(name)}>
                        <Icon size={32} strokeWidth={1.6} />{name}
                    </button>;
                })}
            </div>
            <button type="button" aria-label="Scroll categories" onClick={() => {
                const el = rail.current!;
                el.scrollTo({ left: el.scrollLeft + el.clientWidth >= el.scrollWidth - 1 ? 0 : el.scrollLeft + el.clientWidth * .75 });
            }}><ChevronRight size={18}/></button>
        </nav>
    );

    if (block.type === 'platforms' && platforms.length) return (
        <section className="wrap featured-platforms">
            <h2>{block.heading}</h2>
            <div>{platforms.map(({ name, image, icon }) => {
                const Icon = icons.get(icon) ?? Gamepad2;
                return <button key={name} onClick={() => choose(name)}
                    style={{ '--art': 'url(' + image + ')' } as CSSProperties}>
                    <Icon/>{name}
                </button>;
            })}</div>
        </section>
    );

    return null;
}
