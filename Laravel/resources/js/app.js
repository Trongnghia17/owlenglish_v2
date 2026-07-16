import './bootstrap';

// Official CKEditor 5 package build for rich text editing in admin forms.
import {
	Alignment,
	Autoformat,
	AutoImage,
	AutoLink,
	Autosave,
	BalloonToolbar,
	BlockQuote,
	Bold,
	Bookmark,
	ClassicEditor,
	Code,
	CodeBlock,
	Emoji,
	Essentials,
	FindAndReplace,
	FontBackgroundColor,
	FontColor,
	FontFamily,
	FontSize,
	Fullscreen,
	GeneralHtmlSupport,
	Heading,
	Highlight,
	HorizontalLine,
	HtmlEmbed,
	ImageBlock,
	ImageCaption,
	ImageInline,
	ImageInsert,
	ImageInsertViaUrl,
	ImageResize,
	ImageStyle,
	ImageTextAlternative,
	ImageToolbar,
	ImageUpload,
	Indent,
	IndentBlock,
	Italic,
	Link,
	LinkImage,
	List,
	ListProperties,
	MediaEmbed,
	Mention,
	PageBreak,
	Paragraph,
	PasteFromOffice,
	PictureEditing,
	RemoveFormat,
	SelectAll,
	ShowBlocks,
	SourceEditing,
	SpecialCharacters,
	SpecialCharactersArrows,
	SpecialCharactersCurrency,
	SpecialCharactersEssentials,
	SpecialCharactersLatin,
	SpecialCharactersMathematical,
	SpecialCharactersText,
	Strikethrough,
	Style,
	Subscript,
	Superscript,
	Table,
	TableCaption,
	TableCellProperties,
	TableColumnResize,
	TableProperties,
	TableToolbar,
	TextPartLanguage,
	TextTransformation,
	TodoList,
	Underline,
	WordCount
} from 'ckeditor5';
import 'ckeditor5/ckeditor5.css';

const adminEditorToolbarItems = [
	'undo',
	'redo',
	'|',
	'heading',
	'fontSize',
	'fontFamily',
	'|',
	'bold',
	'italic',
	'underline',
	'strikethrough',
	'|',
	'fontColor',
	'fontBackgroundColor',
	'highlight',
	'|',
	'link',
	'insertImage',
	'insertTable',
	'|',
	'alignment',
	'bulletedList',
	'numberedList',
	'todoList',
	'outdent',
	'indent',
	'|',
	'removeFormat',
	'sourceEditing',
	'showBlocks',
	'fullscreen'
];

const adminEditorBalloonToolbarItems = [
	'bold',
	'italic',
	'underline',
	'|',
	'fontColor',
	'fontBackgroundColor',
	'highlight',
	'|',
	'link',
	'bulletedList',
	'numberedList'
];

const hiddenAdminEditorToolbarLabels = [];

const adminEditorFontFamilyOptions = [
	'default',
	'Arial, Helvetica, sans-serif',
	'Calibri, Arial, sans-serif',
	'Cambria, Georgia, serif',
	'Georgia, serif',
	'Times New Roman, Times, serif',
	'Tahoma, Geneva, sans-serif',
	'Trebuchet MS, Helvetica, sans-serif',
	'Verdana, Geneva, sans-serif',
	'Courier New, Courier, monospace'
];

const adminEditorFontSizeOptions = [
	9,
	10,
	11,
	12,
	'default',
	14,
	16,
	18,
	20,
	22,
	24,
	28,
	32,
	36,
	48
];

const adminEditorColorPalette = [
	{ color: '#000000', label: 'Black' },
	{ color: '#4f4f4f', label: 'Dark gray' },
	{ color: '#828282', label: 'Gray' },
	{ color: '#e0e0e0', label: 'Light gray' },
	{ color: '#ffffff', label: 'White', hasBorder: true },
	{ color: '#eb5757', label: 'Red' },
	{ color: '#f2994a', label: 'Orange' },
	{ color: '#f2c94c', label: 'Yellow' },
	{ color: '#27ae60', label: 'Green' },
	{ color: '#2f80ed', label: 'Blue' },
	{ color: '#9b51e0', label: 'Purple' },
	{ color: '#045cce', label: 'Primary blue' }
];

class AdminUploadAdapter {
	constructor(loader) {
		this.loader = loader;
		this.controller = new AbortController();
	}

	async upload() {
		const file = await this.loader.file;
		const formData = new FormData();
		formData.append('upload', file);

		const response = await fetch(getAdminEditorUploadUrl(), {
			method: 'POST',
			body: formData,
			headers: getAdminEditorUploadHeaders(),
			credentials: 'same-origin',
			signal: this.controller.signal
		});
		const payload = await response.json().catch(() => ({}));
		const imageUrl = payload.default || payload.url || payload.urls?.default;

		if (!response.ok || payload.success === false || !imageUrl) {
			throw new Error(getAdminEditorUploadErrorMessage(response, payload));
		}

		return {
			default: imageUrl
		};
	}

	abort() {
		this.controller.abort();
	}
}

function AdminUploadAdapterPlugin(editor) {
	editor.plugins.get('FileRepository').createUploadAdapter = loader => new AdminUploadAdapter(loader);
}

const adminEditorPlugins = [
	Alignment,
	Autoformat,
	AutoImage,
	AutoLink,
	Autosave,
	BalloonToolbar,
	BlockQuote,
	Bold,
	Bookmark,
	Code,
	CodeBlock,
	Emoji,
	Essentials,
	FindAndReplace,
	FontBackgroundColor,
	FontColor,
	FontFamily,
	FontSize,
	Fullscreen,
	GeneralHtmlSupport,
	Heading,
	Highlight,
	HorizontalLine,
	HtmlEmbed,
	ImageBlock,
	ImageCaption,
	ImageInline,
	ImageInsert,
	ImageInsertViaUrl,
	ImageResize,
	ImageStyle,
	ImageTextAlternative,
	ImageToolbar,
	ImageUpload,
	Indent,
	IndentBlock,
	Italic,
	Link,
	LinkImage,
	List,
	ListProperties,
	MediaEmbed,
	Mention,
	PageBreak,
	Paragraph,
	PasteFromOffice,
	PictureEditing,
	RemoveFormat,
	SelectAll,
	ShowBlocks,
	SourceEditing,
	SpecialCharacters,
	SpecialCharactersArrows,
	SpecialCharactersCurrency,
	SpecialCharactersEssentials,
	SpecialCharactersLatin,
	SpecialCharactersMathematical,
	SpecialCharactersText,
	Strikethrough,
	Style,
	Subscript,
	Superscript,
	Table,
	TableCaption,
	TableCellProperties,
	TableColumnResize,
	TableProperties,
	TableToolbar,
	TextPartLanguage,
	TextTransformation,
	TodoList,
	Underline,
	WordCount
];

const adminEditorSharedConfig = {
	heading: {
		options: [
			{ model: 'paragraph', title: 'Paragraph', class: 'ck-heading_paragraph' },
			{ model: 'heading1', view: 'h1', title: 'Heading 1', class: 'ck-heading_heading1' },
			{ model: 'heading2', view: 'h2', title: 'Heading 2', class: 'ck-heading_heading2' },
			{ model: 'heading3', view: 'h3', title: 'Heading 3', class: 'ck-heading_heading3' },
			{ model: 'heading4', view: 'h4', title: 'Heading 4', class: 'ck-heading_heading4' },
			{ model: 'heading5', view: 'h5', title: 'Heading 5', class: 'ck-heading_heading5' },
			{ model: 'heading6', view: 'h6', title: 'Heading 6', class: 'ck-heading_heading6' }
		]
	},
	fontFamily: {
		options: adminEditorFontFamilyOptions,
		supportAllValues: true
	},
	fontSize: {
		options: adminEditorFontSizeOptions,
		supportAllValues: true
	},
	fontColor: {
		columns: 6,
		colors: adminEditorColorPalette
	},
	fontBackgroundColor: {
		columns: 6,
		colors: adminEditorColorPalette
	},
	link: {
		addTargetToExternalLinks: true,
		defaultProtocol: 'https://',
		decorators: {
			toggleDownloadable: {
				mode: 'manual',
				label: 'Downloadable',
				attributes: {
					download: 'file'
				}
			}
		}
	},
	list: {
		properties: {
			styles: true,
			startIndex: true,
			reversed: true
		}
	},
	htmlSupport: {
		allow: [
			{
				name: /^.*$/,
				styles: true,
				attributes: true,
				classes: true
			}
		],
		disallow: [
			{
				name: /^(script|style|iframe|object|embed)$/
			},
			{
				attributes: /^on.*$/
			}
		]
	},
	style: {
		definitions: [
			{ name: 'Lead paragraph', element: 'p', classes: ['lead'] },
			{ name: 'Info callout', element: 'p', classes: ['editor-callout'] },
			{ name: 'Answer note', element: 'p', classes: ['answer-note'] },
			{ name: 'Muted text', element: 'span', classes: ['text-muted'] },
			{ name: 'Small text', element: 'span', classes: ['small'] }
		]
	},
	image: {
		toolbar: [
			'toggleImageCaption',
			'imageTextAlternative',
			'|',
			'imageStyle:inline',
			'imageStyle:wrapText',
			'imageStyle:breakText',
			'imageStyle:alignBlockLeft',
			'imageStyle:alignCenter',
			'imageStyle:alignBlockRight',
			'|',
			'resizeImage'
		],
		resizeOptions: [
			{ name: 'resizeImage:original', value: null, label: 'Original' },
			{ name: 'resizeImage:25', value: '25', label: '25%' },
			{ name: 'resizeImage:50', value: '50', label: '50%' },
			{ name: 'resizeImage:75', value: '75', label: '75%' }
		]
	},
	table: {
		contentToolbar: [
			'tableColumn',
			'tableRow',
			'mergeTableCells',
			'tableProperties',
			'tableCellProperties'
		],
		tableProperties: {
			borderColors: adminEditorColorPalette,
			backgroundColors: adminEditorColorPalette
		},
		tableCellProperties: {
			borderColors: adminEditorColorPalette,
			backgroundColors: adminEditorColorPalette
		}
	},
	mediaEmbed: {
		previewsInData: true
	},
	menuBar: {
		isVisible: true
	},
	balloonToolbar: adminEditorBalloonToolbarItems,
	language: {
		textPartLanguage: [
			{ title: 'English', languageCode: 'en' },
			{ title: 'Vietnamese', languageCode: 'vi' },
			{ title: 'Japanese', languageCode: 'ja' },
			{ title: 'Korean', languageCode: 'ko' },
			{ title: 'Chinese', languageCode: 'zh' }
		]
	},
	placeholder: 'Type or paste your content here!',
	root: {
		placeholder: 'Type or paste your content here!'
	},
	toolbar: {
		shouldNotGroupWhenFull: true
	}
};

function getAdminEditorCsrfToken() {
	return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function getAdminEditorUploadUrl() {
	return window.adminEditorUploadUrl || document.querySelector('meta[name="ckeditor-upload-url"]')?.getAttribute('content') || '/admin/upload-image';
}

function getAdminEditorUploadHeaders() {
	const headers = {
		Accept: 'application/json',
		'X-Requested-With': 'XMLHttpRequest'
	};
	const csrfToken = getAdminEditorCsrfToken();

	if (csrfToken) {
		headers['X-CSRF-TOKEN'] = csrfToken;
	}

	return headers;
}

function getAdminEditorUploadErrorMessage(response, payload = {}) {
	if (payload.message) return payload.message;
	if (payload.error?.message) return payload.error.message;

	if (response.status === 419) {
		return 'Upload failed because the session expired. Please reload the page and try again.';
	}

	if (response.status === 413) {
		return 'Image upload failed because the file is too large.';
	}

	if (response.status === 422) {
		return 'Image upload failed because the file type or size is not valid.';
	}

	return `Image upload failed (${response.status}).`;
}

function getAdminEditorLicenseKey() {
	if (typeof window !== 'undefined' && window.adminCkeditorLicenseKey) {
		return window.adminCkeditorLicenseKey;
	}

	return document.querySelector('meta[name="ckeditor-license-key"]')?.getAttribute('content') || 'GPL';
}

function hideAdminEditorToolbarItems(root = document) {
	if (typeof root.querySelectorAll !== 'function') return;

	root.querySelectorAll('.ck-toolbar [aria-label], .ck-toolbar [title]').forEach((element) => {
		const label = element.getAttribute('aria-label') || element.getAttribute('title') || '';

		if (!hiddenAdminEditorToolbarLabels.includes(label.trim())) return;

		const toolbarItem = element.closest('.ck-dropdown, .ck-button, .ck-toolbar__separator');
		if (toolbarItem) {
			toolbarItem.style.setProperty('display', 'none', 'important');
		}
	});
}

function attachAdminEditorWordCount(editor) {
	if (!editor?.plugins?.has?.('WordCount')) return;

	const editorElement = editor.ui?.view?.element;
	if (!editorElement || editorElement.nextElementSibling?.classList?.contains('admin-editor-word-count')) return;

	const wordCount = editor.plugins.get('WordCount');
	if (!wordCount?.wordCountContainer) return;

	const wordCountWrapper = document.createElement('div');
	wordCountWrapper.className = 'admin-editor-word-count';
	wordCountWrapper.appendChild(wordCount.wordCountContainer);
	editorElement.insertAdjacentElement('afterend', wordCountWrapper);
}

function adminEditorConfig(extra = {}) {
	const removePlugins = new Set([
		'Title',
		...(extra.removePlugins || [])
	]);

	return {
		...adminEditorSharedConfig,
		...extra,
		licenseKey: getAdminEditorLicenseKey(),
		plugins: adminEditorPlugins,
		extraPlugins: [
			AdminUploadAdapterPlugin,
			...(extra.extraPlugins || [])
		],
		removePlugins: Array.from(removePlugins),
		simpleUpload: {
			uploadUrl: getAdminEditorUploadUrl(),
			headers: getAdminEditorUploadHeaders(),
			...(extra.simpleUpload || {})
		},
		toolbar: {
			items: adminEditorToolbarItems,
			shouldNotGroupWhenFull: true,
			...(adminEditorSharedConfig.toolbar || {}),
			...(extra.toolbar || {})
		},
		title: {
			placeholder: '',
			...(extra.title || {})
		}
	};
}

function adminEditorFallbackConfig(extra = {}) {
	const removePlugins = new Set([
		'MediaEmbed',
		'MediaEmbedToolbar',
		...(extra.removePlugins || [])
	]);

	return {
		...adminEditorSharedConfig,
		...extra,
		licenseKey: getAdminEditorLicenseKey(),
		plugins: adminEditorPlugins,
		extraPlugins: [
			AdminUploadAdapterPlugin,
			...(extra.extraPlugins || [])
		],
		removePlugins: Array.from(removePlugins),
		simpleUpload: {
			uploadUrl: getAdminEditorUploadUrl(),
			headers: getAdminEditorUploadHeaders(),
			...(extra.simpleUpload || {})
		},
		toolbar: {
			items: adminEditorToolbarItems,
			shouldNotGroupWhenFull: true,
			...(adminEditorSharedConfig.toolbar || {}),
			...(extra.toolbar || {})
		},
		title: {
			placeholder: '',
			...(extra.title || {})
		}
	};
}

// Expose globally so inline scripts in Blade views can use window.ClassicEditor.
if (typeof window !== 'undefined') {
	window.ClassicEditor = ClassicEditor;
	window.adminEditorConfig = adminEditorConfig;
	window.adminEditorFallbackConfig = adminEditorFallbackConfig;
	window.adminEditorToolbarItems = adminEditorToolbarItems;
	window.hideAdminEditorToolbarItems = hideAdminEditorToolbarItems;
	window.attachAdminEditorWordCount = attachAdminEditorWordCount;
}

function initSkillDescriptionEditor() {
	if (typeof window === 'undefined' || !window.ClassicEditor) return;

	const descriptionField = document.querySelector('#description');
	if (!descriptionField || descriptionField.dataset.ckeditorInitialized === 'true') return;

	descriptionField.dataset.ckeditorInitialized = 'true';

	window.ClassicEditor
		.create(descriptionField, adminEditorConfig())
		.then((editor) => {
			hideAdminEditorToolbarItems(editor.ui.view.element || document);
			attachAdminEditorWordCount(editor);
		})
		.catch((error) => {
			console.error('CKEditor initialization error for #description:', error);

			return window.ClassicEditor
				.create(descriptionField, adminEditorFallbackConfig())
				.then((editor) => {
					hideAdminEditorToolbarItems(editor.ui.view.element || document);
					attachAdminEditorWordCount(editor);
				})
				.catch((fallbackError) => {
					descriptionField.dataset.ckeditorInitialized = 'false';
					console.error('CKEditor fallback initialization error for #description:', fallbackError);
				});
		});
}

if (typeof window !== 'undefined') {
	const startToolbarObserver = () => {
		hideAdminEditorToolbarItems(document);

		const observer = new MutationObserver(() => hideAdminEditorToolbarItems(document));
		observer.observe(document.body, { childList: true, subtree: true });
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', startToolbarObserver);
	} else {
		startToolbarObserver();
	}
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', initSkillDescriptionEditor);
} else {
	initSkillDescriptionEditor();
}
