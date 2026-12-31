import { CirclePlus, Gamepad2, Heart, ShoppingCart } from 'lucide-react';
import '../css/cards.css';

export type Product = {
    id: number;
    title: string;
    cover: string;
    platform: string;
    region: string;
    price: number | null;
    original: number | null;
    cashback: number;
    likes: number;
};

const euros = new Intl.NumberFormat('en-IE', { style: 'currency', currency: 'EUR' });

export function Price({ price }: { price: number }) {
    return <span className="offer-price">{euros.format(price / 100)}</span>;
}

type SellerProps = {
    name: string;
    price: number;
    onAdd: () => void;
};

export function SellerRow({ name, price, onAdd }: SellerProps) {
    return (
        <div className="seller-row">
            <strong>{name}</strong>
            <Price price={price} />
            <button type="button" aria-label={`Add to cart from ${name}`} onClick={onAdd}>
                <ShoppingCart size={18} aria-hidden /> Add to cart
            </button>
        </div>
    );
}

type ProductCardProps = {
    product: Product;
    favorite: boolean;
    onFavorite: () => void;
    onOpen: () => void;
    onAdd: () => void;
};

export default function ProductCard({ product, favorite, onFavorite, onOpen, onAdd }: ProductCardProps) {
    const { title, platform, region, cover, price, original, cashback, likes } = product;
    const label = `${title} · ${platform} · ${region}`;

    return (
        <article className="product-card">
            <div className="product-art">
                <img src={cover} alt="" loading="lazy" onError={e => { e.currentTarget.hidden = true; }} />
                <span className="product-platform"><Gamepad2 size={15} aria-hidden />{platform}</span>
            </div>
            {price !== null && cashback > 0 && (
                <span className="product-bonus" aria-hidden>
                    <CirclePlus size={14} /><span>Cashback</span>
                </span>
            )}
            <div className="product-details">
                <h3>
                    <button className="product-open" type="button" onClick={onOpen} aria-label={label}>
                        {title}
                    </button>
                </h3>
                <span className="product-region">{region}</span>
                <div className="product-pricing">
                    {price === null ? <strong>Sold out</strong> : <>
                        From {original !== null && original > price && <del>{euros.format(original / 100)}</del>}
                        <Price price={price} />
                        {cashback > 0 && <strong>{cashback}% Cashback</strong>}
                    </>}
                </div>
            </div>
            <div className="product-actions">
                <button type="button" className="product-save" aria-label={`Favorite ${label}`}
                    aria-pressed={favorite} onClick={onFavorite}>
                    <Heart size={17} fill={favorite ? 'currentColor' : 'none'} aria-hidden />
                    <span>{likes + Number(favorite)}</span>
                </button>
                <button type="button" disabled={price === null} className="product-add" aria-label={`Add ${label} to cart`} onClick={onAdd}>
                    <ShoppingCart size={17} aria-hidden />
                    <span>Add to cart</span>
                </button>
            </div>
        </article>
    );
}
