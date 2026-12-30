document.addEventListener('DOMContentLoaded', () => {
	const pickers = [...document.querySelectorAll('[data-mbcp-bundle-picker]')];
	const picker = pickers.find((item) => item.dataset.mbcpPickerSource === 'shortcode') || pickers[0];
	if (!picker || !window.mbcpBundle?.prices) return;
	pickers.forEach((item) => { if (item !== picker) item.remove(); });
	const input = picker.querySelector('input[type="range"]');
	const cartForm = picker.closest('form.cart') || document.querySelector('form.cart');
	if (cartForm && !picker.closest('form.cart')) {
		if (!cartForm.id) cartForm.id = `mbcp-agency-pro-cart-${picker.dataset.productId || 'product'}`;
		input.setAttribute('form', cartForm.id);
	}
	const prices = window.mbcpBundle.prices;
	const allowed = Object.keys(prices).map(Number).sort((a, b) => a - b);
	const minimum = allowed[0];
	const maximum = allowed[allowed.length - 1];
	const money = new Intl.NumberFormat('el-GR', { style: 'currency', currency: window.mbcpBundle.currency || 'EUR', minimumFractionDigits: 2 });
	const closest = (value) => allowed.reduce((best, size) => Math.abs(size - value) < Math.abs(best - value) ? size : best, allowed[0]);
	const update = () => {
		const value = closest(Number(input.value));
		input.value = String(value);
		input.style.setProperty('--mbcp-range', `${maximum === minimum ? 100 : ((value - minimum) / (maximum - minimum)) * 100}%`);
		picker.querySelector('[data-mbcp-bundle-count]').textContent = String(value);
		picker.querySelector('[data-mbcp-bundle-total]').textContent = money.format(Number(prices[value]));
		picker.querySelector('[data-mbcp-bundle-unit]').textContent = money.format(Number(prices[value]) / value);
	};
	const move = (offset) => {
		const index = Math.max(0, allowed.indexOf(Number(input.value)));
		input.value = String(allowed[Math.max(0, Math.min(allowed.length - 1, index + offset))]);
		update();
	};
	input.addEventListener('input', update);
	picker.querySelector('[data-mbcp-bundle-minus]')?.addEventListener('click', () => move(-1));
	picker.querySelector('[data-mbcp-bundle-plus]')?.addEventListener('click', () => move(1));
	update();
});
