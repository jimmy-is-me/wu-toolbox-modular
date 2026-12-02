(function () {
    'use strict';
    var config = document.getElementById('wutm-minimal-cursor-css');
    if (!config || typeof HTMLElement.prototype.showPopover !== 'function') return;

    var root = document.documentElement;
    var preview = config.hasAttribute('data-preview') && document.querySelector('.wutm-cursor-preview');
    if (config.hasAttribute('data-preview') && !preview) return;
    var scope = preview || root;
    var mouse = window.matchMedia('(hover:hover) and (pointer:fine)');
    var reduced = window.matchMedia('(prefers-reduced-motion:reduce)');
    var cursor, ring, dot, point, ringPoint, previousTime;
    var frame = 0;
    var fieldTarget, fieldStyle;
    function restoreField() {
        if (!fieldTarget) return;
        if (fieldStyle.value) fieldTarget.style.setProperty('cursor', fieldStyle.value, fieldStyle.priority);
        else fieldTarget.style.removeProperty('cursor');
        fieldTarget = null;
    }
    function keepFieldCursor(target) {
        if (fieldTarget === target) return;
        restoreField();
        if (!target.closest('input,textarea,select,[contenteditable]:not([contenteditable="false"])')) return;
        fieldTarget = target;
        fieldStyle = {value:target.style.getPropertyValue('cursor'), priority:target.style.getPropertyPriority('cursor')};
        // Only the pointer style changes. Native caret, typing and selection remain intact.
        target.style.setProperty('cursor', 'none', 'important');
    }
    var clickable = 'a[href],button,[role="button"],summary,label[for],input[type="button"],input[type="submit"],input[type="reset"],input[type="checkbox"],input[type="radio"],.wp-block-button__link,.wp-element-button,.ct-button';
    var native = 'iframe,embed,object';

    function syncScale() {
        if (!cursor) return;
        var rootZoom = parseFloat(getComputedStyle(root).zoom) || 1;
        var bodyZoom = parseFloat(getComputedStyle(document.body).zoom) || 1;
        cursor.style.zoom = String(1 / (rootZoom * bodyZoom));
    }

    function hide() {
        restoreField();
        if (frame) cancelAnimationFrame(frame);
        frame = 0;
        point = ringPoint = null;
        scope.classList.remove('wutm-cursor-enabled', 'wutm-cursor-visible');
        if (cursor) cursor.classList.remove('wutm-cursor-hover');
    }

    function mount(target, raise) {
        var host = target.closest('dialog[open], [popover]:popover-open') || preview || document.body;
        if (!cursor) {
            cursor = document.createElement('span');
            cursor.id = 'wutm-minimal-cursor';
            cursor.setAttribute('aria-hidden', 'true');
            cursor.setAttribute('popover', 'manual');
            cursor.innerHTML = '<i class="wutm-cursor-ring"></i><i class="wutm-cursor-dot"></i>';
            host.appendChild(cursor);
            ring = cursor.firstElementChild;
            dot = cursor.lastElementChild;
            cursor.addEventListener('toggle', function (event) {
                if (event.newState === 'closed' && !cursor.matches(':popover-open')) hide();
            });
            syncScale();
            var inlineZoom = root.style.zoom + '|' + document.body.style.zoom;
            var observer = new MutationObserver(function () {
                var next = root.style.zoom + '|' + document.body.style.zoom;
                if (next !== inlineZoom) { inlineZoom = next; hide(); syncScale(); }
            });
            observer.observe(root, { attributes:true, attributeFilter:['style'] });
            observer.observe(document.body, { attributes:true, attributeFilter:['style'] });
        }
        try {
            if (cursor.parentElement !== host || raise) {
                if (cursor.matches(':popover-open')) cursor.hidePopover();
                if (cursor.parentElement !== host) host.appendChild(cursor);
            }
            if (!cursor.matches(':popover-open')) cursor.showPopover();
        } catch (error) {
            return false;
        }
        return cursor.matches(':popover-open');
    }

    function paint(element, position) {
        element.style.transform = 'translate3d(' + position.x + 'px,' + position.y + 'px,0) translate(-50%,-50%)';
    }

    function animate(time) {
        frame = 0;
        if (!point) return;
        var amount = 1 - Math.exp(-Math.max(0, time - previousTime) / 42);
        previousTime = time;
        ringPoint.x += (point.x - ringPoint.x) * amount;
        ringPoint.y += (point.y - ringPoint.y) * amount;
        if (Math.hypot(point.x - ringPoint.x, point.y - ringPoint.y) <= 0.1) {
            ringPoint = { x:point.x, y:point.y };
        } else {
            frame = requestAnimationFrame(animate);
        }
        paint(ring, ringPoint);
    }

    function canTrack(target) {
        return target && target.closest && (!preview || preview.contains(target)) && !target.closest(native);
    }

    function track(event, raise) {
        if (!mouse.matches || event.pointerType !== 'mouse' || document.hidden || document.fullscreenElement
            || !canTrack(event.target) || !mount(event.target, raise === true)) {
            hide();
            return;
        }
        keepFieldCursor(event.target);
        var samples = event.getCoalescedEvents ? event.getCoalescedEvents() : [];
        var last = samples.length ? samples[samples.length - 1] : event;
        point = { x:last.clientX, y:last.clientY };
        paint(dot, point);
        cursor.classList.toggle('wutm-cursor-hover', !!event.target.closest(clickable));
        if (!ringPoint || reduced.matches) {
            ringPoint = { x:point.x, y:point.y };
            paint(ring, ringPoint);
        } else if (!frame && (point.x !== ringPoint.x || point.y !== ringPoint.y)) {
            previousTime = performance.now();
            frame = requestAnimationFrame(animate);
        }
        scope.classList.add('wutm-cursor-visible', 'wutm-cursor-enabled');
    }

    if (preview) {
        ['ring', 'dot', 'hover'].forEach(function (key) {
            var field = document.getElementById('wutm-cursor-' + key);
            if (!field) return;
            function color() { preview.style.setProperty('--cursor-' + key, field.value); }
            field.addEventListener('input', color);
            color();
        });
    }
    // Newly opened top-layer elements can cover an already visible cursor.
    var layerFrame = 0;
    function refreshLayer() {
        if (!point || layerFrame) return;
        layerFrame = requestAnimationFrame(function () {
            layerFrame = 0;
            if (!point) return;
            var target = document.elementFromPoint(point.x, point.y);
            track({target:target, clientX:point.x, clientY:point.y, pointerType:'mouse'}, true);
        });
    }
    document.addEventListener('toggle', function (event) {
        if (event.target !== cursor && event.target.matches('dialog,[popover]')) refreshLayer();
    }, true);
    new MutationObserver(function (records) {
        if (records.some(function (record) { return record.target.matches('dialog'); })) refreshLayer();
    }).observe(document.documentElement, {subtree:true, attributes:true, attributeFilter:['open']});

    document.addEventListener('pointermove', track, { passive:true, capture:true });
    document.addEventListener('pointerover', track, { passive:true, capture:true });
    document.addEventListener('pointerout', function (event) {
        if (!canTrack(event.relatedTarget)) hide();
    }, { passive:true, capture:true });
    ['pointercancel', 'mouseleave', 'dragstart', 'visibilitychange', 'fullscreenchange'].forEach(function (name) {
        document.addEventListener(name, hide, { passive:true });
    });
    document.addEventListener('pointerdown', function (event) {
        if (event.pointerType !== 'mouse') hide();
    }, { passive:true, capture:true });
    window.addEventListener('blur', hide);
    window.addEventListener('resize', function () { hide(); syncScale(); }, { passive:true });
    window.addEventListener('pageshow', hide);
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', hide, { passive:true });
        window.visualViewport.addEventListener('scroll', hide, { passive:true });
    }
    if (mouse.addEventListener) mouse.addEventListener('change', hide);
    else if (mouse.addListener) mouse.addListener(hide);
    function motionChanged() {
        if (!reduced.matches || !point) return;
        if (frame) cancelAnimationFrame(frame);
        frame = 0;
        ringPoint = { x:point.x, y:point.y };
        paint(ring, ringPoint);
    }
    if (reduced.addEventListener) reduced.addEventListener('change', motionChanged);
    else if (reduced.addListener) reduced.addListener(motionChanged);
})();
