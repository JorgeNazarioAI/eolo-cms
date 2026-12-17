(() => {
    'use strict';

    const drawer = document.getElementById('brandingPreview');
    if (!drawer) return;

    const viewport = document.getElementById('bpvViewport');
    const windowPreview = document.getElementById('bpvWindow');
    const page = document.getElementById('bpPreviewPage');
    const close = document.getElementById('brandingPreviewClose');
    const mainTrigger = document.getElementById('brandingPreviewBtn');
    const triggerLabel = mainTrigger.querySelector('.js-preview-btn-label');
    const triggers = [mainTrigger, ...document.querySelectorAll('[data-brand-menu-preview]')];
    const stateButtons = [...drawer.querySelectorAll('.js-menu-seg')];
    const deviceButtons = [...drawer.querySelectorAll('.js-device-btn')];
    const burger = drawer.querySelector('.js-bp-burger');
    const mobileClose = drawer.querySelector('.js-bp-burger-close');
    const mobilePanel = document.getElementById('bpMobilePanel');
    const headerForm = document.getElementById('brandingHeaderForm');
    const buttonForm = document.getElementById('brandingButtonForm');
    const buttonOptions = document.getElementById('bpvButtonOptions');
    const buttonNotice = document.getElementById('bpvButtonNotice');
    const interaction = [...buttonOptions.querySelectorAll('[data-button-interaction]')];
    const compactScreen = matchMedia('(max-width: 1199px)');
    const [navLogo, middleLogo] = [drawer.querySelector('.bp-nav-logo'), drawer.querySelector('.bp-ext-logo')];
    const ctas = ['bpNavCta', 'bpExtCta', 'bpMobileCta'].map(id => document.getElementById(id));
    const phones = ['bpNavPhone', 'bpExtPhone', 'bpMobilePhone'].map(id => document.getElementById(id));

    let opener;
    let device = 'desktop';
    let state = 'scrolled';
    let closedMobileState = state;
    let closedMobileDevice = device;

    function selectInteraction(value) {
        if (buttonOptions.hidden) delete drawer.dataset.buttonInteraction;
        else drawer.dataset.buttonInteraction = value;
        interaction.forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.buttonInteraction === value));
        });
    }

    interaction.forEach(button => button.addEventListener('click', () => selectInteraction(button.dataset.buttonInteraction)));

    function setOpen(open) {
        if (!open && drawer.contains(document.activeElement)) opener?.focus();
        document.body.classList.toggle('branding-preview-open', open);
        drawer.inert = !open;
        drawer.setAttribute('aria-hidden', String(!open));
        triggers.forEach(button => button.setAttribute('aria-expanded', String(open)));
        triggerLabel.textContent = open ? 'Ocultar vista previa' : 'Ver vista previa';
        if (open) {
            renderHeader();
            close.focus();
        }
    }

    triggers.forEach(trigger => trigger.addEventListener('click', () => {
        const mobileRequested = trigger.hasAttribute('data-mobile-logo-preview');
        const open = drawer.inert || mobileRequested;
        if (mobileRequested) {
            setDevice('mobile');
            setState('trans', true);
        }
        if (open) {
            opener = trigger;
            buttonOptions.hidden = !trigger.hasAttribute('data-brand-button-preview');
            selectInteraction('rest');
        }
        setOpen(open);
    }));
    close.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', event => {
        if (drawer.inert || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            setOpen(false);
            event.preventDefault();
        }
        if (event.key !== 'Tab' || !compactScreen.matches) return;
        const controls = [...drawer.querySelectorAll('button, summary')]
            .filter(control => !control.disabled && !control.closest('[inert]') && control.getClientRects().length);
        const first = controls[0];
        const last = controls.at(-1);
        const wrap = event.shiftKey ? document.activeElement === first : document.activeElement === last;
        if (!drawer.contains(document.activeElement) || wrap) {
            event.preventDefault();
            (event.shiftKey ? last : first)?.focus();
        }
    });

    function setDevice(next) {
        windowPreview.classList.replace('device-' + device, 'device-' + next);
        device = next;
        deviceButtons.forEach(button => {
            const selected = button.dataset.device === device;
            button.classList.toggle('active', selected);
            button.setAttribute('aria-pressed', String(selected));
        });
    }

    function setState(next, keepDevice = false) {
        if (!['trans', 'scrolled', 'mobile'].includes(next)) return;
        if (next === 'mobile' && state !== 'mobile') closedMobileDevice = device;
        if (next !== 'mobile' && state === 'mobile' && !keepDevice) setDevice(closedMobileDevice);
        state = next;
        if (state === 'mobile') setDevice('mobile');
        else closedMobileState = state;
        const mobile = state === 'mobile';
        viewport.classList.toggle('menu-transparent', state === 'trans');
        viewport.classList.toggle('menu-scrolled', state !== 'trans');
        viewport.classList.toggle('burger-open', mobile);
        mobilePanel.hidden = !mobile;
        page.inert = mobile;
        burger.setAttribute('aria-expanded', String(mobile));
        stateButtons.forEach(button => {
            const selected = button.dataset.menu === state;
            button.classList.toggle('active', selected);
            button.setAttribute('aria-pressed', String(selected));
        });
        if (mobile) {
            const submenu = mobilePanel.querySelector('details');
            if (submenu) submenu.open = true;
        }
        renderHeader();
    }

    stateButtons.forEach(button => button.addEventListener('click', () => setState(button.dataset.menu)));
    deviceButtons.forEach(button => button.addEventListener('click', () => {
        setDevice(button.dataset.device);
        if (device !== 'mobile' && state === 'mobile') setState(closedMobileState, true);
        else renderHeader();
    }));
    burger.addEventListener('click', () => {
        setState('mobile');
        mobileClose.focus();
    });
    mobileClose.addEventListener('click', () => {
        setState(closedMobileState, true);
        burger.focus();
    });
    document.addEventListener('brand-menu-state', event => {
        buttonOptions.hidden = true;
        selectInteraction('rest');
        setState(event.detail);
    });
    document.addEventListener('brand-header-button-state', event => {
        if (!drawer.inert && buttonOptions.hidden) {
            buttonOptions.hidden = false;
            selectInteraction('rest');
        }
        setState(event.detail);
    });

    function field(name, fallback = '') {
        return (buttonForm?.elements.namedItem(name) ?? headerForm?.elements.namedItem(name))?.value ?? fallback;
    }

    function checked(name) {
        return Boolean(headerForm?.elements.namedItem(name)?.checked);
    }

    function reveal(id, visible, label) {
        const element = document.getElementById(id);
        if (!element) return;
        element.hidden = !visible;
        if (label !== undefined) element.textContent = label;
    }

    function opacity(name, fallback) {
        return Math.max(0, Math.min(100, Number(field(name, fallback)))) / 100;
    }

    const sample = document.getElementById('logoSample');
    const sampleDevice = document.getElementById('logoDevice');
    const sampleScroll = document.getElementById('logoAfterScroll');
    let pendingLogoMeasure = 0;

    function logoBounds(target, scrolled, compactBar, middle) {
        const modern = field('logo_sizing_enabled') === '1';
        const custom = target !== 'desktop' && field('mobile_logo_mode', 'inherit') !== 'inherit';
        let height = compactBar && !modern ? 40 : Math.max(16, Math.min(150, Number(field('extended_logo_size')) || 40));
        let width = modern ? Number(field('logo_max_width')) || 640 : target === 'desktop' ? 240 : 160;
        if (custom) {
            height = Number(field('mobile_logo_max_height')) || 40;
            width = Number(field('mobile_logo_max_width')) || 160;
        }
        if (target === 'tablet') {
            height = Number(field('logo_tablet_height')) || height;
            width = Number(field('logo_tablet_width')) || width;
        }
        if (scrolled) {
            const override = Number(field('logo_scroll_height'));
            if (override) height = Math.max(16, Math.min(150, override));
            else if (middle) height = Math.min(height, 64, Math.max(28, height * .7));
        }
        return {height: Math.max(16, Math.min(height, 150)), width: Math.max(80, Math.min(width, 640))};
    }

    function measureLogo() {
        if (!sample?.naturalWidth || !sample.naturalHeight || !sample.parentElement) return;
        const target = {
            height: Number(sample.dataset.targetHeight) || 40,
            width: Number(sample.dataset.targetWidth) || 240
        };
        const stageWidth = Math.max(0, sample.parentElement.clientWidth - 24);
        if (!stageWidth) return;
        const ratio = sample.naturalWidth / sample.naturalHeight;
        const widthLimit = Math.min(target.width, stageWidth);
        const width = Math.min(target.height * ratio, widthLimit);
        const height = width / ratio;
        sample.style.width = width.toFixed(2) + 'px';
        sample.style.height = height.toFixed(2) + 'px';
        sample.style.maxWidth = '100%';
        document.getElementById('logoSizeLabel').value = Math.round(width) + ' × ' + Math.round(height) + ' px';
        const limited = height + .5 < target.height;
        document.getElementById('logoLimited').hidden = !limited;
        const limitStatus = document.getElementById('logoLimited');
        limitStatus.textContent = limited
            ? (limitStatus.dataset.limitedTemplate || '').replace('{height}', String(Math.round(height)))
            : limitStatus.dataset.defaultText || '';
    }
    function queueLogoMeasure() {
        if (pendingLogoMeasure) cancelAnimationFrame(pendingLogoMeasure);
        pendingLogoMeasure = requestAnimationFrame(() => {
            pendingLogoMeasure = 0;
            measureLogo();
        });
    }
    if (sample) {
        new ResizeObserver(queueLogoMeasure).observe(sample.parentElement);
        sample.addEventListener('load', queueLogoMeasure);
        sample.addEventListener('error', () => {
            document.getElementById('logoSizeLabel').value = '—';
            document.getElementById('logoLimited').textContent = sample.dataset.errorText || '';
            document.getElementById('logoLimited').hidden = false;
        });
        sampleDevice.addEventListener('change', () => { renderHeader(); queueLogoMeasure(); });
        sampleScroll.addEventListener('change', () => { renderHeader(); queueLogoMeasure(); });
    }

    function renderHeader() {
        const extended = field('header_layout', 'classic') === 'extended';
        const overlay = extended && checked('extended_transparent_hero');
        const afterScroll = (state === 'mobile' ? closedMobileState : state) !== 'trans';
        const mobile = device === 'mobile';
        const smallLogo = device !== 'desktop';
        const scrollBehavior = field('extended_scroll_behavior', 'sticky_navigation_only');
        const onlyNav = afterScroll && (overlay || scrollBehavior === 'sticky_navigation_only');
        const middleVisible = extended && !smallLogo && !onlyNav;
        drawer.classList.toggle('is-extended', extended);
        viewport.classList.toggle('has-overlay', overlay);

        const theme = document.getElementById('brandPublicTheme')?.value;
        const darkTheme = theme === 'dark' || (theme === 'auto' && darkPreference.matches);
        const dark = (!extended && !afterScroll) || darkTheme;

        const darkBackground = smallLogo && darkTheme;
        viewport.style.setProperty('--bp-menu-bg', darkBackground ? drawer.dataset.darkBg : '');
        viewport.style.setProperty('--bp-mobile-menu-bg', darkBackground ? drawer.dataset.darkMenu : '');
        const role = dark ? 'dark' : 'light';
        const imageCard = suffix => document.querySelector('.brand-image[data-field="site_logo_' + role + suffix + '"]');
        const selected = card => card?.dataset.selection ?? card?.dataset.original;
        const middleRole = overlay || darkTheme ? 'dark' : 'light';
        middleLogo.src = selected(document.querySelector('.brand-image[data-field="site_logo_' + middleRole + '"]')) ||
            (middleRole === 'dark' ? defaultDark : defaultLight);
        const mode = field('mobile_logo_mode', 'inherit');
        const variant = smallLogo && mode === 'compact' && selected(imageCard('_mobile'));
        navLogo.src = variant || selected(imageCard('')) || (dark ? defaultDark : defaultLight);
        const bounds = logoBounds(device, afterScroll, extended && !middleVisible, middleVisible);
        const visibleLogo = middleVisible ? middleLogo : navLogo;
        visibleLogo.style.width = 'auto';
        visibleLogo.style.maxWidth = 'min(' + bounds.width * .6 + 'px, ' + (mobile ? 52 : 44) + '%)';
        visibleLogo.style.height = bounds.height * .6 + 'px';
        if (sample) {
            const target = sampleDevice.value;
            const down = sampleScroll.checked;
            const main = extended && target === 'desktop' && !(down && (overlay || scrollBehavior === 'sticky_navigation_only'));
            const size = logoBounds(target, down, extended && !main, main);
            const primary = main ? overlay || darkTheme : (!extended && !down) || darkTheme;
            const card = suffix => document.querySelector('.brand-image[data-field="site_logo_' + (primary ? 'dark' : 'light') + suffix + '"]');
            const src = (target !== 'desktop' && mode === 'compact' && selected(card('_mobile'))) ||
                selected(card('')) || (primary ? defaultDark : defaultLight);
            if (sample.getAttribute('src') !== src) sample.src = src;
            sample.parentElement.style.backgroundColor = primary ? '#27344d' : '#f1f5f9';
            sample.dataset.targetHeight = String(size.height);
            sample.dataset.targetWidth = String(size.width);
            document.getElementById('logoLegacy').hidden = field('logo_sizing_enabled') === '1';
            queueLogoMeasure();
        }
        const status = document.getElementById('bpLogoStatus');
        status.hidden = !mobile;
        const imageDirty = [...document.querySelectorAll('.brand-image[data-selection]')].some(card => card.dataset.original !== card.dataset.selection);
        const dirty = imageDirty || snapshotLogo() !== savedLogo;
        status.textContent = (dirty ? 'Cambios sin guardar' : 'Configuración guardada') + ' · ' +
            (variant ? 'Variante móvil del logo ' : 'Logo ') + (dark ? 'principal' : 'alternativo');
        navLogo.hidden = middleVisible;
        document.getElementById('bpExtMiddle').classList.toggle('logo-centered', field('extended_logo_alignment') === 'center');

        const duration = field('transition_speed', '.3s');
        drawer.style.setProperty('--bp-nav-transition', /^(?:\d*\.)?\d+(?:ms|s)$/.test(duration) ? duration : '.3s');
        drawer.style.setProperty('--bp-nav-solid-bg', 'color-mix(in srgb, var(--bp-menu-bg) ' + opacity('bg_opacity', 98) * 100 + '%, transparent)');
        drawer.style.setProperty('--bp-nav-scrolled-bg', field('bg_style') === 'gradient'
            ? 'linear-gradient(180deg, var(--bp-nav-solid-bg), color-mix(in srgb, var(--bp-menu-bg) ' + opacity('bg_opacity_bottom', 0) * 100 + '%, transparent))'
            : 'var(--bp-nav-solid-bg)');

        const topVisible = extended && !smallLogo && checked('top_bar_enabled') && (!afterScroll || !overlay && scrollBehavior === 'sticky_all');
        reveal('bpExtTop', topVisible);
        reveal('bpExtMiddle', middleVisible);
        reveal('bpExtSchedule', Boolean(field('top_bar_schedule_text')), field('top_bar_schedule_text'));
        reveal('bpExtLink', Boolean(field('top_bar_link_url') && field('top_bar_link_text')), field('top_bar_link_text'));
        reveal('bpExtSocial', checked('top_bar_social'));
        for (const n of [1, 2]) {
            reveal('bpExtCard' + n, checked('contact_card' + n + '_enabled'));
            reveal('bpExtCard' + n + 'Title', Boolean(field('contact_card' + n + '_title')), field('contact_card' + n + '_title'));
            reveal('bpExtCard' + n + 'Text', Boolean(field('contact_card' + n + '_text')), field('contact_card' + n + '_text'));
        }
        reveal('bpExtLocation', extended && !mobile && Boolean(field('bottom_bar_extra_text')), field('bottom_bar_extra_text'));
        reveal('bpExtSearch', extended && checked('bottom_bar_search_enabled'));

        const type = field('right_element_type', 'button');
        const outline = field('cta_style') === 'outline';
        const text = field('cta_text', 'Contacto');
        const phone = field('header_phone');
        ctas.forEach((button, index) => {
            button.hidden = type !== 'button' || index === 0 && extended;
            button.textContent = text;
            button.classList.toggle('is-outline', outline);
        });
        phones.forEach((element, index) => {
            element.hidden = type !== 'phone' || !phone || (index === 0 ? extended : index === 2 && extended);
            element.querySelector('span').textContent = phone;
        });
        reveal('bpNavSocial', type === 'social' && !extended);
        reveal('bpMobileSocial', type === 'social' && !extended);
        if (type !== 'button') {
            buttonNotice.textContent = 'Elige «Botón principal» en Qué mostrar para ver el botón.';
        } else if (state === 'mobile') {
            buttonNotice.textContent = 'En móvil, el botón usa el color de los enlaces del panel y tiene fondo transparente.';
        } else if (mobile) {
            buttonNotice.textContent = 'Abre «Menú móvil abierto» para ver el botón en el teléfono.';
        } else if (extended && onlyNav) {
            buttonNotice.textContent = 'Al bajar queda solo la barra de navegación. El botón se muestra en la barra del logo al abrir la portada.';
        } else {
            buttonNotice.textContent = '';
        }
        buttonNotice.hidden = !buttonNotice.textContent;
        const showInteraction = type === 'button' && !mobile && !(extended && onlyNav);
        interaction[0].parentElement.hidden = !showInteraction;
        drawer.style.setProperty('--bp-cta-border-radius', field('cta_border_radius', '4px'));
        drawer.style.setProperty('--bp-cta-border-width', outline ? field('cta_border_width', '1px') : '1px');
    }

    // The cabecera fields are associated with their form, but live inside the Menu panel.
    function onHeaderEdit(event) {
        const input = event.target;
        if (!headerForm || input.form !== headerForm) return;
        if (['logo_scroll_height', 'extended_scroll_behavior', 'bg_style', 'bg_opacity', 'bg_opacity_bottom', 'transition_speed'].includes(input.name)) {
            setState('scrolled');
        } else if (input.id === 'logoSizeRange' || ['header_layout', 'extended_transparent_hero', 'extended_logo_size', 'extended_logo_alignment', 'top_bar_enabled'].includes(input.name)) {
            setState('trans');
        } else renderHeader();
        queueLogoMeasure();
    }
    document.addEventListener('change', onHeaderEdit);
    document.addEventListener('input', onHeaderEdit);
    document.addEventListener('change', event => {
        if (event.target.id !== 'menu_dropdown_radius') return;
        const submenu = (state === 'mobile' ? mobilePanel : page).querySelector('details');
        if (submenu) submenu.open = true;
    });
    const defaultDark = drawer.dataset.defaultDark;
    const defaultLight = drawer.dataset.defaultLight;
    const darkPreference = matchMedia('(prefers-color-scheme: dark)');
    const logoKeys = ['logo_sizing_enabled','mobile_logo_mode','mobile_logo_max_width','mobile_logo_max_height','extended_logo_size','logo_max_width','logo_tablet_height','logo_tablet_width','logo_scroll_height'];
    const snapshotLogo = () => logoKeys.map(name => field(name)).join('/');
    let savedLogo = snapshotLogo();
    document.addEventListener('brand-header-saved', event => {
        const values = event.detail;
        savedLogo = logoKeys.map((name,i) => values.get(name) ?? savedLogo.split('/')[i]).join('/');
        renderHeader();
    });
    darkPreference.addEventListener('change', renderHeader);
    document.addEventListener('brand-image-selection', renderHeader);
    document.getElementById('brandPublicTheme')?.addEventListener('change', renderHeader);
    const selected = document.querySelector('#panel-menu.active [data-brand-menu-state][aria-pressed="true"]');
    if (selected) setState(selected.dataset.brandMenuState);
    else renderHeader();
    const catalogDesignPanel = document.getElementById('panel-catalog');
    if (catalogDesignPanel) {
        const reflectPreviewTrigger = () => { mainTrigger.hidden = catalogDesignPanel.classList.contains('active'); };
        new MutationObserver(reflectPreviewTrigger).observe(catalogDesignPanel, {attributes:true, attributeFilter:['class']});
        reflectPreviewTrigger();
    }
})();
