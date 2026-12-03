(function () {
    'use strict';
    var initialized = new WeakSet();

    function setup() {
        document.querySelectorAll('.pz-comments-markdown-preview').forEach(function (preview) {
            if (initialized.has(preview)) { return; }
            var form = preview.closest('form');
            var input = form && form.querySelector('textarea[name="comment"], textarea#comment');
            if (!input) { return; }
            initialized.add(preview);
            preview.contentEditable = 'true';
            preview.tabIndex = 0;
            preview.spellcheck = false;
            preview.setAttribute('role', 'textbox');
            preview.setAttribute('aria-readonly', 'true');
            preview.setAttribute('aria-multiline', 'true');
            preview.style.position = 'relative';
            preview.style.caretColor = 'auto';
            preview.style.cursor = 'text';
            var caret = document.createElement('span');
            caret.setAttribute('aria-hidden', 'true');
            caret.style.cssText = 'position:absolute;pointer-events:none;width:1px;background:currentColor;z-index:1;';
            var points = [];
            var syncing = false;
            var inputCaret = document.createElement('span');
            inputCaret.setAttribute('aria-hidden', 'true');
            inputCaret.style.cssText = 'position:fixed;pointer-events:none;width:1px;background:currentColor;z-index:99999;';
            inputCaret.hidden = true;
            document.body.append(inputCaret);
            var mirror = document.createElement('div');
            mirror.setAttribute('aria-hidden', 'true');
            mirror.style.cssText = 'position:fixed;visibility:hidden;pointer-events:none;white-space:pre-wrap;overflow-wrap:break-word;';
            document.body.append(mirror);
            function drawInputCaret() {
                inputCaret.hidden = input.hidden || document.activeElement !== preview;
                if (inputCaret.hidden) { return; }
                var style = getComputedStyle(input);
                var box = input.getBoundingClientRect();
                ['boxSizing','fontFamily','fontSize','fontWeight','fontStyle','fontVariant','lineHeight',
                    'letterSpacing','wordSpacing','textIndent','textAlign','textTransform','tabSize',
                    'paddingTop','paddingRight','paddingBottom','paddingLeft',
                    'borderTopWidth','borderRightWidth','borderBottomWidth','borderLeftWidth','borderStyle'].forEach(function (name) {
                    mirror.style[name] = style[name];
                });
                mirror.style.left = box.left - input.scrollLeft + 'px';
                mirror.style.top = box.top - input.scrollTop + 'px';
                mirror.style.width = (style.boxSizing === 'border-box' ? input.clientWidth + parseFloat(style.borderLeftWidth) + parseFloat(style.borderRightWidth) : input.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)) + 'px';
                var marker = document.createElement('span');
                marker.textContent = '\u200b';
                mirror.replaceChildren(document.createTextNode(input.value.slice(0, input.selectionEnd)), marker,
                    document.createTextNode(input.value.slice(input.selectionEnd)));
                var rect = marker.getBoundingClientRect();
                var height = rect.height || parseFloat(style.fontSize) * 1.5;
                inputCaret.hidden = rect.left < box.left + input.clientLeft || rect.left > box.left + input.clientLeft + input.clientWidth ||
                    rect.top < box.top + input.clientTop || rect.top + height > box.top + input.clientTop + input.clientHeight;
                inputCaret.style.left = rect.left + 'px';
                inputCaret.style.top = rect.top + 'px';
                inputCaret.style.height = height + 'px';
                inputCaret.style.color = style.color;
            }

            function rebuild() {
                points = [];
                var source = input.value;
                var cursor = 0;
                var walker = document.createTreeWalker(preview, NodeFilter.SHOW_TEXT);
                var node;
                while ((node = walker.nextNode())) {
                    var text = node.data;
                    // Whitespace between rendered blocks is not input text.
                    if (node.parentNode === preview && /^\s*$/.test(text)) { continue; }
                    var start = source.indexOf(text, cursor);
                    if (start !== -1) { cursor = start; }
                    for (var i = 0; i < text.length; i++) {
                        var found = source.indexOf(text[i], cursor);
                        // Renderer-generated whitespace has no source character.
                        if (found === -1 || (start === -1 && /\s/.test(text[i]) && found > cursor)) {
                            points.push({ node: node, offset: i, source: cursor });
                        } else {
                            cursor = found;
                            points.push({ node: node, offset: i, source: cursor });
                            cursor++;
                        }
                    }
                    points.push({ node: node, offset: text.length, source: cursor });
                }
                preview.querySelectorAll('.pz-comments-empty-line[data-pz-source-offset]').forEach(function (line) {
                    points.push({ node: line, offset: 0, source: Number(line.dataset.pzSourceOffset) });
                });
                points.sort(function (a, b) { return a.source - b.source; });
                preview.append(caret);
                fromInput();
            }
            function nearest(position) {
                var best = null;
                var lineStart = input.value.lastIndexOf('\n', position - 1) + 1;
                if (position === 0) { lineStart = 0; }
                var lineEnd = input.value.indexOf('\n', position);
                if (lineEnd === -1) { lineEnd = input.value.length; }
                var candidates = points.filter(function (point) {
                    return point.source >= lineStart && point.source <= lineEnd;
                });
                (candidates.length ? candidates : points).forEach(function (point) {
                    if (!best || Math.abs(point.source - position) < Math.abs(best.source - position)) { best = point; }
                });
                return best;
            }
            function fromInput() {
                if (syncing) { return; }
                drawInputCaret();
                var point = nearest(input.selectionEnd);
                var range = document.createRange();
                if (point) { range.setStart(point.node, point.offset); }
                else { range.setStart(preview, 0); }
                range.collapse(true);
                if (document.activeElement === preview) {
                    syncing = true;
                    var selection = window.getSelection();
                    selection.removeAllRanges();
                    selection.addRange(range);
                    syncing = false;
                }
                draw(range, point);
            }
            function draw(range, point) {
                caret.hidden = preview.hidden || document.activeElement === preview;
                if (caret.hidden) { return; }
                var rect = range.getClientRects()[0];
                // A collapsed range inside an empty paragraph often has no rect.
                if (point && point.node.nodeType === Node.ELEMENT_NODE && point.node.classList.contains('pz-comments-empty-line')) {
                    var line = point.node;
                    var lineStyle = getComputedStyle(line);
                    var lineBox = line.getBoundingClientRect();
                    rect = {
                        left: lineBox.left + (parseFloat(lineStyle.paddingLeft) || 0),
                        top: lineBox.top + (parseFloat(lineStyle.paddingTop) || 0),
                        height: parseFloat(lineStyle.lineHeight) || parseFloat(lineStyle.fontSize) * 1.5
                    };
                } else if ((!rect || !rect.height) && point && point.node.nodeType === Node.TEXT_NODE && point.node.length) {
                    var character = document.createRange();
                    var atEnd = point.offset === point.node.length;
                    character.setStart(point.node, atEnd ? point.offset - 1 : point.offset);
                    character.setEnd(point.node, atEnd ? point.offset : point.offset + 1);
                    var characterBox = character.getClientRects()[0];
                    if (characterBox) {
                        rect = { left: atEnd ? characterBox.right : characterBox.left, top: characterBox.top, height: characterBox.height };
                    }
                }
                var box = preview.getBoundingClientRect();
                var style = getComputedStyle(preview);
                caret.style.left = (rect ? rect.left - box.left + preview.scrollLeft - preview.clientLeft : parseFloat(style.paddingLeft)) + 'px';
                caret.style.top = (rect ? rect.top - box.top + preview.scrollTop - preview.clientTop : parseFloat(style.paddingTop)) + 'px';
                caret.style.height = (rect && rect.height ? rect.height : parseFloat(style.fontSize) * 1.5) + 'px';
            }
            function sourcePosition(node, offset) {
                var point = points.find(function (item) {
                    return item.node === node && item.offset === offset;
                });
                if (!point) {
                    var range = document.createRange();
                    range.setStart(preview, 0);
                    range.setEnd(node, offset);
                    var length = range.toString().length;
                    point = nearest(input.value.length);
                    for (var i = 0; i < points.length; i++) {
                        if (points[i].offset < points[i].node.length && length-- <= 0) { point = points[i]; break; }
                    }
                }
                return point ? point.source : 0;
            }
            function fromPreview() {
                if (syncing || document.activeElement !== preview) { return; }
                var selection = window.getSelection();
                if (!selection || !selection.focusNode || !preview.contains(selection.focusNode) ||
                    !selection.anchorNode || !preview.contains(selection.anchorNode)) { return; }
                var anchor = sourcePosition(selection.anchorNode, selection.anchorOffset);
                var focus = sourcePosition(selection.focusNode, selection.focusOffset);
                var start = Math.min(anchor, focus), end = Math.max(anchor, focus);
                if (input.selectionStart !== start || input.selectionEnd !== end) {
                    input.setSelectionRange(start, end, anchor > focus ? 'backward' : 'forward');
                }
                drawInputCaret();
                caret.hidden = true;
            }
            var pointing = false;
            function focusInput() {
                fromPreview();
                var start = input.selectionStart, end = input.selectionEnd;
                var direction = input.selectionDirection;
                if (input.hidden) {
                    var editButton = form.querySelector('.pz-comments-preview-toolbar button');
                    if (editButton) { editButton.click(); }
                }
                input.focus({ preventScroll: true });
                input.setSelectionRange(start, end, direction);
                fromInput();
            }
            preview.addEventListener('pointerdown', function () { pointing = true; });
            preview.addEventListener('pointerup', function () {
                pointing = false;
                focusInput();
            });
            preview.addEventListener('pointercancel', function () { pointing = false; });
            preview.addEventListener('focus', function () {
                caret.hidden = true;
                if (!pointing) { focusInput(); }
            });
            preview.addEventListener('beforeinput', function (event) {
                event.preventDefault();
                focusInput();
            });
            preview.addEventListener('drop', function (event) { event.preventDefault(); });
            preview.addEventListener('blur', fromInput);
            preview.addEventListener('pz-comments-preview-updated', rebuild);
            new MutationObserver(fromInput).observe(preview, { attributes: true, attributeFilter: ['hidden'] });
            ['input', 'click', 'keyup', 'select', 'focus'].forEach(function (type) { input.addEventListener(type, fromInput); });
            input.addEventListener('scroll', fromInput);
            preview.addEventListener('scroll', fromInput);
            window.addEventListener('scroll', fromInput, true);
            window.addEventListener('resize', fromInput);
            if (window.ResizeObserver) { new ResizeObserver(fromInput).observe(preview); }
            document.addEventListener('selectionchange', function () {
                if (document.activeElement === preview) { fromPreview(); }
                else if (document.activeElement === input) { fromInput(); }
            });
            rebuild();
        });
    }
    document.addEventListener('pz-comments-preview-ready', setup);
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', setup); }
    else { setup(); }
})();
