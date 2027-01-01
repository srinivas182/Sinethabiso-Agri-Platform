import * as L from 'lucide-react';
import type { Product } from './products';

export interface Role {
	key: string;
	name: string;
	product: Product;
	level: Level;
	sentence: string;
	abilities: string[];
	sensitive: boolean;
	changed: boolean;
}
export type Level = 'nation' | 'province' | 'region' | 'ward';
export interface Area {
	id: string;
	name: string;
	level: Level;
	closed: boolean;
}

export const levels: Record<Level, { one: string; many: string }> = {
	nation: { one: 'nation', many: 'nations' },
	province: { one: 'province', many: 'provinces' },
	region: { one: 'region', many: 'regions' },
	ward: { one: 'ward', many: 'wards' },
};
/** From wide to small. */
export const order: Level[] = ['nation', 'province', 'region', 'ward'];

export const roleIcons: Record<string, L.LucideIcon> = {
	farmer: L.Sprout,
	'field-officer': L.Footprints,
	trainer: L.GraduationCap,
	'ward-manager': L.House,
	'weighing-clerk': L.Scale,
	'quality-checker': L.BadgeCheck,
	'nursery-manager': L.Flower2,
	'nursery-worker': L.Shovel,
	'seedling-quality-officer': L.ScanSearch,
	driver: L.Truck,
	'market-manager': L.Store,
	buyer: L.ShoppingBasket,
	'regional-manager': L.Map,
	'provincial-manager': L.MapPinned,
	'national-executive': L.Flag,
	'group-ceo': L.Crown,
	'finance-manager': L.Calculator,
	'payment-approver': L.Stamp,
	'internal-auditor': L.Search,
	'privacy-officer': L.Lock,
	'programme-administrator': L.Settings2,
	'support-agent': L.Headset,
	funder: L.Landmark,
	'platform-hq': L.Server,
};
