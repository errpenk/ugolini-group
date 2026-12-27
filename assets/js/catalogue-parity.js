const shop = document.querySelector('[data-preview-shop]');

if (shop) {
	const grid = shop.querySelector('.preview-product-grid');
	const cards = [...grid.querySelectorAll('[data-product-card]')];
	const count = shop.querySelector('[data-shop-count]');
	const search = shop.querySelector('[data-shop-search]');
	const sort = shop.querySelector('[data-shop-sort]');
	const minimum = shop.querySelector('[data-price-min]');
	const maximum = shop.querySelector('[data-price-max]');
	const dialog = shop.querySelector('[data-filter-dialog]');
	const form = dialog.querySelector('form');
	const open = shop.querySelector('[data-filter-open]');
	const apply = shop.querySelector('[data-filter-apply]');
	const error = shop.querySelector('[data-filter-error]');
	const chips = shop.querySelector('[data-filter-chips]');
	const empty = shop.querySelector('[data-filter-empty]');
	const reset = empty.querySelector('[data-results-reset]');
	const suggestions = document.createElement('div');
	suggestions.className = 'ugolini-filter-chips ugolini-filter-suggestions';
	suggestions.setAttribute('role', 'group');
	suggestions.setAttribute('aria-labelledby', 'ugolini-suggestions-title');
	const prompt = document.createElement('p');
	prompt.id = 'ugolini-suggestions-title';
	reset.before(suggestions);
	const brandInputs = [...shop.querySelectorAll('[data-filter-brand]')];
	const brandLabels = new Map(brandInputs.map(input => [input.value, input.nextElementSibling]));
	const brandLinks = shop.querySelectorAll('[data-catalogue-brand]');
	const toggle = shop.querySelector('.ugolini-brand-panel > button');
	if (toggle) {
		const panel = toggle.parentElement;
		const newsletter = document.querySelector('.ugolini-newsletter');
		const photos = document.querySelectorAll(
			'.ugolini-page-hero--image, .wp-block-cover:has(> .has-background-dim):has(> .wp-block-cover__image-background), ' +
			'.ugolini-collection-editorial__media'
		);
		const visible = new Set();
		if (photos.length || newsletter) {
			const strip = toggle.nextElementSibling;
			// Clip the light logo layer at the same edge as the photo, even mid-icon.
			for (const link of brandLinks) {
				const image = link.querySelector('img');
				link.style.setProperty('--brand-art', `url(${JSON.stringify(image.src)})`);
			}
			const syncBackdrop = () => {
				// Stay offscreen from the first appearance of the newsletter through the footer.
				const hide = newsletter && newsletter.getBoundingClientRect().top < innerHeight;
				if (panel.inert !== !!hide) panel.inert = !!hide;
				if (hide) return;
				const box = panel.getBoundingClientRect();
				const photo = [...visible].map(element => element.getBoundingClientRect()).find(rect =>
					rect.right >= innerWidth - box.width && rect.top < box.bottom && rect.bottom > box.top
				);
				if (!strip.offsetWidth) {
					const middle = box.top + box.height / 2;
					toggle.classList.toggle('on-photo', !!photo && photo.top <= middle && photo.bottom >= middle);
					return;
				}

				// Full-width photos are taller than the strip, so only one edge can cross it.
				const top = photo?.top <= box.top ? Math.min(box.height, photo.bottom - box.top) : 0;
				const bottom = photo?.top > box.top ? box.bottom - photo.top : 0;
				const partial = photo && top < box.height;
				const rows = partial ? [...brandLinks].map(link => link.getBoundingClientRect()) : null;
				strip.style.setProperty('--white-top', top + 'px');
				strip.style.setProperty('--white-bottom', bottom + 'px');
				brandLinks.forEach((link, index) => {
					const row = rows?.[index];
					link.classList.toggle('on-photo', !!photo && (!row || (row.bottom > photo.top && row.top < photo.bottom)));
					link.style.setProperty('--cut-top', (row ? Math.max(0, photo.top - row.top) : 0) + 'px');
					link.style.setProperty('--cut-bottom', (row ? Math.max(0, row.bottom - photo.bottom) : 0) + 'px');
				});
			};
			const observer = new ResizeObserver(entries => {
				for (const { target, contentRect } of entries) {
					if (target === panel || target === shop) continue;
					if (contentRect.height) visible.add(target);
					else visible.delete(target);
				}
				syncBackdrop();
			});
			[...photos, panel, shop].forEach(element => observer.observe(element));
			window.addEventListener('scroll', syncBackdrop, { passive: true });
			window.addEventListener('resize', syncBackdrop);
		}
		const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';
		const closePanel = () => {
			if (!isOpen()) return;
			toggle.setAttribute('aria-expanded', 'false');
			panel.style.removeProperty('top');
			panel.classList.remove('is-horizontal');
		};
		toggle.addEventListener('click', event => {
			toggle.setAttribute('aria-expanded', 'true');
			// Use a free band above or below the copy when opening over a photo.
			if (matchMedia('(max-height: 550px)').matches) panel.classList.add('is-horizontal');
			const box = panel.getBoundingClientRect();
			const header = document.querySelector('.ugolini-site-header')?.getBoundingClientRect().bottom || 0;
			for (const section of visible) {
				const bounds = section.getBoundingClientRect();
				if (bounds.top >= box.bottom || bounds.bottom <= box.top) continue;
				const content = section.querySelectorAll('.ugolini-page-hero-content, .ugolini-collection-editorial__title, .ugolini-collection-editorial__intro');
				const rects = [...content].map(node => node.getBoundingClientRect());
				if (!rects.some(rect => rect.right > box.left && rect.bottom > box.top && rect.top < box.bottom)) continue;
				const top = Math.min(...rects.map(rect => rect.top));
				const bottom = Math.max(...rects.map(rect => rect.bottom));
				if (bottom + box.height + 8 > Math.min(innerHeight, bounds.bottom)) panel.classList.add('is-horizontal');
				const height = panel.offsetHeight;
				const above = top - height - 6;
				const below = bottom + 6;
				const y = above >= header && (above >= bounds.top || below + height > bounds.bottom) ? above : below;
				panel.style.top = Math.min(innerHeight - height, y) + height / 2 + 'px';
				break;
			}
			if (!event.detail) brandLinks[0]?.focus({ preventScroll: true });
		});
		document.addEventListener('keydown', event => {
			if (event.key === 'Escape' && isOpen()) {
				closePanel();
				toggle.focus();
			}
		});
		const closeOutside = event => {
			if (!panel.contains(event.target)) closePanel();
		};
		document.addEventListener('pointerdown', closeOutside);
		document.addEventListener('focusin', closeOutside);
		window.addEventListener('scroll', () => {
			if (!panel.inert || matchMedia('(prefers-reduced-motion: reduce)').matches) closePanel();
		}, { passive: true });
		panel.addEventListener('transitionend', event => {
			if (event.target === panel && panel.inert) closePanel();
		});
		window.addEventListener('resize', closePanel);
		window.addEventListener('pagehide', closePanel);
	}
	const categories = [...shop.querySelectorAll('.preview-shop-tabs [data-shop-collection]')];
	const categoryLinks = new Map(categories.map(link => [link.dataset.shopCollection, link]));
	let collection = '';
	let applied = { brands: [], min: '', max: '' };
	const priceOf = card => card.dataset.price ? Number(card.dataset.price) : Infinity;
	const money = value => Number(value).toLocaleString('it-IT', { style: 'currency', currency: 'EUR' });
	const quantity = value => `${value} ${value === 1 ? 'prodotto' : 'prodotti'}`;
	const matches = (card, filters, withPrice = true) => {
		const terms = card.dataset.collections.split('|');
		const category = filters.category ?? collection;
		return card.dataset.name.includes(search.value.trim().toLowerCase()) && (!category || terms.includes(category)) &&
			(!filters.brands.length || filters.brands.some(brand => terms.includes(brand))) &&
			(!withPrice || !filters.min && !filters.max || Number.isFinite(priceOf(card)) && priceOf(card) >= (filters.min === '' ? 0 : Number(filters.min)) && priceOf(card) <= (filters.max === '' ? Infinity : Number(filters.max)));
	};
	const suggestedOptions = (filters, suggestCategories) => {
		const options = [];
		if (!collection || !filters.brands.length) return options;
		const labels = suggestCategories ? categoryLinks : brandLabels;
		for (const [slug, label] of labels) {
			if (!slug) continue; // Exclude the all-products tab.
			const alternative = suggestCategories ? { ...filters, category: slug } : { ...filters, brands: [slug] };
			const total = cards.filter(card => matches(card, alternative)).length;
			if (total) options.push({ slug, label, total });
		}
		return options;
	};
	const renderChips = () => {
		chips.replaceChildren();
		const add = (label, remove, filter) => {
			const button = shop.querySelector('[data-filter-chip]').content.firstElementChild.cloneNode(true);
			const text = button.querySelector('span');
			text.append(label);
			button.setAttribute('aria-label', `Rimuovi filtro: ${text.textContent}`);
			button.addEventListener('click', () => { remove(); writeRoute(filter); update(); open.focus(); });
			chips.append(button);
		};
		for (const brand of applied.brands) add(brandLabels.get(brand).cloneNode(true), () => { applied.brands = applied.brands.filter(value => value !== brand); }, 'brand');
		if (applied.min || applied.max) add(applied.min && applied.max ? `${money(applied.min)} – ${money(applied.max)}` : applied.min ? `Da ${money(applied.min)}` : `Fino a ${money(applied.max)}`, () => { applied.min = applied.max = ''; });
		chips.hidden = !chips.childElementCount;
		shop.querySelector('[data-filter-label]').textContent = chips.hidden ? 'Filtri' : `Filtri (${chips.childElementCount})`;
	};
	const renderEmpty = total => {
		empty.hidden = total !== 0;
		const suggestCategories = history.state?.ugoliniLastFilter === 'brand';
		const options = total ? [] : suggestedOptions(applied, suggestCategories);
		suggestions.hidden = !options.length;
		suggestions.replaceChildren();
		if (!options.length) return;
		prompt.textContent = suggestCategories
			? (applied.brands.length === 1 ? 'Scegli una categoria per il marchio selezionato' : 'Scegli una categoria per i marchi selezionati')
			: 'Scegli un marchio disponibile in questa categoria';
		suggestions.append(prompt);
		for (const { slug, label, total } of options) {
			const button = document.createElement('button');
			button.type = 'button';
			button.append(suggestCategories ? label.textContent.trim() : label.cloneNode(true), ` · ${quantity(total)}`);
			button.addEventListener('click', () => {
				if (suggestCategories) collection = slug;
				else applied.brands = [slug];
				writeRoute(suggestCategories ? 'category' : 'brand');
				update();
				open.focus();
			});
			suggestions.append(button);
		}
	};
	const update = () => {
		let total = 0;
		for (const card of cards) {
			const visible = matches(card, applied);
			card.dataset.filterMatch = String(visible);
			card.hidden = !visible;
			if (visible) total++;
		}
		count.textContent = quantity(total);
		renderEmpty(total);
		const direction = sort.value;
		grid.append(...[...cards].sort((a, b) => direction === 'az' ? a.dataset.name.localeCompare(b.dataset.name, 'it') : direction === 'za' ? b.dataset.name.localeCompare(a.dataset.name, 'it') : direction === 'low' || direction === 'high' ? (!Number.isFinite(priceOf(a)) ? !Number.isFinite(priceOf(b)) ? 0 : 1 : !Number.isFinite(priceOf(b)) ? -1 : direction === 'low' ? priceOf(a) - priceOf(b) : priceOf(b) - priceOf(a)) : cards.indexOf(a) - cards.indexOf(b)));
		renderChips();
		syncSelection();
		document.dispatchEvent(new Event('ugolini:catalogue-updated'));
	};
	const draft = () => ({ brands: brandInputs.filter(input => input.checked).map(input => input.value), min: minimum.value, max: maximum.value });
	const updateDraft = () => {
		maximum.setCustomValidity('');
		const reversed = minimum.value !== '' && maximum.value !== '' && Number(minimum.value) > Number(maximum.value);
		if (reversed) maximum.setCustomValidity('Il massimo deve essere uguale o superiore al minimo.');
		const valid = minimum.validity.valid && maximum.validity.valid;
		error.textContent = reversed ? 'Il massimo deve essere uguale o superiore al minimo.' : 'Inserisci un prezzo valido, non negativo, con al massimo due decimali.';
		error.hidden = valid;
		minimum.setAttribute('aria-invalid', String(!minimum.validity.valid));
		maximum.setAttribute('aria-invalid', String(!maximum.validity.valid));
		apply.disabled = !valid;
		const filters = draft();
		apply.textContent = valid ? `Mostra ${quantity(cards.filter(card => matches(card, filters)).length)}` : 'Controlla i prezzi';
		const prices = cards.filter(card => matches(card, filters, false)).map(priceOf).filter(Number.isFinite);
		const range = shop.querySelector('[data-price-range]');
		range.textContent = prices.length ? `Prezzi di partenza: da ${money(Math.min(...prices))} a ${money(Math.max(...prices))} nella selezione attuale.` : 'Nessun prezzo disponibile nella selezione attuale.';
		minimum.placeholder = prices.length ? String(Math.min(...prices)) : '';
		maximum.placeholder = prices.length ? String(Math.max(...prices)) : '';
	};
	const fillDraft = () => {
		for (const input of brandInputs) input.checked = applied.brands.includes(input.value);
		minimum.value = applied.min;
		maximum.value = applied.max;
		updateDraft();
	};
	const selectedSlug = () => collection || (applied.brands.length === 1 ? applied.brands[0] : '');
	const syncSelection = () => {
		const slug = selectedSlug();
		for (const link of brandLinks) {
			const brand = link.dataset.catalogueBrand;
			link.classList.toggle('is-active', applied.brands.includes(brand));
			if (slug === brand) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
		}
		for (const link of categories) {
			const active = link.dataset.shopCollection === collection;
			link.classList.toggle('is-active', active);
			if (active) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
		}
		// The existing brand-hero integration reads the active collection control.
		for (const input of brandInputs) input.classList.toggle('is-active', input.value === slug);
		syncHero(slug);
		const panels = [...document.querySelectorAll('[data-collection-editorial]')];
		for (const panel of panels) panel.hidden = panel.dataset.collectionEditorial !== slug;
		const panel = panels.find(item => item.dataset.collectionEditorial === slug);
		const hero = document.querySelector('.ugolini-page-hero');
		if (panel && hero) {
			const title = hero.querySelector('h1');
			const description = hero.querySelector('.wp-block-term-description p, .ugolini-page-hero-content > p:not(.ugolini-eyebrow)');
			if (title) title.textContent = brandLabels.get(slug)?.textContent || categoryLinks.get(slug)?.textContent.trim();
			if (description) description.textContent = panel.querySelector('.ugolini-collection-editorial__intro > p')?.textContent || '';
		}
	};
	const routeCollection = () => location.pathname === '/ugolini-gourmet/' ? 'ugolini-gourmet' : location.pathname.match(/\/collections\/([^/]+)/)?.[1] || location.hash.slice(1);
	const readRoute = () => {
		const slug = routeCollection();
		const params = new URLSearchParams(location.search);
		const price = key => { const value = params.get(key); return value?.trim() && Number.isFinite(Number(value)) && Number(value) >= 0 ? String(Number(value)) : ''; };
		collection = categoryLinks.has(slug) ? slug : '';
		applied = { brands: brandLabels.has(slug) ? [slug] : [...new Set((params.get('brand') || '').split(',').filter(brand => brandLabels.has(brand)))], min: price('min'), max: price('max') };
		if (applied.min && applied.max && Number(applied.min) > Number(applied.max)) applied.min = applied.max = '';
		update();
	};
	// Both selection orders share a URL. Remember the last filter in each history entry.
	const writeRoute = (lastFilter = history.state?.ugoliniLastFilter) => {
		const url = new URL(location.href);
		const slug = selectedSlug();
		url.pathname = slug === 'ugolini-gourmet' ? '/ugolini-gourmet/' : slug ? `/collections/${encodeURIComponent(slug)}/` : '/products/';
		url.hash = '';
		for (const [key, value] of Object.entries({ brand: collection || applied.brands.length > 1 ? applied.brands.join(',') : '', min: applied.min, max: applied.max })) {
			if (value) url.searchParams.set(key, value); else url.searchParams.delete(key);
		}
		history.pushState({ ugoliniLastFilter: lastFilter }, '', url.href);
	};
	const heroImages = {
		'ugolini-gourmet': ['/wp-content/plugins/ugolini-homepage/assets/ugolini-gourmet.jpg', 'Pasta al sugo Ugolini Group'],
		'': ['all.jpg', 'Selezione delle specialità Ugolini Group'],
		caviareat: ['caviareat.jpg', 'Storione in acqua'],
		luxureat: ['luxureat.jpg', 'Specialità LuxurEat al tartufo'],
		marmellate: ['marmellate.jpg', 'Marmellate e frutta'],
		'olio-al-tartufo': ['olio-al-tartufo.jpg', 'Oli aromatizzati alle erbe'],
		pesto: ['pesto.jpg', 'Pesto verde in un vasetto'],
		'salse-funghi': ['salse-funghi.jpg', 'Funghi freschi affettati'],
		'salse-tartufo': ['salse-tartufo.jpg', 'Tartufi neri'],
		sughi: ['sughi.jpg', 'Sugo al pomodoro con basilico'],
		'tin-caviar': ['tin-caviar.jpg', 'Caviale servito su crostini'],
		truffleat: ['truffleat.jpg', 'Gamma Truffleat'],
	};
	Object.assign(heroImages, JSON.parse(shop.dataset.brandHeroes || '{}'));
	const cover = document.querySelector('.ugolini-page-hero .wp-block-cover__image-background');
	const coverBase = '/wp-content/themes/ugolini-group/assets/images/collection-heroes/';
	const syncHero = slug => {
		const [file, alt] = heroImages[slug] || heroImages[''];
		if (!cover || !coverBase) return;
		const src = /^(?:https?:)?\//.test(file) ? file : `${coverBase}${file}?v=6.65.75`;
		if (cover.src !== src) cover.src = src;
		cover.alt = alt;
		cover.removeAttribute('srcset');
	};

	shop.querySelector('.preview-shop-tabs').addEventListener('click', event => {
		const link = event.target.closest('[data-shop-collection]');
		if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target === '_blank') return;
		event.preventDefault();
		collection = link.dataset.shopCollection;
		writeRoute('category');
		update();
	});
	addEventListener('popstate', () => { if (dialog.open) dialog.close(); readRoute(); });
	search.addEventListener('input', update);
	sort.addEventListener('change', update);
	open.addEventListener('click', () => { fillDraft(); dialog.showModal(); });
	dialog.querySelector('.preview-filter-close').addEventListener('click', () => dialog.close());
	dialog.addEventListener('close', () => open.focus());
	form.addEventListener('input', updateDraft);
	form.addEventListener('submit', event => {
		event.preventDefault();
		updateDraft();
		if (!form.reportValidity()) return;
		const next = draft();
		const brandsChanged = next.brands.length !== applied.brands.length || next.brands.some(brand => !applied.brands.includes(brand));
		applied = next;
		writeRoute(brandsChanged ? 'brand' : undefined);
		update();
		dialog.close();
	});
	shop.querySelector('[data-filter-clear]').addEventListener('click', () => {
		for (const input of brandInputs) input.checked = false;
		minimum.value = maximum.value = '';
		updateDraft();
	});
	reset.addEventListener('click', () => {
		search.value = '';
		applied = { brands: [], min: '', max: '' };
		writeRoute();
		update();
		open.focus();
	});
	readRoute();
}

for (const deal of document.querySelectorAll('[data-deal-rail]')) {
	const rail = deal.querySelector('.preview-product-grid');
	if (!rail) continue;
	for (const card of rail.querySelectorAll('.preview-product-card')) {
		const media = card.querySelector('.preview-product-media');
		if (!media || card.querySelector('.ugolini-deal-thumb')) continue;
		const thumb = document.createElement('span');
		thumb.className = 'ugolini-deal-thumb';
		thumb.innerHTML = media.innerHTML;
		media.after(thumb);
	}
	const move = direction => rail.scrollBy({ left: direction * Math.max(280, rail.clientWidth * 0.8), behavior: 'smooth' });
	deal.querySelector('[data-deal-prev]')?.addEventListener('click', () => move(-1));
	deal.querySelector('[data-deal-next]')?.addEventListener('click', () => move(1));
}
