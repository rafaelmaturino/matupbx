/**
 * SNEP dark mode toggle.
 *
 * The initial theme is applied before first paint by a tiny inline script in
 * the layouts (localStorage 'snep-theme' -> cookie 'snep-theme' ->
 * prefers-color-scheme). This file only handles the toggle button(s): it
 * flips html[data-theme], updates the icon, and persists the choice to both
 * localStorage and a cookie (the cookie lets the login page start in the
 * same theme). If the user never picked a theme manually, it also follows
 * OS theme changes.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'snep-theme';

    function storedTheme() {
        try {
            var value = window.localStorage.getItem(STORAGE_KEY);
            if (value === 'dark' || value === 'light') {
                return value;
            }
        } catch (e) { /* localStorage unavailable (private mode etc.) */ }
        var match = document.cookie.match(/(?:^|;\s*)snep-theme=(dark|light)/);
        return match ? match[1] : null;
    }

    function currentTheme() {
        return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    }

    function syncToggle() {
        var dark = currentTheme() === 'dark';
        var toggles = document.querySelectorAll('.snep-theme-toggle');
        for (var i = 0; i < toggles.length; i++) {
            toggles[i].setAttribute('aria-pressed', dark ? 'true' : 'false');
            toggles[i].setAttribute('title', dark ? 'Modo claro' : 'Modo escuro');
        }
        var icons = document.querySelectorAll('.snep-theme-icon');
        for (var j = 0; j < icons.length; j++) {
            icons[j].className = 'snep-theme-icon fa fa-fw ' + (dark ? 'fa-sun-o' : 'fa-moon-o');
        }
    }

    function applyTheme(theme, persist) {
        document.documentElement.setAttribute('data-theme', theme);
        document.documentElement.style.colorScheme = theme;
        if (persist) {
            try { window.localStorage.setItem(STORAGE_KEY, theme); } catch (e) { /* ignore */ }
            document.cookie = STORAGE_KEY + '=' + theme + '; path=/; max-age=31536000; SameSite=Lax';
        }
        syncToggle();
    }

    function toggleTheme(event) {
        if (event) { event.preventDefault(); }
        applyTheme(currentTheme() === 'dark' ? 'light' : 'dark', true);
    }

    function bind() {
        syncToggle();
        var toggles = document.querySelectorAll('.snep-theme-toggle');
        for (var i = 0; i < toggles.length; i++) {
            toggles[i].addEventListener('click', toggleTheme);
        }
        // Follow OS changes only while the user has not chosen manually.
        if (window.matchMedia) {
            var media = window.matchMedia('(prefers-color-scheme: dark)');
            var onChange = function (e) {
                if (!storedTheme()) {
                    applyTheme(e.matches ? 'dark' : 'light', false);
                }
            };
            if (media.addEventListener) {
                media.addEventListener('change', onChange);
            } else if (media.addListener) {
                media.addListener(onChange);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }

    window.SnepTheme = { toggle: toggleTheme, theme: currentTheme };
})();
