document.addEventListener('DOMContentLoaded', () => {
	const select = document.querySelector('[data-mbcp-support-avatar-select]');
	const remove = document.querySelector('[data-mbcp-support-avatar-remove]');
	const input = document.querySelector('[data-mbcp-support-avatar-id]');
	const preview = document.querySelector('[data-mbcp-support-avatar-preview]');
	if (!select || !input || !preview || !window.wp?.media) return;
	let frame;
	select.addEventListener('click', () => {
		if (!frame) {
			frame = wp.media({ title: 'Επιλογή εικόνας MyBusiness Support', button: { text: 'Χρήση εικόνας' }, library: { type: 'image' }, multiple: false });
			frame.on('select', () => {
				const attachment = frame.state().get('selection').first().toJSON();
				input.value = attachment.id || '';
				preview.src = attachment.sizes?.thumbnail?.url || attachment.url;
				preview.hidden = false;
			});
		}
		frame.open();
	});
	remove?.addEventListener('click', () => {
		input.value = '';
		preview.hidden = true;
	});
});
