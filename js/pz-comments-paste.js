(function () {
    'use strict';
    var previews = new WeakMap();
    var galleryUI = window.pzCommentsGallery;

    function setupPreviews(form) {
        var fields = Array.from(form.querySelectorAll('.pz-comments-file'));
        var input = form.querySelector('textarea[name="comment"], textarea#comment');
        if (fields.length && !form.dataset.pzImageValidation) {
            form.dataset.pzImageValidation = '1';
            function validate(field) {
                if (!field.files.length) { return true; }
                var file = field.files[0];
                var duplicate = fields.some(function (other) {
                    return other !== field && other.files.length && other.files[0].name.toLowerCase() === file.name.toLowerCase();
                });
                if (duplicate || file.size > Number(field.dataset.maxSize)) {
                    var label = form.querySelector('.comment-form-image');
                    window.alert(duplicate ? label.dataset.duplicateError : field.dataset.sizeError);
                    field.value = '';
                    return false;
                }
                return true;
            }
            fields.forEach(function (field) { field.addEventListener('change', function () { validate(field); }); });
            form.addEventListener('submit', function (event) {
                if (!fields.every(validate)) { event.preventDefault(); }
            });
        }
        if (!fields.length || !input || form.dataset.pzImagePreviews) { return; }
        form.dataset.pzImagePreviews = '1';
        var selectButton = form.querySelector('.pz-comments-select-images');
        if (selectButton) {
            var picker = document.createElement('input');
            picker.type = 'file';
            picker.className = 'pz-comments-image-picker';
            picker.accept = 'image/*';
            picker.multiple = true;
            picker.hidden = true;
            form.append(picker);
            selectButton.addEventListener('click', function () {
                var empty = fields.find(function (field) { return !field.files.length; });
                if (!empty) {
                    var description = form.querySelector('.comment-form-image > span');
                    if (description) { window.alert(description.textContent); }
                    return;
                }
                if (typeof DataTransfer === 'undefined') { empty.click(); return; }
                picker.value = '';
                picker.click();
            });
            picker.addEventListener('change', function () {
                var added = attachImages(form, Array.from(picker.files || []).filter(function (file) { return file.type.indexOf('image/') === 0; }));
                galleryUI.revealAddedImages(track, added);
                picker.value = '';
            });
        }
        var gallery = document.createElement('div');
        gallery.className = 'pz-comments-attachment-preview';
        var previous = document.createElement('button');
        var next = document.createElement('button');
        previous.type = next.type = 'button';
        previous.textContent = '<';
        next.textContent = '>';
        var track = document.createElement('div');
        track.className = 'pz-comments-attachment-track';
        gallery.append(previous, track, next);
        var anchor = form.querySelector('.pz-comments-markdown-preview') || input;
        anchor.insertAdjacentElement('afterend', gallery);
        var thumbnails = new Map();
        var insertion = null;
        var animator = galleryUI.createAnimator(track);
        function positions() { return animator.positions(); }
        function animatePositions(before) { animator.animate(before); }
        var placeholder = galleryUI.createPlaceholder('pz-comments-attachment-card pz-comments-attachment-placeholder');
        function clearInsertion(animate) {
            var before = animate === false ? null : positions();
            placeholder.remove();
            insertion = null;
            gallery.hidden = !selected().length;
            Array.from(track.children).forEach(function (card) { card.style.order = ''; });
            if (before) { animatePositions(before); }
        }
        previews.set(form, {
            gallery: gallery,
            sync: sync,
            position: function () { return insertion; },
            clear: clearInsertion,
            preview: function (x) {
                if (pressController && pressController.active()) { return; }
                var cards = Array.from(track.children).filter(function (card) { return card !== placeholder; });
                gallery.hidden = false;
                var position = galleryUI.insertionIndex(track, cards, x);
                if (position === insertion) { return; }
                var before = positions();
                insertion = position;
                cards.forEach(function (card, index) { card.style.order = index < insertion ? index : index + 1; });
                placeholder.style.order = insertion;
                track.append(placeholder);
                buttons();
                animatePositions(before);
            }
        });
        function selected() {
            return fields.filter(function (field) { return field.files.length; }).map(function (field) { return field.files[0]; });
        }
        function sync(files) {
            fields.forEach(function (field, index) {
                if (files[index]) {
                    var transfer = new DataTransfer();
                    transfer.items.add(files[index]);
                    field.files = transfer.files;
                } else { field.value = ''; }
            });
            render();
            form.dispatchEvent(new Event('change', { bubbles: true }));
        }
        function buttons() {
            galleryUI.updateScrollButtons(gallery, track, previous, next);
        }
        function render() {
            if (pressController) { pressController.cancel(); }
            var before = positions();
            clearInsertion(false);
            var files = selected();
            thumbnails.forEach(function (entry, file) {
                if (files.indexOf(file) !== -1) { return; }
                entry.card.remove();
                URL.revokeObjectURL(entry.url);
                thumbnails.delete(file);
            });
            gallery.hidden = !files.length;
            files.forEach(function (file, index) {
                var entry = thumbnails.get(file);
                if (!entry) {
                    var card = document.createElement('div');
                    card.className = 'pz-comments-attachment-card';
                    card.previewFile = file;
                    card.draggable = false;
                    var image = document.createElement('img');
                    var url = URL.createObjectURL(file);
                    image.src = url;
                    image.alt = file.name;
                    image.draggable = false;
                    var remove = galleryUI.createRemoveButton('\u00d7 ' + file.name, function () {
                        var current = selected();
                        var position = current.indexOf(file);
                        if (position === -1) { return; }
                        current.splice(position, 1);
                        if (typeof DataTransfer === 'undefined') {
                            fields.filter(function (field) { return field.files.length; })[position].value = '';
                            render();
                        } else { sync(current); }
                    }, 'pz-comments-attachment-remove');
                    card.append(image, remove);
                    entry = { card: card, url: url };
                    thumbnails.set(file, entry);
                }
                if (track.children[index] !== entry.card) {
                    track.insertBefore(entry.card, track.children[index] || null);
                }
            });
            animatePositions(before);
            requestAnimationFrame(buttons);
        }
        var pressController = galleryUI.enablePressReorder(track, {
            longPressReorder: true,
            cardSelector: '.pz-comments-attachment-card',
            dragClass: 'pz-comments-attachment-dragging',
            items: selected,
            beforeLift: function () { clearInsertion(); },
            commit: sync,
            remove: function (file) { sync(selected().filter(function (item) { return item !== file; })); },
            refresh: render
        });
        previous.addEventListener('click', function () { track.scrollBy({ left: -212, behavior: 'smooth' }); });
        next.addEventListener('click', function () { track.scrollBy({ left: 212, behavior: 'smooth' }); });
        track.addEventListener('scroll', buttons);
        if (window.ResizeObserver) { new ResizeObserver(buttons).observe(track); }
        fields.forEach(function (field) { field.addEventListener('change', render); });
        form.addEventListener('reset', function () { setTimeout(render, 0); });
        render();
    }

    function setup() {
        document.querySelectorAll('form').forEach(setupPreviews);
        document.querySelectorAll('.pz-comments-saved-gallery').forEach(function (gallery) {
            var track = gallery.querySelector('.pz-comments-saved-track');
            galleryUI.enableDragScroll(track);
            if (window.pzCommentsImageSettings && window.pzCommentsImageSettings.smoothResize === true) {
                track.querySelectorAll('img').forEach(galleryUI.resizeThumbnail);
            }
            var previous = gallery.querySelector('.pz-comments-gallery-previous');
            var next = gallery.querySelector('.pz-comments-gallery-next');
            function buttons() {
                galleryUI.updateScrollButtons(gallery, track, previous, next);
            }
            previous.addEventListener('click', function () { track.scrollBy({ left: -212, behavior: 'smooth' }); });
            next.addEventListener('click', function () { track.scrollBy({ left: 212, behavior: 'smooth' }); });
            track.addEventListener('scroll', buttons);
            if (window.ResizeObserver) { new ResizeObserver(buttons).observe(track); }
            buttons();
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', setup); }
    else { setup(); }

    function attachmentForm(event) {
        var input = event.target;
        if (!input.closest || !input.closest('textarea[name="comment"], textarea#comment, .pz-comments-markdown-preview, .pz-comments-attachment-preview')) { return null; }
        var form = input.closest('form');
        return form && form.querySelector('.pz-comments-file') ? form : null;
    }

    function dropForm(event) {
        var target = event.target;
        if (!target.closest) { return null; }
        var form = target.closest('form');
        if (!form) {
            var respond = target.closest('.comment-respond');
            form = respond && respond.querySelector('form');
        }
        return form && form.querySelector('.pz-comments-file') ? form : null;
    }

    function attachImages(form, images, position) {
        var fields = Array.from(form.querySelectorAll('.pz-comments-file'));
        var original = fields.filter(function (field) { return field.files.length; }).map(function (field) { return field.files[0]; });
        var added = [];
        images.forEach(function (file) {
            var limit = fields[0] && Number(fields[0].dataset.maxSize);
            if (limit && file.size > limit) {
                window.alert(fields[0].dataset.sizeError);
                return;
            }
            var field = fields.find(function (candidate) { return !candidate.files.length; });
            if (!field) {
                var label = form.querySelector('.comment-form-image > span');
                if (label) { alert(label.textContent); }
                return;
            }
            var names = fields.filter(function (candidate) { return candidate.files.length; }).map(function (candidate) {
                return candidate.files[0].name.toLowerCase();
            });
            var name = file.name || 'clipboard.png';
            var dot = name.lastIndexOf('.');
            var stem = dot > 0 ? name.slice(0, dot) : name;
            var extension = dot > 0 ? name.slice(dot) : '';
            var suffix = 2;
            while (names.indexOf(name.toLowerCase()) !== -1) {
                name = stem + '-' + suffix++ + extension;
            }
            if (name !== file.name) {
                file = new File([file], name, { type: file.type, lastModified: file.lastModified });
            }
            var transfer = new DataTransfer();
            transfer.items.add(file);
            field.files = transfer.files;
            field.dispatchEvent(new Event('change', { bubbles: true }));
            if (field.files.length) { added.push(field.files[0]); }
        });
        if (position !== undefined && position !== null && added.length && previews.has(form)) {
            original.splice.apply(original, [position, 0].concat(added));
            previews.get(form).sync(original);
        }
        return added;
    }

    document.addEventListener('paste', function (event) {
        var form = attachmentForm(event);
        if (!form || !event.clipboardData || typeof DataTransfer === 'undefined') { return; }
        var images = Array.from(event.clipboardData.items || []).filter(function (item) {
            return item.kind === 'file' && item.type.indexOf('image/') === 0;
        }).map(function (item) { return item.getAsFile(); }).filter(Boolean);
        if (!images.length) { return; }
        event.preventDefault();
        var origin = galleryUI.pasteCaretPosition(event.target, form);
        var added = attachImages(form, images);
        var controller = previews.get(form);
        if (controller) { galleryUI.animatePastedImages(controller.gallery.querySelector('.pz-comments-attachment-track'), added, origin); }
    });

    document.addEventListener('dragover', function (event) {
        var form = dropForm(event);
        if (!form || typeof DataTransfer === 'undefined' || !galleryUI.hasDraggedImages(event.dataTransfer)) {
            clearDropHighlight();
            return;
        }
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
        var controller = previews.get(form);
        if (!controller) { return; }
        var gallery = event.target.closest('.pz-comments-attachment-preview');
        var area = controller.gallery;
        document.querySelectorAll('.pz-comments-attachment-drop-active').forEach(function (otherArea) {
            if (otherArea !== area) { clearDropArea(otherArea); }
        });
        area.classList.add('pz-comments-attachment-drop-active');
        controller.preview(gallery ? event.clientX : null);
    });

    document.addEventListener('dragleave', function (event) {
        var form = dropForm(event);
        var controller = form && previews.get(form);
        var scope = form && (form.closest('.comment-respond') || form);
        if (controller && (!event.relatedTarget || !scope.contains(event.relatedTarget))) {
            clearDropArea(controller.gallery);
        }
    });

    function clearDropArea(area) {
        area.classList.remove('pz-comments-attachment-drop-active');
        var form = dropForm({ target: area });
        var controller = form && previews.get(form);
        if (controller) { controller.clear(); }
    }

    function clearDropHighlight() {
        document.querySelectorAll('.pz-comments-attachment-drop-active').forEach(clearDropArea);
    }
    document.addEventListener('dragend', clearDropHighlight);

    document.addEventListener('drop', function (event) {
        var form = dropForm(event);
        var controller = form && previews.get(form);
        var inGallery = event.target.closest && event.target.closest('.pz-comments-attachment-preview');
        var position = controller && inGallery ? controller.position() : null;
        clearDropHighlight();
        if (!form || !event.dataTransfer || typeof DataTransfer === 'undefined') { return; }
        var files = Array.from(event.dataTransfer.files || []);
        if (!files.length) { return; }
        event.preventDefault();
        var added = attachImages(form, files.filter(function (file) { return file.type.indexOf('image/') === 0; }), position);
        if (controller) { galleryUI.revealAddedImages(controller.gallery.querySelector('.pz-comments-attachment-track'), added); }
    });
})();
