import type { Product } from './ProductCard';

export type Offer = { id: number; name: string; price: number };
export type Game = Product & { slug: string; edition: string; release_date: string; offers: Offer[]; description: string };
export type Filter = {
    name: string;
    kind: 'under' | 'discount' | 'cheap' | 'all' | 'platform' | 'region';
    value: string | null;
    icon: string;
    image: string | null;
};
export type Banner = { label: string; caption?: string; image: string } & ({ product: number } | { category: string });
export type Block = { type: string; heading: string; productIds: number[] };
export type Home = {
    products: Game[];
    blocks: Block[];
    banners: Banner[];
    categories: string[];
    platforms: Filter[];
    filters: Filter[];
};

export type Results = { products: Game[]; total: number; page: number; pages: number };

export function categoryUrl(filter?: Filter) {
    if (!filter) return '/store';
    switch (filter.kind) {
        case 'platform':
        case 'region':
            return '/store?' + new URLSearchParams({ [filter.kind]: filter.value ?? '' });
        case 'under': return '/store?max=' + (Number(filter.value) - 1);
        case 'cheap': return '/store?sort=price_asc';
        case 'discount': return '/store?discount=1';
        default: return '/store';
    }
}
