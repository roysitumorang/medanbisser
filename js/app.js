/*
 * Medan Bisser front-end behaviour (plain JavaScript, no jQuery).
 * Bootstrap components (navbar collapse, dropdowns, dismissible alerts) are wired
 * by data-bs-* attributes in bootstrap.bundle.min.js; this file only adds the post editor.
 */
(() => {
	'use strict';

	const CKEDITOR_BASE = '/js/ckeditor5/';
	const CKEDITOR_VERSION = '49.2.0'; // appended to the URLs so an upgrade isn't hidden by cached files

	const loadScript = src => new Promise((resolve, reject) => {
		const script = document.createElement('script');
		script.src = src;
		script.onload = resolve;
		script.onerror = () => reject(new Error(`Failed to load ${src}`));
		document.head.append(script);
	});

	const loadStyle = href => {
		const link = document.createElement('link');
		link.rel = 'stylesheet';
		link.href = href;
		document.head.append(link);
	};

	/** Turns every <textarea data-editor="ckeditor"> into a CKEditor 5 classic editor (loaded only on those pages). */
	async function initEditors() {
		const textareas = document.querySelectorAll('textarea[data-editor="ckeditor"]');
		if (!textareas.length) {
			return;
		}
		const language = document.documentElement.lang === 'id' ? 'id' : 'en';
		loadStyle(`${CKEDITOR_BASE}ckeditor5.css?v=${CKEDITOR_VERSION}`);
		await loadScript(`${CKEDITOR_BASE}ckeditor5.umd.js?v=${CKEDITOR_VERSION}`);
		if (language !== 'en') {
			await loadScript(`${CKEDITOR_BASE}translations/${language}.umd.js?v=${CKEDITOR_VERSION}`);
		}

		const {
			ClassicEditor, Essentials, Autoformat, Paragraph, Heading, Bold, Italic, RemoveFormat,
			Link, AutoLink, List, Indent, BlockQuote, Alignment,
			Image, ImageCaption, ImageStyle, ImageToolbar, ImageTextAlternative, ImageInsertViaUrl, LinkImage,
			Table, TableToolbar, MediaEmbed, GeneralHtmlSupport, SourceEditing, PasteFromOffice,
		} = window.CKEDITOR;

		for (const textarea of textareas) {
			await ClassicEditor.create({
				attachTo: textarea,
				licenseKey: 'GPL',
				language,
				translations: window.CKEDITOR_TRANSLATIONS ? [window.CKEDITOR_TRANSLATIONS] : [],
				plugins: [
					Essentials, Autoformat, Paragraph, Heading, Bold, Italic, RemoveFormat,
					Link, AutoLink, List, Indent, BlockQuote, Alignment,
					Image, ImageCaption, ImageStyle, ImageToolbar, ImageTextAlternative, ImageInsertViaUrl, LinkImage,
					Table, TableToolbar, MediaEmbed, GeneralHtmlSupport, SourceEditing, PasteFromOffice,
				],
				toolbar: {
					items: [
						'undo', 'redo', '|', 'heading', '|', 'bold', 'italic', 'removeFormat', '|',
						'link', 'insertImageViaUrl', 'insertTable', 'mediaEmbed', 'blockQuote', '|',
						'bulletedList', 'numberedList', 'outdent', 'indent', 'alignment', '|', 'sourceEditing',
					],
					shouldNotGroupWhenFull: false,
				},
				// Existing posts use <h3>–<h6> for headings.
				heading: {
					options: [
						{ model: 'paragraph', title: 'Paragraph', class: 'ck-heading_paragraph' },
						{ model: 'heading3', view: 'h3', title: 'Heading 3', class: 'ck-heading_heading3' },
						{ model: 'heading4', view: 'h4', title: 'Heading 4', class: 'ck-heading_heading4' },
						{ model: 'heading5', view: 'h5', title: 'Heading 5', class: 'ck-heading_heading5' },
						{ model: 'heading6', view: 'h6', title: 'Heading 6', class: 'ck-heading_heading6' },
					],
				},
				// Keep the <div>s, classes and inline styles that posts written in CKEditor 4 rely on.
				htmlSupport: {
					allow: [{ name: /^(div|p|span|h[3-6]|a|img|ul|ol|li|table|thead|tbody|tr|th|td|blockquote)$/, classes: true, styles: true, attributes: { title: true, target: true } }],
				},
				image: {
					toolbar: ['imageTextAlternative', 'toggleImageCaption', '|', 'imageStyle:inline', 'imageStyle:block', 'imageStyle:side', '|', 'linkImage'],
				},
				link: {
					addTargetToExternalLinks: true,
					defaultProtocol: 'https://',
				},
				table: {
					contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells'],
				},
			});
		}
	}

	document.addEventListener('DOMContentLoaded', () => {
		initEditors().catch(error => console.error('Editor failed to start:', error));
	});
})();
