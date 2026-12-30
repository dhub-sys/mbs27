document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('[data-mbcp-demo-countdown]').forEach((countdown) => {
		const expires = Number(countdown.dataset.expires || 0) * 1000;
		let redirected = false;
		const tick = () => {
			const remaining = Math.max(0, Math.ceil((expires - Date.now()) / 1000));
			const label = countdown.querySelector('[data-mbcp-demo-time]');
			if (label) label.textContent = `${String(Math.floor(remaining / 60)).padStart(2, '0')}:${String(remaining % 60).padStart(2, '0')}`;
			if (!remaining && !redirected) {
				redirected = true;
				countdown.classList.add('is-expired');
				window.setTimeout(() => window.location.assign(countdown.dataset.expiredUrl || '/'), 900);
			}
		};
		tick();
		window.setInterval(tick, 1000);
	});

	const originalYoothemeImage = (value) => {
		if (!value || !value.includes('yootheme=cache/')) return value;
		return value.replace(/https?:\/\/[^"'()\s<>]+\/index\.php\?yootheme=cache\/[^"'()\s<>]+/gi, (matched) => {
			const separator = matched.endsWith(',') ? ',' : '';
			const candidate = matched.replace(/,$/, '').replaceAll('&amp;', '&');
			try {
				const url = new URL(candidate, window.location.href);
				const src = decodeURIComponent(url.searchParams.get('src') || '').replace(/^\/+/, '');
				if (!/^wp-content\/uploads\/.+\.(jpe?g|png|gif|webp|avif|svg)$/i.test(src)) return matched;
				return `${url.origin}/${src}${separator}`;
			} catch (error) {
				return matched;
			}
		});
	};

	const normalizeYoothemeImages = (root = document) => {
		if (root.nodeType === Node.TEXT_NODE && root.parentElement?.matches('style')) {
			const normalizedText = originalYoothemeImage(root.nodeValue);
			if (normalizedText !== root.nodeValue) root.nodeValue = normalizedText;
			return;
		}
		const elements = [];
		if (root.nodeType === Node.ELEMENT_NODE) elements.push(root);
		root.querySelectorAll?.('img,source,style,[data-src],[data-srcset],[data-sources],[data-bg],[data-background],[style*="yootheme=cache/"]').forEach((element) => elements.push(element));
		elements.forEach((element) => {
			['src', 'data-src', 'srcset', 'data-srcset', 'data-bg', 'data-background', 'style'].forEach((attribute) => {
				const current = element.getAttribute?.(attribute);
				const normalized = originalYoothemeImage(current);
				if (normalized && normalized !== current) element.setAttribute(attribute, normalized);
			});
			if (element.matches?.('style')) {
				const currentCss = element.textContent || '';
				const normalizedCss = originalYoothemeImage(currentCss);
				if (normalizedCss !== currentCss) element.textContent = normalizedCss;
			}
			// YOOtheme section backgrounds prefer the responsive data-sources JSON
			// over data-src. That JSON contains escaped cache endpoints, so use the
			// already canonical Media Library source as the background instead.
			if (element.hasAttribute?.('data-sources') && element.getAttribute('data-src')) {
				const background = originalYoothemeImage(element.getAttribute('data-src'));
				if (/^https?:\/\//i.test(background)) {
					element.removeAttribute('data-sources');
					element.setAttribute('data-src', background);
					element.style.backgroundImage = `url("${background.replaceAll('"', '%22')}")`;
				}
			}
			if (element.matches?.('img') && element.dataset.src && !element.dataset.src.includes('yootheme=cache/')) {
				const current = element.getAttribute('src') || '';
				if (!current || current.includes('yootheme=cache/')) element.setAttribute('src', element.dataset.src);
			}
		});
	};

	normalizeYoothemeImages();
	new MutationObserver((mutations) => mutations.forEach((mutation) => {
		if (mutation.type === 'attributes') normalizeYoothemeImages(mutation.target);
		mutation.addedNodes?.forEach((node) => normalizeYoothemeImages(node));
	})).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['src', 'srcset', 'data-src', 'data-srcset', 'data-sources', 'data-bg', 'data-background', 'style'] });

	document.querySelectorAll('[data-mbcp-client-header]').forEach((header) => {
		const setHeaderHeight = () => document.documentElement.style.setProperty('--mbcp-client-header-height', `${Math.ceil(header.getBoundingClientRect().height)}px`);
		setHeaderHeight();
		if ('ResizeObserver' in window) new ResizeObserver(setHeaderHeight).observe(header);
	});

	const closeMenus = (except = null) => {
		document.querySelectorAll('[data-mbcp-client-navigation].is-open').forEach((navigation) => {
			if (navigation === except) return;
			navigation.classList.remove('is-open');
			navigation.querySelector('[data-mbcp-client-menu-toggle]')?.setAttribute('aria-expanded', 'false');
		});
		document.body.classList.toggle('mbcp-client-menu-open', Boolean(except?.classList.contains('is-open')));
	};

	document.querySelectorAll('[data-mbcp-client-navigation]').forEach((navigation) => {
		const toggle = navigation.querySelector('[data-mbcp-client-menu-toggle]');
		toggle?.addEventListener('click', (event) => {
			event.stopPropagation();
			const open = !navigation.classList.contains('is-open');
			closeMenus();
			navigation.classList.toggle('is-open', open);
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			document.body.classList.toggle('mbcp-client-menu-open', open);
		});
		navigation.querySelectorAll('[data-mbcp-scroll]').forEach((link) => link.addEventListener('click', () => closeMenus()));
	});

	document.addEventListener('click', (event) => {
		if (!event.target.closest('[data-mbcp-client-navigation]')) closeMenus();
	});
	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape') closeMenus();
	});

  document.querySelectorAll('[data-mbcp-scroll]').forEach((link) => {
    link.addEventListener('click', (event) => {
      const target = document.querySelector(link.getAttribute('href'));
      if (!target) return;
      event.preventDefault();
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
      history.replaceState(null, '', link.getAttribute('href'));
	  closeMenus();
    });
  });
});
