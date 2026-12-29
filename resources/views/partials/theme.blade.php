{{-- Applies the saved theme before the first paint (dark is the default). Include it inside <head>.
     Colors for light mode live in resources/css/theme.css; the button is <x-theme-toggle />. --}}
<script>
    (() => {
        const read = () => {
            try { return localStorage.getItem('ideora.theme') === 'light' ? 'light' : 'dark'; } catch (e) { return window.ideoraThemeValue || 'dark'; }
        };
        const apply = (doc = document) => {
            const theme = read();
            doc.documentElement.dataset.theme = theme;
            const meta = doc.querySelector('meta[name="theme-color"]');
            if (meta) {
                meta.dataset.dark ??= meta.content;
                meta.content = theme === 'light' ? '#f2f2f2' : meta.dataset.dark;
            }
        };
        // The link in the password email carries the last chosen theme, because it may open in another browser.
        // Used once per link, so a switch made on that page afterwards stays.
        try {
            const linked = new URLSearchParams(location.search).get('theme');
            if (['light', 'dark'].includes(linked) && sessionStorage.getItem('ideora.themeLink') !== location.pathname) {
                sessionStorage.setItem('ideora.themeLink', location.pathname);
                localStorage.setItem('ideora.theme', linked);
            }
        } catch (e) {}
        apply();

        if (window.ideoraToggleTheme) return;
        window.ideoraToggleTheme = () => {
            const theme = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
            window.ideoraThemeValue = theme;
            try { localStorage.setItem('ideora.theme', theme); } catch (e) {}
            document.documentElement.dataset.theme = theme;
            apply();
            window.dispatchEvent(new CustomEvent('ideora:theme', { detail: theme }));
        };
        // wire:navigate replaces the <html> attributes, and another tab may change the choice
        document.addEventListener('livewire:navigated', () => apply());
        window.addEventListener('storage', (event) => { if (event.key === 'ideora.theme') apply(); });
    })();
</script>
