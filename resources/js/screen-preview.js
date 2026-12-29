/*
 * Runs inside the sandboxed preview of an AI generated screen (put inline by ProjectStudio::previewDocument, not by
 * Vite). The generated markup has no scripts of its own, so this makes it feel alive: links open the other screens,
 * tabs / filters / chips switch, steppers count, and everything else says that it is only an example.
 */
(function () {
    // Buttons that do something instead of selecting something, so they never switch like a tab
    var ACTIONS = /^(simpan|tambah|batal|hapus|kirim|ekspor|unduh|bayar|check-?in|cari|catat|atur|ubah|edit|undang|proses|masuk|daftar|keluar|lanjut|buat|terapkan|cetak|bagikan|pesan|konfirmasi|sebelumnya|berikutnya|lihat|mulai|reset|tutup|notifikasi|filter|tolak|terima|setujui|validasi)\b/i;
    var groups = new WeakMap();
    var toastTimer;

    function label(el) {
        return (el.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function toast(text) {
        var box = document.getElementById('ideora-toast');
        if (!box) {
            box = document.createElement('div');
            box.id = 'ideora-toast';
            box.setAttribute('role', 'status');
            box.style.cssText = 'position:fixed;left:50%;bottom:88px;transform:translateX(-50%);z-index:2147483647;max-width:min(340px,calc(100vw - 32px));width:max-content;padding:10px 16px;border-radius:12px;background:#18181b;color:#fff;font-size:13px;line-height:1.45;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.25);transition:opacity .2s;pointer-events:none';
            document.body.appendChild(box);
        }
        box.textContent = text;
        box.style.opacity = '1';
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { box.style.opacity = '0'; }, 2600);
    }

    function explain(el) {
        var name = label(el) || el.getAttribute('aria-label') || '';
        toast((name && name.length <= 32 ? 'Tombol “' + name + '”' : 'Bagian ini') + ' baru contoh tampilan, belum menjalankan apa pun.');
    }

    function look(el) {
        return { own: el.className, inner: Array.from(el.querySelectorAll('*')).map(function (child) { return child.getAttribute('class'); }) };
    }

    function wear(el, style) {
        el.className = style.own;
        var children = el.querySelectorAll('*');
        if (children.length !== style.inner.length) return;
        children.forEach(function (child, i) { if (style.inner[i] !== null) child.setAttribute('class', style.inner[i]); });
    }

    // Tabs, filters and chips: neighbours that look the same except for the selected one(s)
    function groupOf(button) {
        var parent = button.parentElement;
        if (groups.has(parent)) return groups.get(parent);

        var items = Array.from(parent.children).filter(function (el) { return el.tagName === 'BUTTON' && label(el) && !ACTIONS.test(label(el)); });
        var kinds = {};
        items.forEach(function (el) { (kinds[el.className] = kinds[el.className] || []).push(el); });
        var names = Object.keys(kinds);
        var group = null;

        if (items.length >= 2 && names.length === 2) {
            var few = kinds[names[0]].length <= kinds[names[1]].length ? names[0] : names[1];
            // Two items: the first one is the selected one, as in "7H | 30H"
            if (items.length === 2) few = items[0].className;
            var many = names[0] === few ? names[1] : names[0];
            group = { items: items, on: look(kinds[few][0]), off: look(kinds[many][0]), several: kinds[few].length > 1, active: new Set(kinds[few]) };
        }
        groups.set(parent, group);
        return group;
    }

    function select(button) {
        var group = groupOf(button);
        if (!group || group.items.indexOf(button) < 0) return false;

        if (group.several) {
            var on = !group.active.has(button);
            group.active[on ? 'add' : 'delete'](button);
            wear(button, on ? group.on : group.off);
            return true;
        }
        group.active.forEach(function (el) { wear(el, group.off); });
        group.active = new Set([button]);
        wear(button, group.on);
        return true;
    }

    // "− 2 +": an icon button on each side of a number
    function step(button) {
        var parts = Array.from(button.parentElement.children);
        if (label(button).length > 1 || parts.length !== 3 || parts[0].tagName !== 'BUTTON' || parts[2].tagName !== 'BUTTON' || parts[1].querySelector('button, a')) return false;
        var walker = document.createTreeWalker(parts[1], NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) {
            var found = walker.currentNode.data.match(/\d+/);
            if (!found) continue;
            var next = Math.max(0, Number(found[0]) + (button === parts[2] ? 1 : -1));
            walker.currentNode.data = walker.currentNode.data.replace(/\d+/, next);
            return true;
        }
        return false;
    }

    function showPassword(button) {
        var input = button.parentElement.querySelector('input[type="password"], input[data-shown]');
        if (!input || label(button)) return false;
        input.toggleAttribute('data-shown', input.type === 'password');
        input.type = input.type === 'password' ? 'text' : 'password';
        return true;
    }

    document.addEventListener('click', function (event) {
        var el = event.target.closest('a, button');
        if (!el) return;

        if (el.tagName === 'A') {
            event.preventDefault();
            var href = el.getAttribute('href') || '';
            if (href.indexOf('#screen:') === 0) parent.postMessage({ type: 'ideora-nav', slug: href.slice(8) }, '*');
            else explain(el);
            return;
        }
        if (!showPassword(el) && !step(el) && !select(el)) explain(el);
    });
    document.addEventListener('submit', function (event) { event.preventDefault(); });

    // The markup stays hidden (see ProjectStudio::previewDocument) until Tailwind has written its styles:
    // its reset takes away the default margin of the body. After 5 seconds it is shown anyway.
    // setTimeout instead of requestAnimationFrame: hidden screens have no animation frames.
    var started = Date.now();
    (function waitForStyles() {
        if (getComputedStyle(document.body).marginTop !== '0px' && Date.now() - started < 5000) {
            setTimeout(waitForStyles, 30);
            return;
        }
        document.documentElement.classList.add('ideora-ready');
        parent.postMessage({ type: 'ideora-ready' }, '*');
        background();
    })();

    // The phone frame around the screen takes over its background color
    function background() {
        var el = document.body.firstElementChild;
        if (el) parent.postMessage({ type: 'ideora-bg', color: getComputedStyle(el).backgroundColor }, '*');
    }
    window.addEventListener('load', function () { setTimeout(background, 150); setTimeout(background, 1200); });
})();
