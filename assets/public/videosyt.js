/**
 * VideosYT — Motor interactivo ES6+ Vanilla (sin jQuery, cero innerHTML inseguros).
 * Gestiona Facade Player, Lightbox de 12 elementos, pestañas, búsqueda, paginación y carrusel táctil.
 */
(() => {
	'use strict';

	const cfg = window.VideosYTPublic || { ajaxUrl: '', nonce: '', i18n: {} };
	const t = (key, fallback) => (cfg.i18n && cfg.i18n[key]) ? cfg.i18n[key] : fallback;

	const el = (tag, className, text) => {
		const node = document.createElement(tag);
		if (className) node.className = className;
		if (text !== undefined && text !== null) node.textContent = String(text);
		return node;
	};

	const formatNumber = (num) => {
		try {
			return new Intl.NumberFormat().format(Number(num) || 0);
		} catch {
			return String(num || 0);
		}
	};

	const formatDate = (iso) => {
		if (!iso) return '';
		try {
			return new Date(iso).toLocaleDateString();
		} catch {
			return iso;
		}
	};

	const buildEmbedUrl = (videoId, autoplay, privacyEnhanced) => {
		const host = privacyEnhanced ? 'https://www.youtube-nocookie.com/embed/' : 'https://www.youtube.com/embed/';
		const params = new URLSearchParams({
			rel: '0',
			modestbranding: '1',
			autoplay: autoplay ? '1' : '0',
		});
		return `${host}${encodeURIComponent(videoId)}?${params.toString()}`;
	};

	const createPlaySvg = () => {
		const ns = 'http://www.w3.org/2000/svg';
		const svg = document.createElementNS(ns, 'svg');
		svg.setAttribute('viewBox', '0 0 68 48');
		svg.setAttribute('width', '56');
		svg.setAttribute('height', '40');
		const bg = document.createElementNS(ns, 'path');
		bg.setAttribute('d', 'M66.52 7.74c-.78-2.93-2.49-5.41-5.42-6.19C55.79.13 34 0 34 0S12.21.13 6.9 1.55C3.97 2.33 2.27 4.81 1.48 7.74.06 13.05 0 24 0 24s.06 10.95 1.48 16.26c.78 2.93 2.49 5.41 5.42 6.19C12.21 47.87 34 48 34 48s21.79-.13 27.1-1.55c2.93-.78 4.64-3.26 5.42-6.19C67.94 34.95 68 24 68 24s-.06-10.95-1.48-16.26z');
		bg.setAttribute('fill', '#ff0000');
		const tri = document.createElementNS(ns, 'path');
		tri.setAttribute('d', 'M45 24L27 14v20');
		tri.setAttribute('fill', '#ffffff');
		svg.append(bg, tri);
		return svg;
	};

	let ytPlatformPromise = null;
	const loadYouTubePlatform = () => {
		if (window.gapi && window.gapi.ytsubscribe) {
			return Promise.resolve(window.gapi);
		}
		if (ytPlatformPromise) return ytPlatformPromise;

		ytPlatformPromise = new Promise((resolve) => {
			const existing = document.querySelector('script[src*="apis.google.com/js/platform.js"]');
			if (existing) {
				const check = setInterval(() => {
					if (window.gapi && window.gapi.ytsubscribe) {
						clearInterval(check);
						resolve(window.gapi);
					}
				}, 150);
				setTimeout(() => { clearInterval(check); resolve(null); }, 6000);
				return;
			}
			const s = document.createElement('script');
			s.src = 'https://apis.google.com/js/platform.js';
			s.async = true;
			s.defer = true;
			s.onload = () => {
				const check = setInterval(() => {
					if (window.gapi && window.gapi.ytsubscribe) {
						clearInterval(check);
						resolve(window.gapi);
					}
				}, 120);
				setTimeout(() => { clearInterval(check); resolve(null); }, 5000);
			};
			s.onerror = () => resolve(null);
			document.head.appendChild(s);
		});
		return ytPlatformPromise;
	};

	const hydrateSubscribeWidgets = (scopeNode) => {
		const widgets = Array.from(scopeNode.querySelectorAll('.vyt-sub-widget[data-channel-id]'))
			.filter((w) => w.dataset.channelId && !w.dataset.vytSubHydrated);
		if (widgets.length === 0) return;

		loadYouTubePlatform().then((gapi) => {
			if (!gapi || !gapi.ytsubscribe) return;
			widgets.forEach((widget) => {
				widget.dataset.vytSubHydrated = '1';
				try {
					gapi.ytsubscribe.go(widget);
					// Oculta el botón de respaldo en cuanto el iframe oficial de suscripción rápida de YouTube se monta.
					const observer = new MutationObserver(() => {
						if (widget.querySelector('iframe')) {
							widget.classList.add('is-yt-ready');
							observer.disconnect();
						}
					});
					observer.observe(widget, { childList: true, subtree: true });
					if (widget.querySelector('iframe')) {
						widget.classList.add('is-yt-ready');
						observer.disconnect();
					}
				} catch {
					// Mantiene el botón de respaldo activo.
				}
			});
		});
	};

	const openInstantSubscribe = (e, url) => {
		if (!url) return;
		const cleanUrl = url.includes('sub_confirmation=1')
			? url
			: `${url}${url.includes('?') ? '&' : '?'}sub_confirmation=1`;
		const w = 640;
		const h = 640;
		const left = Math.max(0, Math.round((window.screen.width - w) / 2));
		const top = Math.max(0, Math.round((window.screen.height - h) / 2));
		const popup = window.open(
			cleanUrl,
			'vyt_youtube_subscribe',
			`width=${w},height=${h},left=${left},top=${top},noopener,noreferrer`
		);
		if (popup) {
			e.preventDefault();
		}
	};

	class VideosYTGallery {
		constructor(root) {
			this.root = root;
			const dataScript = root.querySelector('.vyt-gallery-data');
			if (!dataScript) return;

			try {
				this.data = JSON.parse(dataScript.textContent || '{}');
			} catch {
				return;
			}

			this.grid = root.querySelector('[data-vyt-grid]');
			this.navBar = root.querySelector('[data-vyt-nav]');
			this.searchInput = root.querySelector('.vyt-search-input');
			this.tabs = Array.from(root.querySelectorAll('.vyt-tab'));
			this.groups = Array.isArray(this.data.groups) ? this.data.groups : [];
			this.activeGroupId = this.groups[0] ? this.groups[0].id : null;
			this.searchQuery = '';
			this.page = 1;
			this.visibleCount = this.perPage();

			this.bindEvents();
			this.renderNavigation();
		}

		perPage() {
			const cols = Number(this.data.layout?.cols_desktop) || 3;
			const rows = Number(this.data.layout?.rows) || 3;
			return Math.max(1, cols * rows);
		}

		filteredVideos() {
			const group = this.groups.find((g) => g.id === this.activeGroupId) || this.groups[0];
			const list = (group && Array.isArray(group.videos)) ? group.videos : [];
			if (!this.searchQuery) return list;

			const q = this.searchQuery.toLowerCase();
			return list.filter((v) =>
				(v.title || '').toLowerCase().includes(q) ||
				(v.description || '').toLowerCase().includes(q) ||
				(v.channel_title || '').toLowerCase().includes(q)
			);
		}

		bindEvents() {
			this.tabs.forEach((btn) => {
				btn.addEventListener('click', () => {
					this.activeGroupId = btn.dataset.vytGroup;
					this.page = 1;
					this.visibleCount = this.perPage();
					this.tabs.forEach((b) => {
						const active = b === btn;
						b.classList.toggle('is-active', active);
						b.setAttribute('aria-selected', active ? 'true' : 'false');
					});
					this.renderGrid();
				});
			});

			if (this.searchInput) {
				let timer = null;
				this.searchInput.addEventListener('input', () => {
					clearTimeout(timer);
					timer = setTimeout(() => {
						this.searchQuery = this.searchInput.value.trim();
						this.page = 1;
						this.visibleCount = this.perPage();
						this.renderGrid();
					}, 160);
				});
			}

			// Botón oficial de suscripción rápida de YouTube (yt-uix-button-subscribe-branded) + respaldo instantáneo.
			this.root.querySelectorAll('.vyt-subscribe-btn').forEach((subLink) => {
				subLink.addEventListener('click', (e) => openInstantSubscribe(e, subLink.href));
			});
			hydrateSubscribeWidgets(this.root);

			// Delegación de clics y teclado en tarjetas (Facade Player).
			this.grid.addEventListener('click', (e) => {
				const trigger = e.target.closest('.vyt-thumb-wrap');
				if (!trigger) return;
				const card = trigger.closest('.vyt-card');
				if (!card) return;
				this.activateVideo(card.dataset.videoId, trigger);
			});

			this.grid.addEventListener('keydown', (e) => {
				if (e.key !== 'Enter' && e.key !== ' ') return;
				const trigger = e.target.closest('.vyt-thumb-wrap');
				if (!trigger) return;
				e.preventDefault();
				const card = trigger.closest('.vyt-card');
				if (card) this.activateVideo(card.dataset.videoId, trigger);
			});

			// Carrusel horizontal con flechas y arrastre táctil/mouse.
			if (this.data.layout?.direction === 'horizontal') {
				this.initCarousel();
			}
		}

		initCarousel() {
			const layout = this.data.layout || {};
			const prev = this.root.querySelector('.vyt-carousel-prev');
			const next = this.root.querySelector('.vyt-carousel-next');
			const dotsWrap = this.root.querySelector('[data-vyt-dots]');
			const loop = Boolean(layout.slider_loop ?? true);
			const step = () => Math.max(260, this.grid.clientWidth * 0.85);

			const slideNext = () => {
				const maxScroll = this.grid.scrollWidth - this.grid.clientWidth;
				if (loop && this.grid.scrollLeft >= maxScroll - 8) {
					this.grid.scrollTo({ left: 0, behavior: 'smooth' });
				} else {
					this.grid.scrollBy({ left: step(), behavior: 'smooth' });
				}
			};

			const slidePrev = () => {
				const maxScroll = this.grid.scrollWidth - this.grid.clientWidth;
				if (loop && this.grid.scrollLeft <= 8) {
					this.grid.scrollTo({ left: maxScroll, behavior: 'smooth' });
				} else {
					this.grid.scrollBy({ left: -step(), behavior: 'smooth' });
				}
			};

			if (prev) prev.addEventListener('click', slidePrev);
			if (next) next.addEventListener('click', slideNext);

			// Puntos indicadores del slider sincronizados con el desplazamiento.
			const syncDots = () => {
				if (!dotsWrap) return;
				const pages = Math.max(1, Math.ceil(this.grid.scrollWidth / Math.max(1, this.grid.clientWidth)));
				if (dotsWrap.childNodes.length !== pages) {
					dotsWrap.replaceChildren();
					for (let i = 0; i < pages; i += 1) {
						const dot = el('button', 'vyt-slider-dot' + (i === 0 ? ' is-active' : ''));
						dot.type = 'button';
						dot.setAttribute('aria-label', `${i + 1}`);
						dot.addEventListener('click', () => {
							this.grid.scrollTo({ left: i * this.grid.clientWidth, behavior: 'smooth' });
						});
						dotsWrap.appendChild(dot);
					}
				}
				const activeIdx = Math.min(pages - 1, Math.round(this.grid.scrollLeft / Math.max(1, this.grid.clientWidth)));
				dotsWrap.querySelectorAll('.vyt-slider-dot').forEach((d, i) => d.classList.toggle('is-active', i === activeIdx));
			};

			this.grid.addEventListener('scroll', () => window.requestAnimationFrame(syncDots), { passive: true });
			window.addEventListener('resize', syncDots);
			setTimeout(syncDots, 120);

			// Autoplay del slider (se pausa al pasar el cursor).
			if (layout.slider_autoplay) {
				const intervalMs = Math.max(2000, (Number(layout.slider_speed) || 5) * 1000);
				let timer = setInterval(slideNext, intervalMs);
				this.root.addEventListener('mouseenter', () => clearInterval(timer));
				this.root.addEventListener('mouseleave', () => {
					clearInterval(timer);
					timer = setInterval(slideNext, intervalMs);
				});
			}

			let isDown = false;
			let startX = 0;
			let scrollLeft = 0;

			this.grid.addEventListener('pointerdown', (e) => {
				if (e.target.closest('button, a')) return;
				isDown = true;
				startX = e.pageX - this.grid.offsetLeft;
				scrollLeft = this.grid.scrollLeft;
			});

			this.grid.addEventListener('pointerup', () => { isDown = false; });
			this.grid.addEventListener('pointerleave', () => { isDown = false; });
			this.grid.addEventListener('pointermove', (e) => {
				if (!isDown) return;
				const x = e.pageX - this.grid.offsetLeft;
				this.grid.scrollLeft = scrollLeft - (x - startX) * 1.2;
			});
		}

		renderGrid() {
			const videos = this.filteredVideos();
			const isHorizontal = this.data.layout?.direction === 'horizontal';
			const navMode = this.data.layout?.navigation || 'load_more';

			let slice = videos;
			if (!isHorizontal) {
				if (navMode === 'pagination') {
					const start = (this.page - 1) * this.perPage();
					slice = videos.slice(start, start + this.perPage());
				} else if (navMode === 'load_more') {
					slice = videos.slice(0, this.visibleCount);
				}
			}

			this.grid.replaceChildren();

			if (slice.length === 0) {
				this.grid.appendChild(el('div', 'vyt-empty-msg', t('noResults', 'No se encontraron videos.')));
				this.renderNavigation();
				return;
			}

			const fragment = document.createDocumentFragment();
			slice.forEach((video) => fragment.appendChild(this.buildCard(video)));
			this.grid.appendChild(fragment);
			this.renderNavigation();
		}

		buildCard(video) {
			const layout = this.data.layout || {};
			const card = el('article', 'vyt-card');
			card.dataset.videoId = video.id;

			const thumbWrap = el('div', 'vyt-thumb-wrap');
			thumbWrap.setAttribute('role', 'button');
			thumbWrap.setAttribute('tabindex', '0');
			thumbWrap.setAttribute('aria-label', video.title || '');

			const img = el('img', 'vyt-thumb');
			img.src = video.thumbnail || '';
			img.alt = video.title || '';
			img.loading = 'lazy';
			img.decoding = 'async';

			const playBtn = el('span', 'vyt-play-btn');
			playBtn.setAttribute('aria-hidden', 'true');
			playBtn.appendChild(createPlaySvg());

			thumbWrap.append(img, playBtn);

			if (layout.show_duration && video.duration_label) {
				thumbWrap.appendChild(el('span', 'vyt-duration', video.duration_label));
			}

			const body = el('div', 'vyt-card-body');
			body.appendChild(el('h4', 'vyt-card-title', video.title || ''));

			if (layout.show_views || layout.show_date) {
				const meta = el('div', 'vyt-card-meta');
				if (layout.show_views) {
					meta.appendChild(el('span', '', `${formatNumber(video.views)} ${t('views', 'vistas')}`));
				}
				if (layout.show_date && video.published_at) {
					meta.appendChild(el('span', '', formatDate(video.published_at)));
				}
				body.appendChild(meta);
			}

			if (layout.show_excerpt && video.description) {
				const words = video.description.split(/\s+/).slice(0, 18).join(' ');
				body.appendChild(el('p', 'vyt-card-excerpt', words + (video.description.length > words.length ? '…' : '')));
			}

			card.append(thumbWrap, body);
			return card;
		}

		renderNavigation() {
			if (!this.navBar) return;
			this.navBar.replaceChildren();

			if (this.data.layout?.direction === 'horizontal') return;

			const videos = this.filteredVideos();
			const navMode = this.data.layout?.navigation || 'load_more';

			if (navMode === 'load_more' && this.visibleCount < videos.length) {
				const btn = el('button', 'vyt-btn-primary', t('loadMore', 'Cargar más videos'));
				btn.type = 'button';
				btn.addEventListener('click', () => {
					this.visibleCount += this.perPage();
					this.renderGrid();
				});
				this.navBar.appendChild(btn);
			} else if (navMode === 'pagination' && videos.length > this.perPage()) {
				const totalPages = Math.ceil(videos.length / this.perPage());
				const maxVisible = 10;

				const goToPage = (targetPage) => {
					this.page = Math.max(1, Math.min(totalPages, targetPage));
					this.renderGrid();
					this.root.scrollIntoView({ behavior: 'smooth', block: 'start' });
				};

				const createPageBtn = (p) => {
					const btn = el('button', 'vyt-page-btn' + (p === this.page ? ' is-active' : ''), String(p));
					btn.type = 'button';
					btn.addEventListener('click', () => goToPage(p));
					return btn;
				};

				if (totalPages > maxVisible) {
					const prevBtn = el('button', 'vyt-page-btn vyt-page-arrow', '‹');
					prevBtn.type = 'button';
					prevBtn.disabled = this.page <= 1;
					prevBtn.setAttribute('aria-label', t('prev', 'Anterior'));
					prevBtn.addEventListener('click', () => goToPage(this.page - 1));
					this.navBar.appendChild(prevBtn);

					const windowStart = Math.floor((this.page - 1) / maxVisible) * maxVisible + 1;
					const windowEnd = Math.min(totalPages, windowStart + maxVisible - 1);

					if (windowStart > 1) {
						this.navBar.appendChild(createPageBtn(1));
						this.navBar.appendChild(el('span', 'vyt-page-ellipsis', '…'));
					}

					for (let p = windowStart; p <= windowEnd; p += 1) {
						this.navBar.appendChild(createPageBtn(p));
					}

					if (windowEnd < totalPages) {
						this.navBar.appendChild(el('span', 'vyt-page-ellipsis', '…'));
						this.navBar.appendChild(createPageBtn(totalPages));
					}

					const nextBtn = el('button', 'vyt-page-btn vyt-page-arrow', '›');
					nextBtn.type = 'button';
					nextBtn.disabled = this.page >= totalPages;
					nextBtn.setAttribute('aria-label', t('next', 'Siguiente'));
					nextBtn.addEventListener('click', () => goToPage(this.page + 1));
					this.navBar.appendChild(nextBtn);
				} else {
					for (let p = 1; p <= totalPages; p += 1) {
						this.navBar.appendChild(createPageBtn(p));
					}
				}
			}
		}

		findVideoById(videoId) {
			for (const grp of this.groups) {
				const found = (grp.videos || []).find((v) => v.id === videoId);
				if (found) return found;
			}
			return null;
		}

		activateVideo(videoId, thumbWrap) {
			const video = this.findVideoById(videoId);
			if (!video) return;

			const player = this.data.player || {};
			const mode = player.mode || 'popup';

			if (mode === 'youtube') {
				window.open(video.youtube_url, '_blank', 'noopener,noreferrer');
				return;
			}

			if (mode === 'inline') {
				const iframe = el('iframe', 'vyt-inline-iframe');
				iframe.src = buildEmbedUrl(video.id, true, Boolean(player.privacyEnhanced));
				iframe.title = video.title || 'YouTube video';
				iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
				iframe.allowFullscreen = true;
				thumbWrap.replaceChildren(iframe);
				return;
			}

			this.openLightbox(video);
		}

		openLightbox(video) {
			const player = this.data.player || {};
			const els = player.popupElements || {};
			const channelMeta = this.data.channelMeta || {};

			const backdrop = el('div', 'vyt-modal-backdrop');
			backdrop.setAttribute('role', 'dialog');
			backdrop.setAttribute('aria-modal', 'true');

			// Hereda colores y tipografía del popup definidos en la galería.
			const styles = getComputedStyle(this.root);
			const modal = el('div', 'vyt-modal');
			[
				'--vyt-popup-bg',
				'--vyt-popup-text',
				'--vyt-popup-title-font',
				'--vyt-popup-title-color',
				'--vyt-popup-title-size',
				'--vyt-popup-title-weight',
			].forEach((prop) => {
				const val = styles.getPropertyValue(prop);
				if (val) modal.style.setProperty(prop, val);
			});

			const closeBtn = el('button', 'vyt-modal-close', '×');
			closeBtn.type = 'button';
			closeBtn.setAttribute('aria-label', t('close', 'Cerrar'));

			const closeModal = () => {
				backdrop.remove();
				document.removeEventListener('keydown', onEsc);
			};
			const onEsc = (e) => { if (e.key === 'Escape') closeModal(); };
			closeBtn.addEventListener('click', closeModal);
			backdrop.addEventListener('click', (e) => { if (e.target === backdrop) closeModal(); });
			document.addEventListener('keydown', onEsc);

			// Reproductor iframe inyectado bajo demanda.
			const playerBox = el('div', 'vyt-modal-player');
			const iframe = el('iframe');
			iframe.src = buildEmbedUrl(video.id, Boolean(player.autoplay), Boolean(player.privacyEnhanced));
			iframe.title = video.title || 'YouTube video';
			iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
			iframe.allowFullscreen = true;
			playerBox.appendChild(iframe);

			const content = el('div', 'vyt-modal-content');

			// 1. Título
			if (els.title) {
				content.appendChild(el('h3', 'vyt-modal-title', video.title || ''));
			}

			// 3, 4, 5, 6, 7: Estadísticas (Vistas, Likes, Ratio aprobación, Fecha, Duración)
			const statsRow = el('div', 'vyt-modal-stats');
			if (els.views) statsRow.appendChild(el('span', '', `👁 ${formatNumber(video.views)} ${t('views', 'vistas')}`));
			if (els.likes) statsRow.appendChild(el('span', '', `👍 ${formatNumber(video.likes)} ${t('likes', 'Me gusta')}`));
			if (els.dislikes_ratio) {
				const ratioWrap = el('span', 'vyt-ratio-bar');
				const track = el('span', 'vyt-ratio-track');
				const fill = el('span', 'vyt-ratio-fill');
				fill.style.width = `${Math.min(100, Math.max(0, Number(video.approval_ratio) || 95))}%`;
				track.appendChild(fill);
				ratioWrap.append(track, el('span', '', `${video.approval_ratio || 95}% ${t('approval', 'aprobación')}`));
				statsRow.appendChild(ratioWrap);
			}
			if (els.published_at && video.published_at) statsRow.appendChild(el('span', '', `📅 ${formatDate(video.published_at)}`));
			if (els.duration && video.duration_label) statsRow.appendChild(el('span', '', `⏱ ${video.duration_label}`));
			if (statsRow.childNodes.length > 0) content.appendChild(statsRow);

			// 8, 9, 10: Canal, Botón Suscribirse, Enlace YouTube
			if (els.channel || els.subscribe || els.youtube_link) {
				const chRow = el('div', 'vyt-modal-channel-row');
				if (els.channel) {
					const chInfo = el('div', 'vyt-modal-channel-info');
					if (channelMeta.avatar) {
						const av = el('img', 'vyt-modal-channel-avatar');
						av.src = channelMeta.avatar;
						av.alt = video.channel_title || '';
						chInfo.appendChild(av);
					}
					chInfo.appendChild(el('span', '', video.channel_title || channelMeta.title || 'YouTube'));
					chRow.appendChild(chInfo);
				}

				const actions = el('div', 'vyt-modal-actions');
				if (els.subscribe && (video.channel_id || channelMeta.url)) {
					const channelId = video.channel_id || channelMeta.channel_id || '';
					const baseChUrl = channelId
						? `https://www.youtube.com/channel/${encodeURIComponent(channelId)}`
						: channelMeta.url;
					const subHref = `${baseChUrl}${baseChUrl.includes('?') ? '&' : '?'}sub_confirmation=1`;

					const subWidget = el('div', 'vyt-sub-widget');
					if (channelId) {
						subWidget.dataset.channelId = channelId;
						const ytDiv = el('div', 'g-ytsubscribe');
						ytDiv.dataset.channelid = channelId;
						ytDiv.dataset.layout = 'default';
						ytDiv.dataset.count = 'default';
						subWidget.appendChild(ytDiv);
					}

					const subA = el('a', 'vyt-subscribe-btn yt-uix-button-subscribe-branded', t('subscribe', 'Suscribirse'));
					subA.href = subHref;
					subA.target = '_blank';
					subA.rel = 'noopener noreferrer';
					subA.addEventListener('click', (e) => openInstantSubscribe(e, subA.href));
					subWidget.appendChild(subA);
					actions.appendChild(subWidget);
				}
				if (els.youtube_link) {
					const ytA = el('a', 'vyt-yt-link', t('watchOnYoutube', 'Ver en YouTube'));
					ytA.href = video.youtube_url;
					ytA.target = '_blank';
					ytA.rel = 'noopener noreferrer';
					actions.appendChild(ytA);
				}
				chRow.appendChild(actions);
				content.appendChild(chRow);
			}

			// 2. Descripción
			if (els.description && video.description) {
				content.appendChild(el('p', 'vyt-modal-desc', video.description));
			}

			// 12. Botones de compartir
			if (els.share) {
				const shareRow = el('div', 'vyt-share-row');
				shareRow.appendChild(el('strong', '', `${t('share', 'Compartir')}:`));
				const encodedUrl = encodeURIComponent(video.youtube_url);
				const encodedTitle = encodeURIComponent(video.title || '');

				const copyBtn = el('button', 'vyt-share-btn', t('copyLink', 'Copiar enlace'));
				copyBtn.type = 'button';
				copyBtn.addEventListener('click', () => {
					if (navigator.clipboard) {
						navigator.clipboard.writeText(video.youtube_url).then(() => {
							copyBtn.textContent = t('copied', '¡Copiado!');
						});
					}
				});
				shareRow.appendChild(copyBtn);

				const networks = [
					{ name: 'X / Twitter', url: `https://twitter.com/intent/tweet?url=${encodedUrl}&text=${encodedTitle}` },
					{ name: 'Facebook', url: `https://www.facebook.com/sharer/sharer.php?u=${encodedUrl}` },
					{ name: 'WhatsApp', url: `https://api.whatsapp.com/send?text=${encodedTitle}%20${encodedUrl}` },
					{ name: 'LinkedIn', url: `https://www.linkedin.com/sharing/share-offsite/?url=${encodedUrl}` },
				];
				networks.forEach((net) => {
					const a = el('a', 'vyt-share-btn', net.name);
					a.href = net.url;
					a.target = '_blank';
					a.rel = 'noopener noreferrer';
					shareRow.appendChild(a);
				});
				content.appendChild(shareRow);
			}

			// 11. Comentarios de YouTube (carga bajo demanda vía AJAX con Rate Limiter)
			if (els.comments && cfg.ajaxUrl) {
				const commentsWrap = el('div', 'vyt-comments-section');
				commentsWrap.appendChild(el('h4', '', t('comments', 'Comentarios')));
				const listBox = el('div', 'vyt-comments-list', t('loadingComments', 'Cargando comentarios...'));
				commentsWrap.appendChild(listBox);
				content.appendChild(commentsWrap);
				this.loadComments(video.id, listBox);
			}

			const shell = el('div', 'vyt-modal-shell');
			modal.append(playerBox, content);
			shell.append(closeBtn, modal);
			backdrop.appendChild(shell);
			document.body.appendChild(backdrop);
			hydrateSubscribeWidgets(modal);
		}

		async loadComments(videoId, container) {
			try {
				const form = new FormData();
				form.append('action', 'videosyt_get_comments');
				form.append('nonce', cfg.nonce || '');
				form.append('video_id', videoId);

				const res = await fetch(cfg.ajaxUrl, { method: 'POST', body: form });
				const json = await res.json();
				container.replaceChildren();

				const comments = (json.success && Array.isArray(json.data?.comments)) ? json.data.comments : [];
				if (comments.length === 0) {
					container.appendChild(el('p', '', t('noComments', 'No hay comentarios disponibles.')));
					return;
				}

				const frag = document.createDocumentFragment();
				comments.forEach((c) => {
					const item = el('div', 'vyt-comment-item');
					if (c.avatar) {
						const img = el('img', 'vyt-comment-avatar');
						img.src = c.avatar;
						img.alt = c.author || '';
						img.loading = 'lazy';
						item.appendChild(img);
					}
					const body = el('div');
					body.appendChild(el('div', 'vyt-comment-author', c.author || 'Usuario'));
					body.appendChild(el('p', 'vyt-comment-text', c.text || ''));
					item.appendChild(body);
					frag.appendChild(item);
				});
				container.appendChild(frag);
			} catch {
				container.textContent = t('noComments', 'No hay comentarios disponibles.');
			}
		}
	}

	const boot = () => {
		document.querySelectorAll('.vyt-gallery[data-vyt-gallery]').forEach((node) => {
			if (!node.dataset.vytInit) {
				node.dataset.vytInit = '1';
				new VideosYTGallery(node);
			}
		});
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
