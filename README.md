# VideosYT — Galerías Premium de YouTube 100% Nativas para WordPress

Plugin profesional de WordPress (PHP 8.1+, ES6+ Vanilla sin jQuery, CSS Custom Properties) que replica y supera a los widgets cloud de galerías de YouTube funcionando **100% de forma nativa en tu servidor WordPress**.

## Características Principales
- **Fuentes ilimitadas y Grupos (Pestañas):** Canales (`@handle`, `/channel/UC...`, `/c/...`, `/user/...`), playlists, videos individuales y búsquedas por palabra clave.
- **Filtro automático de YouTube Shorts:** Incluir todos, excluir Shorts o mostrar solo Shorts.
- **Sincronización automática (WP-Cron):** Cada hora, 6h, 12h, 24h o manual + botón "Sincronizar ahora".
- **Motor de Renderizado:** 3 cabeceras (*Classic*, *Accent*, *Minimal* u oculta), 3 layouts de tarjeta (*Classic*, *Cinema*, *Horizontal*), dirección vertical (cuadrícula) u horizontal (carrusel táctil), paginación, "Cargar más" y búsqueda en tiempo real.
- **Reproductor Facade Player (Core Web Vitals):** Cero iframes de YouTube en la carga inicial. Inyección del iframe bajo demanda al hacer clic.
- **Lightbox avanzado de 12 elementos:** Título, descripción, vistas, likes, ratio de aprobación, fecha, duración, canal, botón de suscribirse, enlace a YouTube, comentarios (AJAX cacheados) y botones para compartir.
- **5 Skins en 1 clic + colores granulares:** *Light*, *Dark*, *Red*, *Deep Blue* y *Minimal*.
- **Seguridad OWASP:** API Key cifrada en BD con `AES-256-CBC` + `HMAC-SHA256`, consultas `$wpdb->prepare()`, nonces, capability checks, Rate Limiter, cero `innerHTML` inseguros y modo GDPR (`youtube-nocookie.com`).
- **SEO & Integraciones:** JSON-LD `VideoObject` Schema, Shortcode `[videosyt id="1"]`, bloque nativo de Gutenberg con vista previa en vivo y compatibilidad total con Elementor, Divi y WPBakery.
- **Actualizaciones automáticas:** Integrado con `AbelDM/wp-plugins-updates`.
