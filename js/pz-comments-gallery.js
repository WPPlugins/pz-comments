(function () {
    'use strict';
    function indexAt(track, cards, x, nearest) {
        if (x === null) { return cards.length; }
        var style = getComputedStyle(track);
        var width = cards.length ? cards[0].getBoundingClientRect().width : 0;
        width = width || parseFloat(style.getPropertyValue('--pz-comments-image-size')) || 144;
        var gap = parseFloat(style.columnGap) || 0;
        var padding = parseFloat(style.paddingLeft) || 0;
        return Math.max(0, Math.min(cards.length,
            Math.floor((x - track.getBoundingClientRect().left - padding + track.scrollLeft + (nearest ? width / 2 : 0)) / (width + gap))));
    }
    function pasteCaretPosition(target, form) {
        var input = target.closest('textarea[name="comment"], textarea#comment, textarea#content');
        if (input) {
            var style = getComputedStyle(input);
            var box = input.getBoundingClientRect();
            var mirror = document.createElement('div');
            mirror.style.cssText = 'position:fixed;visibility:hidden;pointer-events:none;white-space:pre-wrap;overflow-wrap:break-word;';
            ['boxSizing', 'fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'fontVariant', 'lineHeight',
                'letterSpacing', 'wordSpacing', 'textIndent', 'textAlign', 'textTransform', 'tabSize',
                'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
                'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth', 'borderStyle'].forEach(function (name) {
                mirror.style[name] = style[name];
            });
            mirror.style.left = box.left - input.scrollLeft + 'px';
            mirror.style.top = box.top - input.scrollTop + 'px';
            var borders = parseFloat(style.borderLeftWidth) + parseFloat(style.borderRightWidth);
            var padding = parseFloat(style.paddingLeft) + parseFloat(style.paddingRight);
            mirror.style.width = (style.boxSizing === 'border-box' ? input.clientWidth + borders : input.clientWidth - padding) + 'px';
            var marker = document.createElement('span');
            marker.textContent = '\u200b';
            var position = input.selectionStart || 0;
            mirror.append(document.createTextNode(input.value.slice(0, position)), marker, document.createTextNode(input.value.slice(position)));
            document.body.append(mirror);
            var rect = marker.getBoundingClientRect();
            var point = { x: Math.max(box.left, Math.min(box.right, rect.left)), y: Math.max(box.top, Math.min(box.bottom, rect.top + rect.height / 2)) };
            mirror.remove();
            return point;
        }
        var preview = target.closest('.pz-comments-markdown-preview');
        var selection = window.getSelection();
        if (preview && selection && selection.rangeCount && preview.contains(selection.anchorNode)) {
            var range = selection.getRangeAt(0).cloneRange();
            range.collapse(true);
            var caret = range.getClientRects()[0] || range.getBoundingClientRect();
            if (caret && caret.height) { return { x: caret.left, y: caret.top + caret.height / 2 }; }
        }
        var editor = preview || form.querySelector('textarea[name="comment"], textarea#comment, textarea#content');
        var fallback = editor.getBoundingClientRect();
        return { x: fallback.left + 8, y: fallback.top + 8 };
    }

    function animatePastedImages(track, files, origin) {
        if (!origin || !files.length || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) { return; }
        requestAnimationFrame(function () {
            var cards = Array.from(track.children).filter(function (card) { return files.indexOf(card) !== -1 || files.indexOf(card.previewFile || card.imageFile) !== -1; });
            if (!cards.length) { return; }
            var last = cards[cards.length - 1];
            track.scrollLeft += Math.max(0, last.getBoundingClientRect().right - track.getBoundingClientRect().right);
            cards.forEach(function (card, index) {
                var image = card.querySelector('img');
                if (!image || !image.animate) { return; }
                var destination = image.getBoundingClientRect();
                if (!destination.width || !destination.height) { return; }
                var flying = document.createElement('img');
                var url = URL.createObjectURL(card.previewFile || card.imageFile);
                flying.src = url;
                flying.alt = '';
                flying.setAttribute('aria-hidden', 'true');
                flying.style.cssText = 'position:fixed;pointer-events:none;z-index:100000;object-fit:cover;border-radius:8px;margin:0;max-width:none;';
                flying.style.left = destination.left + 'px';
                flying.style.top = destination.top + 'px';
                flying.style.width = destination.width + 'px';
                flying.style.height = destination.height + 'px';
                var previousVisibility = image.style.visibility;
                image.style.visibility = 'hidden';
                document.body.append(flying);
                function cleanup() {
                    flying.remove();
                    image.style.visibility = previousVisibility;
                    URL.revokeObjectURL(url);
                }
                function start() {
                    if (!card.isConnected) { cleanup(); return; }
                    var x = origin.x - destination.left - destination.width / 2;
                    var y = origin.y - destination.top - destination.height / 2;
                    var animation = flying.animate([
                        { transform: 'translate(' + x + 'px,' + y + 'px) scale(.2)', opacity: .5 },
                        { transform: 'translate(0,0) scale(1)', opacity: 1 }
                    ], { duration: 420, delay: index * 60, easing: 'cubic-bezier(.2,.7,.2,1)', fill: 'both' });
                    animation.finished.then(cleanup, cleanup);
                }
                if (flying.decode) { flying.decode().then(start, cleanup); }
                else if (flying.complete) { start(); }
                else { flying.onload = start; flying.onerror = cleanup; }
            });
        });
    }

    var dragging = false;
    function setDragging(active) {
        dragging = active;
        document.body.classList.toggle('pz-comments-image-dragging', active);
    }
    document.addEventListener('dragend', function () { setDragging(false); });
    // Keep native drag feedback valid while animated cards move under the pointer.
    document.addEventListener('dragover', function (event) {
        if (!dragging || !event.dataTransfer) { return; }
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
    }, true);
    document.addEventListener('drop', function (event) {
        if (dragging) { event.preventDefault(); }
        setDragging(false);
    });
    function enableDragScroll(track, forceScroll) {
        var start = null;
        var suppressClick = false;
        track.querySelectorAll('a, img').forEach(function (item) { item.draggable = false; });
        track.addEventListener('dragstart', function (event) {
            event.preventDefault();
            if (forceScroll) { event.stopImmediatePropagation(); }
        }, true);
        track.addEventListener('pointerdown', function (event) {
            suppressClick = false;
            if (event.target.closest && event.target.closest('button')) { return; }
            if (event.button !== 0 || event.pointerType === 'touch' || track.scrollWidth <= track.clientWidth) { return; }
            start = { id: event.pointerId, x: event.clientX, scroll: track.scrollLeft, active: false };
            if (forceScroll) {
                event.preventDefault();
                event.stopPropagation();
                track.setPointerCapture(event.pointerId);
            }
        }, true);
        track.addEventListener('pointermove', function (event) {
            if (!start || start.id !== event.pointerId) { return; }
            var distance = event.clientX - start.x;
            if (!start.active) {
                if (Math.abs(distance) < 5) { return; }
                start.active = true;
                track.setPointerCapture(event.pointerId);
                track.classList.add('pz-comments-is-scrolling');
            }
            event.preventDefault();
            track.scrollLeft = start.scroll - distance;
            suppressClick = true;
        });
        function finish(event) {
            if (!start || start.id !== event.pointerId) { return; }
            var id = start.id;
            start = null;
            track.classList.remove('pz-comments-is-scrolling');
            if (track.hasPointerCapture(id)) { track.releasePointerCapture(id); }
            setTimeout(function () { suppressClick = false; }, 0);
        }
        track.addEventListener('pointerup', finish);
        track.addEventListener('pointercancel', finish);
        track.addEventListener('lostpointercapture', finish);
        track.addEventListener('pointerleave', function (event) {
            if (start && !start.active) { finish(event); }
        });
        track.addEventListener('click', function (event) {
            if (!suppressClick) { return; }
            event.preventDefault();
            event.stopPropagation();
        }, true);
    }

    function resizeThumbnail(image) {
        function resize() {
            if (!image.naturalWidth || !image.naturalHeight || !image.isConnected) { return; }
            var sourceUrl = image.currentSrc || image.src;
            if (/\.gif(?:[?#]|$)/i.test(sourceUrl)) { return; }
            var displaySize = image.getBoundingClientRect().width;
            var pixels = Math.round(displaySize * Math.min(window.devicePixelRatio || 1, 3));
            var side = Math.min(image.naturalWidth, image.naturalHeight);
            if (!pixels || side <= pixels) { return; }
            var source = image;
            var x = (image.naturalWidth - side) / 2;
            var y = (image.naturalHeight - side) / 2;
            try {
                var canvas;
                do {
                    var size = Math.max(pixels, Math.min(Math.floor(side / 2), pixels * 8));
                    canvas = document.createElement('canvas');
                    canvas.width = canvas.height = size;
                    var context = canvas.getContext('2d');
                    if (!context) { return; }
                    context.imageSmoothingEnabled = true;
                    context.imageSmoothingQuality = 'high';
                    context.drawImage(source, x, y, side, side, 0, 0, size, size);
                    source = canvas;
                    side = size;
                    x = y = 0;
                } while (side > pixels);
                canvas.toBlob(function (blob) {
                    if (!blob || !image.isConnected || image.src !== sourceUrl) { return; }
                    var url = URL.createObjectURL(blob);
                    image.src = url;
                    window.addEventListener('pagehide', function () { URL.revokeObjectURL(url); }, { once: true });
                }, 'image/png');
            } catch (error) {
                // Keep the original image if canvas access or encoding is unavailable.
            }
        }
        function schedule() {
            if (window.requestIdleCallback) { window.requestIdleCallback(resize, { timeout: 1000 }); }
            else { setTimeout(resize, 0); }
        }
        if (image.complete) { schedule(); }
        else { image.addEventListener('load', schedule, { once: true }); }
    }

    function updateScrollButtons(gallery, track, previous, next) {
        var style = getComputedStyle(gallery);
        var available = gallery.clientWidth - (parseFloat(style.paddingLeft) || 0) - (parseFloat(style.paddingRight) || 0);
        var overflow = track.scrollWidth > available + 1;
        var atStart = track.scrollLeft <= 1;
        var atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 1;
        [previous, next].forEach(function (button, index) {
            var hide = !overflow || (index === 0 ? atStart : atEnd);
            button.hidden = false;
            button.disabled = hide;
            button.classList.toggle('pz-comments-arrow-hidden', hide);
            button.setAttribute('aria-hidden', String(hide));
        });
    }

    function enablePressReorder(track, options) {
        var galleryUI = window.pzCommentsGallery;
        var gesture = null, dragged = null, previewOrder = null;
        var animator = galleryUI.createAnimator(track);
        function positions() { return animator.positions(); }
        function animatePositions(before) { animator.animate(before); }
        function cancelGesture() {
            if (!gesture) { return; }
            var state = gesture;
            gesture = null;
            clearTimeout(state.timer);
            if (state.floating) { state.floating.remove(); }
            if (state.card) {
                state.card.classList.remove(options.dragClass);
                if (state.display !== undefined) { state.card.style.display = state.display; }
            }
            track.classList.remove('pz-comments-is-scrolling');
            galleryUI.setDragging(false);
            if (track.hasPointerCapture(state.id)) { track.releasePointerCapture(state.id); }
            dragged = null;
            previewOrder = null;
        }
        track.addEventListener('dragstart', function (event) { event.preventDefault(); });
        track.addEventListener('contextmenu', function (event) {
            if (event.target.closest(options.cardSelector)) { event.preventDefault(); }
        });
        track.addEventListener('pointerdown', function (event) {
            if (event.button !== 0 || event.isPrimary === false || event.target.closest('button')) { return; }
            cancelGesture();
            var card = event.target.closest(options.cardSelector);
            if (card && !options.items().includes(card.previewFile || card)) { return; }
            var state = gesture = { id: event.pointerId, x: event.clientX, y: event.clientY, scroll: track.scrollLeft, card: card, mode: 'waiting' };
            track.setPointerCapture(event.pointerId);
            event.preventDefault();
            if (options.longPressReorder === true && card && typeof DataTransfer !== 'undefined') {
                state.timer = setTimeout(function () {
                    if (gesture !== state || state.mode !== 'waiting') { return; }
                    options.beforeLift();
                    state.mode = 'reordering';
                    state.display = card.style.display;
                    state.outside = false;
                    dragged = Array.from(track.children).indexOf(card);
                    previewOrder = options.items().map(function (file, index) { return index; });
                    var rect = card.querySelector('img').getBoundingClientRect();
                    state.offsetX = state.x - rect.left;
                    state.offsetY = state.y - rect.top;
                    var floating = state.floating = card.querySelector('img').cloneNode();
                    floating.className = 'pz-comments-floating-image';
                    floating.draggable = false;
                    floating.setAttribute('aria-hidden', 'true');
                    floating.style.width = rect.width + 'px';
                    floating.style.height = rect.height + 'px';
                    floating.style.left = rect.left + 'px';
                    floating.style.top = rect.top + 'px';
                    document.body.append(floating);
                    card.classList.add(options.dragClass);
                    if (event.pointerType === 'touch' && typeof navigator.vibrate === 'function') {
                        try { navigator.vibrate(20); } catch (error) { /* Haptics are optional. */ }
                    }
                    galleryUI.setDragging(true);
                }, 500);
            }
        });
        track.addEventListener('pointermove', function (event) {
            var state = gesture;
            if (!state || state.id !== event.pointerId) { return; }
            var dx = event.clientX - state.x, dy = event.clientY - state.y;
            if (state.mode === 'waiting') {
                var tolerance = event.pointerType === 'touch' ? 10 : 4;
                if (Math.hypot(dx, dy) < tolerance) { return; }
                clearTimeout(state.timer);
                state.mode = 'scrolling';
                track.classList.add('pz-comments-is-scrolling');
            }
            event.preventDefault();
            if (state.mode === 'scrolling') { track.scrollLeft = state.scroll - dx; return; }
            state.floating.style.left = event.clientX - state.offsetX + 'px';
            state.floating.style.top = event.clientY - state.offsetY + 'px';
            var box = track.getBoundingClientRect();
            var outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
            var returning = !outside && state.outside;
            var returnPositions = returning ? positions() : null;
            if (outside !== state.outside) {
                var before = positions();
                state.outside = outside;
                state.card.style.display = outside ? 'none' : state.display;
                state.floating.classList.toggle('pz-comments-remove-preview', outside);
                if (outside) { animatePositions(before); }
            }
            if (outside) { return; }
            if (event.clientX < box.left + 24) { track.scrollLeft -= 12; }
            else if (event.clientX > box.right - 24) { track.scrollLeft += 12; }
            var cards = Array.from(track.children);
            var position = galleryUI.itemIndex(track, cards, event.clientX);
            if (previewOrder.indexOf(dragged) === position) {
                if (returning) { animatePositions(returnPositions); }
                return;
            }
            var before = returning ? returnPositions : positions();
            previewOrder = cards.map(function (card, index) { return index; }).filter(function (index) { return index !== dragged; });
            previewOrder.splice(position, 0, dragged);
            previewOrder.forEach(function (index, order) { cards[index].style.order = order; });
            animatePositions(before);
            if (event.pointerType === 'touch' && typeof navigator.vibrate === 'function') {
                try { navigator.vibrate(5); } catch (error) { /* Haptics are optional. */ }
            }
        });
        track.addEventListener('pointerup', function (event) {
            if (!gesture || gesture.id !== event.pointerId) { return; }
            var box = track.getBoundingClientRect();
            var outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
            var remove = gesture.mode === 'reordering' && outside;
            var item = gesture.card && (gesture.card.previewFile || gesture.card);
            var reordered = gesture.mode === 'reordering' && !outside ? previewOrder.map(function (index) { return options.items()[index]; }) : null;
            cancelGesture();
            if (remove && options.remove) { options.remove(item); }
            else if (reordered) {
                options.commit(reordered);
                galleryUI.revealAddedImages(track, [item]);
            }
            else { options.refresh(); }
        });
        track.addEventListener('pointerleave', function (event) {
            if (gesture && gesture.mode === 'waiting') {
                cancelGesture();
                options.refresh();
            }
        });
        ['pointercancel', 'lostpointercapture'].forEach(function (type) {
            track.addEventListener(type, function (event) {
                if (!gesture || gesture.id !== event.pointerId) { return; }
                cancelGesture();
                options.refresh();
            });
        });

        return { cancel: cancelGesture, active: function () { return dragged !== null; } };
    }

    function revealAddedImages(track, files) {
        if (!files.length) { return; }
        requestAnimationFrame(function () {
            var cards = Array.from(track.children).filter(function (card) {
                return files.indexOf(card) !== -1 || files.indexOf(card.previewFile || card.imageFile) !== -1;
            });
            var last = cards[cards.length - 1];
            if (!last) { return; }
            var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            var behavior = reduced ? 'auto' : 'smooth';
            var maximum = Math.max(0, track.scrollWidth - track.clientWidth);
            var style = getComputedStyle(track);
            var paddingLeft = parseFloat(style.paddingLeft) || 0;
            var paddingRight = parseFloat(style.paddingRight) || 0;
            // Layout offsets exclude the temporary transforms used by reorder animations.
            var imageLeft = last.offsetLeft;
            var imageRight = imageLeft + last.offsetWidth;
            var leftInset = track.scrollLeft > 1 ? 38 : 0;
            var rightInset = track.scrollLeft < maximum - 1 ? 38 : 0;
            var visibleLeft = track.scrollLeft + paddingLeft + leftInset;
            var visibleRight = track.scrollLeft + track.clientWidth - paddingRight - rightInset;
            var left = track.scrollLeft;
            if (imageLeft < visibleLeft) { left = imageLeft - paddingLeft - leftInset; }
            else if (imageRight > visibleRight) { left = imageRight + paddingRight + rightInset - track.clientWidth; }
            left = Math.max(0, Math.min(maximum, left));
            track.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: behavior });
            if (Math.abs(left - track.scrollLeft) > 1) { track.scrollTo({ left: left, behavior: behavior }); }
        });
    }

    window.pzCommentsGallery = {
        revealAddedImages: revealAddedImages,
        enablePressReorder: enablePressReorder,
        updateScrollButtons: updateScrollButtons,
        resizeThumbnail: resizeThumbnail,
        enableDragScroll: enableDragScroll,
        setDragging: setDragging,
        pasteCaretPosition: pasteCaretPosition,
        animatePastedImages: animatePastedImages,
        createAnimator: function (track) {
            var animations = new WeakMap();
            function positions() {
                var result = new Map();
                Array.from(track.children).forEach(function (card) {
                    var rect = card.getBoundingClientRect();
                    if (rect.width > 0 && rect.height > 0) { result.set(card.previewFile || card, rect); }
                });
                return result;
            }
            function animatePositions(before) {
                var cards = Array.from(track.children);
                cards.forEach(function (card) {
                    var animation = animations.get(card);
                    if (animation) { animation.cancel(); }
                });
                if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
                cards.forEach(function (card) {
                    var previous = before.get(card.previewFile || card);
                    if (!previous || !card.animate) { return; }
                    var current = card.getBoundingClientRect();
                    if (!current.width || !current.height) { return; }
                    var x = previous.left - current.left;
                    var y = previous.top - current.top;
                    if (Math.abs(x) < 1 && Math.abs(y) < 1) { return; }
                    animations.set(card, card.animate([
                        { transform: 'translate(' + x + 'px,' + y + 'px)' },
                        { transform: 'translate(0,0)' }
                    ], { duration: 200, easing: 'ease-out' }));
                });
            }

            function cancel() {
                Array.from(track.children).forEach(function (card) {
                    var animation = animations.get(card);
                    if (animation) { animation.cancel(); }
                });
            }
            return { positions: positions, animate: animatePositions, cancel: cancel };
        },
        insertionIndex: function (track, cards, x) { return indexAt(track, cards, x, true); },
        itemIndex: function (track, cards, x) { return Math.min(Math.max(0, cards.length - 1), indexAt(track, cards, x, false)); },
        referenceAt: function (track, cards, x) { return cards[indexAt(track, cards, x, true)] || null; },
        hasDraggedImages: function (transfer) {
            if (!transfer || !Array.from(transfer.types || []).includes('Files')) { return false; }
            var files = Array.from(transfer.items || []).filter(function (item) { return item.kind === 'file'; });
            return !files.length || files.some(function (item) { return !item.type || item.type.indexOf('image/') === 0; });
        },
        createPlaceholder: function (className) {
            var placeholder = document.createElement('div');
            placeholder.className = className;
            placeholder.textContent = '+';
            placeholder.setAttribute('aria-hidden', 'true');
            return placeholder;
        },
        createRemoveButton: function (label, action, className) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = className;
            var symbol = document.createElement('span');
            symbol.textContent = '\u00d7';
            symbol.setAttribute('aria-hidden', 'true');
            button.append(symbol);
            button.title = label;
            button.setAttribute('aria-label', label);
            button.addEventListener('click', action);
            return button;
        }
    };
})();
