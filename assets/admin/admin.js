/**
 * VideosYT — Lógica del Constructor Visual, Vista Previa en Vivo y Ajustes (Vanilla ES6+).
 */
(() => {
	'use strict';

	const cfg = window.VideosYTAdmin || {};
	const i18n = cfg.i18n || {};

	const showToast = (message, isError = false) => {
		const toast = document.getElementById('vyt-admin-toast');
		if (!toast) return;
		toast.textContent = message;
		toast.className = `vyt-toast is-visible ${isError ? 'is-error' : 'is-success'}`;
		setTimeout(() => toast.classList.remove('is-visible'), 4500);
	};

	const postAjax = async (action, data = {}) => {
		const form = new FormData();
		form.append('action', action);
		form.append('nonce', cfg.nonce || '');
		Object.entries(data).forEach(([k, v]) => form.append(k, typeof v === 'string' ? v : JSON.stringify(v)));

		const res = await fetch(cfg.ajaxUrl, { method: 'POST', body: form });
		return res.json();
	};

	const el = (tag, className, text) => {
		const node = document.createElement(tag);
		if (className) node.className = className;
		if (text !== undefined) node.textContent = String(text);
		return node;
	};

	// === ACCIONES DE LA LISTA DE GALERÍAS ===
	document.querySelectorAll('.vyt-copy-shortcode').forEach((btn) => {
		btn.addEventListener('click', () => {
			if (navigator.clipboard) {
				navigator.clipboard.writeText(btn.dataset.shortcode || '').then(() => {
					showToast(i18n.copied || '¡Shortcode copiado!');
				});
			}
		});
	});

	document.querySelectorAll('.vyt-sync-now').forEach((btn) => {
		btn.addEventListener('click', async () => {
			const original = btn.textContent;
			btn.disabled = true;
			btn.textContent = i18n.syncing || 'Sincronizando...';
			try {
				const res = await postAjax('videosyt_sync_gallery', { id: btn.dataset.id });
				if (res.success) {
					showToast(res.data.message || i18n.synced);
					const row = document.querySelector(`[data-gallery-row="${btn.dataset.id}"] .vyt-last-sync`);
					if (row && res.data.synced_at) row.textContent = res.data.synced_at;
				} else {
					showToast(res.data?.message || i18n.errorGeneric, true);
				}
			} catch {
				showToast(i18n.errorGeneric || 'Error de red.', true);
			} finally {
				btn.disabled = false;
				btn.textContent = original;
			}
		});
	});

	document.querySelectorAll('.vyt-duplicate-gallery').forEach((btn) => {
		btn.addEventListener('click', async () => {
			btn.disabled = true;
			const res = await postAjax('videosyt_duplicate_gallery', { id: btn.dataset.id });
			if (res.success) {
				window.location.reload();
			} else {
				btn.disabled = false;
				showToast(res.data?.message || i18n.errorGeneric, true);
			}
		});
	});

	document.querySelectorAll('.vyt-delete-gallery').forEach((btn) => {
		btn.addEventListener('click', async () => {
			if (!window.confirm(i18n.confirmDelete || '¿Eliminar galería?')) return;
			const res = await postAjax('videosyt_delete_gallery', { id: btn.dataset.id });
			if (res.success) {
				const row = document.querySelector(`[data-gallery-row="${btn.dataset.id}"]`);
				if (row) row.remove();
				showToast(res.data.message || i18n.deleted);
			} else {
				showToast(res.data?.message || i18n.errorGeneric, true);
			}
		});
	});

	// === PÁGINA DE AJUSTES GLOBALES ===
	const settingsForm = document.getElementById('vyt-settings-form');
	if (settingsForm) {
		settingsForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const payload = {
				api_key: document.getElementById('vyt-api-key-input')?.value || '',
				default_cache_ttl: Number(document.getElementById('vyt-default-ttl')?.value || 21600),
				rate_limit_requests: Number(document.getElementById('vyt-rl-requests')?.value || 45),
				rate_limit_window: Number(document.getElementById('vyt-rl-window')?.value || 60),
				privacy_enhanced: Boolean(document.getElementById('vyt-global-privacy')?.checked),
				enable_schema_global: Boolean(document.getElementById('vyt-global-schema')?.checked),
				delete_data_on_uninstall: Boolean(document.getElementById('vyt-global-delete-uninstall')?.checked),
			};

			const res = await postAjax('videosyt_save_settings', { payload });
			if (res.success) {
				showToast(res.data.message);
				const keyInput = document.getElementById('vyt-api-key-input');
				if (keyInput) keyInput.value = '';
			} else {
				showToast(res.data?.message || i18n.errorGeneric, true);
			}
		});

		document.getElementById('vyt-test-api-key')?.addEventListener('click', async () => {
			showToast(i18n.testingKey || 'Probando...');
			const res = await postAjax('videosyt_test_api_key', {
				api_key: document.getElementById('vyt-api-key-input')?.value || '',
			});
			showToast(res.data?.message || i18n.errorGeneric, !res.success);
		});

		document.getElementById('vyt-purge-cache-btn')?.addEventListener('click', async () => {
			const res = await postAjax('videosyt_purge_cache');
			showToast(res.data?.message || i18n.errorGeneric, !res.success);
		});
	}

	// === CONSTRUCTOR VISUAL DE GALERÍA ===
	const saveBtn = document.getElementById('vyt-save-gallery-btn');
	if (!saveBtn || !cfg.gallery) return;

	const state = JSON.parse(JSON.stringify(cfg.gallery));

	const SKINS = {
		light: { bg: '#ffffff', text: '#111827', headerBg: '#f9fafb', headerText: '#111827', accent: '#e11d48', cardBg: '#ffffff', cardText: '#111827', tabBg: '#f3f4f6', tabText: '#374151' },
		dark: { bg: '#0f172a', text: '#f8fafc', headerBg: '#1e293b', headerText: '#f8fafc', accent: '#ef4444', cardBg: '#1e293b', cardText: '#f8fafc', tabBg: '#1e293b', tabText: '#cbd5e1' },
		red: { bg: '#fff5f5', text: '#1f2937', headerBg: '#dc2626', headerText: '#ffffff', accent: '#dc2626', cardBg: '#ffffff', cardText: '#1f2937', tabBg: '#fee2e2', tabText: '#991b1b' },
		deep_blue: { bg: '#0b192c', text: '#f1f5f9', headerBg: '#132a4a', headerText: '#ffffff', accent: '#3b82f6', cardBg: '#132a4a', cardText: '#f8fafc', tabBg: '#132a4a', tabText: '#dbeafe' },
		minimal: { bg: '#ffffff', text: '#18181b', headerBg: 'transparent', headerText: '#18181b', accent: '#18181b', cardBg: 'transparent', cardText: '#18181b', tabBg: '#f4f4f5', tabText: '#52525b' },
	};

	// Pestañas del constructor.
	document.querySelectorAll('.vyt-tab-btn').forEach((btn) => {
		btn.addEventListener('click', () => {
			const target = btn.dataset.tab;
			document.querySelectorAll('.vyt-tab-btn').forEach((b) => b.classList.toggle('is-active', b === btn));
			document.querySelectorAll('.vyt-tab-panel').forEach((p) => p.classList.toggle('is-active', p.dataset.panel === target));
		});
	});

	// Selector de medios de WordPress.
	document.querySelectorAll('.vyt-pick-media').forEach((btn) => {
		btn.addEventListener('click', () => {
			if (!window.wp || !window.wp.media) return;
			const frame = window.wp.media({
				title: i18n.selectMedia || 'Seleccionar imagen',
				button: { text: i18n.useImage || 'Usar imagen' },
				multiple: false,
			});
			frame.on('select', () => {
				const attachment = frame.state().get('selection').first().toJSON();
				const input = document.getElementById(btn.dataset.target);
				if (input && attachment.url) {
					input.value = attachment.url;
					input.dispatchEvent(new Event('input'));
				}
			});
			frame.open();
		});
	});

	// Renderizador de Grupos y Fuentes.
	const groupsContainer = document.getElementById('vyt-groups-container');

	const renderGroups = () => {
		groupsContainer.replaceChildren();
		state.sources.forEach((group, gIdx) => {
			const card = el('div', 'vyt-group-card');
			const head = el('div', 'vyt-group-head');

			const titleInput = el('input');
			titleInput.type = 'text';
			titleInput.value = group.title || '';
			titleInput.placeholder = `${i18n.groupLabel || 'Grupo'} ${gIdx + 1}`;
			titleInput.addEventListener('input', () => {
				group.title = titleInput.value;
				renderPreview();
			});

			const delGroupBtn = el('button', 'button button-small', '✕');
			delGroupBtn.type = 'button';
			delGroupBtn.addEventListener('click', () => {
				if (state.sources.length > 1) {
					state.sources.splice(gIdx, 1);
					renderGroups();
					renderPreview();
				}
			});

			head.append(titleInput, delGroupBtn);
			card.appendChild(head);

			(group.items || []).forEach((item, sIdx) => {
				const row = el('div', 'vyt-source-row');
				const sel = el('select');
				[
					['auto', 'Auto URL'],
					['channel', 'Canal / @'],
					['playlist', 'Playlist'],
					['video', 'Video'],
					['search', 'Búsqueda'],
				].forEach(([val, lbl]) => {
					const opt = el('option', '', lbl);
					opt.value = val;
					if (item.type === val) opt.selected = true;
					sel.appendChild(opt);
				});
				sel.addEventListener('change', () => { item.type = sel.value; });

				const inp = el('input');
				inp.type = 'text';
				inp.value = item.value || '';
				inp.placeholder = i18n.sourcePlaceholder || 'URL de canal, playlist, video o búsqueda';
				inp.addEventListener('input', () => { item.value = inp.value; });

				const delSrcBtn = el('button', 'button button-small', '−');
				delSrcBtn.type = 'button';
				delSrcBtn.addEventListener('click', () => {
					if (group.items.length > 1) {
						group.items.splice(sIdx, 1);
						renderGroups();
					}
				});

				row.append(sel, inp, delSrcBtn);
				card.appendChild(row);
			});

			const addSrcBtn = el('button', 'button button-small', '+ Fuente');
			addSrcBtn.type = 'button';
			addSrcBtn.addEventListener('click', () => {
				group.items.push({ type: 'auto', value: '' });
				renderGroups();
			});
			card.appendChild(addSrcBtn);
			groupsContainer.appendChild(card);
		});
	};

	document.getElementById('vyt-add-group-btn')?.addEventListener('click', () => {
		state.sources.push({
			id: `grp_${Date.now()}`,
			title: `${i18n.groupLabel || 'Grupo'} ${state.sources.length + 1}`,
			items: [{ type: 'auto', value: '' }],
		});
		renderGroups();
		renderPreview();
	});

	// Enlace bidireccional de controles al estado.
	const bindVal = (id, getter, setter, eventName = 'input') => {
		const node = document.getElementById(id);
		if (!node) return;
		if (node.type === 'checkbox') {
			node.checked = Boolean(getter());
			node.addEventListener('change', () => { setter(node.checked); renderPreview(); });
		} else {
			node.value = getter() ?? '';
			node.addEventListener(eventName, () => { setter(node.value); renderPreview(); });
		}
	};

	bindVal('vyt-gallery-name', () => state.name, (v) => { state.name = v; });
	bindVal('vyt-shorts-filter', () => state.settings.shorts_filter, (v) => { state.settings.shorts_filter = v; }, 'change');
	bindVal('vyt-max-results', () => state.settings.max_results, (v) => { state.settings.max_results = Number(v); });
	bindVal('vyt-hide-single-tab', () => state.settings.hide_single_tab, (v) => { state.settings.hide_single_tab = v; });

	bindVal('vyt-header-layout', () => state.settings.header.layout, (v) => { state.settings.header.layout = v; }, 'change');
	bindVal('vyt-header-name', () => state.settings.header.channel_name, (v) => { state.settings.header.channel_name = v; });
	bindVal('vyt-header-channel-url', () => state.settings.header.channel_url, (v) => { state.settings.header.channel_url = v; });
	bindVal('vyt-header-desc', () => state.settings.header.description, (v) => { state.settings.header.description = v; });
	bindVal('vyt-header-logo', () => state.settings.header.logo_url, (v) => { state.settings.header.logo_url = v; });
	bindVal('vyt-header-banner', () => state.settings.header.banner_url, (v) => { state.settings.header.banner_url = v; });
	bindVal('vyt-header-subscribe', () => state.settings.header.show_subscribe, (v) => { state.settings.header.show_subscribe = v; });

	bindVal('vyt-card-style', () => state.settings.layout.card_style, (v) => { state.settings.layout.card_style = v; }, 'change');
	bindVal('vyt-direction', () => state.settings.layout.direction, (v) => { state.settings.layout.direction = v; }, 'change');
	bindVal('vyt-cols-desktop', () => state.settings.layout.cols_desktop, (v) => { state.settings.layout.cols_desktop = Number(v); });
	bindVal('vyt-cols-tablet', () => state.settings.layout.cols_tablet, (v) => { state.settings.layout.cols_tablet = Number(v); });
	bindVal('vyt-cols-mobile', () => state.settings.layout.cols_mobile, (v) => { state.settings.layout.cols_mobile = Number(v); });
	bindVal('vyt-rows', () => state.settings.layout.rows, (v) => { state.settings.layout.rows = Number(v); });
	bindVal('vyt-gutter', () => state.settings.layout.gutter, (v) => { state.settings.layout.gutter = Number(v); });
	bindVal('vyt-navigation', () => state.settings.layout.navigation, (v) => { state.settings.layout.navigation = v; }, 'change');
	bindVal('vyt-enable-search', () => state.settings.layout.enable_search, (v) => { state.settings.layout.enable_search = v; });
	bindVal('vyt-show-duration', () => state.settings.layout.show_duration, (v) => { state.settings.layout.show_duration = v; });
	bindVal('vyt-show-date', () => state.settings.layout.show_date, (v) => { state.settings.layout.show_date = v; });
	bindVal('vyt-show-views', () => state.settings.layout.show_views, (v) => { state.settings.layout.show_views = v; });
	bindVal('vyt-show-excerpt', () => state.settings.layout.show_excerpt, (v) => { state.settings.layout.show_excerpt = v; });

	bindVal('vyt-player-mode', () => state.settings.player.mode, (v) => { state.settings.player.mode = v; }, 'change');
	bindVal('vyt-player-autoplay', () => state.settings.player.autoplay, (v) => { state.settings.player.autoplay = v; });
	bindVal('vyt-player-privacy', () => state.settings.player.privacy_enhanced, (v) => { state.settings.player.privacy_enhanced = v; });

	document.querySelectorAll('.vyt-popup-el').forEach((chk) => {
		const key = chk.dataset.popupKey;
		chk.checked = Boolean(state.settings.player.popup_elements[key]);
		chk.addEventListener('change', () => {
			state.settings.player.popup_elements[key] = chk.checked;
		});
	});

	// Skins en 1 clic.
	const syncSkinChips = () => {
		document.querySelectorAll('.vyt-skin-chip').forEach((chip) => {
			chip.classList.toggle('is-active', chip.dataset.skin === state.settings.styling.skin);
		});
	};
	document.querySelectorAll('.vyt-skin-chip').forEach((chip) => {
		chip.addEventListener('click', () => {
			state.settings.styling.skin = chip.dataset.skin;
			syncSkinChips();
			renderPreview();
		});
	});

	// Colores granulares.
	document.querySelectorAll('[data-color-key]').forEach((inp) => {
		const key = inp.dataset.colorKey;
		if (state.settings.styling[key]) inp.value = state.settings.styling[key];
		inp.addEventListener('input', () => {
			state.settings.styling[key] = inp.value;
			renderPreview();
		});
	});

	document.getElementById('vyt-reset-colors-btn')?.addEventListener('click', () => {
		document.querySelectorAll('[data-color-key]').forEach((inp) => {
			state.settings.styling[inp.dataset.colorKey] = '';
		});
		renderPreview();
	});

	bindVal('vyt-border-radius', () => state.settings.styling.border_radius, (v) => { state.settings.styling.border_radius = Number(v); });
	bindVal('vyt-sync-interval', () => state.sync_interval, (v) => { state.sync_interval = v; }, 'change');
	bindVal('vyt-enable-schema', () => state.settings.seo.enable_schema, (v) => { state.settings.seo.enable_schema = v; });

	// Vista previa en vivo segura (sin innerHTML).
	const previewStage = document.getElementById('vyt-live-preview');

	const renderPreview = () => {
		if (!previewStage) return;
		const st = state.settings.styling;
		const ly = state.settings.layout;
		const hd = state.settings.header;
		const palette = SKINS[st.skin] || SKINS.light;

		const bg = st.bg_color || palette.bg;
		const accent = st.accent_color || palette.accent;
		const headerBg = hd.layout === 'accent' ? accent : (st.header_bg || palette.headerBg);
		const headerText = hd.layout === 'accent' ? '#ffffff' : (st.header_text || palette.headerText);
		const cardBg = st.card_bg || palette.cardBg;
		const cardText = st.card_text || palette.cardText;
		const tabBg = st.tab_bg || palette.tabBg;
		const tabText = st.tab_text || palette.tabText;

		previewStage.replaceChildren();
		previewStage.style.background = bg;
		previewStage.style.color = palette.text;
		previewStage.style.borderRadius = `${st.border_radius || 12}px`;

		if (hd.layout !== 'hidden') {
			const headerBox = el('div', 'vyt-pv-header');
			headerBox.style.background = headerBg;
			headerBox.style.color = headerText;
			headerBox.appendChild(el('strong', '', hd.channel_name || state.name || 'Mi Canal de YouTube'));
			if (hd.show_subscribe) {
				const sub = el('span', '', '▶ Suscribirse');
				sub.style.background = hd.layout === 'accent' ? '#ffffff' : '#ff0000';
				sub.style.color = hd.layout === 'accent' ? accent : '#ffffff';
				sub.style.padding = '4px 10px';
				sub.style.borderRadius = '999px';
				sub.style.fontSize = '11px';
				sub.style.fontWeight = '700';
				headerBox.appendChild(sub);
			}
			previewStage.appendChild(headerBox);
		}

		if (state.sources.length > 1 || !state.settings.hide_single_tab) {
			const tabsRow = el('div', 'vyt-pv-tabs');
			state.sources.forEach((g, idx) => {
				const pill = el('span', 'vyt-pv-tab', g.title || `Grupo ${idx + 1}`);
				pill.style.background = idx === 0 ? accent : tabBg;
				pill.style.color = idx === 0 ? '#ffffff' : tabText;
				tabsRow.appendChild(pill);
			});
			previewStage.appendChild(tabsRow);
		}

		const cols = ly.card_style === 'horizontal' ? 1 : Math.min(4, Math.max(1, Number(ly.cols_desktop) || 3));
		const grid = el('div', 'vyt-pv-grid');
		grid.style.gridTemplateColumns = `repeat(${cols}, minmax(0, 1fr))`;
		grid.style.gap = `${Math.min(24, Number(ly.gutter) || 14)}px`;

		const sampleTitles = [
			'Cómo optimizar Core Web Vitals en WordPress',
			'Guía completa de YouTube Data API v3',
			'Diseño responsive con CSS Custom Properties',
			'Seguridad OWASP para plugins profesionales',
		];

		sampleTitles.slice(0, Math.max(cols, 3)).forEach((title, idx) => {
			const card = el('div', 'vyt-pv-card');
			card.style.background = cardBg;
			card.style.color = cardText;
			card.style.borderRadius = `${st.border_radius || 10}px`;
			if (ly.card_style === 'horizontal') {
				card.style.display = 'grid';
				card.style.gridTemplateColumns = '160px 1fr';
			}

			const thumb = el('div', 'vyt-pv-thumb', '▶');
			if (ly.show_duration) thumb.appendChild(el('span', 'vyt-pv-dur', `0${idx + 3}:45`));

			const body = el('div', 'vyt-pv-card-body', title);
			card.append(thumb, body);
			grid.appendChild(card);
		});

		previewStage.appendChild(grid);
	};

	// Guardar galería.
	saveBtn.addEventListener('click', async () => {
		const original = saveBtn.textContent;
		saveBtn.disabled = true;
		saveBtn.textContent = i18n.saving || 'Guardando...';
		try {
			const res = await postAjax('videosyt_save_gallery', { payload: state });
			if (res.success) {
				state.id = res.data.id;
				const pill = document.getElementById('vyt-live-shortcode');
				if (pill && res.data.shortcode) pill.textContent = res.data.shortcode;
				showToast(res.data.message || i18n.saved);
				if (res.data.edit_url && window.location.href !== res.data.edit_url) {
					window.history.replaceState({}, '', res.data.edit_url);
				}
			} else {
				showToast(res.data?.message || i18n.errorGeneric, true);
			}
		} catch {
			showToast(i18n.errorGeneric || 'Error de conexión.', true);
		} finally {
			saveBtn.disabled = false;
			saveBtn.textContent = original;
		}
	});

	renderGroups();
	syncSkinChips();
	renderPreview();
})();
