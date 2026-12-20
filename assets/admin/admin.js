/**
 * VideosYT — Constructor Visual Moderno con Vista Previa 100% en Vivo (Vanilla ES6+).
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
		if (text !== undefined && text !== null) node.textContent = String(text);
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
	state.settings.typography = state.settings.typography || {
		channel_title: { font: 'inherit', color: '', size: 20, weight: '700' },
		video_title: { font: 'inherit', color: '', size: 15, weight: '600' },
		popup_title: { font: 'inherit', color: '', size: 20, weight: '700' },
	};

	let previewDevice = 'desktop';
	let activePreviewGroupIdx = 0;

	const SKINS = {
		light: { bg: '#ffffff', text: '#111827', headerBg: '#f9fafb', headerText: '#111827', accent: '#e11d48', cardBg: '#ffffff', cardText: '#111827', tabBg: '#f3f4f6', tabText: '#374151', popupBg: '#ffffff', popupText: '#111827' },
		dark: { bg: '#0f172a', text: '#f8fafc', headerBg: '#1e293b', headerText: '#f8fafc', accent: '#ef4444', cardBg: '#1e293b', cardText: '#f8fafc', tabBg: '#1e293b', tabText: '#cbd5e1', popupBg: '#0f172a', popupText: '#f8fafc' },
		red: { bg: '#fff5f5', text: '#1f2937', headerBg: '#dc2626', headerText: '#ffffff', accent: '#dc2626', cardBg: '#ffffff', cardText: '#1f2937', tabBg: '#fee2e2', tabText: '#991b1b', popupBg: '#ffffff', popupText: '#1f2937' },
		deep_blue: { bg: '#0b192c', text: '#f1f5f9', headerBg: '#132a4a', headerText: '#ffffff', accent: '#3b82f6', cardBg: '#132a4a', cardText: '#f8fafc', tabBg: '#132a4a', tabText: '#dbeafe', popupBg: '#0b192c', popupText: '#f8fafc' },
		minimal: { bg: '#ffffff', text: '#18181b', headerBg: 'transparent', headerText: '#18181b', accent: '#18181b', cardBg: 'transparent', cardText: '#18181b', tabBg: '#f4f4f5', tabText: '#52525b', popupBg: '#ffffff', popupText: '#18181b' },
	};

	const SAMPLE_VIDEOS = [
		{ id: 's1', title: 'Cómo optimizar Core Web Vitals al 100% en WordPress', description: 'Aprende técnicas profesionales de Facade Player y carga condicional.', duration_label: '08:42', views: 18420, likes: 1240, approval_ratio: 98.4, published_at: '2026-11-12', thumbnail: '' },
		{ id: 's2', title: 'Guía completa de YouTube Data API v3 con caché local', description: 'Protege tu cuota diaria y sincroniza canales con WP-Cron.', duration_label: '12:15', views: 9630, likes: 810, approval_ratio: 97.9, published_at: '2026-11-28', thumbnail: '' },
		{ id: 's3', title: 'Diseño moderno de galerías y Sliders táctiles en CSS3', description: 'Personaliza fuentes, colores y layouts sin depender de jQuery.', duration_label: '06:19', views: 24100, likes: 2150, approval_ratio: 99.1, published_at: '2026-12-05', thumbnail: '' },
		{ id: 's4', title: 'Seguridad OWASP para plugins profesionales de WordPress', description: 'Cifrado AES-256-CBC, nonces, sanitización y rate limiting.', duration_label: '14:05', views: 15280, likes: 1390, approval_ratio: 98.8, published_at: '2026-12-14', thumbnail: '' },
	];

	// Pestañas del constructor.
	document.querySelectorAll('.vyt-tab-btn').forEach((btn) => {
		btn.addEventListener('click', () => {
			const target = btn.dataset.tab;
			document.querySelectorAll('.vyt-tab-btn').forEach((b) => b.classList.toggle('is-active', b === btn));
			document.querySelectorAll('.vyt-tab-panel').forEach((p) => p.classList.toggle('is-active', p.dataset.panel === target));
		});
	});

	// Selector de dispositivo en la barra de vista previa.
	document.querySelectorAll('.vyt-device-btn[data-device]').forEach((btn) => {
		btn.addEventListener('click', () => {
			previewDevice = btn.dataset.device;
			document.querySelectorAll('.vyt-device-btn[data-device]').forEach((b) => b.classList.toggle('is-active', b === btn));
			renderPreview();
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

	// Renderizador de Grupos y Fuentes con reconocimiento instantáneo de URLs en vivo.
	const groupsContainer = document.getElementById('vyt-groups-container');
	const sourceStatus = document.getElementById('vyt-source-preview-status');
	let sourcePreviewTimer = null;

	const fetchLiveSourcePreview = () => {
		clearTimeout(sourcePreviewTimer);
		sourcePreviewTimer = setTimeout(async () => {
			const hasAnyValue = state.sources.some((g) => (g.items || []).some((it) => (it.value || '').trim().length >= 3));
			if (!hasAnyValue) {
				if (sourceStatus) sourceStatus.textContent = '';
				return;
			}
			if (sourceStatus) {
				sourceStatus.className = 'vyt-source-status';
				sourceStatus.textContent = '⏳ Reconociendo fuente y cargando vista previa en vivo...';
			}
			try {
				const res = await postAjax('videosyt_preview_sources', {
					payload: {
						sources: state.sources,
						shorts_filter: state.settings.shorts_filter || 'all',
					},
				});
				if (res.success && res.data) {
					cfg.previewFeed = res.data;
					if (sourceStatus) {
						const chName = res.data.channel_meta?.title ? ` — ${res.data.channel_meta.title}` : '';
						sourceStatus.className = 'vyt-source-status';
						sourceStatus.textContent = `✓ Fuente reconocida${chName} (${res.data.total_videos || 0} videos en vista previa)`;
					}
					renderPreview();
				} else if (sourceStatus) {
					sourceStatus.className = 'vyt-source-status is-error';
					sourceStatus.textContent = res.data?.message || 'No se pudo cargar la vista previa de esta fuente.';
				}
			} catch {
				if (sourceStatus) {
					sourceStatus.className = 'vyt-source-status is-error';
					sourceStatus.textContent = 'Error de red al consultar YouTube.';
				}
			}
		}, 650);
	};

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
					activePreviewGroupIdx = 0;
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
				sel.addEventListener('change', () => {
					item.type = sel.value;
					fetchLiveSourcePreview();
				});

				const inp = el('input');
				inp.type = 'text';
				inp.value = item.value || '';
				inp.placeholder = i18n.sourcePlaceholder || 'URL de canal, playlist, video o búsqueda';
				inp.addEventListener('input', () => {
					item.value = inp.value;
					fetchLiveSourcePreview();
				});
				inp.addEventListener('paste', () => {
					setTimeout(() => {
						item.value = inp.value;
						fetchLiveSourcePreview();
					}, 30);
				});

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

	// Enlace bidireccional de controles al estado + actualización inmediata de la vista previa.
	const bindVal = (id, getter, setter, extraEvents = []) => {
		const node = document.getElementById(id);
		if (!node) return;
		if (node.type === 'checkbox') {
			node.checked = Boolean(getter());
			node.addEventListener('change', () => { setter(node.checked); renderPreview(); });
		} else {
			node.value = getter() ?? '';
			const handler = () => { setter(node.value); renderPreview(); };
			node.addEventListener('input', handler);
			node.addEventListener('change', handler);
			extraEvents.forEach((ev) => node.addEventListener(ev, handler));
		}
	};

	bindVal('vyt-gallery-name', () => state.name, (v) => { state.name = v; });
	bindVal('vyt-shorts-filter', () => state.settings.shorts_filter, (v) => { state.settings.shorts_filter = v; fetchLiveSourcePreview(); });
	bindVal('vyt-max-results', () => state.settings.max_results, (v) => { state.settings.max_results = Number(v); });
	const syncMaxResultsDisabled = () => {
		const maxInp = document.getElementById('vyt-max-results');
		if (maxInp) maxInp.disabled = Boolean(state.settings.show_all_channel_videos);
	};
	bindVal('vyt-show-all-channel-videos', () => state.settings.show_all_channel_videos, (v) => {
		state.settings.show_all_channel_videos = v;
		syncMaxResultsDisabled();
	});
	syncMaxResultsDisabled();
	bindVal('vyt-hide-single-tab', () => state.settings.hide_single_tab, (v) => { state.settings.hide_single_tab = v; });

	bindVal('vyt-header-layout', () => state.settings.header.layout, (v) => { state.settings.header.layout = v; });
	bindVal('vyt-header-name', () => state.settings.header.channel_name, (v) => { state.settings.header.channel_name = v; });
	bindVal('vyt-header-channel-url', () => state.settings.header.channel_url, (v) => { state.settings.header.channel_url = v; });
	bindVal('vyt-header-desc', () => state.settings.header.description, (v) => { state.settings.header.description = v; });
	bindVal('vyt-header-logo', () => state.settings.header.logo_url, (v) => { state.settings.header.logo_url = v; });
	bindVal('vyt-header-banner', () => state.settings.header.banner_url, (v) => { state.settings.header.banner_url = v; });
	bindVal('vyt-header-subscribe', () => state.settings.header.show_subscribe, (v) => { state.settings.header.show_subscribe = v; });

	// Modo Grid vs Slider (tarjetas visuales + panel de opciones del slider).
	const sliderBox = document.getElementById('vyt-slider-options-box');
	const syncDirectionUI = () => {
		const isSlider = state.settings.layout.direction === 'horizontal';
		document.querySelectorAll('.vyt-seg-card[data-direction-val]').forEach((card) => {
			card.classList.toggle('is-active', card.dataset.directionVal === state.settings.layout.direction);
		});
		if (sliderBox) sliderBox.classList.toggle('is-hidden', !isSlider);
	};

	document.querySelectorAll('.vyt-seg-card[data-direction-val]').forEach((card) => {
		card.addEventListener('click', () => {
			state.settings.layout.direction = card.dataset.directionVal;
			const sel = document.getElementById('vyt-direction');
			if (sel) sel.value = state.settings.layout.direction;
			syncDirectionUI();
			renderPreview();
		});
	});

	bindVal('vyt-slider-arrows', () => state.settings.layout.slider_arrows ?? true, (v) => { state.settings.layout.slider_arrows = v; });
	bindVal('vyt-slider-dots', () => state.settings.layout.slider_dots ?? true, (v) => { state.settings.layout.slider_dots = v; });
	bindVal('vyt-slider-autoplay', () => state.settings.layout.slider_autoplay ?? false, (v) => { state.settings.layout.slider_autoplay = v; });
	bindVal('vyt-slider-loop', () => state.settings.layout.slider_loop ?? true, (v) => { state.settings.layout.slider_loop = v; });
	bindVal('vyt-slider-speed', () => state.settings.layout.slider_speed ?? 5, (v) => { state.settings.layout.slider_speed = Number(v); });

	bindVal('vyt-card-style', () => state.settings.layout.card_style, (v) => { state.settings.layout.card_style = v; });
	bindVal('vyt-direction', () => state.settings.layout.direction, (v) => { state.settings.layout.direction = v; syncDirectionUI(); });
	bindVal('vyt-cols-desktop', () => state.settings.layout.cols_desktop, (v) => { state.settings.layout.cols_desktop = Number(v); });
	bindVal('vyt-cols-tablet', () => state.settings.layout.cols_tablet, (v) => { state.settings.layout.cols_tablet = Number(v); });
	bindVal('vyt-cols-mobile', () => state.settings.layout.cols_mobile, (v) => { state.settings.layout.cols_mobile = Number(v); });
	bindVal('vyt-rows', () => state.settings.layout.rows, (v) => { state.settings.layout.rows = Number(v); });
	bindVal('vyt-gutter', () => state.settings.layout.gutter, (v) => { state.settings.layout.gutter = Number(v); });
	bindVal('vyt-navigation', () => state.settings.layout.navigation, (v) => { state.settings.layout.navigation = v; });
	bindVal('vyt-enable-search', () => state.settings.layout.enable_search, (v) => { state.settings.layout.enable_search = v; });
	bindVal('vyt-show-duration', () => state.settings.layout.show_duration, (v) => { state.settings.layout.show_duration = v; });
	bindVal('vyt-show-date', () => state.settings.layout.show_date, (v) => { state.settings.layout.show_date = v; });
	bindVal('vyt-show-views', () => state.settings.layout.show_views, (v) => { state.settings.layout.show_views = v; });
	bindVal('vyt-show-excerpt', () => state.settings.layout.show_excerpt, (v) => { state.settings.layout.show_excerpt = v; });

	bindVal('vyt-player-mode', () => state.settings.player.mode, (v) => { state.settings.player.mode = v; });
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

	// Colores granulares + opción de fondo transparente.
	document.querySelectorAll('[data-color-key]').forEach((inp) => {
		const key = inp.dataset.colorKey;
		const val = state.settings.styling[key];
		if (val && val !== 'transparent') inp.value = val;
		const onColorChange = () => {
			state.settings.styling[key] = inp.value;
			const trChk = document.querySelector(`[data-transparent-for="${key}"]`);
			if (trChk) trChk.checked = false;
			renderPreview();
		};
		inp.addEventListener('input', onColorChange);
		inp.addEventListener('change', onColorChange);
	});

	document.querySelectorAll('[data-transparent-for]').forEach((chk) => {
		const key = chk.dataset.transparentFor;
		chk.checked = state.settings.styling[key] === 'transparent';
		chk.addEventListener('change', () => {
			if (chk.checked) {
				state.settings.styling[key] = 'transparent';
			} else {
				const colorInp = document.querySelector(`[data-color-key="${key}"]`);
				state.settings.styling[key] = colorInp ? colorInp.value : '';
			}
			renderPreview();
		});
	});

	document.getElementById('vyt-reset-colors-btn')?.addEventListener('click', () => {
		document.querySelectorAll('[data-color-key]').forEach((inp) => {
			state.settings.styling[inp.dataset.colorKey] = '';
		});
		document.querySelectorAll('[data-transparent-for]').forEach((chk) => {
			chk.checked = false;
		});
		renderPreview();
	});

	const radiusVal = document.getElementById('vyt-radius-val');
	bindVal('vyt-border-radius', () => state.settings.styling.border_radius, (v) => {
		state.settings.styling.border_radius = Number(v);
		if (radiusVal) radiusVal.textContent = `${v}px`;
	});
	if (radiusVal) radiusVal.textContent = `${state.settings.styling.border_radius || 12}px`;

	// Controles de Tipografía (Canal, Videos en lista y Popup).
	document.querySelectorAll('.vyt-typo-card[data-typo-group]').forEach((card) => {
		const groupKey = card.dataset.typoGroup;
		const typo = state.settings.typography[groupKey] || { font: 'inherit', color: '', size: 16, weight: '700' };
		state.settings.typography[groupKey] = typo;

		const fontSel = card.querySelector('[data-typo-field="font"]');
		const weightSel = card.querySelector('[data-typo-field="weight"]');
		const sizeInp = card.querySelector('[data-typo-field="size"]');
		const colorInp = card.querySelector('[data-typo-field="color"]');
		const clearBtn = card.querySelector('.vyt-clear-typo-color');

		if (fontSel) {
			fontSel.value = typo.font || 'inherit';
			fontSel.addEventListener('change', () => { typo.font = fontSel.value; renderPreview(); });
		}
		if (weightSel) {
			weightSel.value = String(typo.weight || '700');
			weightSel.addEventListener('change', () => { typo.weight = weightSel.value; renderPreview(); });
		}
		if (sizeInp) {
			sizeInp.value = String(typo.size || 16);
			sizeInp.addEventListener('input', () => { typo.size = Number(sizeInp.value) || 16; renderPreview(); });
		}
		if (colorInp) {
			if (typo.color) colorInp.value = typo.color;
			const onColorPick = () => {
				typo.color = colorInp.value;
				renderPreview();
			};
			colorInp.addEventListener('input', onColorPick);
			colorInp.addEventListener('change', onColorPick);
		}
		if (clearBtn) {
			clearBtn.addEventListener('click', () => { typo.color = ''; renderPreview(); });
		}
	});

	bindVal('vyt-sync-interval', () => state.sync_interval, (v) => { state.sync_interval = v; });
	bindVal('vyt-enable-schema', () => state.settings.seo.enable_schema, (v) => { state.settings.seo.enable_schema = v; });

	// Helpers para obtener videos reales cacheados o de muestra.
	const getPreviewVideos = () => {
		const feed = cfg.previewFeed;
		if (feed && Array.isArray(feed.groups) && feed.groups[activePreviewGroupIdx]?.videos?.length) {
			return feed.groups[activePreviewGroupIdx].videos;
		}
		if (feed && Array.isArray(feed.groups) && feed.groups[0]?.videos?.length) {
			return feed.groups[0].videos;
		}
		return SAMPLE_VIDEOS;
	};

	const applyTypo = (node, typoObj, fallbackColor) => {
		if (!typoObj) return;
		if (typoObj.font && typoObj.font !== 'inherit') node.style.fontFamily = typoObj.font;
		if (typoObj.size) node.style.fontSize = `${typoObj.size}px`;
		if (typoObj.weight) node.style.fontWeight = String(typoObj.weight);
		node.style.color = typoObj.color || fallbackColor;
	};

	// Vista previa en vivo del Popup (Lightbox) con los 12 elementos y tipografía real.
	const openPopupPreview = (video) => {
		const st = state.settings.styling;
		const palette = SKINS[st.skin] || SKINS.light;
		const els = state.settings.player.popup_elements || {};
		const popupBg = st.popup_bg || palette.popupBg;
		const popupText = st.popup_text || palette.popupText;
		const accent = st.accent_color || palette.accent;

		const backdrop = el('div', 'vyt-pv-modal-backdrop');
		const modal = el('div', 'vyt-pv-modal');
		modal.style.background = popupBg;
		modal.style.color = popupText;

		const closeBtn = el('button', 'vyt-pv-modal-close', '×');
		closeBtn.type = 'button';
		closeBtn.addEventListener('click', () => backdrop.remove());
		backdrop.addEventListener('click', (e) => { if (e.target === backdrop) backdrop.remove(); });

		const videoBox = el('div', 'vyt-pv-modal-video', '▶ Vista previa del reproductor YouTube');
		const body = el('div', 'vyt-pv-modal-body');

		if (els.title) {
			const h3 = el('h3', '', video.title);
			h3.style.margin = '0';
			applyTypo(h3, state.settings.typography.popup_title, popupText);
			body.appendChild(h3);
		}

		const stats = [];
		if (els.views) stats.push(`👁 ${Number(video.views || 0).toLocaleString()} vistas`);
		if (els.likes) stats.push(`👍 ${Number(video.likes || 0).toLocaleString()} Me gusta`);
		if (els.dislikes_ratio) stats.push(`✓ ${video.approval_ratio || 98}% aprobación`);
		if (els.published_at) stats.push(`📅 ${video.published_at || '2026-12-19'}`);
		if (els.duration) stats.push(`⏱ ${video.duration_label || '08:42'}`);
		if (stats.length) {
			const statEl = el('div', '', stats.join('  •  '));
			statEl.style.fontSize = '12.5px';
			statEl.style.opacity = '0.82';
			body.appendChild(statEl);
		}

		if (els.channel || els.subscribe || els.youtube_link) {
			const row = el('div');
			row.style.display = 'flex';
			row.style.justifyContent = 'space-between';
			row.style.alignItems = 'center';
			row.style.flexWrap = 'wrap';
			row.style.gap = '10px';
			row.style.padding = '10px 0';
			row.style.borderTop = '1px solid rgba(128,128,128,0.2)';
			row.style.borderBottom = '1px solid rgba(128,128,128,0.2)';

			if (els.channel) {
				row.appendChild(el('strong', '', state.settings.header.channel_name || cfg.previewFeed?.channel_meta?.title || 'Canal de YouTube'));
			}
			const right = el('div');
			right.style.display = 'flex';
			right.style.gap = '8px';
			if (els.subscribe) {
				const sub = el('span', '', '▶ Suscribirse');
				sub.style.background = '#ff0000';
				sub.style.color = '#ffffff';
				sub.style.padding = '5px 12px';
				sub.style.borderRadius = '999px';
				sub.style.fontSize = '12px';
				sub.style.fontWeight = '700';
				right.appendChild(sub);
			}
			if (els.youtube_link) {
				const ytl = el('span', '', 'Ver en YouTube ↗');
				ytl.style.border = `1px solid ${accent}`;
				ytl.style.color = accent;
				ytl.style.padding = '4px 10px';
				ytl.style.borderRadius = '999px';
				ytl.style.fontSize = '12px';
				right.appendChild(ytl);
			}
			row.appendChild(right);
			body.appendChild(row);
		}

		if (els.description) {
			const desc = el('p', '', video.description || 'Descripción completa del video en el popup.');
			desc.style.margin = '0';
			desc.style.fontSize = '13px';
			desc.style.opacity = '0.88';
			body.appendChild(desc);
		}

		if (els.share) {
			const share = el('div', '', 'Compartir: [Copiar enlace] [X] [Facebook] [WhatsApp] [LinkedIn]');
			share.style.fontSize = '12px';
			share.style.opacity = '0.8';
			body.appendChild(share);
		}

		if (els.comments) {
			const com = el('div', '', '💬 Comentarios de YouTube (cargados bajo demanda vía AJAX)');
			com.style.fontSize = '12.5px';
			com.style.padding = '10px';
			com.style.borderRadius = '8px';
			com.style.background = 'rgba(128,128,128,0.1)';
			body.appendChild(com);
		}

		const shell = el('div', 'vyt-pv-modal-shell');
		modal.append(videoBox, body);
		shell.append(closeBtn, modal);
		backdrop.appendChild(shell);
		document.body.appendChild(backdrop);
	};

	document.getElementById('vyt-preview-popup-btn')?.addEventListener('click', () => {
		const vids = getPreviewVideos();
		openPopupPreview(vids[0] || SAMPLE_VIDEOS[0]);
	});

	// === MOTOR DE VISTA PREVIA 100% EN VIVO ===
	const previewStage = document.getElementById('vyt-live-preview');

	const renderPreview = () => {
		if (!previewStage) return;
		const st = state.settings.styling;
		const ly = state.settings.layout;
		const hd = state.settings.header;
		const typo = state.settings.typography;
		const palette = SKINS[st.skin] || SKINS.light;
		const chMeta = cfg.previewFeed?.channel_meta || {};

		const bg = st.bg_color || palette.bg;
		const accent = st.accent_color || palette.accent;
		const headerBg = st.header_bg || (hd.layout === 'accent' ? accent : (hd.layout === 'minimal' ? 'transparent' : palette.headerBg));
		const headerText = st.header_text || (hd.layout === 'accent' ? '#ffffff' : palette.headerText);
		const cardBg = st.card_bg || palette.cardBg;
		const cardText = st.card_text || palette.cardText;
		const tabBg = st.tab_bg || palette.tabBg;
		const tabText = st.tab_text || palette.tabText;
		const radius = Number(st.border_radius ?? 12);
		const gutter = Math.min(36, Number(ly.gutter ?? 16));

		previewStage.className = `vyt-live-preview-stage is-${previewDevice}`;
		previewStage.replaceChildren();
		previewStage.style.background = bg;
		previewStage.style.color = palette.text;
		previewStage.style.borderRadius = `${radius}px`;

		// 1. CABECERA EN VIVO
		if (hd.layout !== 'hidden') {
			const headerBox = el('div', 'vyt-pv-header');
			headerBox.style.background = headerBg;
			headerBox.style.color = headerText;
			headerBox.style.borderRadius = hd.layout === 'minimal' ? '0' : `${radius}px`;
			if (hd.layout === 'minimal') {
				headerBox.style.border = '0';
				headerBox.style.borderBottom = '1px solid rgba(128,128,128,0.25)';
			}

			const bannerUrl = hd.banner_url || chMeta.banner || '';
			if (hd.layout === 'classic' && bannerUrl) {
				const bImg = el('img', 'vyt-pv-banner');
				bImg.src = bannerUrl;
				headerBox.appendChild(bImg);
			} else if (hd.layout === 'classic') {
				const bDiv = el('div', 'vyt-pv-banner');
				headerBox.appendChild(bDiv);
			}

			const hBody = el('div', 'vyt-pv-header-body');
			const logoUrl = hd.logo_url || chMeta.avatar || '';
			if (logoUrl) {
				const av = el('img', 'vyt-pv-avatar');
				av.src = logoUrl;
				hBody.appendChild(av);
			} else {
				hBody.appendChild(el('div', 'vyt-pv-avatar', 'YT'));
			}

			const info = el('div');
			info.style.flex = '1';
			const chTitle = el('div', '', hd.channel_name || chMeta.title || state.name || 'Mi Canal de YouTube');
			applyTypo(chTitle, typo.channel_title, headerText);
			info.appendChild(chTitle);

			const descText = hd.description || chMeta.description || '';
			if (hd.layout !== 'minimal' && descText) {
				const dEl = el('div', '', descText.slice(0, 110));
				dEl.style.fontSize = '12px';
				dEl.style.opacity = '0.82';
				dEl.style.marginTop = '3px';
				info.appendChild(dEl);
			}
			hBody.appendChild(info);

			if (hd.show_subscribe) {
				const sub = el('span', '', '▶ Suscribirse');
				sub.style.background = hd.layout === 'accent' ? '#ffffff' : '#ff0000';
				sub.style.color = hd.layout === 'accent' ? accent : '#ffffff';
				sub.style.padding = '6px 13px';
				sub.style.borderRadius = '999px';
				sub.style.fontSize = '12px';
				sub.style.fontWeight = '700';
				hBody.appendChild(sub);
			}

			headerBox.appendChild(hBody);
			previewStage.appendChild(headerBox);
		}

		// 2. BARRA DE PESTAÑAS + BÚSQUEDA EN VIVO
		const showTabs = state.sources.length > 1 || !state.settings.hide_single_tab;
		if (showTabs || ly.enable_search) {
			const bar = el('div', 'vyt-pv-toolbar');
			if (showTabs) {
				const tabsRow = el('div', 'vyt-pv-tabs');
				state.sources.forEach((g, idx) => {
					const pill = el('button', 'vyt-pv-tab', g.title || `Grupo ${idx + 1}`);
					pill.type = 'button';
					pill.style.background = idx === activePreviewGroupIdx ? accent : tabBg;
					pill.style.color = idx === activePreviewGroupIdx ? '#ffffff' : tabText;
					pill.addEventListener('click', () => {
						activePreviewGroupIdx = idx;
						renderPreview();
					});
					tabsRow.appendChild(pill);
				});
				bar.appendChild(tabsRow);
			}
			if (ly.enable_search) {
				const search = el('input', 'vyt-pv-search');
				search.type = 'search';
				search.placeholder = 'Buscar videos...';
				search.readOnly = true;
				bar.appendChild(search);
			}
			previewStage.appendChild(bar);
		}

		// 3. GRID O SLIDER EN VIVO
		const isSlider = ly.direction === 'horizontal';
		let cols = Number(ly.cols_desktop) || 3;
		if (previewDevice === 'tablet') cols = Number(ly.cols_tablet) || 2;
		if (previewDevice === 'mobile') cols = Number(ly.cols_mobile) || 1;
		if (ly.card_style === 'horizontal' && !isSlider) cols = 1;

		const videos = getPreviewVideos();
		const maxVisible = isSlider ? Math.min(8, videos.length) : Math.min(videos.length, cols * (Number(ly.rows) || 2));

		const wrap = el('div', 'vyt-pv-slider-wrap');
		const grid = el('div', 'vyt-pv-grid' + (isSlider ? ' is-slider' : ''));
		grid.style.gap = `${gutter}px`;
		if (!isSlider) {
			grid.style.gridTemplateColumns = `repeat(${cols}, minmax(0, 1fr))`;
		}

		if (isSlider && (ly.slider_arrows ?? true)) {
			const prev = el('button', 'vyt-pv-arrow prev', '‹');
			prev.type = 'button';
			prev.addEventListener('click', () => grid.scrollBy({ left: -240, behavior: 'smooth' }));
			const next = el('button', 'vyt-pv-arrow next', '›');
			next.type = 'button';
			next.addEventListener('click', () => grid.scrollBy({ left: 240, behavior: 'smooth' }));
			wrap.append(prev, next);
		}

		videos.slice(0, maxVisible).forEach((video) => {
			const card = el('div', 'vyt-pv-card');
			if (ly.card_style === 'cinema') card.classList.add('is-cinema');
			if (ly.card_style === 'horizontal' && previewDevice !== 'mobile') card.classList.add('is-horizontal');
			card.style.background = cardBg;
			card.style.color = cardText;
			card.style.borderRadius = `${radius}px`;
			if (isSlider) {
				card.style.flex = `0 0 calc((100% - ${gutter * (cols - 1)}px) / ${cols})`;
				card.style.scrollSnapAlign = 'start';
			}
			card.addEventListener('click', () => openPopupPreview(video));

			const thumb = el('div', 'vyt-pv-thumb');
			if (video.thumbnail) {
				const img = el('img');
				img.src = video.thumbnail;
				img.alt = video.title || '';
				thumb.appendChild(img);
			}
			thumb.appendChild(el('span', 'vyt-pv-play', '▶'));
			if (ly.show_duration && video.duration_label) {
				thumb.appendChild(el('span', 'vyt-pv-dur', video.duration_label));
			}

			const body = el('div', 'vyt-pv-card-body');
			const titleEl = el('div', '', video.title || '');
			applyTypo(titleEl, typo.video_title, ly.card_style === 'cinema' ? '#ffffff' : cardText);
			body.appendChild(titleEl);

			if (ly.show_views || ly.show_date) {
				const meta = el('div', 'vyt-pv-meta');
				if (ly.show_views) meta.appendChild(el('span', '', `${Number(video.views || 0).toLocaleString()} vistas`));
				if (ly.show_date && video.published_at) meta.appendChild(el('span', '', String(video.published_at).slice(0, 10)));
				body.appendChild(meta);
			}

			if (ly.show_excerpt && video.description) {
				body.appendChild(el('p', 'vyt-pv-excerpt', video.description.slice(0, 80) + '…'));
			}

			card.append(thumb, body);
			grid.appendChild(card);
		});

		wrap.appendChild(grid);
		previewStage.appendChild(wrap);

		// Indicadores de Slider (Dots + Autoplay badge) o Navegación Grid.
		if (isSlider && (ly.slider_dots ?? true)) {
			const dots = el('div', 'vyt-pv-dots');
			for (let d = 0; d < Math.min(5, maxVisible); d += 1) {
				const dot = el('span', 'vyt-pv-dot' + (d === 0 ? ' is-active' : ''));
				if (d === 0) dot.style.background = accent;
				dots.appendChild(dot);
			}
			previewStage.appendChild(dots);
		} else if (!isSlider && ly.navigation !== 'none') {
			const nav = el('div', 'vyt-pv-nav');
			if (ly.navigation === 'load_more') {
				const btn = el('span', 'vyt-pv-nav-btn', 'Cargar más videos');
				btn.style.background = accent;
				btn.style.color = '#ffffff';
				btn.style.borderColor = accent;
				nav.appendChild(btn);
			} else if (ly.navigation === 'pagination') {
				['‹', '1', '2', '3', '…', '10', '›'].forEach((n, idx) => {
					const btn = el('span', 'vyt-pv-nav-btn', n);
					if (idx === 1) {
						btn.style.background = accent;
						btn.style.color = '#ffffff';
						btn.style.borderColor = accent;
					}
					nav.appendChild(btn);
				});
			}
			previewStage.appendChild(nav);
		}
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
	syncDirectionUI();
	syncSkinChips();
	renderPreview();
})();
