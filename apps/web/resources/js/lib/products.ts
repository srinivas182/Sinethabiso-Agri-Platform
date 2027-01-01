export type Product = 'field' | 'nursery' | 'market' | 'finance' | 'control' | 'shared';

/** The colour of each product, as in the brand guide. */
export const products: Record<Product, { name: string; tile: string; bar: string }> = {
	field: { name: 'Farmer operations', tile: 'bg-spinach text-white', bar: 'bg-spinach' },
	nursery: { name: 'Nursery', tile: 'bg-beetroot text-white', bar: 'bg-beetroot' },
	market: { name: 'Market', tile: 'bg-maize text-soil', bar: 'bg-maize' },
	finance: { name: 'Finance', tile: 'bg-tomato text-white', bar: 'bg-tomato' },
	control: { name: 'National control', tile: 'bg-water text-white', bar: 'bg-water' },
	shared: { name: 'For everybody', tile: 'bg-soil text-white', bar: 'bg-soil' },
};
