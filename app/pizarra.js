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
 * The classroom shelf on the board, touched by the children. A free cover: «Who are you?», the faces of the class, a
 * face touched, and «It's yours!» with its sound, and «Not me» for a while. A lent cover: home, and «How was the book?»
 * with three faces in the child's own words, said aloud, one touch. Nothing per child on the board. Each step is asked to
 * shelf.php (json=1) and the covers move from one shelf to the other. Plain script, for Chrome 93 and Firefox 98.
 *
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';
    var config = window.AYV || {};
    var board = config.board || null;
    var str = config.strings || {};
    var root = document.getElementById('ayv-pz');
    var layer = document.getElementById('ayv-pz-capa');
    if (!root || !layer || !board || !window.fetch) {
        return;
    }
    var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var timer = 0;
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
    var svg = function(markup, cls) {
        var box = document.createElement('span');
        box.innerHTML = markup;
        var node = box.firstChild;
        if (cls) {
            node.setAttribute('class', cls);
        }
        return node;
    };
    var SPEAKER = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" ' +
        'stroke-linejoin="round" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9zM16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/></svg>';
    // The three faces to say how a book was: drawn as the bichitos are, a round of paper with a line.
    var FACE = function(eyes, mouth, extra) {
        return '<svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="54" fill="var(--ayv-plate)" ' +
            'stroke="var(--ayv-plate-ink)" stroke-width="5"/>' + eyes + mouth + (extra || '') + '</svg>';
    };
    var INK = 'stroke="var(--ayv-plate-ink)" stroke-width="5" stroke-linecap="round" fill="none"';
    var FACES = {
        // «I loved it»: eyes closed with joy, the widest smile, cheeks.
        loved: FACE('<path d="M34 50q8-9 16 0M70 50q8-9 16 0" ' + INK + '/>',
            '<path d="M36 70q24 26 48 0z" fill="var(--coral)" stroke="var(--ayv-plate-ink)" stroke-width="5" stroke-linejoin="round"/>',
            '<circle cx="30" cy="68" r="7" fill="var(--coral)" opacity=".35"/><circle cx="90" cy="68" r="7" fill="var(--coral)" ' +
            'opacity=".35"/>'),
        // «I didn't finish it»: calm, a straight mouth; not sad.
        unfinished: FACE('<circle cx="42" cy="52" r="5" fill="var(--ayv-plate-ink)"/><circle cx="78" cy="52" r="5" ' +
            'fill="var(--ayv-plate-ink)"/>', '<path d="M46 76h28" ' + INK + '/>'),
        // «I want another like it!»: a smile licking its lips, and a spark of «more».
        more: FACE('<circle cx="42" cy="50" r="6" fill="var(--ayv-plate-ink)"/><circle cx="78" cy="50" r="6" ' +
            'fill="var(--ayv-plate-ink)"/>', '<path d="M38 70q22 20 44 0" ' + INK + '/><path d="M66 78q8 12 15-2" ' +
            'fill="var(--coral)" stroke="var(--ayv-plate-ink)" stroke-width="4" stroke-linejoin="round"/>',
            '<path d="M98 12v18M89 21h18" stroke="var(--sun)" stroke-width="6" stroke-linecap="round"/>')
    };

    // ---- What the board says: its recorded voices, at the volume of the device; a sound for «It's yours!» ----
    var say = function(key, text) {
        var url = (board.voices || {})[key];
        if (url) {
            var audio = new Audio(url);
            try {
                var level = parseFloat(window.localStorage.getItem('ayv-volume'));
                audio.volume = isNaN(level) ? 0.6 : Math.max(0, Math.min(1, level));
            } catch (e) {
                audio.volume = 0.6;
            }
            audio.play().catch(function() {
                return null;
            });
        } else if (window.AYVBoardSay && text) {
            window.AYVBoardSay(text);
        }
    };
    var context = null;
    var chime = function(notes) {
        try {
            context = context || new (window.AudioContext || window.webkitAudioContext)();
            var start = context.currentTime;
            notes.forEach(function(f, i) {
                var osc = context.createOscillator();
                var gain = context.createGain();
                osc.type = 'triangle';
                osc.frequency.value = f;
                gain.gain.setValueAtTime(0.0001, start + i * 0.12);
                gain.gain.exponentialRampToValueAtTime(0.18, start + i * 0.12 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, start + i * 0.12 + 0.5);
                osc.connect(gain).connect(context.destination);
                osc.start(start + i * 0.12);
                osc.stop(start + i * 0.12 + 0.55);
            });
        } catch (e) {
            // Without sound, the words.
        }
    };

    var post = function(params) {
        var body = new URLSearchParams();
        body.append('sesskey', board.sesskey);
        body.append('json', '1');
        Object.keys(params).forEach(function(key) {
            body.append(key, params[key]);
        });
        return fetch(board.action, {method: 'POST', body: body, credentials: 'same-origin'}).then(function(r) {
            return r.json();
        });
    };
    var face = function(who) {
        var box = el('span', 'ayv-cara');
        box.setAttribute('aria-hidden', 'true');
        if (who.photo) {
            var img = document.createElement('img');
            img.src = who.photo;
            img.alt = '';
            box.appendChild(img);
        } else {
            box.textContent = who.initial || '';
        }
        return box;
    };
    var child = function(id) {
        return (board.children || []).filter(function(c) {
            return c.id === Number(id);
        })[0] || null;
    };
    var close = function() {
        window.clearTimeout(timer);
        layer.textContent = '';
        document.documentElement.style.overflow = '';
    };
    var open = function(button) {
        close();
        var capa = el('div', 'ayv-pz-capa');
        capa.setAttribute('role', 'dialog');
        capa.setAttribute('aria-modal', 'true');
        capa.appendChild(button.querySelector('.ayv-vc-tapa').cloneNode(true));
        var body = el('div', 'ayv-pz-capa-cuerpo');
        capa.appendChild(body);
        layer.appendChild(capa);
        document.documentElement.style.overflow = 'hidden';
        return body;
    };
    var question = function(body, key, text) {
        var h = el('h2', 'ayv-pz-pregunta');
        h.id = 'ayv-pz-pregunta';
        body.parentNode.setAttribute('aria-labelledby', h.id);
        var hear = el('button', 'ayv-pz-oir');
        hear.type = 'button';
        hear.setAttribute('aria-label', T('shelfboardlisten'));
        hear.appendChild(svg(SPEAKER));
        hear.addEventListener('click', function() {
            say(key, text);
        });
        h.appendChild(hear);
        h.appendChild(el('span', '', text));
        body.appendChild(h);
        say(key, text);
        return h;
    };
    var later = function(ms, then) {
        window.clearTimeout(timer);
        timer = window.setTimeout(then, ms);
    };

    // ---- The covers move from one shelf to the other ----
    var shelf = function(lent) {
        var section = root.querySelector(lent ? '.ayv-pz-devolver' : '.ayv-pz-llevar');
        if (!section && lent) {
            section = el('section', 'ayv-pz-balda ayv-pz-devolver');
            var h2 = el('h2', 'ayv-pz-balda-t');
            h2.appendChild(svg('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" ' +
                'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>'));
            h2.appendChild(document.createTextNode(T('shelfboardbacklabel')));
            section.appendChild(h2);
            root.appendChild(section);
        }
        var list = section.querySelector('.ayv-pz-libros');
        if (!list) {
            var none = section.querySelector('.ayv-pz-vacia');
            if (none) {
                none.parentNode.removeChild(none);
            }
            list = el('ul', 'ayv-pz-libros');
            section.appendChild(list);
        }
        return list;
    };
    var move = function(button, lent, who) {
        var li = button.closest('li');
        var old = button.querySelector('.ayv-cara');
        if (old) {
            old.parentNode.removeChild(old);
        }
        // Its name is what it shows, with the verb before it for a screen reader.
        var verb = button.querySelector('.ayv-pz-verbo');
        if (lent) {
            button.insertBefore(face(who), button.querySelector('.ayv-pz-libro-t'));
            button.setAttribute('data-lent', '1');
            button.setAttribute('data-reader', who.id || '');
            button.value = 'back';
            verb.textContent = T('shelfboardbackone') + ' ';
        } else {
            button.removeAttribute('data-lent');
            button.value = 'lend';
            verb.textContent = T('shelfboardtakeone') + ' ';
        }
        var list = shelf(lent);
        // The free ones in front, in the order they were; the lent ones after.
        list.insertBefore(li, lent ? null : list.firstChild);
        var from = root.querySelector(lent ? '.ayv-pz-llevar .ayv-pz-libros' : '.ayv-pz-devolver .ayv-pz-libros');
        if (from && !from.children.length) {
            if (lent) {
                from.parentNode.appendChild(el('p', 'ayv-pz-vacia', T('shelfboardnonefree')));
                from.parentNode.removeChild(from);
            } else {
                from.closest('.ayv-pz-balda').parentNode.removeChild(from.closest('.ayv-pz-balda'));
            }
        }
    };

    // ---- Taking a book: who are you? ----
    var take = function(button) {
        var item = button.getAttribute('data-item');
        var body = open(button);
        question(body, 'who', T('shelfboardwho'));
        var ul = el('ul', 'ayv-pz-caras');
        (board.children || []).forEach(function(c) {
            var li = el('li');
            var b = el('button', 'ayv-pz-quien');
            b.type = 'button';
            b.appendChild(face(c));
            b.appendChild(el('span', '', c.callname || c.firstname));
            b.addEventListener('click', function() {
                ul.querySelectorAll('button').forEach(function(x) {
                    x.disabled = true;
                });
                post({do: 'lend', item: item, reader: c.id}).then(function(answer) {
                    if (answer.ok) {
                        yours(button, c, answer.loan);
                    } else if (answer.first) {
                        // The library lends one at a time: the book they have, to bring first. Said to them, now.
                        notYet(body, answer.first, c);
                    } else {
                        close();
                    }
                }).catch(close);
            });
            li.appendChild(b);
            ul.appendChild(li);
        });
        body.appendChild(ul);
        var back = el('button', 'ayv-button ayv-button-quiet ayv-pz-volver', T('shelfboardcancel'));
        back.type = 'button';
        back.addEventListener('click', close);
        body.appendChild(back);
        later(45000, close);
    };
    var notYet = function(body, first, c) {
        body.textContent = '';
        // The cover of the book they have, in place of the one they wanted.
        var theirs = root.querySelector('.ayv-pz-libro[data-lent][data-reader="' + c.id + '"] .ayv-vc-tapa');
        var big = body.parentNode.querySelector('.ayv-pz-capa > .ayv-vc-tapa');
        if (theirs && big) {
            big.parentNode.replaceChild(theirs.cloneNode(true), big);
        }
        question(body, 'first', T('shelfboardfirst', first));
        var back = el('button', 'ayv-button ayv-pz-volver', T('shelfboardok'));
        back.type = 'button';
        back.addEventListener('click', close);
        body.appendChild(back);
        later(9000, close);
    };
    var yours = function(button, c, loan) {
        var body = layer.querySelector('.ayv-pz-capa-cuerpo');
        body.textContent = '';
        var box = el('div', 'ayv-pz-tuyo');
        var faces = el('div', 'ayv-pz-tuyo-caras');
        faces.appendChild(face(c));
        faces.appendChild(el('span', 'ayv-pz-tuyo-nombre', c.callname || c.firstname));
        box.appendChild(faces);
        box.appendChild(el('p', '', T('shelfboardyours')));
        box.setAttribute('role', 'status');
        body.appendChild(box);
        chime([523.25, 659.25, 783.99]);
        say('yours', T('shelfboardyours'));
        move(button, true, c);
        var notme = el('button', 'ayv-button ayv-button-quiet ayv-pz-volver', T('shelfboardnotme'));
        notme.type = 'button';
        notme.addEventListener('click', function() {
            notme.disabled = true;
            post({do: 'undo', loan: loan, what: 'lent'}).then(function() {
                move(button, false);
                close();
            }).catch(close);
        });
        body.appendChild(notme);
        later(still ? 4000 : 6000, close);
    };

    // ---- Bringing it back: how was it? ----
    var bring = function(button) {
        var item = button.getAttribute('data-item');
        var who = child(button.getAttribute('data-reader'));
        button.disabled = true;
        post({do: 'back', item: item}).then(function(answer) {
            button.disabled = false;
            if (!answer.ok) {
                return;
            }
            var body = open(button);
            move(button, false);
            chime([659.25, 523.25]);
            question(body, 'how', T('shelfboardhow'));
            var ul = el('ul', 'ayv-pz-notas');
            [['loved', 'shelfboardloved'], ['unfinished', 'shelfboardunfinished'], ['more', 'shelfboardmore']].forEach(function(one) {
                var li = el('li');
                var b = el('button', 'ayv-pz-nota');
                b.type = 'button';
                b.setAttribute('aria-pressed', 'false');
                b.appendChild(svg(FACES[one[0]]));
                b.appendChild(el('span', '', T(one[1])));
                b.addEventListener('click', function() {
                    ul.querySelectorAll('button').forEach(function(x) {
                        x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
                        x.disabled = true;
                    });
                    say(one[0], T(one[1]));
                    post({do: 'note', loan: answer.loan, note: one[0]}).then(function() {
                        later(1600, close);
                    }).catch(close);
                });
                li.appendChild(b);
                ul.appendChild(li);
            });
            body.appendChild(ul);
            var others = el('div', 'ayv-pz-otras');
            var skip = el('button', 'ayv-button ayv-button-quiet', T('shelfboardskip'));
            skip.type = 'button';
            skip.addEventListener('click', close);
            others.appendChild(skip);
            var keep = el('button', 'ayv-button ayv-button-quiet', T('shelfboardkeep'));
            keep.type = 'button';
            keep.addEventListener('click', function() {
                keep.disabled = true;
                post({do: 'undo', loan: answer.loan, what: 'returned'}).then(function() {
                    move(button, true, who || {initial: ''});
                    close();
                }).catch(close);
            });
            others.appendChild(keep);
            body.appendChild(others);
            later(20000, close);
        }).catch(function() {
            button.disabled = false;
        });
    };

    root.addEventListener('click', function(e) {
        var button = e.target.closest('.ayv-pz-libro');
        if (!button) {
            return;
        }
        e.preventDefault();
        if (button.getAttribute('data-lent')) {
            bring(button);
        } else {
            take(button);
        }
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && layer.firstChild) {
            close();
        }
    });
    // The board, at its whole size: a touch on «Full screen», where the browser lets it.
    var full = document.getElementById('ayv-pz-completa');
    if (full && document.documentElement.requestFullscreen) {
        full.hidden = false;
        full.addEventListener('click', function() {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else {
                document.documentElement.requestFullscreen().catch(function() {
                    return null;
                });
            }
        });
    }
})();
