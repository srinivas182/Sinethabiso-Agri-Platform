import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const put = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { put: (...args: unknown[]) => put(...args) } }));
vi.mock('@/layouts/Office', () => ({ Office: ({ children }: { children: React.ReactNode }) => children }));

import Modules, { list, type ModuleRow } from './Modules';

const row = (change: Partial<ModuleRow>): ModuleRow => ({
	key: 'weighing',
	name: 'Weighing',
	description: 'Weight and slip',
	product: 'field',
	icon: 'scale',
	ready: true,
	on: false,
	sprint: 9,
	extension: false,
	needs: [],
	alsoChanges: [],
	...change,
});

describe('the modules page', () => {
	beforeEach(() => put.mockClear());

	it('switches on at once when nothing else changes', async () => {
		render(<Modules modules={[row({})]} />);
		await userEvent.click(screen.getByRole('switch', { name: 'Weighing' }));
		expect(put).toHaveBeenCalledWith('/hq/modules/weighing', { on: true }, expect.anything());
	});

	it('asks first, and names what stops too', async () => {
		render(<Modules modules={[row({ on: true, alsoChanges: ['Payments', 'Market'] })]} />);
		await userEvent.click(screen.getByRole('switch', { name: 'Weighing' }));
		expect(put).not.toHaveBeenCalled();
		expect(screen.getByText('Payments and Market')).toBeInTheDocument();
		await userEvent.click(screen.getByRole('button', { name: 'Switch off', hidden: true }));
		expect(put).toHaveBeenCalledWith('/hq/modules/weighing', { on: false }, expect.anything());
	});

	it('writes lists the way people say them', () => {
		expect(list(['A'])).toBe('A');
		expect(list(['A', 'B', 'C'])).toBe('A, B and C');
	});
});
