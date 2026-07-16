    <link href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css" rel="stylesheet">
    <style>
        html {
            scroll-behavior: smooth;
        }

        .quill-container {
            height: auto;
        }

        .ql-editor {
            min-height: 100px;
        }

        .ck-editor__editable h1.ck-placeholder[data-placeholder="Type your title"] {
            display: none !important;
        }

        :root {
            --ck-content-font-family: Lato, Arial, Helvetica, sans-serif;
        }

        .quiz-navigation-col,
        .col-lg-9,
        #sections-builder,
        #sectionsContainer,
        #sectionsContainer .section-item,
        #sectionsContainer .question-group-item,
        #sectionsContainer .question-item,
        #sectionsContainer .direct-question-item {
            min-width: 0;
        }

        .ck.ck-editor {
            width: 100%;
            max-width: 100%;
            min-width: 0;
        }

        .ck.ck-toolbar,
        .ck.ck-toolbar > .ck-toolbar__items {
            flex-wrap: wrap !important;
            max-width: 100%;
            min-width: 0;
        }

        .ck.ck-toolbar {
            overflow: visible;
            row-gap: 4px;
        }

        .ck.ck-toolbar > .ck-toolbar__items {
            overflow: visible;
            row-gap: 4px;
            white-space: normal;
        }

        .ck.ck-toolbar .ck-button,
        .ck.ck-toolbar .ck-dropdown__button,
        .ck.ck-toolbar .ck-toolbar__separator {
            flex: 0 0 auto;
        }

        .ck.ck-toolbar .ck-dropdown__button .ck-button__label {
            max-width: 9rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .ck.ck-toolbar .ck-toolbar__grouped-dropdown .ck-dropdown__panel {
            max-height: calc(100vh - 140px);
            overflow-y: auto;
        }

        .ck.ck-toolbar .ck-toolbar__grouped-dropdown .ck-toolbar {
            flex-wrap: wrap;
            max-width: min(520px, calc(100vw - 32px));
        }

        .ck.ck-editor__editable_inline {
            min-height: 140px;
            max-width: 100%;
            overflow-x: auto;
            font-family: var(--ck-content-font-family);
            color: #1f2937;
        }

        .ck.ck-editor__main,
        .ck.ck-editor__editable,
        .ck-content {
            max-width: 100%;
            min-width: 0;
        }

        .ck-content h1,
        .ck-content h2,
        .ck-content h3,
        .ck-content h4,
        .ck-content h5,
        .ck-content h6 {
            color: #111827;
            font-weight: 700;
        }

        .ck-content table {
            width: 100%;
            max-width: 100%;
            table-layout: auto;
        }

        .ck-content img,
        .ck-content figure,
        .ck-content iframe,
        .ck-content video {
            max-width: 100%;
        }

        .ck-content pre,
        .ck-content code {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .ck-content * {
            overflow-wrap: break-word;
        }

        .admin-editor-word-count {
            border: 1px solid var(--ck-color-base-border, #ccced1);
            border-top: 0;
            border-radius: 0 0 2px 2px;
            background: #fff;
            color: var(--ck-color-text, #333);
            font-size: 12px;
        }

        .admin-editor-word-count .ck-word-count {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            padding: 4px 8px;
        }

        .skill-specific-field {
            display: none;
        }

        .skill-type-listening .listening-field,
        .skill-type-reading .reading-field,
        .skill-type-writing .writing-field,
        .skill-type-speaking .speaking-field {
            display: block;
        }

        .skill-info-content>div {
            display: none;
        }

        .skill-info-content.skill-type-listening .listening-info,
        .skill-info-content.skill-type-reading .reading-info,
        .skill-info-content.skill-type-writing .writing-info,
        .skill-info-content.skill-type-speaking .speaking-info {
            display: block !important;
        }

        #main-wrapper {
            overflow-x: visible !important;
        }

        @supports (overflow: clip) {
            #main-wrapper {
                overflow-x: clip !important;
            }
        }

        .quiz-navigation-col {
            position: sticky;
            top: 90px;
            max-height: calc(100vh - 110px);
            align-self: flex-start;
            z-index: 10;
        }

        .quiz-navigation-card {
            max-height: inherit;
            display: flex;
            flex-direction: column;
        }

        .quiz-navigation-card .card-header {
            flex-shrink: 0;
        }

        .quiz-navigation-card .card-body {
            overflow-y: auto;
        }

        #sections-builder {
            height: calc(100vh - 110px);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            max-width: 100%;
        }

        #sections-builder .sections-builder-sticky-header {
            flex-shrink: 0;
            z-index: 9;
        }

        .sections-builder-scroll-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            overflow-x: hidden;
            overscroll-behavior: contain;
        }

        #sectionsContainer .section-item,
        #sectionsContainer .question-group-item,
        #sectionsContainer .question-item,
        #sectionsContainer .direct-question-item {
            scroll-margin-top: 1rem;
        }

        .lazy-editor-placeholder {
            min-height: 96px;
            display: flex;
            align-items: center;
            padding: 0.75rem;
            color: #64748b;
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 0.375rem;
            cursor: text;
        }

        .lazy-editor-placeholder::before {
            content: 'Bấm để tải editor';
        }

        .shared-matching-mode .question-item > .question-content > .answers-list-section {
            display: none;
        }

        .shared-matching-option-row .shared-matching-letter {
            min-width: 2rem;
            padding: 0.55rem 0.6rem;
            font-size: 0.85rem;
        }

        .shared-matching-builder .card-body {
            background: #f8fbff;
        }

        @media (max-width: 991.98px) {
            .quiz-navigation-col {
                position: static;
                max-height: none;
            }

            #sections-builder {
                height: auto;
                overflow: visible;
            }

            .sections-builder-scroll-body {
                overflow-y: visible;
            }

            #sections-builder {
                height: auto;
                overflow: visible;
            }

            .sections-builder-scroll-body {
                overflow-y: visible;
            }

            .quiz-navigation-card {
                max-height: none;
                margin-bottom: 1rem;
            }

            .quiz-navigation-card .card-body {
                overflow-y: visible;
            }
        }
    </style>
