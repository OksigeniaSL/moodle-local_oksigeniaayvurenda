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
    // The three answers to «¿Qué tal el libro?»: the same reading bear, told apart by its gesture and colour
    // (kit/marca-ayvurenda/caras_pizarra.py of the art kit; GPL v3).
    var FACES = {
        // «Me encantó»
        loved: '<svg viewBox="0 0 120 120" aria-hidden="true"><g stroke="var(--ayv-plate-ink,#1e2b2a)" stroke-width=' +
            '"4.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="60" cy="60" r="56" fill="var(--cora' +
            'l,#e2654c)" stroke="none"/><path d="M24 36.75 C12.75 29.25 17.25 21 24 26.62 C30.75 21 35.25 29.25 2' +
            '4 36.75 Z" fill="var(--ayv-plate,#f3e6cc)"/><path d="M97 28.95 C88.75 23.45 92.05 17.4 97 21.52 C101' +
            '.95 17.4 105.25 23.45 97 28.95 Z" fill="var(--ayv-plate,#f3e6cc)"/><path d="M33 109.06 C33 86 39 74 ' +
            '60 74 C81 74 87 86 87 109.06 A56 56 0 0 1 33 109.06 Z" fill="var(--ayv-plate,#f3e6cc)"/><circle cx="' +
            '43" cy="27" r="8" fill="var(--ayv-plate,#f3e6cc)"/><circle cx="77" cy="27" r="8" fill="var(--ayv-pla' +
            'te,#f3e6cc)"/><circle cx="43" cy="27" r="3.6" fill="var(--coral,#e2654c)" stroke="none"/><circle cx=' +
            '"77" cy="27" r="3.6" fill="var(--coral,#e2654c)" stroke="none"/><circle cx="60" cy="44" r="21.5" fil' +
            'l="var(--ayv-plate,#f3e6cc)"/><path d="M56.4 47.4 Q60 46.2 63.6 47.4 Q63 51 60 51.4 Q57 51 56.4 47.4' +
            ' Z" fill="var(--ayv-plate-ink,#1e2b2a)" stroke="none"/><circle cx="46" cy="50" r="4.2" fill="var(--c' +
            'oral,#e2654c)" stroke="none" opacity=".45"/><circle cx="74" cy="50" r="4.2" fill="var(--coral,#e2654' +
            'c)" stroke="none" opacity=".45"/><path d="M47 42 Q51 37 55 42 M65 42 Q69 37 73 42" fill="none" strok' +
            'e-width="3.6"/><path d="M52 54 Q60 65 68 54 Q60 56 52 54 Z" fill="var(--coral,#e2654c)" stroke-width' +
            '="3"/><path d="M46 73 H74 Q77 73 77 76 V98 Q77 101 74 101 H46 Q43 101 43 98 V76 Q43 73 46 73 Z" fill' +
            '="var(--sun,#f0b43c)"/><path d="M49.5 74.5 V99.5" fill="none" stroke-width="3"/><path d="M62 92.08 C' +
            '52.7 85.88 56.42 79.06 62 83.71 C67.58 79.06 71.3 85.88 62 92.08 Z" fill="var(--coral,#e2654c)"/><pa' +
            'th d="M49.7 95 A6.2 6.8 0 0 1 37.3 95 A6.2 6.8 0 0 1 49.7 95 Z" fill="var(--ayv-plate,#f3e6cc)"/><pa' +
            'th d="M82.7 95 A6.2 6.8 0 0 1 70.3 95 A6.2 6.8 0 0 1 82.7 95 Z" fill="var(--ayv-plate,#f3e6cc)"/></g' +
            '></svg>',
        // «No lo terminé»
        unfinished: '<svg viewBox="0 0 120 120" aria-hidden="true"><g stroke="var(--ayv-plate-ink,#1e2b2a)" stroke-width=' +
            '"4.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="60" cy="60" r="56" fill="var(--gree' +
            'n2,#2c7a6a)" stroke="none"/><path d="M33 109.06 C33 86 39 74 60 74 C81 74 87 86 87 109.06 A56 56 0 0' +
            ' 1 33 109.06 Z" fill="var(--ayv-plate,#f3e6cc)"/><circle cx="43" cy="27" r="8" fill="var(--ayv-plate' +
            ',#f3e6cc)"/><circle cx="77" cy="27" r="8" fill="var(--ayv-plate,#f3e6cc)"/><circle cx="43" cy="27" r' +
            '="3.6" fill="var(--coral,#e2654c)" stroke="none"/><circle cx="77" cy="27" r="3.6" fill="var(--coral,' +
            '#e2654c)" stroke="none"/><circle cx="60" cy="44" r="21.5" fill="var(--ayv-plate,#f3e6cc)"/><path d="' +
            'M56.4 47.4 Q60 46.2 63.6 47.4 Q63 51 60 51.4 Q57 51 56.4 47.4 Z" fill="var(--ayv-plate-ink,#1e2b2a)"' +
            ' stroke="none"/><circle cx="51" cy="41" r="3.2" fill="var(--ayv-plate-ink,#1e2b2a)" stroke="none"/><' +
            'circle cx="69" cy="41" r="3.2" fill="var(--ayv-plate-ink,#1e2b2a)" stroke="none"/><path d="M54 55 Q6' +
            '0 59.5 66 55" fill="none" stroke-width="3.2"/><path d="M58 72 V64 Q60 61 62 64 V72" fill="var(--sun,' +
            '#f0b43c)" stroke-width="3"/><path d="M47 72 H73 Q76 72 76 75 V101 Q76 104 73 104 H47 Q44 104 44 101 ' +
            'V75 Q44 72 47 72 Z" fill="var(--coral,#e2654c)"/><path d="M50.5 73.5 V102.5" fill="none" stroke-widt' +
            'h="3"/><path d="M56 82.24 H70" fill="none" stroke-width="3.2"/><path d="M57 104 V111 L60 108.5 L63 1' +
            '11 V104" fill="var(--sun,#f0b43c)" stroke-width="3"/><path d="M48 88 A5.5 6.5 0 0 1 37 88 A5.5 6.5 0' +
            ' 0 1 48 88 Z" fill="var(--ayv-plate,#f3e6cc)"/><path d="M83 88 A5.5 6.5 0 0 1 72 88 A5.5 6.5 0 0 1 8' +
            '3 88 Z" fill="var(--ayv-plate,#f3e6cc)"/></g></svg>',
        // «Quiero otro así»
        more: '<svg viewBox="0 0 120 120" aria-hidden="true"><g stroke="var(--ayv-plate-ink,#1e2b2a)" stroke-width=' +
            '"4.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="60" cy="60" r="56" fill="var(--sun,' +
            '#f0b43c)" stroke="none"/><path d="M89 66 H103 Q106 66 106 69 V89 Q106 92 103 92 H89 Q86 92 86 89 V69' +
            ' Q86 66 89 66 Z" fill="var(--green2,#2c7a6a)"/><path d="M92.5 67.5 V90.5" fill="none" stroke-width="' +
            '3"/><path d="M98 74.32 H100" fill="none" stroke-width="3.2"/><path d="M98 48.5 Q99.17 53.83 104.5 55' +
            ' Q99.17 56.17 98 61.5 Q96.83 56.17 91.5 55 Q96.83 53.83 98 48.5 Z" fill="var(--ayv-plate,#f3e6cc)"/>' +
            '<path d="M18 39 Q18.9 43.1 23 44 Q18.9 44.9 18 49 Q17.1 44.9 13 44 Q17.1 43.1 18 39 Z" fill="var(--a' +
            'yv-plate,#f3e6cc)"/><path d="M37 111.06 C37 94 43 82 60 82 C77 82 83 94 83 111.06 A56 56 0 0 1 37 11' +
            '1.06 Z" fill="var(--ayv-plate,#f3e6cc)"/><path d="M41 90 C36 74 33 50 36 32 C37 27 44 27 44 32 C44 5' +
            '0 48 72 51 86 Z" fill="var(--ayv-plate,#f3e6cc)"/><path d="M79 90 C84 74 87 50 84 32 C83 27 76 27 76' +
            ' 32 C76 50 72 72 69 86 Z" fill="var(--ayv-plate,#f3e6cc)"/><circle cx="43" cy="51" r="8" fill="var(-' +
            '-ayv-plate,#f3e6cc)"/><circle cx="77" cy="51" r="8" fill="var(--ayv-plate,#f3e6cc)"/><circle cx="43"' +
            ' cy="51" r="3.6" fill="var(--coral,#e2654c)" stroke="none"/><circle cx="77" cy="51" r="3.6" fill="va' +
            'r(--coral,#e2654c)" stroke="none"/><circle cx="60" cy="68" r="21.5" fill="var(--ayv-plate,#f3e6cc)"/' +
            '><path d="M56.4 71.4 Q60 70.2 63.6 71.4 Q63 75 60 75.4 Q57 75 56.4 71.4 Z" fill="var(--ayv-plate-ink' +
            ',#1e2b2a)" stroke="none"/><circle cx="51" cy="65" r="3.8" fill="var(--ayv-plate-ink,#1e2b2a)" stroke' +
            '="none"/><circle cx="69" cy="65" r="3.8" fill="var(--ayv-plate-ink,#1e2b2a)" stroke="none"/><circle ' +
            'cx="52.2" cy="63.6" r="1.3" fill="var(--ayv-plate,#f3e6cc)" stroke="none"/><circle cx="70.2" cy="63.' +
            '6" r="1.3" fill="var(--ayv-plate,#f3e6cc)" stroke="none"/><path d="M54 78.5 Q60 90 66 78.5 Q60 81 54' +
            ' 78.5 Z" fill="var(--coral,#e2654c)" stroke-width="3"/><path d="M43 8 H77 Q80 8 80 11 V29 Q80 32 77 ' +
            '32 H43 Q40 32 40 29 V11 Q40 8 43 8 Z" fill="var(--green2,#2c7a6a)"/><path d="M46.5 9.5 V30.5" fill="' +
            'none" stroke-width="3"/><path d="M52 15.68 H74" fill="none" stroke-width="3.2"/><path d="M45.5 27 A5' +
            ' 5.5 0 0 1 35.5 27 A5 5.5 0 0 1 45.5 27 Z" fill="var(--ayv-plate,#f3e6cc)"/><path d="M84.5 27 A5 5.5' +
            ' 0 0 1 74.5 27 A5 5.5 0 0 1 84.5 27 Z" fill="var(--ayv-plate,#f3e6cc)"/></g></svg>'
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
