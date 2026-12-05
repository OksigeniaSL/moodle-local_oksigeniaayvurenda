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
 * «A class comes»: the desk when a whole class comes to the library. What they bring first: its label passed, or its
 * cover touched on the ledge, and it is home, without choosing the child. Then the class as faces: a child touched opens
 * their panel (what they have to bring back, and which book they take: its label, or its cover found by the title); a
 * book passed with nobody open asks whose it is, and a face touched gives it. Each loan with «Undo», back to the class
 * by itself with the child marked. Nothing on a child's card says they have no book: the queue sees the screen.
 * Everything is asked to the desk (desk_action) and the class is read again after each step, so the screen says what
 * the library knows. Plain script, for Chrome 93 and Firefox 98.
 *
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';
    var config = window.AYV || {};
    var visit = config.classvisit || null;
    var str = config.strings || {};
    var root = document.getElementById('ayv-vc');
    if (!root || !visit || !window.Promise) {
        return;
    }
    var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var form = document.getElementById('ayv-vc-pasa');
    var input = document.getElementById('ayv-code');
    var say = document.getElementById('ayv-vc-dice');
    var today = document.getElementById('ayv-vc-hoy');
    var ledge = document.getElementById('ayv-vc-balda');
    var crate = document.getElementById('ayv-vc-caja');
    var faces = document.getElementById('ayv-vc-ninos');
    var handbox = document.getElementById('ayv-vc-mano');
    var layer = document.getElementById('ayv-vc-capa');
    var group = visit.group;
    var children = visit.children || [];
    // What came back while this screen was open, when the desk does not say it (back): the crate counts it.
    var backhere = [];
    // A book passed with nobody open: whose is it?
    var hand = null;
    // The child whose panel is open.
    var open = 0;
    var toast = null;
    var toastTimer = 0;

    var T = function(key, a) {
        var text = str[key] || key;
        if (a === undefined) {
            return text;
        }
        if (typeof a === 'object') {
            // A name that ends in its own full stop («Hugo C.») at the end of a sentence keeps only one.
            return text.replace(/\{\$a->(\w+)\}/g, function(m, k) {
                return a[k] === undefined ? '' : a[k];
            }).replace(/\.\.$/, '.');
        }
        return text.replace('{$a}', function() {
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
    var icon = function(path) {
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2.5');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        var p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        p.setAttribute('d', path);
        svg.appendChild(p);
        return svg;
    };
    var TICK = 'm5 12 5 5 9-10';
    var CROSS = 'M6 6l12 12M18 6 6 18';
    var BARS = 'M3 5v14M7 5v14M10 5v14M14 5v14M17 5v14M21 5v14';

    var post = function(args) {
        var all = {library: config.library};
        Object.keys(args).forEach(function(key) {
            all[key] = args[key];
        });
        // Each answer of the desk sounds as at the desk: a loan, a return, a no.
        return window.ayvServiceJson(config.ajaxurl, all).then(function(answer) {
            if (answer && answer.sound && window.ayvTone) {
                window.ayvTone(answer.sound);
            }
            return answer;
        });
    };
    // The class again, as the library has it now.
    var reload = function() {
        return post({action: 'class', group: group}).then(function(answer) {
            children = answer.children || [];
            paint();
            return children;
        });
    };
    var child = function(id) {
        for (var i = 0; i < children.length; i++) {
            if (children[i].id === Number(id)) {
                return children[i];
            }
        }
        return null;
    };
    // What the field says: a message for a while, else how it works.
    var tell = function(text, wrong) {
        say.textContent = text || say.getAttribute('data-hint') || '';
        say.classList.toggle('ayv-vc-no', !!wrong);
    };

    // A face: the photo of the child or their bichito, or the first letter.
    var face = function(who, cls) {
        var box = el('span', 'ayv-cara' + (cls ? ' ' + cls : ''));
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
    // A cover: its picture, or the drawn one of the house with its title.
    var cover = function(book) {
        var box = el('span', 'ayv-vc-tapa');
        box.setAttribute('aria-hidden', 'true');
        if (book.cover) {
            var img = document.createElement('img');
            img.src = book.cover;
            img.alt = '';
            img.loading = 'lazy';
            box.appendChild(img);
        } else {
            var drawn = el('span', 'ayv-cover ayv-cover-' + ((book.loanid || book.recordid || 0) % 6));
            drawn.appendChild(el('span', 'ayv-cover-title', book.title));
            box.appendChild(drawn);
        }
        return box;
    };
    // Two children called the same: the first letter of the surname tells them apart.
    var names = function() {
        var seen = {};
        children.forEach(function(c) {
            seen[c.firstname] = (seen[c.firstname] || 0) + 1;
        });
        children.forEach(function(c) {
            var rest = c.name.indexOf(c.firstname) === 0 ? c.name.slice(c.firstname.length).trim() : '';
            c.callname = seen[c.firstname] > 1 && rest ? c.firstname + ' ' + rest.charAt(0) + '.' : c.firstname;
        });
    };

    // ---- What they bring, on the ledge; what came back, in the crate ----
    var paintLedge = function() {
        ledge.textContent = '';
        var out = [];
        children.forEach(function(c) {
            (c.out || []).forEach(function(book) {
                out.push({who: c, book: book});
            });
        });
        if (!out.length) {
            ledge.appendChild(el('li', 'ayv-vc-nada', T('deskclassbringnone')));
        }
        out.forEach(function(one) {
            var li = el('li');
            var button = el('button', 'ayv-vc-trae');
            button.type = 'button';
            button.setAttribute('data-loan', one.book.loanid);
            // Its name is what it shows, with what a screen reader also needs said around it (never an aria-label that
            // leaves out the title written on a drawn cover).
            button.appendChild(cover(one.book));
            button.appendChild(face(one.who));
            button.appendChild(el('span', 'ayv-sr', T('deskclassbringlabel', one.book.title) + ' '));
            button.appendChild(el('span', 'ayv-vc-trae-n', one.who.callname));
            button.addEventListener('click', function() {
                giveBack(one.book, one.who, button);
            });
            li.appendChild(button);
            ledge.appendChild(li);
        });
        var back = [];
        children.forEach(function(c) {
            (c.back || []).forEach(function(book) {
                back.push(book);
            });
        });
        if (!children.some(function(c) {
            return c.back !== undefined;
        })) {
            back = backhere.slice();
        }
        crate.textContent = '';
        var inside = el('span', 'ayv-vc-caja-dentro');
        back.slice(-3).forEach(function(book) {
            inside.appendChild(cover(book));
        });
        crate.appendChild(inside);
        var front = el('span', 'ayv-vc-caja-frente');
        front.appendChild(el('b', '', String(back.length)));
        front.appendChild(el('span', '', T('deskclassback')));
        crate.appendChild(front);
        crate.setAttribute('data-count', back.length);
    };

    // ---- The class, as faces ----
    var paintFaces = function() {
        faces.textContent = '';
        children.forEach(function(c) {
            var li = el('li');
            var button = el('button', 'ayv-vc-nino');
            button.type = 'button';
            button.setAttribute('data-child', c.id);
            var took = (c.today || []).filter(function(b) {
                return !b.returned;
            });
            var label = '';
            if (took.length) {
                button.classList.add('ayv-vc-hoy-si');
                button.appendChild(cover(took[took.length - 1]));
                var tick = el('span', 'ayv-vc-visto');
                tick.appendChild(icon(TICK));
                button.appendChild(tick);
                label = T('deskclasstooklabel', took[took.length - 1].title);
            } else if ((c.out || []).length) {
                button.appendChild(cover(c.out[0]));
                label = T('deskclasshaslabel', c.out[0].title);
            }
            button.insertBefore(face(c), button.firstChild);
            button.appendChild(el('span', 'ayv-vc-nombre', c.callname));
            if (label) {
                button.appendChild(el('span', 'ayv-sr', label));
            }
            button.addEventListener('click', function() {
                if (hand) {
                    giveHand(c);
                } else {
                    openPanel(c.id);
                }
            });
            li.appendChild(button);
            faces.appendChild(li);
        });
        root.classList.toggle('ayv-vc-dando', !!hand);
    };
    var paintToday = function() {
        var lent = 0;
        var back = 0;
        children.forEach(function(c) {
            lent += (c.today || []).length;
            back += (c.back || []).length;
        });
        if (!children.some(function(c) {
            return c.back !== undefined;
        })) {
            back = backhere.length;
        }
        today.textContent = lent || back ? T('deskclasstoday', {back: back, lent: lent}) : T('deskclasstodaynone');
    };
    var paint = function() {
        names();
        paintLedge();
        paintFaces();
        paintToday();
        if (open) {
            paintPanel();
        }
    };
    var mark = function(id) {
        var card = faces.querySelector('[data-child="' + id + '"]');
        if (card && !still) {
            card.classList.remove('ayv-vc-marca');
            void card.offsetWidth;
            card.classList.add('ayv-vc-marca');
        }
    };

    // ---- What was just done, with «Undo» ----
    var done = function(text, book, undo) {
        if (toast) {
            toast.parentNode.removeChild(toast);
        }
        window.clearTimeout(toastTimer);
        toast = el('div', 'ayv-vc-hecho');
        toast.setAttribute('role', 'status');
        if (book) {
            toast.appendChild(cover(book));
        }
        toast.appendChild(el('span', '', text));
        if (undo) {
            var button = el('button', '', T('deskclassundo'));
            button.type = 'button';
            button.addEventListener('click', function() {
                button.disabled = true;
                post({action: 'undo', loanid: undo.loanid, what: undo.what}).then(function() {
                    if (undo.what === 'returned') {
                        backhere = backhere.filter(function(b) {
                            return b.loanid !== undo.loanid;
                        });
                    }
                    return reload();
                }).then(function() {
                    done(T('deskclassundone'));
                }).catch(function() {
                    button.disabled = false;
                });
            });
            toast.appendChild(button);
        }
        root.appendChild(toast);
        toastTimer = window.setTimeout(function() {
            if (toast) {
                toast.parentNode.removeChild(toast);
                toast = null;
            }
        }, undo ? 9000 : 3500);
    };

    // ---- Bringing back: the cover flies into the crate ----
    var fly = function(from) {
        if (still || !from || !crate.offsetParent) {
            return;
        }
        var start = from.getBoundingClientRect();
        var end = crate.getBoundingClientRect();
        var ghost = from.cloneNode(true);
        ghost.classList.add('ayv-vc-vuela');
        ghost.style.left = start.left + 'px';
        ghost.style.top = start.top + 'px';
        ghost.style.width = start.width + 'px';
        root.appendChild(ghost);
        window.requestAnimationFrame(function() {
            ghost.style.transform = 'translate(' + (end.left + end.width / 2 - start.left - start.width / 2) + 'px,' +
                (end.top + 10 - start.top) + 'px) scale(.55) rotate(-8deg)';
            ghost.style.opacity = '0.2';
        });
        window.setTimeout(function() {
            ghost.parentNode.removeChild(ghost);
        }, 600);
    };
    var giveBack = function(book, who, from) {
        var tapa = from ? from.querySelector('.ayv-vc-tapa') : null;
        return post({action: 'giveback', loanid: book.loanid, readerid: who.id}).then(function(answer) {
            fly(tapa);
            backhere.push({loanid: book.loanid, title: book.title, cover: book.cover, readerid: who.id});
            done(T('deskclassreturned', {title: book.title, name: who.callname}), book,
                {loanid: answer.loanid || book.loanid, what: 'returned'});
            return reload();
        }).catch(function(error) {
            tell(error && error.message ? error.message : T('deskclassfailed'), true);
        });
    };

    // ---- A book in hand, waiting for its child ----
    var takeUp = function(code, answer) {
        hand = {code: code, title: answer.title || '', cover: answer.cover || null, itemid: answer.itemid || 0};
        handbox.textContent = '';
        handbox.className = 'ayv-vc-mano';
        handbox.hidden = false;
        handbox.appendChild(cover(hand));
        var p = el('p');
        p.appendChild(el('b', '', hand.title));
        p.appendChild(document.createTextNode(' ' + T('deskclasswho')));
        handbox.appendChild(p);
        var drop = el('button', 'ayv-button ayv-button-quiet', T('deskclasscancel'));
        drop.type = 'button';
        drop.addEventListener('click', dropHand);
        handbox.appendChild(drop);
        paintFaces();
        tell('');
    };
    var dropHand = function() {
        hand = null;
        handbox.hidden = true;
        handbox.textContent = '';
        paintFaces();
        input.focus();
    };
    var giveHand = function(c) {
        var book = hand;
        dropHand();
        lend({action: 'scan', code: book.code, readerid: c.id}, c, book);
    };

    // ---- Lending: the answer of the desk, then the class again ----
    var lend = function(args, c, book, force) {
        if (force) {
            args.force = 1;
        }
        return post(args).then(function(answer) {
            if (answer.kind === 'lent') {
                var title = answer.title || (book && book.title) || '';
                var lentbook = {loanid: answer.loanid, title: title, cover: answer.cover || (book && book.cover) || null};
                return reload().then(function() {
                    // «Undo» comes once the panel has gone: on a phone it would cover the moment.
                    landed(c, lentbook, function() {
                        done(T('deskclasslent', {name: c.callname, title: title}), lentbook, {loanid: answer.loanid, what: 'lent'});
                    });
                });
            }
            if (answer.kind === 'returned') {
                // The book the child brought, passed in their panel: home, and the panel says so.
                backhere.push({loanid: answer.loanid, title: answer.title || '', cover: answer.cover || null, readerid: c.id});
                return reload().then(function() {
                    done(answer.message || T('deskclassreturned', {title: answer.title || '', name: c.callname}), null,
                        answer.loanid ? {loanid: answer.loanid, what: 'returned'} : null);
                });
            }
            if (answer.kind === 'stop' && open) {
                // The library's rule says no (one book at a time, a late one): said in the panel, with a way past it.
                waitBox(answer.message, answer.forceable ? function() {
                    lend(args, c, book, true);
                } : null);
                return null;
            }
            tell(answer.message || T('deskclassfailed'), true);
            return null;
        }).catch(function(error) {
            tell(error && error.message ? error.message : T('deskclassfailed'), true);
        });
    };

    // ---- A child's panel ----
    var lastFocus = null;
    var openPanel = function(id) {
        open = Number(id);
        lastFocus = faces.querySelector('[data-child="' + id + '"]');
        paintPanel();
        var field = layer.querySelector('.ayv-vc-busca input');
        if (field) {
            field.focus();
        }
    };
    var closePanel = function() {
        open = 0;
        layer.textContent = '';
        if (lastFocus && document.body.contains(lastFocus)) {
            lastFocus.focus({preventScroll: true});
        }
        input.focus({preventScroll: true});
    };
    var findTimer = 0;
    var findSeq = 0;
    var waitBox = function(text, force) {
        var box = layer.querySelector('[data-vc-espera]');
        if (!box) {
            return;
        }
        box.hidden = false;
        box.textContent = '';
        box.appendChild(el('span', '', text));
        if (force) {
            var button = el('button', 'ayv-button ayv-button-quiet', T('deskclassforce'));
            button.type = 'button';
            button.addEventListener('click', force);
            box.appendChild(el('br'));
            box.appendChild(button);
        }
    };
    var books = function(list, c, hint) {
        var wrap = document.createDocumentFragment();
        if (hint) {
            wrap.appendChild(el('p', 'ayv-vc-libros-t', hint));
        }
        var ul = el('ul', 'ayv-vc-libros');
        list.forEach(function(book) {
            var li = el('li');
            var button = el('button', 'ayv-vc-libro');
            button.type = 'button';
            button.appendChild(cover(book));
            button.appendChild(el('span', 'ayv-vc-libro-t', book.title));
            if (book.free === 0) {
                button.disabled = true;
                button.appendChild(el('span', 'ayv-vc-libro-n', T('deskclassnonefree')));
            }
            button.addEventListener('click', function() {
                lend({action: 'lendrecord', recordid: book.recordid, readerid: c.id}, c, book);
            });
            li.appendChild(button);
            ul.appendChild(li);
        });
        wrap.appendChild(ul);
        return wrap;
    };
    var paintPanel = function() {
        var c = child(open);
        if (!c) {
            closePanel();
            return;
        }
        var typed = '';
        var old = layer.querySelector('.ayv-vc-busca input');
        if (old) {
            typed = old.value;
        }
        layer.textContent = '';
        var shade = el('div', 'ayv-vc-fondo');
        shade.addEventListener('click', closePanel);
        layer.appendChild(shade);
        var panel = el('section', 'ayv-vc-panel');
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'true');
        panel.setAttribute('aria-labelledby', 'ayv-vc-panel-t');
        var head = el('div', 'ayv-vc-panel-cabeza');
        head.appendChild(face(c));
        var h2 = el('h2', '', c.callname);
        h2.id = 'ayv-vc-panel-t';
        h2.appendChild(el('span', '', c.name));
        head.appendChild(h2);
        var x = el('button', 'ayv-vc-cerrar');
        x.type = 'button';
        x.setAttribute('aria-label', T('deskclassclose'));
        x.appendChild(icon(CROSS));
        x.addEventListener('click', closePanel);
        head.appendChild(x);
        panel.appendChild(head);
        var body = el('div', 'ayv-vc-panel-cuerpo');
        // What they have to bring back, and what came back now.
        var back = (c.back || []).concat(backhere.filter(function(b) {
            return b.readerid === c.id;
        }));
        if ((c.out || []).length || back.length) {
            var debe = el('section');
            debe.appendChild(el('h3', '', T('deskclasshas')));
            var ul = el('ul', 'ayv-vc-debe');
            (c.out || []).forEach(function(book) {
                var li = el('li');
                li.appendChild(cover(book));
                li.appendChild(el('b', '', book.title));
                if (book.when) {
                    li.appendChild(el('span', 'ayv-vc-debe-cuando', book.when));
                }
                var button = el('button', 'ayv-button', T('deskclassbrought'));
                button.type = 'button';
                button.addEventListener('click', function() {
                    button.disabled = true;
                    giveBack(book, c, li);
                });
                li.appendChild(button);
                ul.appendChild(li);
            });
            back.forEach(function(book) {
                var li = el('li');
                li.appendChild(cover(book));
                li.appendChild(el('b', '', book.title));
                li.appendChild(el('span', 'ayv-vc-vuelto', T('deskclassbackdone')));
                ul.appendChild(li);
            });
            debe.appendChild(ul);
            body.appendChild(debe);
        }
        // Which book they take.
        var takes = el('section');
        takes.appendChild(el('h3', '', T('deskclasstakes')));
        var pass = el('p', 'ayv-vc-pasalo');
        pass.appendChild(icon(BARS));
        pass.appendChild(el('span', '', T('deskclasspass')));
        takes.appendChild(pass);
        var find = el('form', 'ayv-vc-busca');
        find.setAttribute('role', 'search');
        var label = el('label', 'ayv-sr', T('deskclassfind'));
        label.setAttribute('for', 'ayv-vc-busca');
        find.appendChild(label);
        var field = el('input');
        field.id = 'ayv-vc-busca';
        field.type = 'search';
        field.autocomplete = 'off';
        field.spellcheck = false;
        field.placeholder = T('deskclassfindhint');
        field.value = typed;
        find.appendChild(field);
        takes.appendChild(find);
        var wait = el('p', 'ayv-vc-espera');
        wait.setAttribute('data-vc-espera', '');
        wait.hidden = true;
        takes.appendChild(wait);
        var shelf = el('div');
        takes.appendChild(shelf);
        if ((visit.suggest || []).length && !typed) {
            shelf.appendChild(books(visit.suggest, c, visit.suggestlabel));
        }
        body.appendChild(takes);
        panel.appendChild(body);
        layer.appendChild(panel);
        // Enter: a label passed (the desk lends it, or brings it home); words typed look for the book by its title.
        find.addEventListener('submit', function(e) {
            e.preventDefault();
            var code = field.value.trim();
            window.clearTimeout(findTimer);
            if (!code) {
                return;
            }
            field.value = '';
            lend({action: 'scan', code: code, readerid: c.id}, c, null);
        });
        field.addEventListener('input', function() {
            window.clearTimeout(findTimer);
            var words = field.value.trim();
            if (words.length < 3) {
                shelf.textContent = '';
                if (!words && (visit.suggest || []).length) {
                    shelf.appendChild(books(visit.suggest, c, visit.suggestlabel));
                }
                return;
            }
            var seq = ++findSeq;
            findTimer = window.setTimeout(function() {
                post({action: 'find', code: words, readerid: c.id}).then(function(answer) {
                    if (seq !== findSeq || !layer.contains(shelf)) {
                        return;
                    }
                    shelf.textContent = '';
                    var found = answer.books || [];
                    if (!found.length) {
                        shelf.appendChild(el('p', 'ayv-vc-libros-t', T('deskclassfoundnone')));
                        return;
                    }
                    shelf.appendChild(books(found, c, T('deskclassfound')));
                }).catch(function() {
                    // The field stays: Enter still asks the desk.
                });
            }, 350);
        });
    };
    // Lent: the cover lands, the panel goes by itself and the child's card is marked.
    var landed = function(c, book, then) {
        if (!open) {
            mark(c.id);
            then();
            return;
        }
        var panel = layer.querySelector('.ayv-vc-panel');
        var body = panel ? panel.querySelector('.ayv-vc-panel-cuerpo') : null;
        if (body) {
            var moment = el('div', 'ayv-vc-prestado');
            moment.appendChild(cover(book));
            moment.appendChild(el('p', '', T('deskclassfor', c.callname)));
            body.parentNode.replaceChild(moment, body);
        }
        window.setTimeout(function() {
            if (open === c.id) {
                closePanel();
            }
            mark(c.id);
            then();
        }, still ? 600 : 1300);
    };

    // ---- The field of the desk: a label, a card ----
    var read = function(code) {
        tell('');
        post({action: 'scan', code: code}).then(function(answer) {
            if (answer.kind === 'returned') {
                var who = child(answer.readerid) || {callname: answer.who || '', id: answer.readerid};
                var tile = ledge.querySelector('[data-loan="' + answer.loanid + '"]');
                fly(tile ? tile.querySelector('.ayv-vc-tapa') : null);
                backhere.push({loanid: answer.loanid, title: answer.title || '', cover: answer.cover || null, readerid: who.id});
                done(T('deskclassreturned', {title: answer.title || '', name: who.callname}), null,
                    answer.loanid ? {loanid: answer.loanid, what: 'returned'} : null);
                return reload();
            }
            if (answer.kind === 'reader' && answer.reader) {
                if (child(answer.reader.id)) {
                    openPanel(answer.reader.id);
                } else {
                    tell(T('deskclassnotclass', group), true);
                }
                return null;
            }
            if (answer.kind === 'needreader') {
                takeUp(code, answer);
                return null;
            }
            if (answer.kind === 'choose') {
                tell(T('deskclasstapfirst'));
                return null;
            }
            tell(answer.message || T('deskclassfailed'), true);
            return null;
        }).catch(function(error) {
            tell(error && error.message ? error.message : T('deskclassfailed'), true);
        });
    };
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        var code = input.value.trim();
        input.value = '';
        if (code) {
            read(code);
        }
    });
    if (window.AYVCamera) {
        window.AYVCamera.wire(config, function(code) {
            if (open) {
                var c = child(open);
                lend({action: 'scan', code: code, readerid: c.id}, c, null);
            } else {
                read(code);
            }
        }, function() {
            input.focus();
        });
    }
    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Escape') {
            return;
        }
        if (open) {
            e.preventDefault();
            closePanel();
        } else if (hand) {
            e.preventDefault();
            dropHand();
        }
    });
    // The field keeps the focus, as at the desk: after a click on nothing, it comes back.
    document.addEventListener('click', function(e) {
        if (!open && !e.target.closest('button, a, input, select, textarea, label')) {
            input.focus({preventScroll: true});
        }
    });

    // ---- «Done»: what the class took today ----
    document.getElementById('ayv-vc-terminar').addEventListener('click', function() {
        var took = [];
        var back = 0;
        children.forEach(function(c) {
            (c.today || []).forEach(function(book) {
                took.push({who: c, book: book});
            });
            back += (c.back || []).length;
        });
        if (!children.some(function(c) {
            return c.back !== undefined;
        })) {
            back = backhere.length;
        }
        var end = el('section', 'ayv-vc-fin');
        end.setAttribute('aria-labelledby', 'ayv-vc-fin-t');
        var h1 = el('h1', '', T('deskclassdoneheading', group));
        h1.id = 'ayv-vc-fin-t';
        h1.tabIndex = -1;
        end.appendChild(h1);
        var figures = el('ul', 'ayv-vc-fin-cifras');
        var fig = function(n, text) {
            var li = el('li');
            li.appendChild(el('b', '', String(n)));
            li.appendChild(el('span', '', text));
            figures.appendChild(li);
        };
        fig(took.length, T(took.length === 1 ? 'deskclassdonelentone' : 'deskclassdonelent'));
        fig(back, T(back === 1 ? 'deskclassdonebackone' : 'deskclassdoneback'));
        end.appendChild(figures);
        if (took.length) {
            var list = el('ul', 'ayv-vc-fin-libros');
            took.forEach(function(one) {
                var li = el('li');
                li.appendChild(cover(one.book));
                li.appendChild(face(one.who));
                li.appendChild(el('span', '', one.who.callname));
                list.appendChild(li);
            });
            end.appendChild(list);
        } else {
            end.appendChild(el('p', '', T('deskclassdonenone')));
        }
        if (visit.challenge) {
            end.appendChild(el('p', 'ayv-vc-reto', visit.challenge));
        }
        var buttons = el('div', 'ayv-vc-botones');
        var again = el('button', 'ayv-button ayv-button-quiet', T('deskclassagain'));
        again.type = 'button';
        buttons.appendChild(again);
        if (visit.otherurl) {
            var other = el('a', 'ayv-button ayv-button-quiet', T('deskclassanother'));
            other.href = visit.otherurl;
            buttons.appendChild(other);
        }
        if (visit.deskurl) {
            var desk = el('a', 'ayv-button', T('deskclassdesk'));
            desk.href = visit.deskurl;
            buttons.appendChild(desk);
        }
        end.appendChild(buttons);
        root.hidden = true;
        root.parentNode.insertBefore(end, root);
        h1.focus();
        again.addEventListener('click', function() {
            end.parentNode.removeChild(end);
            root.hidden = false;
            input.focus();
        });
    });

    paint();
    input.focus();
})();
