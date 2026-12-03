(function () {
    'use strict';
    var labels = window.pzCommentsAdminImages || {};
    var galleryUI = window.pzCommentsGallery;
    function setup(area) {
        if (typeof DataTransfer === 'undefined') { return; }
        var track = area.querySelector('.pz-comments-admin-image-track');
        var animator = galleryUI.createAnimator(track);
        var navigation = document.createElement('div');
        navigation.className = 'pz-comments-admin-image-navigation';
        track.parentNode.insertBefore(navigation, track);
        navigation.append(track);
        function arrow(text, label, direction) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'pz-comments-admin-scroll-button';
            button.textContent = text;
            button.setAttribute('aria-label', label);
            button.addEventListener('click', function () {
                var size = parseFloat(getComputedStyle(track).getPropertyValue('--pz-comments-image-size')) || 144;
                track.scrollBy({ left: direction * (size + 12), behavior: 'smooth' });
            });
            navigation.append(button);
            return button;
        }
        var previous = arrow('<', labels.scrollLeft, -1);
        var next = arrow('>', labels.scrollRight, 1);
        previous.classList.add('pz-comments-admin-scroll-previous');
        next.classList.add('pz-comments-admin-scroll-next');
        function updateArrows() { galleryUI.updateScrollButtons(navigation, track, previous, next); }
        track.addEventListener('scroll', updateArrows);
        if (window.ResizeObserver) { new ResizeObserver(updateArrows).observe(track); }
        var dropZone = area.closest('#wpbody, .wpbody') || area;
        var picker = area.querySelector('input[name="pz_comments_add[]"]');
        var order = area.querySelector('input[name="pz_comments_image_order"]');
        var removed = area.querySelector('.pz-comments-admin-removed');
        var message = area.querySelector('.pz-comments-admin-image-message');
        var maximum = Number(area.dataset.maxFiles);
        var maxBytes = Number(area.dataset.maxBytes);
        var temporaryUrls = new Map();
        var placeholder = galleryUI.createPlaceholder('pz-comments-admin-image-placeholder');
        function cards() { return Array.from(track.querySelectorAll('.pz-comments-admin-image-card')); }
        function sync() {
            var transfer = new DataTransfer();
            var ids = [];
            var current = cards();
            current.forEach(function (card, index) {
                if (card.imageFile) {
                    ids.push('new:' + transfer.files.length);
                    transfer.items.add(card.imageFile);
                } else { ids.push(card.dataset.imageId); }
            });
            picker.files = transfer.files;
            order.value = JSON.stringify(ids);
            requestAnimationFrame(updateArrows);
        }
        function previewFile(card, file) {
            var previous = temporaryUrls.get(card);
            if (previous) { URL.revokeObjectURL(previous); }
            var url = URL.createObjectURL(file);
            temporaryUrls.set(card, url);
            card.querySelector('img').src = url;
            var name = card.querySelector('.pz-comments-admin-image-name');
            name.textContent = name.title = file.name;
        }
        function removeCard(card) {
            var field = card.querySelector('input[name="pz_comments_remove[]"]');
            if (field) { field.disabled = false; removed.append(card); }
            else { card.remove(); }
            var url = temporaryUrls.get(card);
            if (url) { URL.revokeObjectURL(url); temporaryUrls.delete(card); }
            cards().forEach(function (item) { item.style.order = ''; });
            sync();
        }
        function decorate(card) {
            card.draggable = false;
            var link = card.querySelector('a');
            if (link) { link.draggable = false; }
            var remove = galleryUI.createRemoveButton(labels.remove, function () { removeCard(card); }, 'button pz-comments-admin-image-remove');
            card.append(remove);
        }
        function showSizeError() {
            message.textContent = '';
            window.alert(labels.size);
        }
        function addFiles(files, before) {
            var added = [];
            message.textContent = '';
            files.forEach(function (file) {
                if (file.size > maxBytes) { showSizeError(); return; }
                if (cards().length >= maximum) { message.textContent = labels.limit; return; }
                if (file.type.indexOf('image/') !== 0) { message.textContent = labels.type; return; }
                var card = document.createElement('div');
                card.className = 'pz-comments-admin-image-card';
                card.imageFile = file;
                var image = document.createElement('img');
                image.draggable = false;
                image.alt = file.name;
                var name = document.createElement('div');
                name.className = 'pz-comments-admin-image-name';
                card.append(image, name);
                track.insertBefore(card, before && before.parentNode === track ? before : null);
                previewFile(card, file);
                decorate(card);
                added.push(file);
            });
            sync();
            return added;
        }
        function clearDrop() {
            var before = placeholder.parentNode === track ? animator.positions() : null;
            placeholder.remove();
            track.classList.remove('pz-comments-admin-image-drop-active');
            if (before) { animator.animate(before); }
        }
        function dropReference(event) {
            return galleryUI.referenceAt(track, cards(), event.clientX);
        }
        galleryUI.enablePressReorder(track, {
            longPressReorder: true,
            cardSelector: '.pz-comments-admin-image-card',
            dragClass: 'pz-comments-admin-image-dragging',
            items: cards,
            beforeLift: clearDrop,
            remove: removeCard,
            commit: function (ordered) {
                ordered.forEach(function (card) { card.style.order = ''; track.append(card); });
                sync();
            },
            refresh: function () {
                cards().forEach(function (card) { card.style.order = ''; });
                sync();
            }
        });
        cards().forEach(decorate);
        var selectButton = area.querySelector('.pz-comments-admin-select-images');
        var chooser = document.createElement('input');
        chooser.type = 'file';
        chooser.accept = 'image/*';
        chooser.multiple = true;
        chooser.hidden = true;
        area.append(chooser);
        if (selectButton) {
            selectButton.addEventListener('click', function () { chooser.value = ''; chooser.click(); });
            chooser.addEventListener('change', function () {
                var added = addFiles(Array.from(chooser.files || []), null);
                galleryUI.revealAddedImages(track, added);
                chooser.value = '';
            });
        }
        dropZone.addEventListener('dragover', function (event) {
            if (!galleryUI.hasDraggedImages(event.dataTransfer)) { clearDrop(); return; }
            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
            track.classList.add('pz-comments-admin-image-drop-active');
            if (event.target !== placeholder) {
                var reference = track.contains(event.target) ? dropReference(event) : null;
                if (placeholder.parentNode !== track || placeholder.nextElementSibling !== reference) {
                    var before = animator.positions();
                    track.insertBefore(placeholder, reference);
                    animator.animate(before);
                }
            }
        });
        dropZone.addEventListener('dragleave', function (event) {
            if (!event.relatedTarget || !dropZone.contains(event.relatedTarget)) { clearDrop(); }
        });
        dropZone.addEventListener('drop', function (event) {
            var files = Array.from(event.dataTransfer ? event.dataTransfer.files || [] : []).filter(function (file) { return file.type.indexOf('image/') === 0; });
            var reference = track.contains(event.target) ? (placeholder.parentNode === track ? placeholder.nextElementSibling : dropReference(event)) : null;
            clearDrop();
            if (!files.length) { return; }
            event.preventDefault();
            var added = addFiles(files, reference);
            galleryUI.revealAddedImages(track, added);
        });
        document.addEventListener('dragend', clearDrop);
        var form = area.closest('form');
        form.addEventListener('submit', sync);
        form.addEventListener('paste', function (event) {
            if (!event.target.closest || !event.target.closest('textarea#content, .pz-comments-markdown-preview, .pz-comments-admin-images') || !event.clipboardData) { return; }
            var images = Array.from(event.clipboardData.items || []).filter(function (item) {
                return item.kind === 'file' && item.type.indexOf('image/') === 0;
            }).map(function (item) { return item.getAsFile(); }).filter(Boolean);
            if (!images.length) { return; }
            event.preventDefault();
            var origin = galleryUI.pasteCaretPosition(event.target, form);
            var added = addFiles(images, null);
            galleryUI.animatePastedImages(track, added, origin);
        });
        window.addEventListener('pagehide', function () { temporaryUrls.forEach(function (url) { URL.revokeObjectURL(url); }); });
        sync();
    }
    function init() { document.querySelectorAll('.pz-comments-admin-images').forEach(setup); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); }
    else { init(); }
})();
