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
 * A box for each class: the chapas of the classes and of how many books mark what is chosen, and the button says how many
 * boxes; in each box, a cover touched opens its menu (another of its corner, or out of the box) and a few words find a
 * book to add. Each change is asked to the page (json=1) and the box changes in place. The list prints. Plain script,
 * for Chrome 93 and Firefox 98.
 *
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';
    var config = window.AYV || {};
    var str = config.strings || {};
    var T = function(key, a) {
        var text = str[key] || key;
        return a === undefined ? text : text.replace('{$a}', function() {
            return a;
        });
    };
    var el = function(tag, cls, text) {
        var node = document.createElement(tag);
        if (cls) {
            node.className = cls;
        }
        if (text !== undefined && text !== null) {
            node.textContent = text;
        }
        return node;
    };

    // ---- Which classes and how many ----
    var choose = document.getElementById('ayv-cj-elige');
    if (choose) {
        var button = choose.querySelector('.ayv-cj-preparar');
        var paint = function() {
            choose.querySelectorAll('.ayv-cj-chapa, .ayv-cj-tamano').forEach(function(label) {
                label.classList.toggle('ayv-cj-elegida', label.querySelector('input').checked);
            });
            var n = choose.querySelectorAll('input[name="groups[]"]:checked').length;
            button.disabled = n === 0;
            button.textContent = n === 1 ? button.getAttribute('data-una') :
                button.getAttribute('data-varias').replace('{$a}', function() {
                    return n;
                });
        };
        choose.addEventListener('change', paint);
        paint();
    }

    // ---- The list, on paper ----
    document.querySelectorAll('[data-imprimir]').forEach(function(b) {
        b.addEventListener('click', function() {
            window.print();
        });
    });

    // ---- The boxes ----
    var root = document.getElementById('ayv-cj');
    if (!root || !window.fetch) {
        return;
    }
    var post = function(params) {
        var body = new URLSearchParams();
        body.append('sesskey', root.getAttribute('data-sesskey'));
        body.append('json', '1');
        Object.keys(params).forEach(function(key) {
            body.append(key, params[key]);
        });
        return fetch(root.getAttribute('data-action'), {method: 'POST', body: body, credentials: 'same-origin'})
            .then(function(r) {
                return r.json();
            });
    };
    var cover = function(book) {
        var box = el('span', 'ayv-vc-tapa');
        box.setAttribute('aria-hidden', 'true');
        if (book.cover) {
            var img = document.createElement('img');
            img.src = book.cover;
            img.alt = '';
            box.appendChild(img);
        } else {
            var drawn = el('span', 'ayv-cover ayv-cover-' + (book.colour || 0));
            drawn.appendChild(el('span', 'ayv-cover-title', book.title));
            box.appendChild(drawn);
        }
        return box;
    };
    var book = function(item) {
        var b = el('button', 'ayv-cj-libro ayv-cj-nuevo');
        b.type = 'button';
        b.setAttribute('data-item', item.itemid);
        b.setAttribute('data-corner', item.cornername || '');
        b.setAttribute('aria-expanded', 'false');
        b.setAttribute('aria-haspopup', 'true');
        b.appendChild(cover(item));
        b.appendChild(el('span', 'ayv-cj-libro-t', item.title));
        // A book of no corner has nothing to say there.
        if (item.cornername) {
            var corner = el('span', 'ayv-cj-rincon', item.cornername);
            corner.style.setProperty('--ayv-cj-color', item.cornercolour || '');
            b.appendChild(corner);
        }
        return b;
    };
    var count = function(box) {
        var n = box.querySelectorAll('.ayv-cj-libro').length;
        box.querySelector('[data-cuantos]').textContent = n === 1 ? T('classboxesbookone') : T('classboxesbooks', n);
    };
    var menu = null;
    var shut = function() {
        if (menu) {
            menu.opener.setAttribute('aria-expanded', 'false');
            menu.node.parentNode.removeChild(menu.node);
            menu = null;
        }
    };
    var say = function(text) {
        var p = menu && menu.node.querySelector('[data-dice]');
        if (p) {
            p.textContent = text;
        }
    };
    root.addEventListener('click', function(e) {
        var opener = e.target.closest('.ayv-cj-libro');
        if (!opener) {
            if (menu && !menu.node.contains(e.target)) {
                shut();
            }
            return;
        }
        var again = menu && menu.opener === opener;
        shut();
        if (again) {
            return;
        }
        var box = opener.closest('.ayv-cj-caja');
        var lot = box.getAttribute('data-lot');
        var item = opener.getAttribute('data-item');
        var node = el('div', 'ayv-cj-menu');
        node.setAttribute('role', 'menu');
        node.appendChild(el('p', '', opener.querySelector('.ayv-cj-libro-t').textContent));
        var corner = opener.getAttribute('data-corner');
        var swap = el('button', 'ayv-button ayv-button-quiet', corner ? T('classboxesswap', corner) : T('classboxesswapany'));
        swap.type = 'button';
        swap.setAttribute('role', 'menuitem');
        var out = el('button', 'ayv-button ayv-button-quiet', T('classboxesremove'));
        out.type = 'button';
        out.setAttribute('role', 'menuitem');
        var said = el('p', 'ayv-cj-dice');
        said.setAttribute('data-dice', '');
        said.setAttribute('role', 'status');
        node.appendChild(swap);
        node.appendChild(out);
        node.appendChild(said);
        var place = opener.getBoundingClientRect();
        var page = root.getBoundingClientRect();
        node.style.left = Math.min(place.left - page.left, page.width - 270) + 'px';
        node.style.top = (place.bottom - page.top + 8) + 'px';
        root.style.position = 'relative';
        root.appendChild(node);
        opener.setAttribute('aria-expanded', 'true');
        menu = {node: node, opener: opener};
        swap.focus();
        swap.addEventListener('click', function() {
            swap.disabled = true;
            post({do: 'swap', lot: lot, item: item}).then(function(answer) {
                if (answer.ok && answer.item) {
                    var li = opener.parentNode;
                    shut();
                    li.replaceChild(book(answer.item), li.firstChild);
                } else {
                    say(answer.message || T('classboxesnoswap'));
                    swap.disabled = false;
                }
            }).catch(function() {
                swap.disabled = false;
            });
        });
        out.addEventListener('click', function() {
            out.disabled = true;
            post({do: 'remove', lot: lot, item: item}).then(function(answer) {
                if (answer.ok) {
                    var li = opener.parentNode;
                    shut();
                    li.parentNode.removeChild(li);
                    count(box);
                }
            }).catch(function() {
                out.disabled = false;
            });
        });
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && menu) {
            var opener = menu.opener;
            shut();
            opener.focus();
        }
    });
    // A book to add, by a few words of its title.
    root.querySelectorAll('[data-busca]').forEach(function(form) {
        var box = form.closest('.ayv-cj-caja');
        var lot = box.getAttribute('data-lot');
        var field = form.querySelector('input');
        var found = box.querySelector('[data-encontrados]');
        var timer = 0;
        var seq = 0;
        form.addEventListener('submit', function(e) {
            e.preventDefault();
        });
        field.addEventListener('input', function() {
            window.clearTimeout(timer);
            var words = field.value.trim();
            found.textContent = '';
            if (words.length < 3) {
                return;
            }
            var mine = ++seq;
            timer = window.setTimeout(function() {
                post({do: 'find', lot: lot, words: words}).then(function(answer) {
                    if (mine !== seq) {
                        return;
                    }
                    found.textContent = '';
                    (answer.books || []).slice(0, 8).forEach(function(one) {
                        var li = el('li');
                        var b = el('button');
                        b.type = 'button';
                        b.appendChild(cover(one));
                        b.appendChild(el('span', '', one.title));
                        b.addEventListener('click', function() {
                            b.disabled = true;
                            post({do: 'add', lot: lot, item: one.itemid}).then(function(added) {
                                if (added.ok && added.item) {
                                    var item = el('li');
                                    item.appendChild(book(added.item));
                                    box.querySelector('.ayv-cj-libros').appendChild(item);
                                    count(box);
                                    found.textContent = '';
                                    field.value = '';
                                }
                            });
                        });
                        li.appendChild(b);
                        found.appendChild(li);
                    });
                    if (!(answer.books || []).length) {
                        found.appendChild(el('li', 'ayv-cj-rincon', T('classboxesfoundnone')));
                    }
                });
            }, 350);
        });
    });
})();
