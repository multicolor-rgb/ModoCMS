/**
 * Modo CMS — Quill 2 wrapper.
 *
 * Uses the locally bundled Quill core (assets/vendor/quill/quill.min.js) with
 * the "snow" theme and a compact toolbar that fits the admin panel. Quill works
 * on HTML, so content can be switched between editors freely.
 */
(function () {
    'use strict';

    var Quill = window.Quill;
    if (!Quill) {
        return;
    }

    var DEFAULT_LABELS = {
        undo: 'Undo',
        redo: 'Redo',
        paragraph: 'Paragraph',
        heading: 'Heading',
        bold: 'Bold',
        italic: 'Italic',
        underline: 'Underline',
        strike: 'Strikethrough',
        bulletList: 'Bullet list',
        orderedList: 'Numbered list',
        link: 'Link',
        linkPrompt: 'Link URL (leave empty to remove)',
        image: 'Image',
        imagePrompt: 'Image URL',
        uploadImage: 'Upload image',
        uploadFailed: 'Image upload failed.',
        fullscreen: 'Fullscreen',
        exitFullscreen: 'Exit fullscreen',
        media: 'Media',
        align: 'Alignment',
        alignLeft: 'Align left',
        alignCenter: 'Align center',
        alignRight: 'Align right',
        alignJustify: 'Align justify',
        textColor: 'Text color',
        backgroundColor: 'Background color',
        blockquote: 'Quote',
        codeBlock: 'Code block',
        clearFormatting: 'Clear formatting',
        outdent: 'Decrease indent',
        indent: 'Increase indent',
        subscript: 'Subscript',
        superscript: 'Superscript'
    };

    var PRESETS = {
        basic: 'undo redo | blocks | bold italic underline | bullist numlist | link upload image | removeformat | fullscreen',
        standard: 'undo redo | blocks | bold italic underline strikethrough | alignleft aligncenter alignright | bullist numlist | link upload image mediamanager | blockquote code | removeformat | fullscreen',
        advanced: 'undo redo | blocks | bold italic underline strikethrough forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link upload image mediamanager | blockquote code | subscript superscript | removeformat | fullscreen'
    };

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = text;
        }
        return node;
    }

    function parseToolbar(spec) {
        var groups = [];
        String(spec || '').split('|').forEach(function (part) {
            var tokens = part.trim().split(/\s+/).filter(Boolean);
            if (tokens.length) {
                groups.push(tokens);
            }
        });
        return groups;
    }

    function create(options) {
        options = options || {};
        var host = options.host;
        if (!host) {
            throw new Error('ModoQuill: host element is required');
        }

        var labels = {};
        Object.keys(DEFAULT_LABELS).forEach(function (key) {
            labels[key] = (options.labels && options.labels[key]) || DEFAULT_LABELS[key];
        });

        var preset = options.preset;
        var spec = preset === 'custom' ? (options.customToolbar || PRESETS.standard) : (PRESETS[preset] || PRESETS.standard);
        var groups = parseToolbar(spec);

        var wrap = el('div', 'modo-quill');
        var toolbar = el('div', 'modo-quill-toolbar');
        var editorEl = el('div', 'modo-quill-editor');
        wrap.appendChild(toolbar);
        wrap.appendChild(editorEl);
        host.appendChild(wrap);

        var uploadUrl = options.uploadUrl === false ? '' : (options.uploadUrl || 'upload.php');
        var csrfToken = options.csrfToken || window.MODO_CSRF || '';
        var fileInput = el('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/*';
        fileInput.multiple = true;
        fileInput.style.display = 'none';
        wrap.appendChild(fileInput);
        var uploadIndex = null;

        function getImageFiles(transfer) {
            var files = [];
            if (!transfer) {
                return files;
            }
            if (transfer.files && transfer.files.length) {
                Array.prototype.forEach.call(transfer.files, function (file) {
                    if (file && (!file.type || file.type.indexOf('image/') === 0)) {
                        files.push(file);
                    }
                });
            }
            return files;
        }

        function uploadFile(file) {
            if (!uploadUrl) {
                return Promise.reject(new Error(labels.uploadFailed));
            }
            var fd = new FormData();
            fd.append('file', file, file.name || 'image.png');
            fd.append('csrf', csrfToken);
            return fetch(uploadUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (response) {
                    return response.json().catch(function () { return {}; }).then(function (data) {
                        return { ok: response.ok, data: data || {} };
                    });
                })
                .then(function (result) {
                    if (result.data && result.data.location) {
                        return result.data.location;
                    }
                    throw new Error((result.data && result.data.error) || labels.uploadFailed);
                });
        }

        function notifyUploadError(error) {
            var message = (error && error.message) || labels.uploadFailed;
            if (window.UI && typeof window.UI.alert === 'function') {
                window.UI.alert({ title: labels.uploadFailed, message: message, danger: true });
            } else {
                window.alert(message);
            }
        }

        function uploadFiles(files, insertFn) {
            var chain = Promise.resolve();
            files.forEach(function (file) {
                chain = chain
                    .then(function () { return uploadFile(file); })
                    .then(function (url) { insertFn(url); });
            });
            return chain.catch(notifyUploadError);
        }

        var added = {};
        var fullscreenBtn = null;

        function makeButton(className, text, title, value) {
            var btn = el('button', 'modo-quill-btn ql-' + className, text);
            btn.type = 'button';
            btn.title = title;
            btn.setAttribute('aria-label', title);
            if (value !== undefined) {
                btn.setAttribute('value', value);
            }
            toolbar.appendChild(btn);
            return btn;
        }

        function makeSelect(className, title, choices) {
            var select = el('select', 'modo-quill-select ql-' + className);
            select.title = title;
            select.setAttribute('aria-label', title);
            if (choices) {
                choices.forEach(function (item) {
                    var opt = el('option', null, item[1]);
                    opt.value = item[0];
                    if (item[2]) {
                        opt.selected = true;
                        opt.setAttribute('selected', '');
                    }
                    select.appendChild(opt);
                });
            }
            toolbar.appendChild(select);
            return select;
        }

        function addToken(token, group) {
            switch (token) {
                case 'undo':
                    makeButton('undo', '↶', labels.undo);
                    break;
                case 'redo':
                    makeButton('redo', '↷', labels.redo);
                    break;
                case 'blocks':
                case 'header':
                    if (!added.header) {
                        added.header = true;
                        makeSelect('header', labels.paragraph, [
                            ['', labels.paragraph, true],
                            ['2', 'H2'],
                            ['3', 'H3'],
                            ['4', 'H4']
                        ]);
                    }
                    break;
                case 'bold':
                    if (!added.bold) { added.bold = true; makeButton('bold', 'B', labels.bold); var b = toolbar.lastChild; b.style.fontWeight = '700'; }
                    break;
                case 'italic':
                    if (!added.italic) { added.italic = true; makeButton('italic', 'I', labels.italic); toolbar.lastChild.style.fontStyle = 'italic'; }
                    break;
                case 'underline':
                    if (!added.underline) { added.underline = true; makeButton('underline', 'U', labels.underline); toolbar.lastChild.style.textDecoration = 'underline'; }
                    break;
                case 'strikethrough':
                    if (!added.strike) { added.strike = true; makeButton('strike', 'S', labels.strike); toolbar.lastChild.style.textDecoration = 'line-through'; }
                    break;
                case 'alignleft':
                case 'aligncenter':
                case 'alignright':
                case 'alignjustify':
                    if (!added.align) {
                        added.align = true;
                        makeSelect('align', labels.align);
                    }
                    break;
                case 'bullist':
                    if (!added.bullet) { added.bullet = true; makeButton('list', '•', labels.bulletList, 'bullet'); }
                    break;
                case 'numlist':
                    if (!added.ordered) { added.ordered = true; makeButton('list', '1.', labels.orderedList, 'ordered'); }
                    break;
                case 'outdent':
                    if (!added.outdent) { added.outdent = true; makeButton('indent', '⇤', labels.outdent, '-1'); }
                    break;
                case 'indent':
                    if (!added.indent) { added.indent = true; makeButton('indent', '⇥', labels.indent, '+1'); }
                    break;
                case 'link':
                    if (!added.link) { added.link = true; makeButton('link', 'Link', labels.link); }
                    break;
                case 'image':
                    if (!added.image) { added.image = true; makeButton('image', labels.image, labels.image); }
                    break;
                case 'upload':
                    if (!added.upload) { added.upload = true; makeButton('upload', '⇪', labels.uploadImage); }
                    break;
                case 'fullscreen':
                    if (!added.fullscreen) { added.fullscreen = true; fullscreenBtn = makeButton('fullscreen', '⛶', labels.fullscreen); }
                    break;
                case 'mediamanager':
                    if (!added.media) { added.media = true; makeButton('mediamanager', labels.media, labels.media); }
                    break;
                case 'forecolor':
                    if (!added.color) { added.color = true; makeSelect('color', labels.textColor); }
                    break;
                case 'backcolor':
                    if (!added.background) { added.background = true; makeSelect('background', labels.backgroundColor); }
                    break;
                case 'blockquote':
                    if (!added.blockquote) { added.blockquote = true; makeButton('blockquote', '❝', labels.blockquote); }
                    break;
                case 'code':
                    if (!added.codeBlock) { added.codeBlock = true; makeButton('code-block', '</>', labels.codeBlock); }
                    break;
                case 'removeformat':
                case 'clean':
                    if (!added.clean) { added.clean = true; makeButton('clean', '✕', labels.clearFormatting); }
                    break;
                case 'subscript':
                    if (!added.subscript) { added.subscript = true; makeButton('script', 'x₂', labels.subscript, 'sub'); }
                    break;
                case 'superscript':
                    if (!added.superscript) { added.superscript = true; makeButton('script', 'x²', labels.superscript, 'super'); }
                    break;
                default:
                    break;
            }
        }

        groups.forEach(function (group, index) {
            if (index > 0) {
                toolbar.appendChild(el('span', 'modo-quill-sep'));
            }
            group.forEach(function (token) {
                addToken(token, group);
            });
        });

        // Fullscreen is always available, also when a custom toolbar omits the token.
        if (!added.fullscreen) {
            toolbar.appendChild(el('span', 'modo-quill-sep'));
            added.fullscreen = true;
            fullscreenBtn = makeButton('fullscreen', '⛶', labels.fullscreen);
        }

        var isFullscreen = false;

        function toggleFullscreen() {
            isFullscreen = !isFullscreen;
            wrap.classList.toggle('is-fullscreen', isFullscreen);
            document.body.classList.toggle('modo-editor-fullscreen', isFullscreen);
            var title = isFullscreen ? labels.exitFullscreen : labels.fullscreen;
            if (fullscreenBtn) {
                fullscreenBtn.title = title;
                fullscreenBtn.setAttribute('aria-label', title);
            }
            quill.focus();
        }

        function onFullscreenKey(event) {
            if (event.key === 'Escape' && isFullscreen) {
                toggleFullscreen();
            }
        }
        document.addEventListener('keydown', onFullscreenKey);

        function insertImageAt(url, index) {
            var maxIndex = Math.max(0, quill.getLength() - 1);
            var target = (typeof index === 'number' && index >= 0) ? Math.min(index, maxIndex) : null;
            if (target === null) {
                var selection = quill.getSelection(true);
                target = selection ? selection.index : maxIndex;
            }
            quill.insertEmbed(target, 'image', url, 'user');
            quill.setSelection(target + 1, 0);
        }

        function insertImage(url, alt) {
            insertImageAt(url, null);
        }

        function openImageUpload() {
            if (!uploadUrl) {
                return;
            }
            var selection = quill.getSelection(true);
            uploadIndex = selection ? selection.index : Math.max(0, quill.getLength() - 1);
            fileInput.value = '';
            fileInput.click();
        }

        fileInput.addEventListener('change', function () {
            var files = getImageFiles(fileInput);
            fileInput.value = '';
            if (!files.length) {
                return;
            }
            var index = uploadIndex;
            uploadFiles(files, function (url) {
                insertImageAt(url, index);
                if (typeof index === 'number') {
                    index += 1;
                }
            });
        });

        function promptImage() {
            if (typeof options.onImage === 'function') {
                options.onImage();
                return;
            }
            var url = window.prompt(labels.imagePrompt, '');
            if (url === null) {
                return;
            }
            url = url.trim();
            if (url !== '') {
                insertImage(url, '');
            }
        }

        function handleLink() {
            var range = quill.getSelection(true);
            var current = '';
            if (range && range.length > 0) {
                var format = quill.getFormat(range);
                if (format.link) {
                    current = format.link;
                }
            }
            var url = window.prompt(labels.linkPrompt, current);
            if (url === null) {
                return;
            }
            url = url.trim();
            if (url === '') {
                quill.format('link', false);
                return;
            }
            if (range && range.length === 0) {
                quill.insertText(range.index, url, 'link', url, 'user');
                quill.setSelection(range.index + url.length, 0);
            } else {
                quill.format('link', url);
            }
        }

        var quill = new Quill(editorEl, {
            theme: 'snow',
            placeholder: options.placeholder || '',
            modules: {
                toolbar: {
                    container: toolbar,
                    handlers: {
                        undo: function () { quill.history.undo(); },
                        redo: function () { quill.history.redo(); },
                        link: handleLink,
                        image: promptImage,
                        mediamanager: promptImage,
                        upload: openImageUpload,
                        fullscreen: function () { toggleFullscreen(); }
                    }
                },
                history: {
                    delay: 800,
                    maxStack: 100,
                    userOnly: true
                }
            }
        });

        toolbar.classList.add('ql-toolbar', 'ql-snow');
        wrap.classList.add('ql-snow');

        quill.root.addEventListener('drop', function (event) {
            var files = getImageFiles(event.dataTransfer);
            if (!files.length || !uploadUrl) {
                return;
            }
            event.preventDefault();
            uploadFiles(files, function (url) {
                insertImageAt(url, null);
            });
        });
        quill.root.addEventListener('paste', function (event) {
            var files = getImageFiles(event.clipboardData);
            if (!files.length || !uploadUrl) {
                return;
            }
            event.preventDefault();
            uploadFiles(files, function (url) {
                insertImageAt(url, null);
            });
        });

        if (options.content) {
            try {
                quill.setContents(quill.clipboard.convert({ html: options.content }), 'silent');
            } catch (e) {
                // Fall back to plain text if the HTML cannot be converted.
                quill.setText(String(options.content), 'silent');
            }
        }

        function getHTML() {
            var html = '';
            try {
                html = typeof quill.getSemanticHTML === 'function'
                    ? quill.getSemanticHTML()
                    : quill.root.innerHTML;
            } catch (e) {
                html = quill.root.innerHTML;
            }
            html = String(html || '').trim();
            if (html === '<p></p>' || html === '<p><br></p>' || html === '<p><br/></p>') {
                return '';
            }
            return html;
        }

        quill.on('text-change', function () {
            if (typeof options.onChange === 'function') {
                options.onChange(getHTML());
            }
        });

        // Set translated titles on the toolbar controls created by Quill/theme.
        var titleMap = {
            'ql-bold': labels.bold,
            'ql-italic': labels.italic,
            'ql-underline': labels.underline,
            'ql-strike': labels.strike,
            'ql-blockquote': labels.blockquote,
            'ql-code-block': labels.codeBlock,
            'ql-link': labels.link,
            'ql-image': labels.image,
            'ql-clean': labels.clearFormatting,
            'ql-undo': labels.undo,
            'ql-redo': labels.redo,
            'ql-upload': labels.uploadImage,
            'ql-fullscreen': labels.fullscreen,
            'ql-mediamanager': labels.media
        };
        Array.prototype.forEach.call(toolbar.querySelectorAll('button, select, .ql-picker'), function (node) {
            var cls = node.className || '';
            Object.keys(titleMap).forEach(function (name) {
                if (cls.indexOf(name) !== -1) {
                    node.title = titleMap[name];
                    node.setAttribute('aria-label', titleMap[name]);
                }
            });
        });

        var api = {
            editor: quill,
            getHTML: getHTML,
            setHTML: function (html) {
                try {
                    quill.setContents(quill.clipboard.convert({ html: html || '' }), 'silent');
                } catch (e) {
                    quill.setText(String(html || ''), 'silent');
                }
            },
            insertImage: insertImage,
            insertContent: function (html) {
                quill.clipboard.dangerouslyPasteHTML(html, 'user');
            },
            focus: function () {
                quill.focus();
            },
            destroy: function () {
                document.removeEventListener('keydown', onFullscreenKey);
                if (isFullscreen) {
                    document.body.classList.remove('modo-editor-fullscreen');
                }
                wrap.remove();
                quill = null;
            }
        };

        return api;
    }

    window.ModoQuill = { create: create };
})();
