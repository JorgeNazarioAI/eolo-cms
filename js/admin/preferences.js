(function () {
    'use strict';

    const prefix = 'eolo:admin:';
    window.EoloAdminPreferences = {
        get(key, legacy) {
            try {
                const current = localStorage.getItem(prefix + key);
                if (current !== null || !legacy) return current;
                const previous = localStorage.getItem(legacy);
                if (previous !== null) localStorage.setItem(prefix + key, previous);
                return previous;
            } catch (_) {
                return null;
            }
        },
        set(key, value) {
            try { localStorage.setItem(prefix + key, String(value)); } catch (_) {}
        },
    };
})();
