/**
 * Modo CMS — TipTap wrapper.
 *
 * Uses the locally bundled TipTap core (assets/vendor/tiptap/tiptap.min.js)
 * and renders a small toolbar that fits the admin panel. TipTap works on the
 * same HTML as TinyMCE, so content can be switched between editors freely.
 */
(function () {
    'use strict';

    var Core = window.ModoTiptapCore;
    if (!Core) {
        return;
    }

    var DEFAULT_LABELS = {
        undo: 'Undo',
        redo: 'Redo',
        paragraph: 'Paragraph',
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
        alignLeft: 'Align left',
        alignCenter: 'Align center',
        alignRight: 'Align right',
        blockquote: 'Quote',
        codeBlock: 'Code block',
        table: 'Table',
        horizontalRule: 'Horizontal rule',
        clearFormatting: 'Clear formatting'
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

    function escapeHtml(value) {
        return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function create(options) {
        options = options || {};
        var host = options.host;
        if (!host) {
            throw new Error('ModoTiptap: host element is required');
        }

        var labels = {};
        Object.keys(DEFAULT_LABELS).forEach(function (key) {
            labels[key] = (options.labels && options.labels[key]) || DEFAULT_LABELS[key];
        });

        var advanced = options.preset !== 'basic';

        var wrap = el('div', 'modo-tiptap');
        var toolbar = el('div', 'modo-tiptap-toolbar');
        var content = el('div', 'modo-tiptap-content');
        wrap.appendChild(toolbar);
        wrap.appendChild(content);
        host.appendChild(wrap);

        var uploadUrl = options.uploadUrl === false ? '' : (options.uploadUrl || 'upload.php');
        var csrfToken = options.csrfToken || window.MODO_CSRF || '';
        var fileInput = el('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/*';
        fileInput.multiple = true;
        fileInput.style.display = 'none';
        wrap.appendChild(fileInput);
        var uploadPos = null;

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

        function insertImageAt(url, pos) {
            var node = { type: 'image', attrs: { src: url, alt: '' } };
            if (typeof pos === 'number') {
                editor.chain().focus().insertContentAt(pos, node).run();
            } else {
                editor.chain().focus().insertContent(node).run();
            }
        }

        function openImageUpload() {
            if (!uploadUrl) {
                return;
            }
            uploadPos = editor.state.selection.from;
            fileInput.value = '';
            fileInput.click();
        }

        fileInput.addEventListener('change', function () {
            var files = getImageFiles(fileInput);
            fileInput.value = '';
            if (!files.length) {
                return;
            }
            var pos = uploadPos;
            uploadFiles(files, function (url) {
                insertImageAt(url, pos);
                if (typeof pos === 'number') {
                    pos += 1;
                }
            });
        });

        var editor = new Core.Editor({
            element: content,
            extensions: [
                Core.StarterKit.configure({
                    heading: { levels: [2, 3, 4] },
                    link: { openOnClick: false, autolink: true }
                }),
                Core.Image,
                Core.TextAlign.configure({ types: ['heading', 'paragraph'] }),
                Core.Placeholder.configure({ placeholder: options.placeholder || '' }),
                Core.TableKit
            ],
            content: options.content || '',
            editorProps: {
                attributes: { class: 'modo-tiptap-prose', spellcheck: 'true' },
                handleDrop: function (view, event, slice, moved) {
                    if (moved) {
                        return false;
                    }
                    var files = getImageFiles(event.dataTransfer);
                    if (!files.length || !uploadUrl) {
                        return false;
                    }
                    event.preventDefault();
                    var pos = null;
                    try {
                        var coords = view.posAtCoords({ left: event.clientX, top: event.clientY });
                        if (coords) {
                            pos = coords.pos;
                        }
                    } catch (e) {}
                    uploadFiles(files, function (url) {
                        insertImageAt(url, pos);
                        if (typeof pos === 'number') {
                            pos += 1;
                        }
                    });
                    return true;
                },
                handlePaste: function (view, event) {
                    var files = getImageFiles(event.clipboardData);
                    if (!files.length || !uploadUrl) {
                        return false;
                    }
                    event.preventDefault();
                    var pos = editor.state.selection.from;
                    uploadFiles(files, function (url) {
                        insertImageAt(url, pos);
                        pos += 1;
                    });
                    return true;
                }
            },
            onUpdate: function () {
                if (typeof options.onChange === 'function') {
                    options.onChange(api.getHTML());
                }
            },
            onTransaction: function () {
                refresh();
            }
        });

        var toggles = [];

        function button(text, title, action, toggleName, toggleAttrs) {
            var btn = el('button', 'modo-tiptap-btn', text);
            btn.type = 'button';
            btn.title = title;
            btn.setAttribute('aria-label', title);
            btn.addEventListener('click', function (event) {
                event.preventDefault();
                action();
            });
            toolbar.appendChild(btn);
            if (toggleName) {
                toggles.push({ el: btn, name: toggleName, attrs: toggleAttrs || null });
            }
            return btn;
        }

        function separator() {
            toolbar.appendChild(el('span', 'modo-tiptap-sep'));
        }

        function chain() {
            return editor.chain().focus();
        }

        var undoBtn = button('↶', labels.undo, function () { chain().undo().run(); });
        var redoBtn = button('↷', labels.redo, function () { chain().redo().run(); });
        separator();

        var headingSelect = el('select', 'modo-tiptap-select');
        headingSelect.title = labels.paragraph;
        headingSelect.setAttribute('aria-label', labels.paragraph);
        [['p', labels.paragraph], ['2', 'H2'], ['3', 'H3'], ['4', 'H4']].forEach(function (item) {
            var opt = el('option', null, item[1]);
            opt.value = item[0];
            headingSelect.appendChild(opt);
        });
        headingSelect.addEventListener('change', function () {
            var value = headingSelect.value;
            if (value === 'p') {
                chain().setParagraph().run();
            } else {
                chain().toggleHeading({ level: parseInt(value, 10) }).run();
            }
        });
        toolbar.appendChild(headingSelect);
        separator();

        button('B', labels.bold, function () { chain().toggleBold().run(); }, 'bold');
        var italicBtn = button('I', labels.italic, function () { chain().toggleItalic().run(); }, 'italic');
        italicBtn.style.fontStyle = 'italic';
        var underlineBtn = button('U', labels.underline, function () { chain().toggleUnderline().run(); }, 'underline');
        underlineBtn.style.textDecoration = 'underline';
        if (advanced) {
            var strikeBtn = button('S', labels.strike, function () { chain().toggleStrike().run(); }, 'strike');
            strikeBtn.style.textDecoration = 'line-through';
        }
        separator();

        button('•', labels.bulletList, function () { chain().toggleBulletList().run(); }, 'bulletList');
        button('1.', labels.orderedList, function () { chain().toggleOrderedList().run(); }, 'orderedList');

        if (advanced) {
            separator();
            button('⇤', labels.alignLeft, function () { chain().setTextAlign('left').run(); }, 'textAlign', { textAlign: 'left' });
            button('⇔', labels.alignCenter, function () { chain().setTextAlign('center').run(); }, 'textAlign', { textAlign: 'center' });
            button('⇥', labels.alignRight, function () { chain().setTextAlign('right').run(); }, 'textAlign', { textAlign: 'right' });
            separator();
            button('❝', labels.blockquote, function () { chain().toggleBlockquote().run(); }, 'blockquote');
            button('</>', labels.codeBlock, function () { chain().toggleCodeBlock().run(); }, 'codeBlock');
        }

        separator();
        button('Link', labels.link, function () {
            var prev = (editor.getAttributes('link').href) || '';
            var url = window.prompt(labels.linkPrompt, prev);
            if (url === null) {
                return;
            }
            url = url.trim();
            if (url === '') {
                chain().extendMarkRange('link').unsetLink().run();
                return;
            }
            if (editor.state.selection.empty && !prev) {
                chain().insertContent('<a href="' + escapeHtml(url) + '">' + escapeHtml(url) + '</a>').run();
            } else {
                chain().extendMarkRange('link').setLink({ href: url }).run();
            }
        }, 'link');

        button(labels.image, labels.image, function () {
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
                chain().setImage({ src: url, alt: '' }).run();
            }
        });

        if (uploadUrl) {
            button('⇪', labels.uploadImage, openImageUpload);
        }

        var isFullscreen = false;
        var fullscreenBtn = button('⛶', labels.fullscreen, function () { toggleFullscreen(); });

        function toggleFullscreen() {
            isFullscreen = !isFullscreen;
            wrap.classList.toggle('is-fullscreen', isFullscreen);
            document.body.classList.toggle('modo-editor-fullscreen', isFullscreen);
            var title = isFullscreen ? labels.exitFullscreen : labels.fullscreen;
            fullscreenBtn.title = title;
            fullscreenBtn.setAttribute('aria-label', title);
            editor.commands.focus();
        }

        function onFullscreenKey(event) {
            if (event.key === 'Escape' && isFullscreen) {
                toggleFullscreen();
            }
        }
        document.addEventListener('keydown', onFullscreenKey);

        if (advanced) {
            separator();
            button('⊞', labels.table, function () {
                chain().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run();
            });
            button('—', labels.horizontalRule, function () { chain().setHorizontalRule().run(); });
            button('✕', labels.clearFormatting, function () { chain().unsetAllMarks().clearNodes().run(); });
        }

        function refresh() {
            toggles.forEach(function (item) {
                var active = item.attrs ? editor.isActive(item.name, item.attrs) : editor.isActive(item.name);
                item.el.classList.toggle('is-active', !!active);
            });
            undoBtn.disabled = !editor.can().undo();
            redoBtn.disabled = !editor.can().redo();
            var current = 'p';
            if (editor.isActive('heading', { level: 2 })) { current = '2'; }
            else if (editor.isActive('heading', { level: 3 })) { current = '3'; }
            else if (editor.isActive('heading', { level: 4 })) { current = '4'; }
            if (headingSelect.value !== current) {
                headingSelect.value = current;
            }
        }

        var api = {
            editor: editor,
            getHTML: function () {
                var html = editor.getHTML();
                return (html === '<p></p>' || html === '<p></p>\n') ? '' : html;
            },
            setHTML: function (html) {
                editor.commands.setContent(html || '', { emitUpdate: false });
            },
            insertImage: function (url, alt) {
                chain().setImage({ src: url, alt: alt || '' }).run();
            },
            insertContent: function (html) {
                chain().insertContent(html).run();
            },
            focus: function () {
                editor.commands.focus();
            },
            destroy: function () {
                document.removeEventListener('keydown', onFullscreenKey);
                if (isFullscreen) {
                    document.body.classList.remove('modo-editor-fullscreen');
                }
                editor.destroy();
                wrap.remove();
            }
        };

        refresh();
        return api;
    }

    window.ModoTiptap = { create: create };
})();
