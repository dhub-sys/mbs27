document.addEventListener('DOMContentLoaded', () => {
	if (typeof mbcpTickets === 'undefined' || !mbcpTickets.ajaxUrl || !mbcpTickets.nonce) return;

	const ticketNodes = [...document.querySelectorAll('[data-mbcp-live-ticket]')];
	const baseTitle = document.title.replace(/^\(\d+\)\s*/, '');
	const storageKey = `mbcp-ticket-notification-${mbcpTickets.role || 'user'}`;
	let lastToken = window.sessionStorage?.getItem(storageKey) || '';
	let notificationsReady = window.sessionStorage?.getItem(storageKey) !== null;
	let lastAnnouncedToken = '';

	const request = async (action, values) => {
		const body = new URLSearchParams({ action, nonce: mbcpTickets.nonce, ...values });
		const response = await fetch(mbcpTickets.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		});
		let result;
		try {
			result = await response.json();
		} catch (error) {
			throw new Error('Η σύνδεσή σας έληξε. Ανανεώστε τη σελίδα και δοκιμάστε ξανά.');
		}
		if (!response.ok || !result.success) throw new Error(result?.data?.message || 'Η ενημέρωση της συνομιλίας απέτυχε.');
		return result.data;
	};

	// 4.11.0: επιλογή ήχου ανά browser. Όλοι οι ήχοι παράγονται με Web Audio, χωρίς αρχεία.
	const soundKey = 'mbcp-ticket-sound';
	const storedSound = () => { try { return window.localStorage.getItem(soundKey) || ''; } catch (error) { return ''; } };
	const readSound = () => storedSound() || 'chime';
	const tone = (context, frequency, start, duration, { type = 'sine', volume = 0.18, endFrequency = 0 } = {}) => {
		const oscillator = context.createOscillator();
		const gain = context.createGain();
		oscillator.type = type;
		oscillator.frequency.setValueAtTime(frequency, start);
		if (endFrequency) oscillator.frequency.exponentialRampToValueAtTime(endFrequency, start + duration);
		gain.gain.setValueAtTime(0.0001, start);
		gain.gain.exponentialRampToValueAtTime(volume, start + 0.012);
		gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
		oscillator.connect(gain).connect(context.destination);
		oscillator.start(start);
		oscillator.stop(start + duration + 0.02);
	};
	const sounds = {
		chime: (c, t) => [[660, 0], [880, 0.12], [1175, 0.24]].forEach(([f, d]) => tone(c, f, t + d, 0.32)),
		ding: (c, t) => { tone(c, 1320, t, 0.9, { volume: 0.2 }); tone(c, 2640, t, 0.4, { volume: 0.05 }); },
		bell: (c, t) => { [[880, 0.22], [1760, 0.08], [2640, 0.04]].forEach(([f, v]) => tone(c, f, t, 1.5, { type: 'triangle', volume: v })); },
		pop: (c, t) => { tone(c, 420, t, 0.12, { endFrequency: 980, volume: 0.22 }); tone(c, 520, t + 0.16, 0.12, { endFrequency: 1180, volume: 0.18 }); },
		double: (c, t) => { tone(c, 988, t, 0.14, { type: 'square', volume: 0.08 }); tone(c, 988, t + 0.2, 0.14, { type: 'square', volume: 0.08 }); },
		alert: (c, t) => { [0, 0.18, 0.36, 0.6, 0.78, 0.96].forEach((d, i) => tone(c, i % 2 ? 1046 : 784, t + d, 0.16, { type: 'sawtooth', volume: 0.07 })); },
		none: () => {}
	};
	// Ο ήχος που διάλεξε ο χρήστης σε αυτόν τον browser υπερισχύει της γενικής ρύθμισης.
	const soundEnabled = () => (storedSound() ? storedSound() !== 'none' : Boolean(mbcpTickets.sound));
	const audioContext = () => {
		const AudioContext = window.AudioContext || window.webkitAudioContext;
		if (!AudioContext) return null;
		window.mbcpTicketAudio = window.mbcpTicketAudio || new AudioContext();
		return window.mbcpTicketAudio;
	};
	const playSound = async (force = '') => {
		if (!force && !soundEnabled()) return;
		const name = force || readSound();
		if (name === 'none') return;
		try {
			const context = audioContext();
			if (!context) return;
			if (context.state !== 'running') await context.resume();
			if (context.state !== 'running') { document.documentElement.classList.add('mbcp-audio-locked'); return; }
			(sounds[name] || sounds.chime)(context, context.currentTime + 0.03);
		} catch (error) {}
	};
	document.querySelectorAll('[data-mbcp-sound-select]').forEach((select) => {
		select.value = sounds[readSound()] ? readSound() : 'chime';
		select.addEventListener('change', () => {
			try { window.localStorage.setItem(soundKey, select.value); } catch (error) {}
			document.querySelectorAll('[data-mbcp-sound-select]').forEach((other) => { other.value = select.value; });
			playSound(select.value);
		});
	});
	document.querySelectorAll('[data-mbcp-sound-test]').forEach((button) => button.addEventListener('click', () => playSound(readSound() === 'none' ? 'chime' : readSound())));

	// Ο Chrome επιτρέπει ήχο μόνο αφού ο χρήστης αλληλεπιδράσει με τη σελίδα. Το πρώτο κλικ ή πλήκτρο
	// «ξεκλειδώνει» τον ήχο, ώστε να ακούγεται μετά και στα εισερχόμενα, ακόμη και με την καρτέλα στο παρασκήνιο.
	const unlockAudio = () => {
		try {
			const context = audioContext();
			if (!context) return;
			const done = () => {
				if (context.state !== 'running') return;
				document.documentElement.classList.remove('mbcp-audio-locked');
				['pointerdown', 'keydown', 'touchstart'].forEach((type) => document.removeEventListener(type, unlockAudio, true));
			};
			if (context.state === 'running') done(); else context.resume().then(done).catch(() => {});
		} catch (error) {}
	};
	['pointerdown', 'keydown', 'touchstart'].forEach((type) => document.addEventListener(type, unlockAudio, true));

	const updateUnreadBadges = (count) => {
		const visible = Boolean(mbcpTickets.visual && count > 0);
		document.querySelectorAll('[data-mbcp-ticket-unread]').forEach((badge) => {
			badge.textContent = String(count);
			badge.hidden = !visible;
		});
		document.title = visible ? `(${count}) ${baseTitle}` : baseTitle;
	};

	// 4.11.0: πιο εμφανής ειδοποίηση: μένει μέχρι να κλείσει ή να ανοίξει, με πελάτη, ticket και απόσπασμα.
	const toastStack = () => {
		let stack = document.querySelector('.mbcp-ticket-toasts');
		if (!stack) {
			stack = document.createElement('div');
			stack.className = 'mbcp-ticket-toasts';
			stack.setAttribute('role', 'status');
			stack.setAttribute('aria-live', 'polite');
			document.body.append(stack);
		}
		return stack;
	};
	const showToast = (title, url, info = {}) => {
		if (!mbcpTickets.visual) return;
		const stack = toastStack();
		// Μία ειδοποίηση ανά συνομιλία: η νέα αντικαθιστά την προηγούμενη του ίδιου ticket.
		const ticketKey = String(info.token || '').split(':')[0];
		if (ticketKey) stack.querySelectorAll(`[data-mbcp-toast-ticket="${ticketKey}"]`).forEach((old) => old.remove());
		const toast = document.createElement('div');
		toast.className = 'mbcp-ticket-toast';
		if (ticketKey) toast.dataset.mbcpToastTicket = ticketKey;
		const icon = document.createElement('i');
		icon.setAttribute('aria-hidden', 'true');
		icon.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
		const copy = document.createElement('div');
		const kicker = document.createElement('small');
		kicker.textContent = [info.number, viewerRoleLabel()].filter(Boolean).join(' · ');
		const heading = document.createElement('strong');
		heading.textContent = info.customer ? `${info.customer}: ${title || ''}` : (title || 'Υπάρχει νέα ενημέρωση σε ticket.');
		copy.append(kicker, heading);
		if (info.excerpt) {
			const excerpt = document.createElement('span');
			excerpt.textContent = info.excerpt;
			copy.append(excerpt);
		}
		const actions = document.createElement('div');
		actions.className = 'mbcp-ticket-toast-actions';
		const open = document.createElement('a');
		open.href = url || '#';
		open.textContent = 'Άνοιγμα συνομιλίας';
		const close = document.createElement('button');
		close.type = 'button';
		close.textContent = 'Κλείσιμο';
		actions.append(open, close);
		copy.append(actions);
		toast.append(icon, copy);
		const remove = () => {
			toast.classList.add('is-leaving');
			window.setTimeout(() => toast.remove(), 220);
		};
		close.addEventListener('click', remove);
		stack.prepend(toast);
		[...stack.children].slice(3).forEach((old) => old.remove());
		// Μένει ορατή όσο η καρτέλα είναι στο παρασκήνιο· κλείνει 20 δευτερόλεπτα αφού τη δει ο χρήστης.
		const scheduleClose = () => { if (!document.hidden) window.setTimeout(remove, 20000); else document.addEventListener('visibilitychange', scheduleClose, { once: true }); };
		scheduleClose();
	};

	// 4.11.0: όταν η καρτέλα είναι στο παρασκήνιο, ο τίτλος αναβοσβήνει και, αν δεν υπάρχει
	// ενεργό Web Push, εμφανίζεται ειδοποίηση συστήματος από την ίδια τη σελίδα.
	let pushActive = false;
	let blinkTimer = 0;
	const stopBlink = () => {
		if (!blinkTimer) return;
		window.clearInterval(blinkTimer);
		blinkTimer = 0;
		document.title = document.title.replace(/^● Νέο μήνυμα · /, '');
	};
	const startBlink = () => {
		if (blinkTimer || !document.hidden) return;
		const original = document.title;
		let on = false;
		blinkTimer = window.setInterval(() => {
			on = !on;
			document.title = on ? `● Νέο μήνυμα · ${original}` : original;
		}, 1000);
	};
	document.addEventListener('visibilitychange', () => { if (!document.hidden) stopBlink(); });

	const systemNotification = (title, url) => {
		if (!document.hidden || pushActive || !('Notification' in window) || Notification.permission !== 'granted') return;
		try {
			const notification = new Notification('Νέο μήνυμα υποστήριξης', { body: title || 'Υπάρχει νέα ενημέρωση σε ticket.', tag: 'mbcp-support', renotify: true, requireInteraction: true });
			notification.onclick = () => {
				window.focus();
				if (url) window.location.href = url;
				notification.close();
			};
		} catch (error) {}
	};

	const viewerRoleLabel = () => (mbcpTickets.role === 'admin' ? 'Νέο μήνυμα πελάτη' : 'Νέα απάντηση υποστήριξης');
	const announce = (token, title, url, info = {}) => {
		if (!mbcpTickets.notificationsEnabled || !token || token === lastAnnouncedToken) return;
		lastAnnouncedToken = token;
		playSound();
		// Αν η συνομιλία είναι ήδη ανοιχτή μπροστά στον χρήστη, αρκεί ο ήχος.
		const ticketKey = String(token).split(':')[0];
		const openTicket = document.querySelector(`[data-mbcp-live-ticket][data-ticket-id="${ticketKey}"]`);
		const visible = openTicket && !document.hidden && (openTicket.tagName !== 'DETAILS' || openTicket.open);
		if (visible) return;
		showToast(title, url, Object.assign({ token }, info));
		startBlink();
		systemNotification(title, url);
	};

	const pollNotifications = async () => {
		if (!mbcpTickets.notificationsEnabled || (document.hidden && pushActive)) return;
		try {
			const data = await request('mbcp_ticket_notifications', {});
			updateUnreadBadges(Number(data.unreadCount) || 0);
			if (notificationsReady && data.latestToken && data.latestToken !== lastToken) {
				announce(data.latestToken, data.latestTitle, data.latestUrl, { customer: data.latestCustomer, number: data.latestNumber, excerpt: data.latestExcerpt });
			}
			lastToken = data.latestToken || '';
			notificationsReady = true;
			window.sessionStorage?.setItem(storageKey, lastToken);
		} catch (error) {}
	};

	if (mbcpTickets.notificationsEnabled) {
		const visibleInterval = Math.max(2000, Number(mbcpTickets.notificationInterval) || 3000);
		const hiddenInterval = Math.max(visibleInterval, Number(mbcpTickets.hiddenInterval) || 15000);
		const loop = async () => {
			await pollNotifications();
			window.setTimeout(loop, document.hidden ? hiddenInterval : visibleInterval);
		};
		loop();
		document.addEventListener('visibilitychange', () => { if (!document.hidden) pollNotifications(); });
	}

	// 4.11.0: Web Push για την ομάδα υποστήριξης. Το κουμπί [data-mbcp-push-toggle] ενεργοποιεί
	// ειδοποιήσεις συστήματος που φτάνουν και με κλειστή την καρτέλα του Panel.
	const push = mbcpTickets.push;
	const pushButtons = [...document.querySelectorAll('[data-mbcp-push-toggle]')];
	const urlBase64ToUint8Array = (value) => {
		const padded = (value + '='.repeat((4 - (value.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
		return Uint8Array.from(window.atob(padded), (char) => char.charCodeAt(0));
	};
	const pushSupported = Boolean(push && push.publicKey && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext);
	const renderPushButtons = (state, detail = '') => {
		const labels = {
			on: 'Ειδοποιήσεις ενεργές',
			off: 'Ενεργοποίηση ειδοποιήσεων',
			denied: 'Ειδοποιήσεις αποκλεισμένες',
			unsupported: 'Χωρίς υποστήριξη push',
			busy: 'Ενεργοποίηση…'
		};
		pushButtons.forEach((button) => {
			button.dataset.state = state;
			button.disabled = state === 'unsupported' || state === 'busy';
			button.querySelector('[data-mbcp-push-label]') ? (button.querySelector('[data-mbcp-push-label]').textContent = labels[state]) : (button.textContent = labels[state]);
			button.title = detail || (state === 'on' ? 'Πατήστε για απενεργοποίηση σε αυτόν τον browser.' : (state === 'denied' ? 'Επιτρέψτε τις ειδοποιήσεις από τις ρυθμίσεις του site στον browser.' : ''));
		});
	};
	const currentSubscription = async () => {
		const registration = await navigator.serviceWorker.getRegistration('/');
		return registration ? registration.pushManager.getSubscription() : null;
	};
	const syncPushState = async () => {
		if (!pushButtons.length && !pushSupported) return;
		if (!pushSupported) { renderPushButtons('unsupported'); return; }
		if (Notification.permission === 'denied') { renderPushButtons('denied'); return; }
		try {
			const subscription = await currentSubscription();
			pushActive = Boolean(subscription);
			renderPushButtons(pushActive ? 'on' : 'off');
			// Η συνδρομή ανανεώνεται στον server, ώστε να μη χάνεται αν διαγράφηκε εκεί.
			if (subscription) request('mbcp_push_subscribe', { endpoint: subscription.endpoint }).catch(() => {});
		} catch (error) { renderPushButtons('off'); }
	};
	const enablePush = async () => {
		renderPushButtons('busy');
		try {
			const permission = await Notification.requestPermission();
			if (permission !== 'granted') { renderPushButtons(permission === 'denied' ? 'denied' : 'off'); return; }
			const registration = await navigator.serviceWorker.register(push.swUrl, { scope: '/' });
			await navigator.serviceWorker.ready;
			const subscription = (await registration.pushManager.getSubscription()) || await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(push.publicKey) });
			await request('mbcp_push_subscribe', { endpoint: subscription.endpoint });
			pushActive = true;
			renderPushButtons('on');
			unlockAudio();
		} catch (error) {
			renderPushButtons('off', error.message || '');
		}
	};
	const disablePush = async () => {
		renderPushButtons('busy');
		try {
			const subscription = await currentSubscription();
			if (subscription) {
				await request('mbcp_push_unsubscribe', { endpoint: subscription.endpoint }).catch(() => {});
				await subscription.unsubscribe();
			}
		} catch (error) {}
		pushActive = false;
		renderPushButtons('off');
	};
	pushButtons.forEach((button) => button.addEventListener('click', () => (button.dataset.state === 'on' ? disablePush() : enablePush())));
	if (push) syncPushState();

	// 4.11.0: μαζική διαγραφή tickets στη λίστα της υποστήριξης.
	const bulkForm = document.querySelector('[data-mbcp-ticket-bulk]');
	if (bulkForm) {
		const boxes = () => [...bulkForm.querySelectorAll('[data-mbcp-ticket-select]')];
		const deleteSelected = bulkForm.querySelector('[data-mbcp-ticket-delete-selected]');
		const refresh = () => {
			const selected = boxes().filter((box) => box.checked).length;
			if (deleteSelected) {
				deleteSelected.disabled = selected === 0;
				deleteSelected.textContent = selected ? `Οριστική διαγραφή επιλεγμένων (${selected})` : 'Οριστική διαγραφή επιλεγμένων';
			}
		};
		bulkForm.querySelector('[data-mbcp-ticket-select-all]')?.addEventListener('change', (event) => {
			boxes().forEach((box) => { box.checked = event.target.checked; });
			refresh();
		});
		bulkForm.addEventListener('change', (event) => { if (event.target.matches('[data-mbcp-ticket-select]')) refresh(); });
		bulkForm.addEventListener('submit', (event) => {
			const mode = event.submitter?.value;
			const message = mode === 'all' ? 'Να διαγραφούν οριστικά ΟΛΑ τα tickets και τα μηνύματά τους;' : 'Να διαγραφούν οριστικά τα επιλεγμένα tickets και τα μηνύματά τους;';
			if (!window.confirm(message)) event.preventDefault();
		});
	}

	// 4.11.1: συνομιλία σε μορφή chat. Τα δικά μου μηνύματα δεξιά, της άλλης πλευράς αριστερά,
	// με διαχωριστικό ανά ημέρα και ένδειξη «Διαβάστηκε» στο τελευταίο δικό μου μήνυμα.
	const viewerRole = mbcpTickets.role === 'admin' ? 'admin' : 'customer';
	const dayLabel = (day) => {
		if (!day) return '';
		const today = new Date();
		const iso = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
		const yesterday = new Date(today.getTime() - 86400000);
		if (day === iso(today)) return 'Σήμερα';
		if (day === iso(yesterday)) return 'Χθες';
		const [year, month, date] = day.split('-');
		return `${date}/${month}/${year}`;
	};

	const messageRow = (message, pending = false) => {
		const own = message.role === viewerRole;
		const article = document.createElement('article');
		article.className = `mbcp-ticket-message is-${message.role}${own ? ' is-own' : ''}${pending ? ' is-pending' : ''}`;
		article.dataset.messageId = message.id;

		const avatar = document.createElement('span');
		avatar.className = 'mbcp-message-avatar';
		const image = document.createElement('img');
		image.src = message.avatar;
		image.alt = '';
		image.loading = 'lazy';
		avatar.append(image);

		const content = document.createElement('div');
		content.className = 'mbcp-message-content';
		const header = document.createElement('header');
		const identity = document.createElement('div');
		const author = document.createElement('strong');
		author.textContent = own ? 'Εσείς' : message.author;
		identity.append(author);
		if (!own && message.roleLabel && message.roleLabel !== message.author) {
			const role = document.createElement('span');
			role.textContent = message.roleLabel;
			identity.append(role);
		}
		const time = document.createElement('time');
		time.textContent = pending ? 'Αποστολή…' : (message.time || message.date);
		if (message.date) time.title = message.date;
		const actions = document.createElement('div');
		actions.className = 'mbcp-message-actions';
		actions.append(time);
		if (message.canDelete && !pending) {
			const remove = document.createElement('button');
			remove.type = 'button';
			remove.className = 'mbcp-message-delete';
			remove.dataset.mbcpDeleteMessage = '';
			remove.dataset.messageType = message.deleteType;
			remove.dataset.messageId = message.deleteId;
			remove.title = 'Διαγραφή μηνύματος';
			remove.setAttribute('aria-label', 'Διαγραφή μηνύματος');
			remove.textContent = '×';
			actions.append(remove);
		}
		header.append(identity, actions);
		const copy = document.createElement('p');
		copy.textContent = message.message;
		content.append(header, copy);
		article.append(avatar, content);
		return article;
	};

	const buildThread = (data) => {
		const nodes = [];
		let currentDay = '';
		data.messages.forEach((message) => {
			if (message.day && message.day !== currentDay) {
				currentDay = message.day;
				const divider = document.createElement('div');
				divider.className = 'mbcp-chat-day';
				const label = document.createElement('span');
				label.textContent = dayLabel(message.day);
				divider.append(label);
				nodes.push(divider);
			}
			nodes.push(messageRow(message));
		});
		const last = data.messages[data.messages.length - 1];
		if (last && last.role === viewerRole) {
			const receipt = document.createElement('p');
			receipt.className = `mbcp-chat-receipt${data.readByOther ? ' is-read' : ''}`;
			receipt.textContent = data.readByOther ? '✓✓ Διαβάστηκε' : '✓ Στάλθηκε';
			nodes.push(receipt);
		}
		if (!nodes.length) {
			const empty = document.createElement('p');
			empty.className = 'mbcp-chat-loading';
			empty.textContent = 'Δεν υπάρχουν μηνύματα.';
			nodes.push(empty);
		}
		return nodes;
	};

	const setError = (ticket, message = '') => {
		let error = ticket.querySelector('[data-mbcp-ticket-error]');
		if (!error && message) {
			error = document.createElement('p');
			error.className = 'mbcp-ticket-live-error';
			error.dataset.mbcpTicketError = '';
			ticket.querySelector('[data-mbcp-chat-form]')?.prepend(error);
		}
		if (error) {
			error.textContent = message;
			error.hidden = !message;
		}
	};

	const statusLabels = { open: 'Ανοιχτό', in_progress: 'Σε εξέλιξη', closed: 'Κλειστό' };
	const syncInboxCard = (ticketId, data) => {
		const card = document.querySelector(`[data-mbcp-inbox-card="${ticketId}"]`);
		if (!card) return;
		card.classList.remove('is-unread');
		const pill = card.querySelector('[data-mbcp-card-status]');
		if (pill && data.status) {
			pill.className = `mbcp-ticket-status mbcp-ticket-status--${data.status}`;
			pill.textContent = data.statusLabel || statusLabels[data.status] || data.status;
		}
		if (data.status === 'closed') card.querySelector('.mbcp-inbox-waiting')?.remove();
	};

	const applyThread = (ticket, data, forceScroll = false) => {
		const thread = ticket.querySelector('[data-mbcp-ticket-thread]');
		if (!thread) return;
		const signature = `${data.modified}:${data.messageCount}:${data.readByOther ? 1 : 0}:${data.messages.map((item) => item.id).join(',')}`;
		const changed = ticket.dataset.threadSignature !== signature;
		const nearBottom = thread.scrollHeight - thread.scrollTop - thread.clientHeight < 120;
		if (changed) {
			thread.replaceChildren(...buildThread(data));
			ticket.dataset.threadSignature = signature;
		}
		ticket.dataset.ticketStatus = data.status;
		ticket.querySelectorAll('[data-mbcp-ticket-status]').forEach((status) => {
			status.className = `mbcp-ticket-status mbcp-ticket-status--${data.status}`;
			status.textContent = data.statusLabel;
		});
		ticket.querySelectorAll('[data-mbcp-status-set]').forEach((pill) => {
			const active = pill.dataset.mbcpStatusSet === data.status;
			pill.classList.toggle('is-active', active);
			pill.setAttribute('aria-pressed', active ? 'true' : 'false');
		});
		const meta = ticket.querySelector('[data-mbcp-ticket-meta]');
		if (meta) {
			const company = meta.dataset.company ? `${meta.dataset.company} · ` : '';
			meta.textContent = `${company}${data.messageCount} ${data.messageCount === 1 ? 'μήνυμα' : 'μηνύματα'} · ενημερώθηκε ${data.modifiedLabel}`;
		}
		const count = ticket.querySelector('[data-mbcp-message-count]');
		if (count) count.textContent = `${data.messageCount} ${data.messageCount === 1 ? 'μήνυμα' : 'μηνύματα'}`;
		const statusSelect = ticket.querySelector('select[name="ticket_status"]');
		if (statusSelect) statusSelect.value = data.status;
		const reopen = ticket.querySelector('.mbcp-ticket-reopen-note');
		if (reopen) reopen.hidden = data.status !== 'closed';
		const form = ticket.querySelector('[data-mbcp-chat-form]');
		if (form && form.dataset.mbcpRole === 'customer') {
			const label = form.querySelector('label');
			const button = form.querySelector('button[type="submit"]');
			if (label) label.textContent = data.status === 'closed' ? 'Νέο μήνυμα προς την υποστήριξη' : 'Απάντηση προς την υποστήριξη';
			if (button?.firstChild) button.firstChild.textContent = data.status === 'closed' ? 'Αποστολή και άνοιγμα ξανά ' : 'Αποστολή ';
		}
		syncInboxCard(ticket.dataset.ticketId, data);
		if ((changed && (nearBottom || forceScroll)) || forceScroll) requestAnimationFrame(() => { thread.scrollTop = thread.scrollHeight; });
		if (data.incomingUnread) {
			const title = ticket.querySelector('summary strong, .mbcp-ticket-panel-title h2')?.textContent || '';
			announce(data.notificationToken, title, window.location.href);
		}
	};

	const loadTicket = async (ticket, forceScroll = false) => {
		if (ticket.dataset.ticketLoading === '1' || ticket.dataset.ticketSending === '1') return;
		if (ticket.tagName === 'DETAILS' && !ticket.open) return;
		ticket.dataset.ticketLoading = '1';
		try {
			const data = await request('mbcp_ticket_thread', { ticket_id: ticket.dataset.ticketId });
			applyThread(ticket, data, forceScroll);
			setError(ticket);
		} catch (error) {
			if (forceScroll) setError(ticket, error.message);
		} finally {
			delete ticket.dataset.ticketLoading;
		}
	};

	const liveTickets = new Set();
	const initTicket = (ticket) => {
		if (!ticket || ticket.dataset.mbcpReady === '1') return;
		ticket.dataset.mbcpReady = '1';
		liveTickets.add(ticket);
		ticket.addEventListener('click', async (event) => {
			const remove = event.target.closest('[data-mbcp-delete-message]');
			if (remove && !remove.disabled) {
				if (!window.confirm('Να μεταφερθεί αυτό το μήνυμα στον κάδο;')) return;
				remove.disabled = true;
				setError(ticket);
				try {
					applyThread(ticket, await request('mbcp_ticket_delete_message', { ticket_id: ticket.dataset.ticketId, message_type: remove.dataset.messageType, message_id: remove.dataset.messageId }), false);
				} catch (error) {
					remove.disabled = false;
					setError(ticket, error.message);
				}
				return;
			}
			const pill = event.target.closest('[data-mbcp-status-set]');
			if (pill) {
				event.preventDefault();
				if (pill.classList.contains('is-active')) return;
				pill.disabled = true;
				try {
					applyThread(ticket, await request('mbcp_ticket_set_status', { ticket_id: ticket.dataset.ticketId, ticket_status: pill.dataset.mbcpStatusSet }), false);
					setError(ticket);
				} catch (error) {
					setError(ticket, error.message);
				} finally {
					pill.disabled = false;
				}
			}
		});
		const form = ticket.querySelector('[data-mbcp-chat-form]');
		const textarea = form?.querySelector('textarea');
		form?.querySelector('[data-mbcp-canned]')?.addEventListener('change', (event) => {
			const option = event.target.selectedOptions[0];
			const text = option?.dataset.text || '';
			if (text && textarea) {
				const start = textarea.selectionStart ?? textarea.value.length;
				const end = textarea.selectionEnd ?? textarea.value.length;
				textarea.value = `${textarea.value.slice(0, start)}${text}${textarea.value.slice(end)}`;
				textarea.focus();
				textarea.selectionStart = textarea.selectionEnd = start + text.length;
			}
			event.target.value = '';
		});
		form?.addEventListener('submit', async (event) => {
			event.preventDefault();
			const button = form.querySelector('button[type="submit"]');
			const message = textarea?.value.trim() || '';
			if (message.length < 2) return;
			setError(ticket);
			const thread = ticket.querySelector('[data-mbcp-ticket-thread]');
			const pending = messageRow({
				id: `pending-${Date.now()}`,
				role: form.dataset.mbcpRole,
				author: form.dataset.mbcpAuthor,
				roleLabel: form.dataset.mbcpRole === 'admin' ? 'MyBusiness Support' : 'Πελάτης',
				avatar: form.dataset.mbcpAvatar,
				date: '',
				message
			}, true);
			thread?.querySelector('.mbcp-chat-receipt')?.remove();
			thread?.append(pending);
			if (thread) thread.scrollTop = thread.scrollHeight;
			if (textarea) textarea.value = '';
			if (button) button.disabled = true;
			ticket.dataset.ticketSending = '1';
			try {
				applyThread(ticket, await request('mbcp_ticket_live_reply', { ticket_id: ticket.dataset.ticketId, message }), true);
			} catch (error) {
				pending.remove();
				if (textarea) textarea.value = message;
				setError(ticket, error.message);
			} finally {
				delete ticket.dataset.ticketSending;
				if (button) button.disabled = false;
				textarea?.focus();
			}
		});
		textarea?.addEventListener('keydown', (event) => {
			if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
				event.preventDefault();
				form.requestSubmit();
			}
		});
		if (ticket.tagName === 'DETAILS') ticket.addEventListener('toggle', () => {
			if (!ticket.open) return;
			liveTickets.forEach((other) => { if (other !== ticket && other.tagName === 'DETAILS') other.open = false; });
			ticket.querySelector('[data-mbcp-ticket-unread-dot]')?.remove();
			loadTicket(ticket, true);
		});
		loadTicket(ticket, true);
	};
	ticketNodes.forEach(initTicket);

	// 4.11.1: inbox δύο στηλών. Σε μεγάλες οθόνες η συνομιλία ανοίγει δεξιά χωρίς αλλαγή σελίδας.
	const inbox = document.querySelector('[data-mbcp-inbox]');
	const inboxPanel = inbox?.querySelector('[data-mbcp-inbox-panel]');
	const openInTicket = async (ticketId, url, push = true) => {
		if (!inbox || !inboxPanel) return;
		inbox.classList.add('has-selected', 'is-loading');
		document.querySelectorAll('[data-mbcp-inbox-card]').forEach((card) => card.classList.toggle('is-active', card.dataset.mbcpInboxCard === String(ticketId)));
		try {
			const data = await request('mbcp_ticket_panel', { ticket_id: ticketId, standalone: inbox.dataset.standalone || '0' });
			liveTickets.forEach((ticket) => { if (inboxPanel.contains(ticket)) liveTickets.delete(ticket); });
			inboxPanel.innerHTML = data.html;
			const ticket = inboxPanel.querySelector('[data-mbcp-live-ticket]');
			initTicket(ticket);
			inboxPanel.querySelectorAll('[data-mbcp-sound-select]').forEach((select) => { select.value = readSound(); });
			if (push) { try { window.history.pushState({ mbcpTicket: ticketId }, '', url); } catch (error) {} }
			ticket?.querySelector('textarea')?.focus({ preventScroll: true });
		} catch (error) {
			window.location.href = url;
		} finally {
			inbox.classList.remove('is-loading');
		}
	};
	if (inbox) {
		inbox.addEventListener('click', (event) => {
			const link = event.target.closest('[data-mbcp-inbox-open]');
			if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey && event.button === 0) {
				event.preventDefault();
				openInTicket(link.dataset.mbcpInboxOpen, link.href);
				return;
			}
			const back = event.target.closest('[data-mbcp-inbox-back]');
			if (back && window.matchMedia('(max-width: 1100px)').matches) {
				event.preventDefault();
				inbox.classList.remove('has-selected');
				try { window.history.pushState({}, '', inbox.dataset.baseUrl || back.href); } catch (error) {}
			}
		});
		window.addEventListener('popstate', () => {
			const ticketId = new URLSearchParams(window.location.search).get('ticket');
			if (ticketId) openInTicket(ticketId, window.location.href, false);
			else inbox.classList.remove('has-selected');
		});
	}

	// 4.11.1: η ένδειξη ωραρίου ανανεώνεται μόνη της τη στιγμή που ανοίγει ή κλείνει η υποστήριξη.
	const refreshHours = async () => {
		const badges = [...document.querySelectorAll('[data-mbcp-support-hours]')];
		if (!badges.length) return;
		for (const badge of badges) {
			try {
				const data = await request('mbcp_support_hours', { context: badge.dataset.mbcpSupportHours });
				const open = badge.querySelector('details')?.open;
				const wrapper = document.createElement('div');
				wrapper.innerHTML = data.html;
				const fresh = wrapper.firstElementChild;
				if (!fresh) { badge.remove(); continue; }
				if (open) fresh.querySelector('details')?.setAttribute('open', '');
				badge.replaceWith(fresh);
				document.querySelectorAll('[data-mbcp-presence-dot]').forEach((dot) => {
					dot.classList.toggle('is-online', Boolean(data.online));
					dot.classList.toggle('is-offline', !data.online);
					dot.title = data.online ? 'Η υποστήριξη είναι online' : 'Εκτός ωραρίου';
				});
			} catch (error) {}
		}
		scheduleHours();
	};
	let hoursTimer = 0;
	const scheduleHours = () => {
		window.clearTimeout(hoursTimer);
		const next = Number(document.querySelector('[data-mbcp-support-hours]')?.dataset.nextChange) || 0;
		const untilChange = next ? next * 1000 - Date.now() + 2000 : 0;
		hoursTimer = window.setTimeout(refreshHours, untilChange > 0 ? Math.min(untilChange, 600000) : 600000);
	};
	if (document.querySelector('[data-mbcp-support-hours]')) scheduleHours();
	document.addEventListener('visibilitychange', () => { if (!document.hidden && document.querySelector('[data-mbcp-support-hours]')) refreshHours(); });

	const interval = Math.max(1000, Number(mbcpTickets.pollInterval) || 1500);
	window.setInterval(() => {
		if (document.hidden) return;
		liveTickets.forEach((ticket) => {
			if (!document.contains(ticket)) { liveTickets.delete(ticket); return; }
			loadTicket(ticket);
		});
	}, interval);
});
