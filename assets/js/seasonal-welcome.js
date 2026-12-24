(() => {
	if (!window.ugoliniSeasonalWelcome || !window.HTMLDialogElement?.prototype.showModal) return;

	// An inert template keeps skipped visits from downloading the campaign artwork.
	const template = document.createElement('template');
	template.innerHTML = window.ugoliniSeasonalWelcome;
	const card = template.content.querySelector('.ug-welcome-card');
	if (!card || !card.querySelector('#ug-welcome-title')) return;
	const end = Date.parse(card.dataset.end);
	const now = Date.now();
	if (!(Date.parse(card.dataset.start) <= now && now < end)) return;

	const key = 'ugolini_welcome_visit';
	const navigation = performance.getEntriesByType('navigation')[0];
	try {
		if (sessionStorage.getItem(key)) return;
		sessionStorage.setItem(key, '1');
	} catch {
		// Still exclude reloads, history and internal navigation without storage.
	}
	if ((navigation && navigation.type !== 'navigate') || document.referrer.startsWith(location.origin + '/')) return;

	const dialog = document.createElement('dialog');
	dialog.className = 'ug-welcome';
	dialog.setAttribute('aria-labelledby', 'ug-welcome-title');
	dialog.setAttribute('aria-describedby', 'ug-welcome-intro');
	const close = document.createElement('button');
	close.type = 'button';
	close.className = 'ug-welcome-close';
	close.setAttribute('aria-label', 'Chiudi');
	close.textContent = '×';
	const social = document.querySelector('.ugolini-site-footer .ugolini-footer-social')?.cloneNode(true);
	if (social) card.querySelector('.ug-welcome-copy')?.append(social);
	dialog.append(close, card);
	document.body.append(dialog);

	let timer;
	const dismiss = () => dialog.close();
	const expire = () => {
		const remaining = end - Date.now();
		if (remaining <= 0) dismiss();
		else timer = setTimeout(expire, Math.min(remaining, 2147483647));
	};
	close.addEventListener('click', dismiss);
	dialog.addEventListener('click', event => {
		if (event.target === dialog) dismiss();
	});
	window.addEventListener('pagehide', dismiss);
	dialog.addEventListener('close', () => {
		clearTimeout(timer);
		window.removeEventListener('pagehide', dismiss);
		dialog.remove();
	}, {once: true});
	dialog.showModal();
	// Start on the dialog so the close button only shows focus during keyboard navigation.
	dialog.focus({preventScroll: true});
	expire();
})();
