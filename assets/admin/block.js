/**
 * Bloque nativo de Gutenberg `videosyt/gallery` con vista previa en vivo (ServerSideRender).
 */
(() => {
	'use strict';

	if (!window.wp || !window.wp.blocks || !window.wp.element) return;

	const { registerBlockType } = window.wp.blocks;
	const { createElement: h, Fragment } = window.wp.element;
	const { InspectorControls, useBlockProps } = window.wp.blockEditor;
	const { PanelBody, SelectControl, Placeholder, Button } = window.wp.components;
	const ServerSideRender = window.wp.serverSideRender;

	const data = window.VideosYTBlockData || { galleries: [], builderUrl: '', i18n: {} };

	registerBlockType('videosyt/gallery', {
		title: data.i18n.title || 'VideosYT — Galería YouTube',
		description: data.i18n.description || 'Galería nativa de YouTube con Facade Player.',
		icon: 'video-alt3',
		category: 'embed',
		attributes: {
			galleryId: {
				type: 'number',
				default: 0,
			},
		},
		edit: (props) => {
			const { attributes, setAttributes } = props;
			const blockProps = useBlockProps();

			return h(
				Fragment,
				null,
				h(
					InspectorControls,
					null,
					h(
						PanelBody,
						{ title: data.i18n.title || 'VideosYT', initialOpen: true },
						h(SelectControl, {
							label: data.i18n.selectLabel || 'Galería a mostrar',
							value: String(attributes.galleryId || 0),
							options: (data.galleries || []).map((g) => ({
								value: String(g.value),
								label: g.label,
							})),
							onChange: (val) => setAttributes({ galleryId: parseInt(val, 10) || 0 }),
						}),
						data.builderUrl
							? h(
									Button,
									{ variant: 'secondary', href: data.builderUrl, target: '_blank' },
									data.i18n.manageLink || 'Administrar galerías'
							  )
							: null
					)
				),
				h(
					'div',
					blockProps,
					attributes.galleryId > 0
						? h(ServerSideRender, {
								block: 'videosyt/gallery',
								attributes: { galleryId: attributes.galleryId },
						  })
						: h(
								Placeholder,
								{
									icon: 'video-alt3',
									label: data.i18n.title || 'VideosYT — Galería YouTube',
									instructions: data.i18n.emptyHint || 'Selecciona una galería VideosYT en el panel lateral.',
								},
								h(SelectControl, {
									value: String(attributes.galleryId || 0),
									options: (data.galleries || []).map((g) => ({
										value: String(g.value),
										label: g.label,
									})),
									onChange: (val) => setAttributes({ galleryId: parseInt(val, 10) || 0 }),
								})
						  )
				)
			);
		},
		save: () => null,
	});
})();
