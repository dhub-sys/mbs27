document.addEventListener('DOMContentLoaded', () => {
	const authForm = document.querySelector('[data-mbcp-auth-form]');
	if (authForm) {
		const passwordToggle = authForm.querySelector('[data-mbcp-password-toggle]');
		passwordToggle?.addEventListener('click', () => {
			const input = authForm.querySelector(`#${passwordToggle.getAttribute('aria-controls')}`);
			if (!input) return;
			const reveal = input.type === 'password';
			input.type = reveal ? 'text' : 'password';
			passwordToggle.querySelector('span').textContent = reveal ? 'Απόκρυψη' : 'Προβολή';
			passwordToggle.setAttribute('aria-label', reveal ? 'Απόκρυψη κωδικού' : 'Εμφάνιση κωδικού');
		});

		const otp = authForm.querySelector('.mbcp-otp-input');
		if (otp) {
			const otpBoxes = Array.from(authForm.querySelectorAll('[data-mbcp-otp-box]'));
			const syncOtpBoxes = () => {
				otp.value = otp.value.replace(/\D/g, '').slice(0, 6);
				const isFocused = document.activeElement === otp;
				const activeIndex = Math.min(otp.value.length, otpBoxes.length - 1);
				otpBoxes.forEach((box, index) => {
					box.textContent = otp.value[index] || '';
					box.classList.toggle('is-filled', index < otp.value.length);
					box.classList.toggle('is-active', isFocused && index === activeIndex);
				});
			};
			otp.addEventListener('input', syncOtpBoxes);
			otp.addEventListener('focus', syncOtpBoxes);
			otp.addEventListener('blur', syncOtpBoxes);
			syncOtpBoxes();
		}

		// 4.11.0: αντίστροφη μέτρηση 5 λεπτών για το OTP, με μπάρα που μικραίνει σύμφωνα με τον χρόνο.
		const otpTimer = authForm.querySelector('[data-mbcp-otp-timer]');
		if (otpTimer) {
			const expires = Number(otpTimer.dataset.expires) || 0;
			const ttl = Number(otpTimer.dataset.ttl) || 300;
			const offset = (Number(otpTimer.dataset.now) || Date.now() / 1000) - Date.now() / 1000;
			const time = otpTimer.querySelector('[data-mbcp-otp-time]');
			const bar = otpTimer.querySelector('[data-mbcp-otp-bar]');
			const expiredNote = otpTimer.querySelector('[data-mbcp-otp-expired]');
			const label = otpTimer.querySelector('[data-mbcp-otp-timer-label]');
			const submit = authForm.querySelector('.mbcp-auth-submit');
			let timerId = 0;
			const render = () => {
				const left = Math.max(0, expires - (Date.now() / 1000 + offset));
				const whole = Math.ceil(left);
				if (time) time.textContent = `${String(Math.floor(whole / 60)).padStart(2, '0')}:${String(whole % 60).padStart(2, '0')}`;
				if (bar) bar.style.width = `${Math.min(100, (left / ttl) * 100)}%`;
				otpTimer.classList.toggle('is-warning', left > 0 && left <= 60);
				otpTimer.classList.toggle('is-critical', left > 0 && left <= 20);
				if (left > 0) return;
				window.clearInterval(timerId);
				otpTimer.classList.add('is-expired');
				if (label) label.textContent = 'Ο κωδικός έληξε';
				if (expiredNote) expiredNote.hidden = false;
				if (otp) { otp.disabled = true; otp.blur(); }
				if (submit) submit.disabled = true;
			};
			render();
			timerId = window.setInterval(render, 250);
		}

		authForm.addEventListener('submit', () => {
			const submit = authForm.querySelector('.mbcp-auth-submit');
			if (!submit || submit.disabled) return;
			submit.disabled = true;
			submit.classList.add('is-loading');
			const label = submit.querySelector('span');
			if (label) label.textContent = 'Παρακαλώ περιμένετε…';
		});
	}

  const app = document.querySelector('.mbcp-app');
  if (!app) return;

	const demoCountdown = app.querySelector('[data-mbcp-demo-countdown]');
	if (demoCountdown) {
		const expires = Number(demoCountdown.dataset.expires || 0) * 1000;
		let redirected = false;
		const updateDemoCountdown = () => {
			const remaining = Math.max(0, Math.ceil((expires - Date.now()) / 1000));
			const minutes = Math.floor(remaining / 60);
			const seconds = remaining % 60;
			demoCountdown.querySelectorAll('[data-mbcp-demo-time]').forEach((item) => {
				item.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
			});
			if (!remaining && !redirected) {
				redirected = true;
				demoCountdown.classList.add('is-expired');
				const copy = demoCountdown.querySelector('p');
				if (copy) copy.textContent = 'Η demo συνεδρία έληξε. Γίνεται επιστροφή στη σύνδεση…';
				app.querySelectorAll('button, input, textarea, select').forEach((control) => { control.disabled = true; });
				window.setTimeout(() => window.location.assign(demoCountdown.dataset.expiredUrl || window.location.href), 900);
			}
		};
		updateDemoCountdown();
		window.setInterval(updateDemoCountdown, 1000);
	}

	let floatingAlertTimer;
	const showFloatingAlert = (title, messages = []) => {
		let alert = app.querySelector('[data-mbcp-floating-alert]');
		if (!alert) {
			alert = document.createElement('div');
			alert.className = 'mbcp-floating-alert';
			alert.dataset.mbcpFloatingAlert = '';
			alert.setAttribute('role', 'alert');
			alert.setAttribute('aria-live', 'assertive');
			alert.innerHTML = '<span>!</span><div><strong></strong><ul></ul></div><button type="button" aria-label="Κλείσιμο">×</button>';
			app.appendChild(alert);
			alert.querySelector('button')?.addEventListener('click', () => alert.classList.remove('is-visible'));
		}
		alert.querySelector('strong').textContent = title;
		const list = alert.querySelector('ul');
		list.replaceChildren(...messages.map((message) => {
			const item = document.createElement('li');
			item.textContent = message;
			return item;
		}));
		alert.classList.add('is-visible');
		window.clearTimeout(floatingAlertTimer);
		floatingAlertTimer = window.setTimeout(() => alert.classList.remove('is-visible'), 12000);
	};

	app.addEventListener('input', (event) => {
		const input = event.target;
		if (!(input instanceof HTMLInputElement)) return;
		if (input.matches('[data-mbcp-digits]')) {
			const maximum = Number(input.dataset.mbcpDigits || 0);
			input.value = input.value.replace(/\D/g, '').slice(0, maximum || undefined);
		} else if (input.matches('[data-mbcp-kad-code]')) {
			input.value = input.value.replace(/[^0-9.]/g, '').replace(/\.{2,}/g, '.');
		} else if (input.matches('[data-mbcp-phone]')) {
			input.value = input.value.replace(/[^0-9+().\s\/-]/g, '');
		}
	});

	const deleteConfirmation = app.querySelector('[data-mbcp-delete-confirmation]');
	const closeDeleteConfirmation = () => {
		if (!deleteConfirmation) return;
		deleteConfirmation.hidden = true;
		deleteConfirmation.querySelector('[data-mbcp-delete-checkbox]').checked = false;
		deleteConfirmation.querySelector('[data-mbcp-delete-submit]').disabled = true;
	};
	app.querySelectorAll('[data-mbcp-delete-company]').forEach((button) => button.addEventListener('click', () => {
		if (!deleteConfirmation) return;
		deleteConfirmation.querySelector('[data-mbcp-delete-company-id]').value = button.dataset.companyId || '';
		deleteConfirmation.querySelectorAll('[data-mbcp-delete-company-name]').forEach((element) => { element.textContent = button.dataset.companyName || 'εταιρεία'; });
		deleteConfirmation.hidden = false;
		deleteConfirmation.querySelector('[data-mbcp-delete-checkbox]')?.focus();
	}));
	deleteConfirmation?.querySelector('[data-mbcp-delete-cancel]')?.addEventListener('click', closeDeleteConfirmation);
	deleteConfirmation?.querySelector('[data-mbcp-delete-checkbox]')?.addEventListener('change', (event) => {
		deleteConfirmation.querySelector('[data-mbcp-delete-submit]').disabled = !event.target.checked;
	});

	app.querySelector('[data-mbcp-filings-company-select]')?.addEventListener('change', (event) => {
		if (event.target.value) window.location.assign(event.target.value);
	});

	app.querySelectorAll('[data-mbcp-policy-consent]').forEach((consent) => {
		const form = consent.closest('form');
		const actions = form?.querySelector('[data-mbcp-step-panel="4"] .mbcp-step-actions');
		if (actions) actions.before(consent);
	});

	const fontPicker = app.querySelector('[data-mbcp-font-picker-source]');
	const appearancePanel = app.querySelector('[data-mbcp-step-panel="4"]');
	const templateField = appearancePanel?.querySelector('.mbcp-template-grid')?.closest('.mbcp-field');
	if (fontPicker && appearancePanel) {
		fontPicker.hidden = false;
		if (templateField) templateField.after(fontPicker);
		else appearancePanel.prepend(fontPicker);
	}

	app.querySelectorAll('[data-mbcp-template-picker]').forEach((picker) => {
		const tiles = [...picker.querySelectorAll('[data-mbcp-template-industry]')];
		const empty = picker.querySelector('.mbcp-template-filter-empty');
		picker.querySelectorAll('[data-mbcp-template-filter]').forEach((button) => {
			button.addEventListener('click', () => {
				const filter = button.dataset.mbcpTemplateFilter;
				let visible = 0;
				picker.querySelectorAll('[data-mbcp-template-filter]').forEach((item) => {
					const active = item === button;
					item.classList.toggle('is-active', active);
					item.setAttribute('aria-pressed', active ? 'true' : 'false');
				});
				tiles.forEach((tile) => {
					const show = filter === 'all' || tile.dataset.mbcpTemplateIndustry === filter;
					tile.hidden = !show;
					if (show) visible += 1;
				});
				if (empty) empty.hidden = visible !== 0;
				const hint = picker.querySelector('[data-mbcp-template-hint]');
				if (hint) hint.hidden = true;
			});
		});
		// 4.11.5: dropdown κλάδων με αναζήτηση και πλοήγηση με πληκτρολόγιο.
		const select = picker.querySelector('[data-mbcp-industry-select]');
		if (select) {
			const trigger = select.querySelector('[data-mbcp-industry-trigger]');
			const menu = select.querySelector('[data-mbcp-industry-menu]');
			const search = select.querySelector('[data-mbcp-industry-search]');
			const none = select.querySelector('[data-mbcp-industry-none]');
			const options = [...select.querySelectorAll('[data-mbcp-template-filter]')];
			// 4.11.20: αποτελέσματα αναζήτησης σε ονόματα προτύπων.
			const resultsBox = select.querySelector('[data-mbcp-template-results]');
			const results = [...select.querySelectorAll('[data-mbcp-template-result]')];
			const industryGroup = select.querySelector('[data-mbcp-industry-group]');
			const visibleOptions = () => [...options, ...results].filter((option) => !option.hidden);
			const normalize = (value) => String(value || '').toLocaleLowerCase('el').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
			const setOpen = (open) => {
				menu.hidden = !open;
				trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
				select.classList.toggle('is-open', open);
				if (open) {
					if (search) {
						search.value = '';
						options.forEach((option) => { option.hidden = false; });
						results.forEach((result) => { result.hidden = true; });
						if (resultsBox) resultsBox.hidden = true;
						if (industryGroup) industryGroup.hidden = true;
						if (none) none.hidden = true;
						// 4.11.26: σε οθόνες αφής δεν δίνουμε αυτόματα focus στην αναζήτηση, ώστε να μην ανοίγει το πληκτρολόγιο·
						// ανοίγει μόνο όταν ο χρήστης πατήσει το πεδίο αναζήτησης.
						if (!window.matchMedia('(hover: none) and (pointer: coarse)').matches) search.focus();
					}
					else (options.find((option) => option.classList.contains('is-active')) || options[0])?.focus();
					options.find((option) => option.classList.contains('is-active'))?.scrollIntoView({ block: 'nearest' });
				}
			};
			trigger.addEventListener('click', () => setOpen(menu.hidden));
			options.forEach((option) => option.addEventListener('click', () => {
				options.forEach((item) => item.setAttribute('aria-selected', item === option ? 'true' : 'false'));
				const current = select.querySelector('[data-mbcp-industry-current]');
				const count = select.querySelector('[data-mbcp-industry-count]');
				if (current) current.textContent = option.dataset.label || option.textContent;
				current?.closest('.mbcp-industry-current')?.classList.remove('is-placeholder');
				if (count) count.textContent = option.dataset.count || '';
				setOpen(false);
				trigger.focus();
			}));
			search?.addEventListener('input', () => {
				const needle = normalize(search.value.trim());
				let shown = 0;
				options.forEach((option) => {
					const match = !needle || normalize(option.dataset.label).includes(needle) || normalize(option.dataset.templates).includes(needle);
					option.hidden = !match;
					if (match) shown += 1;
				});
				let templatesShown = 0;
				results.forEach((result) => {
					// 4.11.21: ταιριάζει και στις λέξεις-κλειδιά του προτύπου, χωρίς να τις εμφανίζει (4.11.22).
					const match = Boolean(needle) && (normalize(result.dataset.label).includes(needle) || normalize(result.dataset.keywords).includes(needle));
					result.hidden = !match;
					if (match) templatesShown += 1;
				});
				if (resultsBox) resultsBox.hidden = templatesShown === 0;
				if (industryGroup) industryGroup.hidden = !(templatesShown && shown);
				if (none) none.hidden = shown + templatesShown !== 0;
			});
			results.forEach((result) => result.addEventListener('click', () => {
				options.find((option) => option.dataset.mbcpTemplateFilter === result.dataset.industry)?.click();
				const radio = picker.querySelector(`input[name="template_page_id"][value="${result.dataset.mbcpTemplateResult}"]`);
				if (!radio) return;
				radio.checked = true;
				radio.dispatchEvent(new Event('change', { bubbles: true }));
				const tile = radio.closest('.mbcp-template-tile');
				window.requestAnimationFrame(() => {
					tile?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
					tile?.classList.add('is-found');
					window.setTimeout(() => tile?.classList.remove('is-found'), 1600);
				});
			}));
			// 4.11.7: «Δεν βρίσκετε τον κλάδο σας;» → ticket με τον κλάδο. Στο demo η φόρμα φαίνεται αλλά είναι κλειδωμένη.
			const request = select.querySelector('[data-mbcp-industry-request]');
			const requestOpen = request?.querySelector('[data-mbcp-industry-request-open]');
			const requestForm = request?.querySelector('[data-mbcp-industry-request-form]');
			const requestInput = request?.querySelector('[data-mbcp-industry-request-input]');
			const requestSend = request?.querySelector('[data-mbcp-industry-request-send]');
			const requestStatus = request?.querySelector('[data-mbcp-industry-request-status]');
			const requestLocked = request?.dataset.locked === '1';
			const showRequestStatus = (message, type, url) => {
				if (!requestStatus) return;
				requestStatus.hidden = false;
				requestStatus.className = `mbcp-industry-request-status is-${type}`;
				requestStatus.textContent = message;
				if (url) {
					const link = document.createElement('a');
					link.href = url;
					link.target = '_blank';
					link.rel = 'noopener';
					link.textContent = 'Προβολή ticket ↗';
					requestStatus.append(' ', link);
				}
			};
			const setRequestOpen = (open) => {
				if (!requestForm || !requestOpen) return;
				requestForm.hidden = !open;
				requestOpen.setAttribute('aria-expanded', open ? 'true' : 'false');
				request.classList.toggle('is-expanded', open);
				if (open && requestInput && !requestInput.disabled) {
					if (!requestInput.value && search?.value.trim()) requestInput.value = search.value.trim();
					requestInput.focus();
				}
			};
			requestOpen?.addEventListener('click', () => setRequestOpen(requestForm.hidden));
			const sendRequest = async () => {
				if (requestLocked || !requestInput || !requestSend || typeof mbcpManager === 'undefined') return;
				const industry = requestInput.value.trim();
				if (industry.length < 2) { showRequestStatus('Γράψτε τον κλάδο που αναζητάτε.', 'error'); requestInput.focus(); return; }
				requestSend.disabled = true;
				requestSend.textContent = 'Αποστολή…';
				try {
					const body = new URLSearchParams({ action: 'mbcp_industry_request', nonce: mbcpManager.industryNonce || '', industry, company_id: request.dataset.company || '0' });
					const response = await fetch(mbcpManager.ajaxUrl, { method: 'POST', credentials: 'same-origin', body });
					const result = await response.json();
					const data = result?.data || {};
					if (result?.success) {
						requestInput.value = '';
						requestInput.disabled = true;
						requestSend.hidden = true;
						showRequestStatus(data.message || 'Το αίτημα στάλθηκε.', 'success', data.url);
						return;
					}
					showRequestStatus(data.message || 'Το αίτημα δεν στάλθηκε. Δοκιμάστε ξανά.', 'error', data.url);
				} catch (error) {
					showRequestStatus('Το αίτημα δεν στάλθηκε. Ελέγξτε τη σύνδεσή σας και δοκιμάστε ξανά.', 'error');
				}
				requestSend.disabled = false;
				requestSend.textContent = 'Αποστολή αιτήματος';
			};
			requestSend?.addEventListener('click', sendRequest);
			// Το πεδίο βρίσκεται μέσα στη φόρμα της εταιρείας: το Enter στέλνει το αίτημα, όχι τη φόρμα.
			requestInput?.addEventListener('keydown', (event) => {
				if (event.key === 'Enter') { event.preventDefault(); sendRequest(); }
			});
			search?.addEventListener('input', () => {
				if (!request) return;
				const nothing = options.every((option) => option.hidden) && results.every((result) => result.hidden);
				request.classList.toggle('is-suggested', nothing);
				if (nothing && requestForm?.hidden) setRequestOpen(true);
				if (nothing && requestInput && requestSend && !requestSend.hidden) requestInput.value = search.value.trim();
				if (nothing) search.focus();
			});
			select.addEventListener('keydown', (event) => {
				if (event.key === 'Escape' && !menu.hidden) { event.preventDefault(); setOpen(false); trigger.focus(); return; }
				if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
				if (event.target === requestInput) return;
				event.preventDefault();
				if (menu.hidden) { setOpen(true); return; }
				const list = visibleOptions();
				if (!list.length) return;
				const index = list.indexOf(document.activeElement);
				const next = event.key === 'ArrowDown' ? (index + 1) % list.length : (index <= 0 ? list.length - 1 : index - 1);
				list[next].focus();
			});
			search?.addEventListener('keydown', (event) => {
				if (event.key === 'Enter') { event.preventDefault(); visibleOptions()[0]?.click(); }
			});
			document.addEventListener('click', (event) => { if (!menu.hidden && !select.contains(event.target)) setOpen(false); });
		}

		tiles.forEach((tile) => {
			tile.querySelector('.mbcp-layout-preview-link')?.addEventListener('click', (event) => event.stopPropagation());
			const image = tile.querySelector('.mbcp-template-media img');
			const imageFallback = () => {
				if (!image || image.hidden) return;
				image.hidden = true;
				const fallback = document.createElement('span');
				fallback.textContent = 'Ανοίξτε την προεπισκόπηση layout';
				image.after(fallback);
			};
			image?.addEventListener('error', imageFallback);
			if (image?.complete && !image.naturalWidth) imageFallback();
		});
	});

	const sidebar = app.querySelector('[data-mbcp-sidebar]');
	const sidebarCollapse = app.querySelector('[data-mbcp-sidebar-collapse]');
	const compactSidebarMedia = window.matchMedia('(max-width: 820px)');
	const closeSidebar = () => app.classList.remove('is-sidebar-open');
	const savedSidebarState = () => {
		try { return window.localStorage.getItem('mbcpSidebarCollapsed') === '1'; } catch (error) { return false; }
	};
	const syncSidebarCollapse = () => {
		const collapsed = !compactSidebarMedia.matches && savedSidebarState();
		app.classList.toggle('is-sidebar-collapsed', collapsed);
		sidebarCollapse?.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
		if (sidebarCollapse) {
			sidebarCollapse.setAttribute('aria-label', collapsed ? 'Ανάπτυξη menu' : 'Σύμπτυξη menu');
			sidebarCollapse.title = collapsed ? 'Ανάπτυξη menu' : 'Σύμπτυξη menu';
		}
		sidebar?.querySelectorAll('.mbcp-manager-nav a, .mbcp-manager-nav button, .mbcp-manager-logout').forEach((item) => {
			const label = item.querySelector('span')?.textContent?.trim();
			if (collapsed && label) item.title = label;
			else item.removeAttribute('title');
		});
	};
	syncSidebarCollapse();
	sidebarCollapse?.addEventListener('click', () => {
		const collapsed = !app.classList.contains('is-sidebar-collapsed');
		try { window.localStorage.setItem('mbcpSidebarCollapsed', collapsed ? '1' : '0'); } catch (error) { /* Private browsing may block storage. */ }
		syncSidebarCollapse();
	});
	compactSidebarMedia.addEventListener?.('change', syncSidebarCollapse);
	app.querySelector('[data-mbcp-sidebar-toggle]')?.addEventListener('click', () => app.classList.add('is-sidebar-open'));
	app.querySelector('[data-mbcp-sidebar-close]')?.addEventListener('click', closeSidebar);
	sidebar?.querySelectorAll('a, button').forEach((item) => item.addEventListener('click', () => {
		if (compactSidebarMedia.matches) closeSidebar();
	}));

	const profileMenu = app.querySelector('[data-mbcp-profile-menu]');
	const profileToggle = app.querySelector('[data-mbcp-profile-toggle]');
	const closeProfileMenu = () => {
		profileMenu?.classList.remove('is-open');
		profileToggle?.setAttribute('aria-expanded', 'false');
	};
	profileToggle?.addEventListener('click', (event) => {
		event.stopPropagation();
		const open = !profileMenu?.classList.contains('is-open');
		profileMenu?.classList.toggle('is-open', open);
		profileToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
	});
	profileMenu?.querySelectorAll('a, [data-mbcp-toggle]').forEach((item) => item.addEventListener('click', closeProfileMenu));
	document.addEventListener('click', (event) => {
		if (profileMenu && !profileMenu.contains(event.target)) closeProfileMenu();
	});
	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape') {
			closeProfileMenu();
			closeSidebar();
		}
	});

	const notificationMenu = app.querySelector('[data-mbcp-notification-menu]');
	const notificationToggle = app.querySelector('[data-mbcp-notification-toggle]');
	const closeNotificationMenu = () => {
		notificationMenu?.classList.remove('is-open');
		notificationToggle?.setAttribute('aria-expanded', 'false');
	};
	const markNotificationsRead = async (ids = []) => {
		if (!window.mbcpManager?.ajaxUrl || !window.mbcpManager?.notificationNonce) return;
		const body = new URLSearchParams({ action: 'mbcp_mark_notifications_read', nonce: window.mbcpManager.notificationNonce });
		ids.forEach((id) => body.append('ids[]', id));
		try {
			const response = await fetch(window.mbcpManager.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body, keepalive: true });
			if (!response.ok) return;
			const count = app.querySelector('[data-mbcp-notification-count]');
			if (!ids.length) {
				app.querySelectorAll('[data-mbcp-notification-id]').forEach((item) => item.classList.add('is-read'));
				count?.classList.add('is-hidden');
				app.querySelector('[data-mbcp-notifications-read-all]')?.remove();
				const status = notificationMenu?.querySelector('header small');
				if (status) status.textContent = 'Δεν υπάρχουν νέες ειδοποιήσεις';
			} else {
				ids.forEach((id) => app.querySelector(`[data-mbcp-notification-id="${id}"]`)?.classList.add('is-read'));
				const remaining = app.querySelectorAll('[data-mbcp-notification-id]:not(.is-read)').length;
				if (count) {
					count.textContent = String(Math.min(99, remaining));
					count.classList.toggle('is-hidden', remaining === 0);
				}
			}
		} catch (error) {
			// The visual state remains unchanged when the request fails.
		}
	};
	notificationToggle?.addEventListener('click', (event) => {
		event.stopPropagation();
		closeProfileMenu();
		const open = !notificationMenu?.classList.contains('is-open');
		notificationMenu?.classList.toggle('is-open', open);
		notificationToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
	});
	app.querySelector('[data-mbcp-notifications-read-all]')?.addEventListener('click', () => markNotificationsRead());
	app.querySelectorAll('[data-mbcp-notification-id] a').forEach((link) => link.addEventListener('click', () => {
		const item = link.closest('[data-mbcp-notification-id]');
		if (item && !item.classList.contains('is-read')) markNotificationsRead([item.dataset.mbcpNotificationId]);
	}));
	document.addEventListener('click', (event) => {
		if (notificationMenu && !notificationMenu.contains(event.target)) closeNotificationMenu();
	});
	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape') closeNotificationMenu();
	});

  // 4.11.0: ένα μόνο ενεργό στοιχείο στο sidebar κάθε φορά.
  const setActiveNav = (key) => {
	app.querySelectorAll('.mbcp-manager-nav [data-mbcp-nav]').forEach((item) => item.classList.toggle('is-active', item.dataset.mbcpNav === key));
  };

  app.querySelectorAll('[data-mbcp-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
      const panel = app.querySelector(`[data-mbcp-panel="${button.dataset.mbcpToggle}"]`);
	  if (!panel) return;
	  app.querySelectorAll('.mbcp-company-view, .mbcp-saas-home, .mbcp-create-view, .mbcp-documentation, .mbcp-account-panel, [data-mbcp-panel]').forEach((view) => view.classList.add('is-hidden'));
	  panel.classList.remove('is-hidden');
	  setActiveNav(button.dataset.mbcpNav || button.dataset.mbcpToggle);
	  const panelLabels = {
		companies: ['Οι εταιρείες μου', 'Διαχειριστείτε όλες τις εταιρικές σας σελίδες από ένα σημείο.'],
		account: ['Πακέτα και Χρέωση', 'Δείτε το πακέτο, τις άδειες και τις διαθέσιμες αναβαθμίσεις.'],
		support: ['Συνομιλίες υποστήριξης', 'Στείλτε μήνυμα και παρακολουθήστε τις απαντήσεις της ομάδας μας.'],
		profile: ['Ο λογαριασμός μου', 'Ενημερώστε τα προσωπικά στοιχεία του λογαριασμού σας.'],
		documentation: ['Οδηγίες χρήσης', 'Βρείτε βοήθεια για τη διαχείριση της εταιρικής σας σελίδας.'],
		changelog: ['Changelog', 'Δείτε όλες τις αλλαγές και τις βελτιώσεις ανά έκδοση.'],
		'new-company': ['Νέα εταιρεία', 'Δημιουργήστε μία νέα εταιρική σελίδα.']
	  };
	  const labels = panelLabels[button.dataset.mbcpToggle];
	  if (labels) {
		const title = app.querySelector('.mbcp-manager-title h1');
		const copy = app.querySelector('.mbcp-manager-title p');
		if (title) title.textContent = labels[0];
		if (copy) copy.textContent = labels[1];
	  }
	  app.classList.remove('is-sidebar-open');
	  const scrollTarget = button.dataset.mbcpToggle === 'companies' ? app.querySelector('#mbcp-companies') : panel;
	  scrollTarget?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  // 4.11.8: «Έγγραφα» είναι η πέμπτη ενότητα της μπάρας βημάτων. Η μπάρα μένει ορατή και στα έγγραφα,
  // ενώ τα βήματα 1–4 επιστρέφουν στη φόρμα στοιχείων.
  const editorShell = app.querySelector('[data-mbcp-editor-shell]');
  const setEditorMode = (mode) => {
    app.querySelectorAll('[data-mbcp-tabpanel]').forEach((panel) => panel.classList.toggle('is-hidden', panel.dataset.mbcpTabpanel !== mode));
    editorShell?.classList.toggle('is-documents', mode === 'filings');
    app.querySelectorAll('[data-mbcp-tab]').forEach((tab) => {
      const active = tab.dataset.mbcpTab === mode;
      tab.classList.toggle('is-active', active);
      tab.setAttribute('aria-current', active ? 'page' : 'false');
    });
    if (mode === 'filings') {
      app.querySelectorAll('[data-mbcp-step]').forEach((button) => { button.classList.remove('is-active'); button.setAttribute('aria-current', 'false'); });
      setActiveNav('documents');
    }
  };
  app.querySelectorAll('[data-mbcp-tab]').forEach((tab) => tab.addEventListener('click', () => {
    setEditorMode(tab.dataset.mbcpTab);
    if (editorShell && editorShell.getBoundingClientRect().top < 0) editorShell.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }));

  app.querySelector('[data-mbcp-open-filings]')?.addEventListener('click', () => {
    app.querySelector('[data-mbcp-tab="filings"]')?.click();
  });

  const globalSearch = app.querySelector('.mbcp-global-search input');
  globalSearch?.addEventListener('input', () => {
    const query = globalSearch.value.trim().toLocaleLowerCase('el');
    app.querySelectorAll('.mbcp-company-item, .mbcp-company-grid article, .mbcp-manager-company').forEach((item) => {
      item.classList.toggle('is-search-hidden', query && !item.textContent.toLocaleLowerCase('el').includes(query));
    });
  });

  app.querySelectorAll('[data-mbcp-wizard]').forEach((wizard) => {
    const stepButtons = [...app.querySelectorAll('[data-mbcp-step]')];
    const panels = [...wizard.querySelectorAll('[data-mbcp-step-panel]')];
    let current = 1;

    const showStep = (step, scroll = true) => {
      if (editorShell?.classList.contains('is-documents') || wizard.closest('[data-mbcp-tabpanel]')?.classList.contains('is-hidden')) {
        setEditorMode('details');
        setActiveNav(Number(step) === 4 ? 'templates' : 'companies');
      }
      current = Math.max(1, Math.min(panels.length, Number(step)));
      stepButtons.forEach((button) => {
        const active = Number(button.dataset.mbcpStep) === current;
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-current', active ? 'step' : 'false');
      });
      panels.forEach((panel) => panel.classList.toggle('is-hidden', Number(panel.dataset.mbcpStepPanel) !== current));
      if (scroll) wizard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    stepButtons.forEach((button) => button.addEventListener('click', () => showStep(button.dataset.mbcpStep)));
    wizard.querySelectorAll('[data-mbcp-next]').forEach((button) => button.addEventListener('click', () => showStep(current + 1)));
    wizard.querySelectorAll('[data-mbcp-prev]').forEach((button) => button.addEventListener('click', () => showStep(current - 1)));
	wizard.noValidate = true;
	// Μόλις διορθωθεί ένα πεδίο, φεύγει η κόκκινη ένδειξη.
	wizard.addEventListener('change', (event) => {
		const box = event.target.closest('.mbcp-policy-consent, .mbcp-template-picker, .mbcp-upload, .mbcp-field');
		if (box?.classList.contains('is-invalid') && (event.target.type !== 'checkbox' || event.target.checked)) box.classList.remove('is-invalid');
	});
	wizard.addEventListener('submit', (event) => {
		wizard.querySelectorAll('.is-invalid').forEach((field) => field.classList.remove('is-invalid'));
		const issues = [];
		const addIssue = (selector, message, step) => {
			const input = wizard.querySelector(selector);
			if (!input) return;
			const value = input.type === 'file' ? Boolean(input.dataset.existing === '1' || input.files?.length) : Boolean(input.value.trim());
			if (value) return;
			issues.push({ input, message, step });
		};
		addIssue('[name="legal_name"]', 'Επωνυμία', 1);
		addIssue('[name="primary_kad_code"]', 'Κύριος ΚΑΔ (αριθμός)', 2);
		addIssue('[name="primary_kad_description"]', 'Κύριος ΚΑΔ (περιγραφή)', 2);
		if (!wizard.querySelector('[name="template_page_id"]:checked')) {
			const templateInput = wizard.querySelector('[name="template_page_id"]');
			if (templateInput) issues.push({ input: templateInput, message: 'Πρότυπο εμφάνισης', step: 4 });
		}
		const policy = wizard.querySelector('[name="mbcp_publication_policy_acceptance"]');
		if (policy && !policy.checked) issues.push({ input: policy, message: 'Αποδοχή της Πολιτικής Ορθής Χρήσης και Υπεύθυνης Δημοσίευσης', step: 4 });

		const formatChecks = [
			['[name="gemi_number"]', /^[0-9]{1,12}$/, 'Ο αριθμός ΓΕΜΗ πρέπει να έχει μόνο ψηφία (έως 12).', 1],
			['[name="vat_number"]', /^[0-9]{9}$/, 'Το ΑΦΜ πρέπει να έχει ακριβώς 9 ψηφία.', 1],
			['[name="phone"]', /^[0-9+().\s\/-]+$/, 'Το τηλέφωνο περιέχει μη επιτρεπτούς χαρακτήρες.', 3],
			['[name="email"]', /^[^\s@]+@[^\s@]+\.[^\s@]+$/, 'Η διεύθυνση email δεν είναι έγκυρη.', 3],
		];
		formatChecks.forEach(([selector, pattern, message, step]) => {
			const input = wizard.querySelector(selector);
			if (input?.value.trim() && !pattern.test(input.value.trim())) issues.push({ input, message, step });
		});
		wizard.querySelectorAll('[data-mbcp-kad-code]').forEach((input) => {
			if (input.value.trim() && !/^[0-9]+(?:\.[0-9]+)*$/.test(input.value.trim())) issues.push({ input, message: 'Οι κωδικοί ΚΑΔ δέχονται μόνο αριθμούς και τελείες.', step: 2 });
		});
		wizard.querySelectorAll('.mbcp-kad-row:not(.mbcp-kad-row--primary)').forEach((row) => {
			const code = row.querySelector('[name="secondary_kad_codes[]"]');
			const description = row.querySelector('[name="secondary_kad_descriptions[]"]');
			if (Boolean(code?.value.trim()) !== Boolean(description?.value.trim())) issues.push({ input: code?.value.trim() ? description : code, message: 'Κάθε δευτερεύων ΚΑΔ χρειάζεται αριθμό και περιγραφή.', step: 2 });
		});

		if (!issues.length) return;
		event.preventDefault();
		issues.forEach(({ input }) => input?.closest('.mbcp-field, .mbcp-upload, .mbcp-policy-consent, .mbcp-template-picker')?.classList.add('is-invalid'));
		// 4.11.16: ανοίγει το βήμα του πρώτου προβλήματος και κάνει ομαλή κύλιση ακριβώς σε αυτό
		// (π.χ. στο checkbox αποδοχής της πολιτικής), με σύντομο τονισμό, ώστε ο χρήστης να μην το ψάχνει.
		const firstIssue = issues[0];
		const target = firstIssue.input?.closest('.mbcp-policy-consent, .mbcp-template-picker, .mbcp-upload, .mbcp-field') || firstIssue.input;
		showStep(firstIssue.step, false);
		showFloatingAlert('Η εταιρεία δεν μπορεί να δημοσιευτεί ακόμη.', [...new Set(issues.map(({ message }) => message))]);
		window.requestAnimationFrame(() => {
			const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			target?.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
			if (target) {
				target.classList.remove('is-attention');
				void target.offsetWidth;
				target.classList.add('is-attention');
				window.setTimeout(() => target.classList.remove('is-attention'), 1800);
			}
			window.setTimeout(() => firstIssue.input?.focus({ preventScroll: true }), reduceMotion ? 0 : 450);
		});
	});
    showStep(1, false);
  });

  app.querySelectorAll('input[type="file"]').forEach((input) => {
    input.addEventListener('change', () => {
      const label = input.closest('label')?.querySelector('[data-mbcp-file-label], span');
      if (label && input.files?.[0]) label.textContent = input.files[0].name;
    });
  });

  // 4.11.23: στα κινητά οι φόρμες εταιρείας δείχνουν τον τίτλο κάθε πεδίου ως placeholder, χωρίς ετικέτα από πάνω.
  // Ισχύει μόνο για πεδία κειμένου/textarea· λίστες, ημερομηνίες, αρχεία και checkboxes κρατούν τον τίτλο τους.
  const placeholderMedia = window.matchMedia('(max-width: 760px)');
  const placeholderScopes = [...app.querySelectorAll('[data-mbcp-wizard], .mbcp-create-card')];
  const textControlSelector = 'input:not([type="checkbox"]):not([type="radio"]):not([type="file"]):not([type="date"]):not([type="hidden"]):not([type="color"]):not([type="range"]), textarea';
  // 4.11.24: στα κινητά οι λίστες με προτάσεις (Νομική μορφή, ΔΟΥ) γίνονται κανονικό <select>, ώστε να ανοίγει
  // η λίστα επιλογής του κινητού αντί για οριζόντιες προτάσεις πάνω από το πληκτρολόγιο. Το «Άλλο…» εμφανίζει πεδίο κειμένου.
  const OTHER_CHOICE = '__mbcp_other__';
  const syncNativeCombobox = (field) => {
    const input = field.querySelector('[data-mbcp-combobox-input]');
    const select = field.querySelector('[data-mbcp-native-select]');
    if (!input || !select) return;
    const value = input.value.trim();
    const known = [...select.options].some((option) => option.value === value && value !== '' && option.value !== OTHER_CHOICE);
    const custom = value !== '' && !known;
    select.value = custom ? OTHER_CHOICE : value;
    input.hidden = !custom && select.value !== OTHER_CHOICE;
    select.classList.toggle('is-empty', select.value === '');
  };
  const applyNativeComboboxes = () => {
    const mobile = placeholderMedia.matches;
    app.querySelectorAll('[data-mbcp-combobox]').forEach((field) => {
      const input = field.querySelector('[data-mbcp-combobox-input]');
      const list = input?.getAttribute('list') ? document.getElementById(input.getAttribute('list')) : field.querySelector('datalist');
      const label = field.querySelector(':scope > label');
      let select = field.querySelector('[data-mbcp-native-select]');
      if (!input) return;
      if (!mobile) {
        select?.remove();
        input.hidden = false;
        if (input.dataset.mbcpList) input.setAttribute('list', input.dataset.mbcpList);
        if ('mbcpComboPlaceholder' in input.dataset) input.placeholder = input.dataset.mbcpComboPlaceholder;
        field.classList.remove('is-native-select', 'has-placeholder-label');
        return;
      }
      if (select) { syncNativeCombobox(field); return; }
      const title = (label?.textContent || '').replace(/\s+/g, ' ').trim();
      if (input.getAttribute('list')) input.dataset.mbcpList = input.getAttribute('list');
      if (!('mbcpComboPlaceholder' in input.dataset)) input.dataset.mbcpComboPlaceholder = input.placeholder || '';
      select = document.createElement('select');
      select.dataset.mbcpNativeSelect = '';
      select.setAttribute('aria-label', title);
      const placeholder = new Option(title || 'Επιλέξτε…', '');
      placeholder.disabled = true;
      select.append(placeholder);
      [...(list?.options || [])].forEach((option) => {
        const value = option.value.trim();
        if (value && value !== 'Άλλο') select.append(new Option(value, value));
      });
      select.append(new Option('Άλλο…', OTHER_CHOICE));
      input.before(select);
      input.removeAttribute('list');
      input.placeholder = 'Πληκτρολογήστε τη δική σας επιλογή…';
      field.classList.add('is-native-select', 'has-placeholder-label');
      select.addEventListener('change', () => {
        if (select.value === OTHER_CHOICE) {
          input.value = '';
          input.hidden = false;
          input.focus();
        } else {
          input.value = select.value;
          input.hidden = true;
        }
        select.classList.toggle('is-empty', select.value === '');
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });
      syncNativeCombobox(field);
    });
  };
  const applyPlaceholderLabels = () => {
    const mobile = placeholderMedia.matches;
    applyNativeComboboxes();
    placeholderScopes.forEach((scope) => scope.querySelectorAll('.mbcp-field:not([data-mbcp-combobox])').forEach((field) => {
      const label = field.querySelector(':scope > label');
      const controls = field.querySelectorAll(textControlSelector);
      if (!label || controls.length !== 1 || field.querySelector('select')) return;
      const control = controls[0];
      const text = label.textContent.replace(/\s+/g, ' ').trim();
      if (!text) return;
      if (!('mbcpPlaceholder' in control.dataset)) control.dataset.mbcpPlaceholder = control.getAttribute('placeholder') || '';
      field.classList.toggle('has-placeholder-label', mobile);
      if (mobile) {
        control.setAttribute('placeholder', text);
        if (!control.getAttribute('aria-label')) control.setAttribute('aria-label', text);
      } else if (control.dataset.mbcpPlaceholder) {
        control.setAttribute('placeholder', control.dataset.mbcpPlaceholder);
      } else {
        control.removeAttribute('placeholder');
      }
    }));
  };
  if (placeholderScopes.length) {
    applyPlaceholderLabels();
    placeholderMedia.addEventListener?.('change', applyPlaceholderLabels);
    let placeholderTimer = 0;
    const placeholderObserver = new MutationObserver(() => {
      window.clearTimeout(placeholderTimer);
      placeholderTimer = window.setTimeout(applyPlaceholderLabels, 50);
    });
    placeholderScopes.forEach((scope) => placeholderObserver.observe(scope, { childList: true, subtree: true }));
  }

  // 4.11.12: όταν το «Αποθήκευση αλλαγών» της κεφαλίδας δεν φαίνεται, εμφανίζεται σταθερό κουμπί κάτω δεξιά.
  // Δεν εμφανίζεται στα Έγγραφα (έχουν δικές τους φόρμες) ούτε όταν είναι ανοιχτή άλλη ενότητα του Panel.
  const headSave = app.querySelector('[data-mbcp-head-save]');
  const companyView = headSave?.closest('.mbcp-company-view');
  if (headSave && companyView) {
    const floatingSave = document.createElement('button');
    floatingSave.type = 'submit';
    floatingSave.className = 'mbcp-primary mbcp-floating-save';
    floatingSave.setAttribute('form', headSave.getAttribute('form') || 'mbcp-company-form');
    floatingSave.innerHTML = '<svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M4 3h9.5L17 6.5V16a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Zm2 0v4h7V3M6 17v-6h8v6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg><span></span>';
    floatingSave.querySelector('span').textContent = headSave.textContent.trim() || 'Αποθήκευση αλλαγών';
    floatingSave.tabIndex = -1;
    floatingSave.setAttribute('aria-hidden', 'true');
    app.appendChild(floatingSave);
    const topOffset = () => {
      const styles = getComputedStyle(app);
      return (parseFloat(styles.getPropertyValue('--mbcp-sticky-offset')) || 0) + (parseFloat(styles.getPropertyValue('--mbcp-appbar-h')) || 0);
    };
    let frame = 0;
    const syncFloatingSave = () => {
      frame = 0;
      const viewVisible = !companyView.classList.contains('is-hidden') && companyView.offsetParent !== null;
      const inDocuments = Boolean(app.querySelector('[data-mbcp-editor-shell].is-documents'));
      const rect = headSave.getBoundingClientRect();
      const headVisible = rect.bottom > topOffset() + 4 && rect.top < window.innerHeight;
      const show = viewVisible && !inDocuments && !headVisible;
      floatingSave.classList.toggle('is-visible', show);
      floatingSave.tabIndex = show ? 0 : -1;
      floatingSave.setAttribute('aria-hidden', show ? 'false' : 'true');
    };
    const queueSync = () => { if (!frame) frame = window.requestAnimationFrame(syncFloatingSave); };
    window.addEventListener('scroll', queueSync, { passive: true });
    window.addEventListener('resize', queueSync);
    app.addEventListener('click', () => window.setTimeout(queueSync, 0));
    syncFloatingSave();
  }

  // 4.11.11: στα στοιχεία τιμολόγησης, η αλλαγή χώρας αλλάζει τη λίστα νομών/περιοχών όπως στο checkout.
  const billing = app.querySelector('[data-mbcp-billing]');
  const billingCountry = billing?.querySelector('[data-mbcp-billing-country]');
  if (billing && billingCountry) {
    let statesMap = {};
    try { statesMap = JSON.parse(billing.dataset.states || '{}') || {}; } catch (error) {}
    const stateWrap = billing.querySelector('[data-mbcp-billing-field="billing_state"]');
    const stateRequired = Boolean(stateWrap?.querySelector('[data-mbcp-billing-state]')?.required);
    billingCountry.addEventListener('change', () => {
      const current = stateWrap?.querySelector('[data-mbcp-billing-state]');
      if (!stateWrap || !current) return;
      const states = statesMap[billingCountry.value];
      let next;
      if (states && typeof states === 'object' && Object.keys(states).length) {
        next = document.createElement('select');
        next.append(new Option('Επιλέξτε…', ''));
        Object.entries(states).forEach(([code, name]) => next.append(new Option(String(name).replace(/<[^>]*>/g, ''), code)));
      } else {
        next = document.createElement('input');
        next.type = 'text';
      }
      next.id = current.id;
      next.name = current.name;
      next.dataset.mbcpBillingState = '';
      const hasNoStates = Boolean(states && typeof states === 'object' && !Object.keys(states).length);
      // Η υποχρεωτικότητα ανά χώρα ελέγχεται στον server (locale του WooCommerce)· στο πεδίο ελεύθερου κειμένου δεν μπλοκάρουμε.
      next.required = stateRequired && next.tagName === 'SELECT';
      stateWrap.hidden = hasNoStates;
      current.replaceWith(next);
    });
  }

  // 4.11.8: το κουμπί του καταστατικού ενεργοποιείται μόλις επιλεγεί PDF.
  const statuteFile = app.querySelector('[data-mbcp-statute-file]');
  statuteFile?.addEventListener('change', () => {
    const submit = app.querySelector('[data-mbcp-statute-submit]');
    if (submit) submit.disabled = !statuteFile.files?.length;
  });

  // 4.11.8: αλλαγή σειράς εγγράφων με σύρσιμο από τη λαβή ή με τα βέλη· η σειρά αποθηκεύεται αυτόματα.
  const filingSortable = app.querySelector('[data-mbcp-filing-sortable]');
  if (filingSortable) {
    const orderStatus = app.querySelector('[data-mbcp-filing-order-status]');
    const items = () => [...filingSortable.querySelectorAll('[data-mbcp-filing-item]')];
    const currentOrder = () => items().map((item) => item.dataset.mbcpFilingItem).join(',');
    let savedOrder = currentOrder();
    let saveTimer = 0;
    let statusTimer = 0;
    const showOrderStatus = (message, type) => {
      if (!orderStatus) return;
      window.clearTimeout(statusTimer);
      orderStatus.hidden = false;
      orderStatus.className = `mbcp-filing-order-status is-${type}`;
      orderStatus.textContent = message;
      if (type === 'success') statusTimer = window.setTimeout(() => { orderStatus.hidden = true; }, 2600);
    };
    const syncMoveButtons = () => {
      const list = items();
      list.forEach((item, index) => {
        const up = item.querySelector('[data-mbcp-filing-move="up"]');
        const down = item.querySelector('[data-mbcp-filing-move="down"]');
        if (up) up.disabled = index === 0;
        if (down) down.disabled = index === list.length - 1;
      });
      filingSortable.classList.toggle('is-single', list.length < 2);
    };
    const saveOrder = () => {
      window.clearTimeout(saveTimer);
      saveTimer = window.setTimeout(async () => {
        const order = currentOrder();
        if (order === savedOrder || typeof mbcpManager === 'undefined') return;
        showOrderStatus('Αποθήκευση σειράς…', 'saving');
        try {
          const body = new URLSearchParams({ action: 'mbcp_reorder_filings', nonce: mbcpManager.filingsNonce || '', company_id: filingSortable.dataset.company || '0' });
          order.split(',').forEach((id) => body.append('order[]', id));
          const response = await fetch(mbcpManager.ajaxUrl, { method: 'POST', credentials: 'same-origin', body });
          const result = await response.json();
          if (!result?.success) throw new Error(result?.data?.message || '');
          savedOrder = order;
          showOrderStatus('Η σειρά αποθηκεύτηκε ✓', 'success');
        } catch (error) {
          showOrderStatus(error.message || 'Η σειρά δεν αποθηκεύτηκε. Δοκιμάστε ξανά.', 'error');
        }
      }, 350);
    };
    // 4.11.9: η επεξεργασία ανοίγει μέσα στη γραμμή του αρχείου· ανοιχτή είναι μία κάθε φορά.
    const setFilingEdit = (item, open) => {
      const form = item?.querySelector('[data-mbcp-filing-edit]');
      const toggle = item?.querySelector('[data-mbcp-filing-edit-toggle]');
      if (!form || !toggle) return;
      form.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      item.classList.toggle('is-editing', open);
      if (open) form.querySelector('[name="filing_title"]')?.focus();
    };
    filingSortable.addEventListener('click', (event) => {
      const editToggle = event.target.closest('[data-mbcp-filing-edit-toggle]');
      const editCancel = event.target.closest('[data-mbcp-filing-edit-cancel]');
      if (editToggle || editCancel) {
        const item = (editToggle || editCancel).closest('[data-mbcp-filing-item]');
        const open = Boolean(editToggle) && !item.classList.contains('is-editing');
        items().forEach((other) => { if (other !== item) setFilingEdit(other, false); });
        setFilingEdit(item, open);
        if (!open) item.querySelector('[data-mbcp-filing-edit-toggle]')?.focus();
        return;
      }
      const button = event.target.closest('[data-mbcp-filing-move]');
      if (!button) return;
      const item = button.closest('[data-mbcp-filing-item]');
      const up = button.dataset.mbcpFilingMove === 'up';
      const sibling = up ? item.previousElementSibling : item.nextElementSibling;
      if (!sibling?.matches('[data-mbcp-filing-item]')) return;
      if (up) sibling.before(item); else sibling.after(item);
      item.classList.add('is-moved');
      window.setTimeout(() => item.classList.remove('is-moved'), 500);
      syncMoveButtons();
      (button.disabled ? item.querySelector(`[data-mbcp-filing-move="${up ? 'down' : 'up'}"]`) : button)?.focus();
      saveOrder();
    });
    let dragged = null;
    filingSortable.addEventListener('pointerdown', (event) => {
      const handle = event.target.closest('[data-mbcp-filing-handle]');
      if (handle) handle.closest('[data-mbcp-filing-item]').draggable = true;
    });
    filingSortable.addEventListener('dragstart', (event) => {
      dragged = event.target.closest?.('[data-mbcp-filing-item]');
      if (!dragged?.draggable) { event.preventDefault(); dragged = null; return; }
      event.dataTransfer.effectAllowed = 'move';
      try { event.dataTransfer.setData('text/plain', dragged.dataset.mbcpFilingItem); } catch (error) {}
      window.requestAnimationFrame(() => dragged?.classList.add('is-dragging'));
    });
    filingSortable.addEventListener('dragover', (event) => {
      if (!dragged) return;
      event.preventDefault();
      const target = event.target.closest('[data-mbcp-filing-item]');
      if (!target || target === dragged) return;
      const rect = target.getBoundingClientRect();
      if (event.clientY > rect.top + rect.height / 2) target.after(dragged); else target.before(dragged);
    });
    filingSortable.addEventListener('drop', (event) => { if (dragged) event.preventDefault(); });
    filingSortable.addEventListener('dragend', () => {
      if (!dragged) return;
      dragged.classList.remove('is-dragging');
      dragged.draggable = false;
      dragged = null;
      syncMoveButtons();
      saveOrder();
    });
    document.addEventListener('pointerup', () => { if (!dragged) items().forEach((item) => { item.draggable = false; }); });
    syncMoveButtons();
  }

  const filingRows = app.querySelector('[data-mbcp-filing-rows]');
  const filingTemplate = app.querySelector('#mbcp-filing-row-template');
  app.querySelector('[data-mbcp-add-row]')?.addEventListener('click', () => {
    if (!filingRows || !filingTemplate || filingRows.children.length >= 20) return;
    filingRows.appendChild(filingTemplate.content.cloneNode(true));
  });
  filingRows?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-mbcp-remove-row]');
    if (!button) return;
    const row = button.closest('.mbcp-filing-row');
    if (filingRows.children.length > 1) row?.remove();
    else row?.querySelectorAll('input').forEach((input) => { input.value = ''; });
  });

	const memberRows = app.querySelector('[data-mbcp-member-rows]');
	const memberTemplate = app.querySelector('#mbcp-member-row-template');
	app.querySelector('[data-mbcp-add-member]')?.addEventListener('click', () => {
		if (!memberRows || !memberTemplate || memberRows.children.length >= 50) return;
		memberRows.appendChild(memberTemplate.content.cloneNode(true));
	});
	memberRows?.addEventListener('click', (event) => {
		const button = event.target.closest('[data-mbcp-remove-member]');
		if (!button) return;
		const row = button.closest('.mbcp-member-row');
		if (memberRows.children.length > 1) row?.remove();
		else row?.querySelectorAll('input').forEach((input) => { input.value = ''; });
	});

	app.querySelectorAll('[data-mbcp-combobox-input]').forEach((input) => {
		input.addEventListener('change', () => {
			if (input.value.trim() !== 'Άλλο') return;
			input.value = '';
			input.placeholder = 'Πληκτρολογήστε τη δική σας επιλογή…';
			input.focus();
		});
	});

	const kadRows = app.querySelector('[data-mbcp-kad-rows]');
	const kadTemplate = app.querySelector('#mbcp-kad-row-template');
	app.querySelector('[data-mbcp-add-kad]')?.addEventListener('click', () => {
		if (!kadRows || !kadTemplate || kadRows.children.length >= 50) return;
		kadRows.appendChild(kadTemplate.content.cloneNode(true));
	});
	kadRows?.addEventListener('click', (event) => {
		const button = event.target.closest('[data-mbcp-remove-kad]');
		if (!button) return;
		const row = button.closest('.mbcp-kad-row');
		if (kadRows.children.length > 1) row?.remove();
		else row?.querySelectorAll('input').forEach((input) => { input.value = ''; });
	});

	const setDemoValue = (root, name, value) => {
		const field = root?.querySelector(`[name="${name}"]`);
		if (!field) return;
		field.value = value;
		field.dispatchEvent(new Event('input', { bubbles: true }));
		field.dispatchEvent(new Event('change', { bubbles: true }));
	};
	// 4.10.18: after autofill the same button becomes the submit action.
	const turnIntoSubmit = (button, label) => {
		button.dataset.mbcpFilled = '1';
		button.textContent = label;
		button.classList.add('is-filled');
	};
	const submitForm = (form) => {
		if (!form) return;
		if (typeof form.requestSubmit === 'function') form.requestSubmit();
		else form.submit();
	};
	app.querySelector('[data-mbcp-demo-fill-create]')?.addEventListener('click', (event) => {
		const button = event.currentTarget;
		const form = button.closest('form');
		if (button.dataset.mbcpFilled === '1') {
			submitForm(form);
			return;
		}
		setDemoValue(form, 'legal_name', 'Aetherion Digital Μονοπρόσωπη ΙΚΕ');
		setDemoValue(form, 'subdomain', 'aetherion-digital');
		turnIntoSubmit(button, 'Δημιουργία εταιρείας');
	});

	app.querySelector('[data-mbcp-demo-autofill]')?.addEventListener('click', (event) => {
		const button = event.currentTarget;
		const form = button.closest('form');
		if (button.dataset.mbcpFilled === '1') {
			submitForm(form);
			return;
		}
		const values = {
			legal_name: 'Aetherion Digital Μονοπρόσωπη ΙΚΕ',
			distinctive: 'Aetherion Digital',
			legal_form: 'Ιδιωτική Κεφαλαιουχική Εταιρεία (ΙΚΕ)',
			gemi_number: '000000000000',
			vat_number: '000000000',
			tax_office: 'ΔΟΥ Χαλανδρίου',
			founding_year: '2024',
			incorporation_date: '2024-03-15',
			company_capital: '10.000,00 €',
			business_object_short: 'Σχεδιασμός και ανάπτυξη σύγχρονων ψηφιακών εφαρμογών για μικρές και μεσαίες επιχειρήσεις.',
			primary_kad_code: '62.01.11.00',
			primary_kad_description: 'Υπηρεσίες σχεδιασμού και ανάπτυξης τεχνολογιών πληροφορικής',
			company_summary: 'Η Aetherion Digital είναι μια φανταστική εταιρεία τεχνολογίας που δημιουργήθηκε αποκλειστικά για την παρουσίαση του MyBusiness.',
			full_description: 'Η Aetherion Digital σχεδιάζει ψηφιακές εμπειρίες, εταιρικές ιστοσελίδες και εφαρμογές που βοηθούν τις επιχειρήσεις να οργανώνουν και να παρουσιάζουν αποτελεσματικά τις υπηρεσίες τους. Όλα τα στοιχεία αυτού του προφίλ είναι ενδεικτικά και χρησιμοποιούνται αποκλειστικά στο προσωρινό demo περιβάλλον.',
			address: 'Αριστείδου 27, 152 32 Χαλάνδρι',
			phone: '+30 210 0000000',
			email: 'hello@aetherion-demo.example',
			'social_links[facebook]': 'https://facebook.com/aetherion-demo',
			'social_links[instagram]': 'https://instagram.com/aetherion_demo',
			'social_links[linkedin]': 'https://linkedin.com/company/aetherion-demo',
			'social_links[youtube]': 'https://youtube.com/@aetherion-demo'
		};
		Object.entries(values).forEach(([name, value]) => setDemoValue(form, name, value));

		if (!kadRows?.querySelector('.mbcp-kad-row')) app.querySelector('[data-mbcp-add-kad]')?.click();
		const secondaryKad = kadRows?.querySelector('.mbcp-kad-row');
		setDemoValue(secondaryKad, 'secondary_kad_codes[]', '62.02.30.00');
		setDemoValue(secondaryKad, 'secondary_kad_descriptions[]', 'Υπηρεσίες τεχνικής υποστήριξης τεχνολογιών πληροφορικής');

		if (!memberRows?.querySelector('.mbcp-member-row')) app.querySelector('[data-mbcp-add-member]')?.click();
		const member = memberRows?.querySelector('.mbcp-member-row');
		setDemoValue(member, 'member_names[]', 'Άννα Δείγματος');
		setDemoValue(member, 'member_positions[]', 'Διαχειρίστρια');
		setDemoValue(member, 'member_participations[]', '100%');

		turnIntoSubmit(button, 'Αποθήκευση στοιχείων');
		const intro = button.closest('.mbcp-demo-autofill');
		const introTitle = intro?.querySelector('strong');
		const introCopy = intro?.querySelector('span');
		if (introTitle) introTitle.textContent = 'Τα δοκιμαστικά στοιχεία συμπληρώθηκαν';
		if (introCopy) introCopy.textContent = 'Ελέγξτε ή αλλάξτε ό,τι θέλετε και αποθηκεύστε για να ενημερωθεί η εταιρική σελίδα.';
		app.querySelector('[data-mbcp-step="1"]')?.click();
		button.focus({ preventScroll: true });
	});

	// 4.10.17: package, renewal and completion summary opens on demand from the steps bar.
	const summaryBar = app.querySelector('[data-mbcp-summary]');
	const summaryToggle = summaryBar?.querySelector('[data-mbcp-summary-toggle]');
	const summaryPop = summaryBar?.querySelector('[data-mbcp-summary-pop]');
	if (summaryToggle && summaryPop) {
		const setSummary = (open) => {
			summaryPop.hidden = !open;
			summaryToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			summaryBar.classList.toggle('is-summary-open', open);
		};
		summaryToggle.addEventListener('click', (event) => {
			event.stopPropagation();
			setSummary(summaryPop.hidden);
		});
		summaryBar.querySelector('[data-mbcp-summary-close]')?.addEventListener('click', () => {
			setSummary(false);
			summaryToggle.focus();
		});
		document.addEventListener('click', (event) => {
			if (!summaryPop.hidden && !summaryPop.contains(event.target) && !summaryToggle.contains(event.target)) setSummary(false);
		});
		document.addEventListener('keydown', (event) => {
			if (event.key === 'Escape' && !summaryPop.hidden) {
				setSummary(false);
				summaryToggle.focus();
			}
		});
		summaryBar.querySelectorAll('[data-mbcp-step]').forEach((button) => button.addEventListener('click', () => setSummary(false)));
	}

  const editor = app.querySelector('[data-mbcp-wizard]');
  const ring = app.querySelector('[data-mbcp-progress-ring]');
	if (editor && ring) {
    const hasValue = (name) => Boolean(editor.querySelector(`[name="${name}"]`)?.value.trim());
    const hasFile = (name) => {
      const input = editor.querySelector(`[name="${name}"]`);
      return Boolean(input && (input.dataset.existing === '1' || input.files?.length));
    };
    const isDemo = app.dataset.mbcpDemo === '1';
    const checks = [
      () => hasValue('legal_name'),
      () => hasValue('gemi_number'),
      () => hasValue('primary_kad_code') && hasValue('primary_kad_description'),
      () => hasValue('email'),
      () => Boolean(editor.querySelector('[name="template_page_id"]:checked')),
    ];
	if (!isDemo) checks.splice(4, 0, () => hasFile('logo'));
    const stepChecks = {
      1: () => hasValue('legal_name') && hasValue('gemi_number'),
      2: () => hasValue('primary_kad_code') && hasValue('primary_kad_description'),
      3: () => hasValue('email'),
      4: () => (isDemo || hasFile('logo')) && Boolean(editor.querySelector('[name="template_page_id"]:checked')),
    };
    const updateProgress = () => {
      const completed = checks.filter((check) => check()).length;
      const progress = Math.round((completed / checks.length) * 100);
      ring.style.setProperty('--progress', progress);
      ring.querySelector('span').textContent = `${progress}%`;
      const miniRing = app.querySelector('[data-mbcp-mini-ring]');
      const miniValue = app.querySelector('[data-mbcp-mini-value]');
      const progressCard = ring.closest('.mbcp-progress-card');
      const progressTitle = progressCard?.querySelector(':scope > div:last-child > strong');
      const progressLine = progressCard?.querySelector('.mbcp-progress-line i');
      if (progressTitle) progressTitle.textContent = `${progress}% ολοκληρωμένο`;
      if (progressLine) progressLine.style.width = `${progress}%`;
      if (miniRing) miniRing.style.setProperty('--progress', progress);
      if (miniValue) miniValue.textContent = `${progress}%`;
      app.querySelector('[data-mbcp-summary-toggle]')?.setAttribute('aria-label', `Σύνοψη εταιρείας: ${progress}% ολοκληρωμένο`);
      const copy = app.querySelector('[data-mbcp-progress-copy]');
      if (copy) copy.textContent = progress === 100 ? 'Όλα τα βασικά στοιχεία έχουν συμπληρωθεί.' : `${checks.length - completed} βασικά στοιχεία απομένουν.`;
      app.querySelectorAll('[data-mbcp-step]').forEach((button) => {
        button.classList.toggle('is-complete', stepChecks[button.dataset.mbcpStep]?.() || false);
      });
    };
    editor.addEventListener('input', updateProgress);
    editor.addEventListener('change', updateProgress);
		updateProgress();
	}

	const upgrade = app.querySelector('[data-mbcp-upgrade]');
	if (upgrade) {
		const input = upgrade.querySelector('input[name="bundle_target"]');
		const allowed = JSON.parse(upgrade.dataset.allowed || '[]').map(Number);
		const prices = JSON.parse(upgrade.dataset.prices || '{}');
		const current = Number(upgrade.dataset.current || 0);
		const currentPrice = Number(upgrade.dataset.currentPrice || 0);
		const renewal = Number(upgrade.dataset.renewal || 0);
		const singleName = upgrade.dataset.singleName || 'Business Launch';
		const agencyName = upgrade.dataset.agencyName || 'Agency Pro';
		const annualPrice = (licenses) => Number(prices[licenses] || 0);
		const money = new Intl.NumberFormat('el-GR', { style: 'currency', currency: 'EUR', minimumFractionDigits: 2 });
		const closest = (value) => allowed.reduce((best, size) => Math.abs(size - value) < Math.abs(best - value) ? size : best, allowed[0]);
		// 4.11.28: κουπόνι έκπτωσης. Ο server ελέγχει τον κωδικό για την τρέχουσα επιλογή και επιστρέφει την έκπτωση.
		const couponBox = upgrade.querySelector('[data-mbcp-coupon]');
		const coupon = couponBox ? (() => {
			const toggle = couponBox.querySelector('[data-mbcp-coupon-toggle]');
			const row = couponBox.querySelector('[data-mbcp-coupon-row]');
			const field = couponBox.querySelector('[data-mbcp-coupon-input]');
			const apply = couponBox.querySelector('[data-mbcp-coupon-apply]');
			const message = couponBox.querySelector('[data-mbcp-coupon-message]');
			const selected = upgrade.querySelector('[data-mbcp-upgrade-selected]');
			const discountLine = upgrade.querySelector('[data-mbcp-upgrade-discount]');
			const config = window.mbcpManager || {};
			let applied = '';
			let timer = 0;
			let request = 0;
			const say = (text, type) => {
				message.textContent = text;
				message.className = `mbcp-coupon-message${type ? ` is-${type}` : ''}`;
			};
			const setApplied = (code) => {
				applied = code;
				field.readOnly = Boolean(code);
				apply.textContent = code ? 'Αφαίρεση' : 'Εφαρμογή';
				couponBox.classList.toggle('is-applied', Boolean(code));
				if (!code) {
					discountLine.hidden = true;
					discountLine.textContent = '';
				}
			};
			const check = async (code) => {
				const current = ++request;
				apply.disabled = true;
				say('Έλεγχος κουπονιού…', '');
				const body = new URLSearchParams({ action: 'mbcp_preview_upgrade_coupon', nonce: config.upgradeCouponNonce || '', code, target: input.value, mode: upgrade.querySelector('input[name="upgrade_mode"]:checked')?.value || 'prorated' });
				try {
					const response = await fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body });
					const json = await response.json();
					if (current !== request) return;
					if (!json.success) throw new Error(json.data?.message || 'Το κουπόνι δεν μπορεί να εφαρμοστεί.');
					setApplied(json.data.code);
					field.value = json.data.code;
					selected.textContent = money.format(json.data.total);
					discountLine.hidden = false;
					discountLine.textContent = `Έκπτωση −${money.format(json.data.discount)}${json.data.label ? ` (${json.data.label})` : ''} από ${money.format(json.data.charge)}`;
					say(json.data.total > 0 ? `Το κουπόνι «${json.data.code}» εφαρμόστηκε.` : `Το κουπόνι «${json.data.code}» καλύπτει όλη τη χρέωση. Η αναβάθμιση θα ολοκληρωθεί χωρίς πληρωμή.`, 'success');
				} catch (error) {
					if (current !== request) return;
					setApplied('');
					say(error.message || 'Δεν ήταν δυνατός ο έλεγχος του κουπονιού.', 'error');
				} finally {
					if (current === request) apply.disabled = false;
				}
			};
			toggle.addEventListener('click', () => {
				const open = row.hidden;
				row.hidden = !open;
				toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
				if (open) field.focus();
			});
			apply.addEventListener('click', () => {
				if (applied) {
					setApplied('');
					field.value = '';
					say('', '');
					updateUpgrade();
					field.focus();
					return;
				}
				const code = field.value.trim();
				if (!code) {
					say('Πληκτρολογήστε τον κωδικό του κουπονιού.', 'error');
					field.focus();
					return;
				}
				check(code);
			});
			field.addEventListener('keydown', (event) => {
				if (event.key === 'Enter') {
					event.preventDefault();
					if (!applied) apply.click();
				}
			});
			field.addEventListener('input', () => { if (!applied) say('', ''); });
			return {
				refresh: () => {
					if (!applied) return;
					clearTimeout(timer);
					timer = setTimeout(() => check(applied), 350);
				},
			};
		})() : null;
		const updateUpgrade = () => {
			const target = closest(Number(input.value));
			input.value = String(target);
			const ratio = Math.min(1, Math.max(0, ((renewal * 1000) - Date.now()) / (365 * 86400000)));
			const prorated = Math.max(0, (annualPrice(target) - currentPrice) * ratio);
			const restart = Math.max(0, annualPrice(target) - (currentPrice * ratio));
			upgrade.querySelector('[data-mbcp-upgrade-count]').textContent = String(target);
			upgrade.querySelector('[data-mbcp-upgrade-prorated]').textContent = money.format(prorated);
			upgrade.querySelector('[data-mbcp-upgrade-restart]').textContent = money.format(restart);
			upgrade.querySelector('[data-mbcp-upgrade-package]').textContent = `${target < 5 ? singleName : agencyName} · ${target} άδειες`;
			upgrade.querySelectorAll('[data-mbcp-tier]').forEach((tier) => tier.classList.toggle('is-selected', tier.dataset.mbcpTier === (target < 5 ? 'business_launch' : 'agency_pro')));
			const tierCopy = upgrade.querySelector('[data-mbcp-tier-copy]');
			if (tierCopy) tierCopy.textContent = target < 5 ? `Παραμένετε στο Business Launch με ${target} άδειες.` : `Με μία πληρωμή μεταβαίνετε απευθείας στο Agency Pro με ${target} άδειες.`;
			upgrade.querySelector('[data-mbcp-upgrade-annual]').textContent = `Ετήσια αξία ${money.format(annualPrice(target))}`;
			upgrade.querySelectorAll('[data-mbcp-renewal-value]').forEach((element) => { element.textContent = money.format(annualPrice(target)); });
			const mode = upgrade.querySelector('input[name="upgrade_mode"]:checked')?.value || 'prorated';
			upgrade.querySelector('[data-mbcp-upgrade-selected]').textContent = money.format(mode === 'restart' ? restart : prorated);
			coupon?.refresh();
		};
		const move = (offset) => {
			const index = Math.max(0, allowed.indexOf(Number(input.value)));
			input.value = String(allowed[Math.max(0, Math.min(allowed.length - 1, index + offset))]);
			updateUpgrade();
		};
		input?.addEventListener('input', updateUpgrade);
		upgrade.querySelectorAll('input[name="upgrade_mode"]').forEach((radio) => radio.addEventListener('change', updateUpgrade));
		upgrade.querySelector('[data-mbcp-upgrade-minus]')?.addEventListener('click', () => move(-1));
		upgrade.querySelector('[data-mbcp-upgrade-plus]')?.addEventListener('click', () => move(1));
		updateUpgrade();
	}

	const purchase = app.querySelector('[data-mbcp-purchase]');
	if (purchase) {
		const prices = JSON.parse(purchase.dataset.bundlePrices || '{}');
		const slider = purchase.querySelector('input[name="package_slots"]');
		const kinds = purchase.querySelectorAll('input[name="package_kind"]');
		const allowed = Object.keys(prices).map(Number).sort((a, b) => a - b);
		const money = new Intl.NumberFormat('el-GR', { style: 'currency', currency: 'EUR', minimumFractionDigits: 2 });
		const closest = (value) => allowed.reduce((best, size) => Math.abs(size - value) < Math.abs(best - value) ? size : best, allowed[0]);
		const updatePurchase = () => {
			const kind = purchase.querySelector('input[name="package_kind"]:checked')?.value || 'single';
			const sliderWrap = purchase.querySelector('[data-mbcp-purchase-slider]');
			if (sliderWrap) sliderWrap.hidden = kind !== 'bundle';
			if (kind === 'bundle' && slider && allowed.length) {
				const slots = closest(Number(slider.value));
				slider.value = String(slots);
				purchase.querySelector('[data-mbcp-purchase-count]').textContent = String(slots);
				purchase.querySelector('[data-mbcp-purchase-total]').textContent = money.format(Number(prices[slots] || 0));
			}
			const selected = purchase.querySelector('input[name="package_kind"]:checked')?.closest('label')?.querySelector('b');
			if (selected) purchase.querySelector('[data-mbcp-purchase-name]').textContent = selected.textContent;
		};
		kinds.forEach((radio) => radio.addEventListener('change', updatePurchase));
		slider?.addEventListener('input', updatePurchase);
		updatePurchase();
	}

	// 4.11.0: η ανανέωση ανοίγει το καλάθι σε νέα καρτέλα. Όταν ο χρήστης επιστρέφει, το κουμπί
	// διαβάζει ξανά το καλάθι, ώστε να μη γράφει «Ολοκλήρωση πληρωμής» αν η ανανέωση αφαιρέθηκε.
	const renewalButton = app.querySelector('[data-mbcp-renewal-button]');
	const refreshRenewalButton = async () => {
		if (!renewalButton || document.hidden || typeof mbcpManager === 'undefined') return;
		try {
			const body = new URLSearchParams({ action: 'mbcp_renewal_state', nonce: mbcpManager.notificationNonce });
			const response = await fetch(mbcpManager.ajaxUrl, { method: 'POST', credentials: 'same-origin', body });
			const result = await response.json();
			if (result?.success) renewalButton.textContent = `${result.data.inCart ? 'Ολοκλήρωση πληρωμής ανανέωσης' : 'Ανανέωση πακέτου'} ↗`;
		} catch (error) {}
	};
	document.addEventListener('visibilitychange', refreshRenewalButton);
	window.addEventListener('focus', refreshRenewalButton);

	// 4.11.0: αίτημα επιστροφής χρημάτων. Για «Άλλος λόγος» η αιτιολόγηση γίνεται υποχρεωτική.
	const refund = app.querySelector('[data-mbcp-refund]');
	if (refund) {
		const openButton = refund.querySelector('[data-mbcp-refund-open]');
		const refundForm = refund.querySelector('[data-mbcp-refund-form]');
		const comment = refund.querySelector('[data-mbcp-refund-comment]');
		const optional = refund.querySelector('[data-mbcp-refund-optional]');
		const setOpen = (open) => {
			if (!refundForm || !openButton) return;
			refundForm.hidden = !open;
			openButton.hidden = open;
			openButton.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (open) refundForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
		};
		openButton?.addEventListener('click', () => setOpen(true));
		refund.querySelector('[data-mbcp-refund-cancel]')?.addEventListener('click', () => setOpen(false));
		refund.querySelectorAll('[data-mbcp-refund-reason]').forEach((radio) => radio.addEventListener('change', () => {
			const isOther = radio.checked && radio.value === 'other';
			if (!comment) return;
			comment.required = isOther;
			comment.minLength = isOther ? 10 : 0;
			if (optional) optional.textContent = isOther ? '(υποχρεωτικό)' : '(προαιρετικό)';
		}));
	}

	const requestedPanel = new URLSearchParams(window.location.search).get('mbcp_panel');
	if (requestedPanel) app.querySelector(`[data-mbcp-toggle="${requestedPanel}"]`)?.click();
	const requestedTab = new URLSearchParams(window.location.search).get('mbcp_tab');
	if (requestedTab === 'filings') app.querySelector('[data-mbcp-tab="filings"]')?.click();
	const requestedStep = Number(new URLSearchParams(window.location.search).get('mbcp_step'));
	if (requestedStep >= 1 && requestedStep <= 4) app.querySelector(`[data-mbcp-step="${requestedStep}"]`)?.click();
});
