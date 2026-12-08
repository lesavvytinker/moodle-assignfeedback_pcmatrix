// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * PC matrix in the grader: evidence viewer in the left-hand review panel, and criteria
 * claimed for the selected file shown at the top of the matrix.
 *
 * Accessibility:
 * - Tiles only move when the assessor picks a file; the change is announced in a live region.
 * - Other criteria sit in a native <details> element (keyboard and screen reader friendly).
 * - File tabs follow the ARIA tabs pattern (arrow keys, Home, End).
 *
 * @module     assignfeedback_pcmatrix/grader
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['mod_assign/grading_review_panel'], function(ReviewPanel) {

    /**
     * Replace {name} style placeholders.
     *
     * @param {String} template
     * @param {Object} values
     * @return {String}
     */
    var fill = function(template, values) {
        return template.replace(/\{(\w+)\}/g, function(match, key) {
            return Object.prototype.hasOwnProperty.call(values, key) ? values[key] : match;
        });
    };

    /**
     * Start the matrix behaviour for one grading form.
     *
     * @param {String} rootId Id of the matrix wrapper.
     * @param {Boolean} useReviewPanel Whether to put the evidence viewer in the review panel.
     */
    var init = function(rootId, useReviewPanel) {
        var root = document.getElementById(rootId);
        if (!root || root.dataset.pcmReady) {
            return;
        }
        root.dataset.pcmReady = '1';

        var config = JSON.parse(root.dataset.config || '{}');
        var str = config.strings || {};
        var files = config.files || [];
        var claims = config.claims || {};

        var live = root.querySelector('[data-region="pcm-live"]');
        var select = root.querySelector('[data-region="pcm-file-select"]');
        var claimedGrid = root.querySelector('[data-region="pcm-claimed-grid"]');
        var claimedHeading = root.querySelector('[data-region="pcm-claimed-heading"]');
        var claimedEmpty = root.querySelector('[data-region="pcm-claimed-empty"]');
        var others = root.querySelector('[data-region="pcm-others"]');
        var othersSummary = root.querySelector('[data-region="pcm-others-summary"]');
        var search = root.querySelector('[data-region="pcm-search"]');

        var tiles = {};
        root.querySelectorAll('[data-pcm-tile]').forEach(function(tile) {
            tiles[tile.dataset.pcmTile] = tile;
        });
        var anchors = {};
        var order = [];
        root.querySelectorAll('[data-pcm-anchor]').forEach(function(anchor) {
            anchors[anchor.dataset.pcmAnchor] = anchor;
            order.push(anchor.dataset.pcmAnchor);
        });

        var current = '';
        var viewer = null;

        var announce = function(text) {
            if (!live) {
                return;
            }
            // Clear first so the same message is read again.
            live.textContent = '';
            window.setTimeout(function() {
                live.textContent = text;
            }, 50);
        };

        var fileByKey = function(key) {
            for (var i = 0; i < files.length; i++) {
                if (files[i].key === key) {
                    return files[i];
                }
            }
            return null;
        };

        var updateGroups = function() {
            if (!others) {
                return;
            }
            others.querySelectorAll('[data-region="pcm-group"]').forEach(function(group) {
                var visible = Array.prototype.some.call(group.querySelectorAll('[data-pcm-tile]'), function(tile) {
                    return !tile.hidden;
                });
                group.hidden = !visible;
            });
        };

        var applySearch = function(speak) {
            if (!search || !others) {
                return;
            }
            var term = search.value.trim().toLowerCase();
            var count = 0;
            others.querySelectorAll('[data-pcm-tile]').forEach(function(tile) {
                var match = !term || (tile.dataset.search || '').indexOf(term) !== -1;
                tile.hidden = !match;
                if (match) {
                    count++;
                }
            });
            updateGroups();
            if (speak && term) {
                announce(fill(str.searchresult || '{count}', {count: count}));
            }
        };

        /**
         * Show the criteria claimed for a file ('' = every claimed criterion) at the top.
         *
         * @param {String} key
         * @param {Boolean} speak
         */
        var showClaims = function(key, speak) {
            current = key;
            if (!claimedGrid) {
                return;
            }
            // Send every tile home first, then bring the claimed ones up, in their usual order.
            order.forEach(function(id) {
                var anchor = anchors[id];
                anchor.parentNode.insertBefore(tiles[id], anchor.nextSibling);
            });
            var ids = key === '' ? (config.allclaimed || []) : (claims[key] || []);
            var wanted = {};
            ids.forEach(function(id) {
                wanted[String(id)] = true;
            });
            var moved = 0;
            order.forEach(function(id) {
                if (wanted[id] && tiles[id]) {
                    tiles[id].hidden = false;
                    claimedGrid.appendChild(tiles[id]);
                    moved++;
                }
            });

            var heading = key === ''
                ? fill(str.claimedallheading || '', {count: moved})
                : fill(str.claimedfor || '', {name: key, count: moved});
            if (claimedHeading) {
                claimedHeading.textContent = heading;
            }
            if (claimedEmpty) {
                claimedEmpty.hidden = moved > 0;
            }
            if (othersSummary) {
                othersSummary.textContent = fill(str.others || '', {count: order.length - moved});
            }
            if (select && select.value !== key) {
                select.value = key;
            }
            applySearch(false);
            if (speak) {
                announce(heading);
            }
        };

        // ---- Evidence viewer (left-hand review panel). ----

        var renderFile = function(file) {
            if (!viewer) {
                return;
            }
            var body = viewer.querySelector('[data-region="pcm-viewer-body"]');
            var download = viewer.querySelector('[data-region="pcm-viewer-download"]');
            var tools = viewer.querySelector('[data-region="pcm-viewer-tools"]');
            body.innerHTML = '';
            tools.innerHTML = '';
            tools.hidden = true;
            body.classList.remove('pcm-viewer-body-image');
            if (imageResizeObserver) {
                imageResizeObserver.disconnect();
                imageResizeObserver = null;
            }
            if (!file) {
                var none = document.createElement('p');
                none.className = 'pcm-viewer-message';
                none.textContent = str.nofiles || '';
                body.appendChild(none);
                download.hidden = true;
                return;
            }
            download.hidden = false;
            download.href = file.download;
            download.textContent = (str.download || 'Download') + ': ' + file.name;
            if (file.type === 'pdf') {
                var frame = document.createElement('iframe');
                frame.src = file.preview;
                frame.title = file.name;
                frame.className = 'pcm-viewer-frame';
                body.appendChild(frame);
            } else if (file.type === 'image') {
                buildImageViewer(body, tools, file);
            } else {
                var message = document.createElement('p');
                message.className = 'pcm-viewer-message';
                message.textContent = str.nopreview || '';
                body.appendChild(message);
            }
        };

        // ---- Image viewer: fit to panel, zoom, rotate, drag to pan. ----

        var imageResizeObserver = null;
        var ZOOM_STEP = 1.25;
        var ZOOM_MIN = 0.1;
        var ZOOM_MAX = 8;

        /**
         * Show an image with fit, zoom and rotate controls.
         *
         * @param {HTMLElement} body Scrollable area for the image.
         * @param {HTMLElement} tools Toolbar slot.
         * @param {Object} file
         */
        var buildImageViewer = function(body, tools, file) {
            var state = {fit: true, scale: 1, rotation: 0};
            body.classList.add('pcm-viewer-body-image');

            var stage = document.createElement('div');
            stage.className = 'pcm-viewer-stage';
            var img = document.createElement('img');
            img.alt = file.name;
            img.className = 'pcm-viewer-image';
            img.draggable = false;
            stage.appendChild(img);
            body.appendChild(stage);

            tools.hidden = false;
            tools.setAttribute('role', 'toolbar');
            tools.setAttribute('aria-label', str.imagetools || 'Image controls');
            tools.setAttribute('aria-controls', body.id);

            var level = document.createElement('span');
            level.className = 'pcm-viewer-zoomlevel';
            level.setAttribute('aria-live', 'polite');

            var button = function(label, text, handler) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'btn btn-secondary btn-sm pcm-viewer-tool';
                b.setAttribute('aria-label', label);
                b.title = label;
                b.textContent = text;
                b.addEventListener('click', handler);
                tools.appendChild(b);
                return b;
            };

            var natural = function() {
                return {w: img.naturalWidth || 1, h: img.naturalHeight || 1};
            };

            var fitScale = function() {
                var n = natural();
                var sideways = state.rotation % 180 !== 0;
                var w = sideways ? n.h : n.w;
                var h = sideways ? n.w : n.h;
                var availW = Math.max(body.clientWidth - 16, 50);
                var availH = Math.max(body.clientHeight - 16, 50);
                return Math.min(availW / w, availH / h);
            };

            var render = function(keepCentre) {
                if (!img.naturalWidth) {
                    return;
                }
                var centreX = 0;
                var centreY = 0;
                if (keepCentre) {
                    centreX = (body.scrollLeft + body.clientWidth / 2) / Math.max(body.scrollWidth, 1);
                    centreY = (body.scrollTop + body.clientHeight / 2) / Math.max(body.scrollHeight, 1);
                }
                if (state.fit) {
                    state.scale = fitScale();
                }
                var n = natural();
                var sideways = state.rotation % 180 !== 0;
                var w = n.w * state.scale;
                var h = n.h * state.scale;
                stage.style.width = (sideways ? h : w) + 'px';
                stage.style.height = (sideways ? w : h) + 'px';
                img.style.width = w + 'px';
                img.style.height = h + 'px';
                img.style.transform = 'translate(-50%, -50%) rotate(' + state.rotation + 'deg)';
                level.textContent = (state.fit ? (str.fit || 'Fit') + ' · ' : '') + Math.round(state.scale * 100) + '%';
                body.classList.toggle('pcm-can-pan', !state.fit);
                if (keepCentre) {
                    body.scrollLeft = centreX * body.scrollWidth - body.clientWidth / 2;
                    body.scrollTop = centreY * body.scrollHeight - body.clientHeight / 2;
                }
            };

            var zoomBy = function(factor) {
                state.fit = false;
                state.scale = Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, state.scale * factor));
                render(true);
            };

            button(str.zoomout || 'Zoom out', '−', function() {
                zoomBy(1 / ZOOM_STEP);
            });
            button(str.zoomin || 'Zoom in', '+', function() {
                zoomBy(ZOOM_STEP);
            });
            button(str.fit || 'Fit', str.fit || 'Fit', function() {
                state.fit = true;
                render(false);
            });
            button(str.actualsize || 'Actual size', '100%', function() {
                state.fit = false;
                state.scale = 1;
                render(true);
            });
            button(str.rotateleft || 'Rotate left', '↺', function() {
                state.rotation = (state.rotation + 270) % 360;
                render(false);
            });
            button(str.rotateright || 'Rotate right', '↻', function() {
                state.rotation = (state.rotation + 90) % 360;
                render(false);
            });
            tools.appendChild(level);

            // Ctrl + mouse wheel (or trackpad pinch) zooms; plain wheel scrolls.
            body.addEventListener('wheel', function(e) {
                if (!e.ctrlKey) {
                    return;
                }
                e.preventDefault();
                zoomBy(e.deltaY < 0 ? 1.1 : 1 / 1.1);
            }, {passive: false});

            // Keyboard: + / - / 0 (fit) / 1 (actual size) / R (rotate) when the image area has focus.
            body.tabIndex = 0;
            body.setAttribute('aria-label', file.name);
            body.addEventListener('keydown', function(e) {
                var handled = true;
                if (e.key === '+' || e.key === '=') {
                    zoomBy(ZOOM_STEP);
                } else if (e.key === '-' || e.key === '_') {
                    zoomBy(1 / ZOOM_STEP);
                } else if (e.key === '0') {
                    state.fit = true;
                    render(false);
                } else if (e.key === '1') {
                    state.fit = false;
                    state.scale = 1;
                    render(true);
                } else if (e.key === 'r' || e.key === 'R') {
                    state.rotation = (state.rotation + (e.shiftKey ? 270 : 90)) % 360;
                    render(false);
                } else {
                    handled = false;
                }
                if (handled) {
                    e.preventDefault();
                }
            });

            // Drag to pan when zoomed in.
            var drag = null;
            body.addEventListener('pointerdown', function(e) {
                if (state.fit || e.button !== 0) {
                    return;
                }
                drag = {x: e.clientX, y: e.clientY, left: body.scrollLeft, top: body.scrollTop};
                body.setPointerCapture(e.pointerId);
                body.classList.add('pcm-panning');
            });
            body.addEventListener('pointermove', function(e) {
                if (!drag) {
                    return;
                }
                body.scrollLeft = drag.left - (e.clientX - drag.x);
                body.scrollTop = drag.top - (e.clientY - drag.y);
            });
            var endDrag = function() {
                drag = null;
                body.classList.remove('pcm-panning');
            };
            body.addEventListener('pointerup', endDrag);
            body.addEventListener('pointercancel', endDrag);

            img.addEventListener('load', function() {
                render(false);
            });
            if (window.ResizeObserver) {
                imageResizeObserver = new ResizeObserver(function() {
                    if (state.fit) {
                        render(false);
                    }
                });
                imageResizeObserver.observe(body);
            }
            img.src = file.preview;
        };

        // ---- Keep the viewer the height of the panel, above the grader's bottom bar. ----

        var sizeViewer = function() {
            if (!viewer) {
                return;
            }
            var top = viewer.getBoundingClientRect().top;
            var actions = document.querySelector('[data-region="grade-actions-panel"]');
            var bottom = window.innerHeight;
            if (actions && actions.offsetHeight) {
                bottom = Math.min(bottom, actions.getBoundingClientRect().top);
            }
            viewer.style.height = Math.max(bottom - top - 8, 300) + 'px';
        };

        var selectTab = function(key, focus) {
            if (!viewer) {
                return;
            }
            var tabs = viewer.querySelectorAll('[role="tab"]');
            tabs.forEach(function(tab) {
                var selected = tab.dataset.key === key;
                tab.setAttribute('aria-selected', selected ? 'true' : 'false');
                tab.tabIndex = selected ? 0 : -1;
                if (selected && focus) {
                    tab.focus();
                }
            });
            renderFile(fileByKey(key));
        };

        var buildViewer = function(region) {
            region.innerHTML = '';
            viewer = document.createElement('div');
            viewer.className = 'assignfeedback_pcmatrix-viewer';

            var title = document.createElement('h4');
            title.className = 'pcm-viewer-title';
            title.id = rootId + '-viewertitle';
            title.textContent = str.evidence || 'Evidence';
            viewer.appendChild(title);

            var tablist = document.createElement('div');
            tablist.setAttribute('role', 'tablist');
            tablist.setAttribute('aria-labelledby', title.id);
            tablist.className = 'pcm-viewer-tabs';
            files.forEach(function(file) {
                var tab = document.createElement('button');
                tab.type = 'button';
                tab.setAttribute('role', 'tab');
                tab.setAttribute('aria-controls', rootId + '-viewerbody');
                tab.dataset.key = file.key;
                tab.className = 'pcm-viewer-tab';
                tab.textContent = file.name;
                if (config.hasclaims) {
                    var badge = document.createElement('span');
                    badge.className = 'pcm-viewer-count';
                    badge.textContent = fill(str.claimcount || '{count}', {count: file.count});
                    tab.appendChild(document.createTextNode(' '));
                    tab.appendChild(badge);
                }
                tablist.appendChild(tab);
            });
            viewer.appendChild(tablist);

            var download = document.createElement('a');
            download.className = 'pcm-viewer-download';
            download.dataset.region = 'pcm-viewer-download';
            viewer.appendChild(download);

            var tools = document.createElement('div');
            tools.className = 'pcm-viewer-tools';
            tools.dataset.region = 'pcm-viewer-tools';
            tools.hidden = true;
            viewer.appendChild(tools);

            var body = document.createElement('div');
            body.className = 'pcm-viewer-body';
            body.id = rootId + '-viewerbody';
            body.setAttribute('role', 'tabpanel');
            body.dataset.region = 'pcm-viewer-body';
            viewer.appendChild(body);

            region.appendChild(viewer);
            sizeViewer();
            window.addEventListener('resize', sizeViewer);

            tablist.addEventListener('click', function(e) {
                var tab = e.target.closest('[role="tab"]');
                if (!tab) {
                    return;
                }
                selectTab(tab.dataset.key, false);
                if (config.hasclaims) {
                    showClaims(tab.dataset.key, true);
                }
            });
            tablist.addEventListener('keydown', function(e) {
                var tabs = Array.prototype.slice.call(tablist.querySelectorAll('[role="tab"]'));
                var index = tabs.indexOf(document.activeElement);
                if (index === -1) {
                    return;
                }
                var next = null;
                if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                    next = tabs[(index + 1) % tabs.length];
                } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                    next = tabs[(index - 1 + tabs.length) % tabs.length];
                } else if (e.key === 'Home') {
                    next = tabs[0];
                } else if (e.key === 'End') {
                    next = tabs[tabs.length - 1];
                }
                if (next) {
                    e.preventDefault();
                    selectTab(next.dataset.key, true);
                    if (config.hasclaims) {
                        showClaims(next.dataset.key, true);
                    }
                }
            });

            selectTab(files.length ? files[0].key : '', false);
        };

        if (useReviewPanel) {
            var region = (new ReviewPanel()).getReviewPanel('assignfeedback_pcmatrix');
            if (region) {
                buildViewer(region);
            }
        }

        // ---- Right-hand controls. ----

        if (select) {
            select.addEventListener('change', function() {
                showClaims(select.value, true);
                if (select.value !== '') {
                    selectTab(select.value, false);
                }
            });
        }
        if (search) {
            var timer = null;
            // Enter in the search box must not submit the grade form.
            search.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    applySearch(true);
                }
            });
            search.addEventListener('input', function() {
                if (others && !others.open) {
                    others.open = true;
                }
                window.clearTimeout(timer);
                timer = window.setTimeout(function() {
                    applySearch(true);
                }, 250);
            });
        }

        if (config.hasclaims) {
            showClaims('', false);
        }

        // ---- Grade suggestion from PC results (scales only). ----

        var suggestBox = root.querySelector('[data-region="pcm-suggest"]');
        var form = root.closest('form');
        var gradeSelect = form ? form.querySelector('select[name="grade"]') : null;
        var suggest = config.suggest;

        var counts = function() {
            var result = {met: 0, notyet: 0, none: 0, total: 0};
            root.querySelectorAll('select.pcm-status').forEach(function(sel) {
                result.total++;
                if (sel.value === '1') {
                    result.met++;
                } else if (sel.value === '2') {
                    result.notyet++;
                } else {
                    result.none++;
                }
            });
            return result;
        };

        /**
         * Which scale values fit the PC results: {low, high} (inclusive), or null when nothing is judged yet.
         *
         * @param {Object} c Counts.
         * @return {Object|null}
         */
        var expected = function(c) {
            var n = suggest.n;
            if (c.met === 0 && c.notyet === 0) {
                return null;
            }
            if (c.met === c.total) {
                return {low: n, high: n, reason: 'all'};
            }
            if (c.met === 0) {
                return {low: 1, high: 1, reason: 'none'};
            }
            // Some met: with two items that is still the lower item; otherwise anything between.
            return n === 2 ? {low: 1, high: 1, reason: 'some'} : {low: 2, high: n - 1, reason: 'some'};
        };

        var updateSuggestion = function() {
            if (!suggestBox || !suggest || !gradeSelect) {
                return;
            }
            var c = counts();
            var fit = expected(c);
            suggestBox.hidden = false;
            suggestBox.innerHTML = '';
            suggestBox.className = 'pcm-suggest';

            var line = document.createElement('div');
            line.className = 'pcm-suggest-line';
            var detail = document.createElement('div');
            detail.className = 'pcm-suggest-counts';
            detail.textContent = fill(str.suggestcounts || '', c);

            if (!fit) {
                line.textContent = str.suggestnone || '';
                suggestBox.appendChild(line);
                return;
            }
            var labels = suggest.labels;
            line.textContent = fit.low === fit.high
                ? fill(str.suggested || '', {label: labels[fit.low]})
                : fill(str.suggestedmiddle || '', {low: labels[fit.low], high: labels[fit.high]});
            suggestBox.appendChild(line);
            suggestBox.appendChild(detail);

            var value = parseInt(gradeSelect.value, 10);
            var graded = !isNaN(value) && value > 0;
            if (fit.low === fit.high && (!graded || value !== fit.low)) {
                var apply = document.createElement('button');
                apply.type = 'button';
                apply.className = 'btn btn-secondary btn-sm pcm-suggest-apply';
                apply.textContent = str.suggestapply || 'Use this grade';
                apply.addEventListener('click', function() {
                    gradeSelect.value = String(fit.low);
                    gradeSelect.dispatchEvent(new Event('change', {bubbles: true}));
                    gradeSelect.focus();
                });
                suggestBox.appendChild(apply);
            }

            if (graded && (value < fit.low || value > fit.high)) {
                var reason = fit.reason === 'all' ? str.reasonallmet
                    : fit.reason === 'none' ? str.reasonnonemet
                    : fill(str.reasonnotallmet || '', {count: c.total - c.met});
                var warning = document.createElement('div');
                warning.className = 'pcm-suggest-warning';
                warning.setAttribute('role', 'alert');
                warning.textContent = fill(str.mismatch || '', {reason: reason});
                suggestBox.appendChild(warning);
                suggestBox.classList.add('pcm-suggest-mismatch');
            }
        };

        if (suggest && gradeSelect) {
            root.addEventListener('change', function(e) {
                if (e.target.matches('select.pcm-status')) {
                    updateSuggestion();
                }
            });
            gradeSelect.addEventListener('change', updateSuggestion);
            updateSuggestion();
        }

        // ---- Deep link from Evidence Reporter: open a file and highlight a PC (first load only). ----

        var notice = root.querySelector('[data-region="pcm-notice"]');
        var showNotice = function(text) {
            if (!notice || !text) {
                return;
            }
            notice.textContent = text;
            notice.hidden = false;
        };

        var params = new URLSearchParams(window.location.search);
        var linkPc = params.get('pcmpc');
        var linkFile = params.get('pcmfile');
        var linkHash = params.get('pcmhash');
        var linkUser = params.get('userid');
        var linkKey = [linkUser, linkPc, linkFile, linkHash].join('|');
        if ((linkPc || linkFile) && String(linkUser) === String(config.userid) && window.pcmatrixDeepLink !== linkKey) {
            // Only once per page load, so moving to the next learner does not re-apply it.
            window.pcmatrixDeepLink = linkKey;

            if (linkFile) {
                var target = null;
                if (linkHash) {
                    files.forEach(function(f) {
                        if (!target && f.hash === linkHash) {
                            target = f;
                        }
                    });
                }
                if (!target) {
                    target = fileByKey(linkFile);
                    if (target && linkHash && target.hash !== linkHash) {
                        showNotice(fill(str.linkchanged || '', {name: linkFile}));
                    }
                }
                if (target) {
                    selectTab(target.key, false);
                    if (config.hasclaims) {
                        showClaims(target.key, false);
                    }
                    announce(fill(str.linkfocus || '', {name: target.name}));
                } else {
                    showNotice(fill(str.linkmissing || '', {name: linkFile}));
                }
            }

            var tile = linkPc ? tiles[linkPc] : null;
            if (tile) {
                if (others && others.contains(tile)) {
                    others.open = true;
                    if (search && search.value) {
                        search.value = '';
                        applySearch(false);
                    }
                }
                tile.hidden = false;
                tile.classList.add('pcm-highlight');
                tile.tabIndex = -1;
                window.setTimeout(function() {
                    tile.scrollIntoView({block: 'center'});
                    tile.focus({preventScroll: true});
                }, 100);
                tile.addEventListener('focusout', function() {
                    tile.classList.remove('pcm-highlight');
                }, {once: true});
            }
        }
        return current;
    };

    return {
        init: init
    };
});
