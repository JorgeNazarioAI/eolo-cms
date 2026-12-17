(function () {
    'use strict';

    window.EoloAdminNotify = {
        show(message, level = 'status') {
            const host = document.getElementById(level === 'error' ? 'adminAlerts' : 'adminNotices');
            if (!host || !message) return;
            const notice = document.createElement('div');
            notice.className = 'admin-notice';
            notice.textContent = message;
            host.append(notice);
            setTimeout(() => notice.remove(), level === 'error' ? 8500 : 4200);
        },
    };
})();
