import * as L from 'lucide-react';

/** Icons that the server may name. Written out, so that the page only loads these. */
const icons: Record<string, L.LucideIcon> = {
	globe: L.Globe,
	users: L.Users,
	'graduation-cap': L.GraduationCap,
	sprout: L.Sprout,
	egg: L.Egg,
	footprints: L.Footprints,
	'scan-eye': L.ScanEye,
	bell: L.Bell,
	smartphone: L.Smartphone,
	scale: L.Scale,
	'flower-2': L.Flower2,
	'package-check': L.PackageCheck,
	store: L.Store,
	truck: L.Truck,
	banknote: L.Banknote,
	wallet: L.Wallet,
	'layout-dashboard': L.LayoutDashboard,
	map: L.Map,
	'message-circle': L.MessageCircle,
	'message-circle-heart': L.MessageCircleHeart,
	'message-square': L.MessageSquare,
	sparkles: L.Sparkles,
	'shield-check': L.ShieldCheck,
	'building-2': L.Building2,
	history: L.History,
	'phone-call': L.PhoneCall,
	mail: L.Mail,
	'credit-card': L.CreditCard,
	calculator: L.Calculator,
	'cloud-sun': L.CloudSun,
};

export const iconFor = (name: string): L.LucideIcon => icons[name] ?? L.Package;
