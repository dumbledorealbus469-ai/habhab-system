(function () {
    'use strict';

    const shapes = {
        'address-book': '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 3v18M4 8h4M4 16h4M12 10a2 2 0 1 0 4 0 2 2 0 0 0-4 0ZM11 17a3 3 0 0 1 6 0"/>',
        'arrow-left': '<path d="M19 12H5m7 7-7-7 7-7"/>',
        'arrow-right': '<path d="M5 12h14m-7-7 7 7-7 7"/>',
        'ban': '<circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/>',
        'bars': '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'bell': '<path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4"/>',
        'bolt': '<path d="m13 2-9 12h7l-1 8 10-13h-7l1-7Z"/>',
        'bowl-food': '<path d="M3 12h18l-2 8H5l-2-8ZM5 12a7 7 0 0 1 14 0M8 5l1 2m6-2-1 2"/>',
        'box-archive': '<path d="M4 4h16v5H4zM5 9v11h14V9M9 13h6"/>',
        'box-open': '<path d="m3 8 9-5 9 5v11l-9 2-9-2V8Z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
        'building': '<path d="M4 21V5l8-3 8 3v16M2 21h20M8 8h1m6 0h1M8 12h1m6 0h1M10 21v-5h4v5"/>',
        'burger': '<path d="M4 10a8 8 0 0 1 16 0H4ZM3 13h18v3H3zM5 19h14M7 7h.01M12 5h.01M17 7h.01"/>',
        'camera': '<path d="M3 8h4l2-3h6l2 3h4v12H3z"/><circle cx="12" cy="14" r="4"/>',
        'calendar': '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'cart-shopping': '<path d="M3 4h2l2.5 11h10L20 8H6M9 19h.01M17 19h.01"/><circle cx="9" cy="19" r="1"/><circle cx="17" cy="19" r="1"/>',
        'cart-plus': '<path d="M3 4h2l2.5 11h10L20 8H6M9 19h.01M17 19h.01"/><circle cx="9" cy="19" r="1"/><circle cx="17" cy="19" r="1"/><path d="M15 4v6m-3-3h6"/>',
        'chart-line': '<path d="M3 3v18h18M6 15l5-5 4 3 6-7"/>',
        'chart-pie': '<path d="M11 3a9 9 0 1 0 10 10H11V3Z"/><path d="M15 3v6h6a9 9 0 0 0-6-6Z"/>',
        'chart-simple': '<path d="M4 20V11h4v9M10 20V5h4v15M16 20v-7h4v7M2 20h20"/>',
        'check': '<path d="m5 12 4 4L19 6"/>',
        'check-circle': '<circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/>',
        'check-double': '<path d="m2 12 4 4L16 6m-7 6 4 4 9-10"/>',
        'chevron-down': '<path d="m6 9 6 6 6-6"/>',
        'circle': '<circle cx="12" cy="12" r="5"/>',
        'circle-check': '<circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/>',
        'circle-exclamation': '<circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 4h.01"/>',
        'circle-info': '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
        'circle-minus': '<circle cx="12" cy="12" r="9"/><path d="M8 12h8"/>',
        'circle-xmark': '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/>',
        'clipboard-list': '<path d="M9 4h6l1 2h3v15H5V6h3l1-2Z"/><path d="M9 11h6m-6 4h6m-6 4h3"/>',
        'clock': '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'clock-rotate-left': '<path d="M3 11a9 9 0 1 1 2 6M3 4v7h7M12 7v5l3 2"/>',
        'cloud-arrow-up': '<path d="M7 18H6a4 4 0 1 1 .7-7.9A6 6 0 0 1 18 9a4.5 4.5 0 0 1 0 9h-1"/><path d="M12 21V12m-4 4 4-4 4 4"/>',
        'credit-card': '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
        'crosshairs': '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="2"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2"/>',
        'diagram-project': '<rect x="3" y="3" width="7" height="6" rx="1"/><rect x="14" y="15" width="7" height="6" rx="1"/><rect x="14" y="3" width="7" height="6" rx="1"/><path d="M6.5 9v4a2 2 0 0 0 2 2H17v0"/>',
        'diamond-turn-right': '<path d="M12 3 21 12l-9 9-9-9 9-9Z"/><path d="M8 15v-3a3 3 0 0 1 3-3h5m-3-3 3 3-3 3"/>',
        'envelope': '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/>',
        'eye': '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-slash': '<path d="m3 3 18 18M10.6 5.2A10 10 0 0 1 12 5c6.5 0 10 7 10 7a16 16 0 0 1-3 3.7M6.2 6.3C3.5 8.2 2 12 2 12s3.5 7 10 7a10 10 0 0 0 4-.8"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
        'file-lines': '<path d="M6 3h8l5 5v13H6zM14 3v5h5M9 12h7m-7 4h7m-7 4h4"/>',
        'file-csv': '<path d="M6 3h8l5 5v13H6zM14 3v5h5M9 13h7m-7 4h7"/><path d="M9 9h2"/>',
        'file-invoice-dollar': '<path d="M6 3h8l5 5v13H6zM14 3v5h5M9 12h7m-7 4h3"/><circle cx="16" cy="17" r="2"/>',
        'file-pdf': '<path d="M6 3h8l5 5v13H6zM14 3v5h5M9 15h6"/><path d="M9 12v6m0-6h2a1.5 1.5 0 0 1 0 3H9"/>',
        'file-shield': '<path d="M6 3h8l5 5v5M14 3v5h5M6 3v18h5"/><path d="m16 13 5 2v3c0 2-2 3-5 4-3-1-5-2-5-4v-3l5-2Z"/>',
        'fire-burner': '<path d="M12 22a7 7 0 0 0 7-7c0-4-3-6-3-10-2 2-3 4-3 6-2-2-3-4-3-7-3 3-5 7-5 11a7 7 0 0 0 7 7Z"/><path d="M12 22a3 3 0 0 0 3-3c0-2-2-3-2-5-2 2-4 3-4 5a3 3 0 0 0 3 3Z"/>',
        'floppy-disk': '<path d="M4 3h14l3 3v15H4zM8 3v6h8V3M8 21v-7h8v7"/>',
        'folder-open': '<path d="M3 6h7l2 2h9v11H3zM3 10h18l-3 9H3"/>',
        'gauge': '<path d="M4 19a9 9 0 1 1 16 0M12 14l5-5M12 19h.01"/>',
        'hand': '<path d="M8 12V5a1.5 1.5 0 0 1 3 0v6-8a1.5 1.5 0 0 1 3 0v8-6a1.5 1.5 0 0 1 3 0v7-4a1.5 1.5 0 0 1 3 0v7c0 4-2 7-6 7h-2c-3 0-5-2-6-4l-3-4a1.5 1.5 0 0 1 2-2l2 2"/>',
        'hashtag': '<path d="M5 9h14M4 15h14M10 3 8 21m8-18-2 18"/>',
        'hourglass-half': '<path d="M6 3h12M6 21h12M7 3c0 4 2 6 5 9-3 3-5 5-5 9m10-18c0 4-2 6-5 9 3 3 5 5 5 9"/>',
        'house': '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7h-6v7H4a1 1 0 0 1-1-1V10Z"/>',
        'image': '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/>',
        'inbox': '<path d="M4 4h16l2 11h-6l-2 3h-4l-2-3H2L4 4Z"/><path d="M2 15h6l2 3h4l2-3h6"/>',
        'layer-group': '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5m-18 4 9 5 9-5"/>',
        'list': '<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
        'list-check': '<path d="m3 6 2 2 3-3m2 1h11M3 13l2 2 3-3m2 1h11M3 20l2 2 3-3m2 1h11"/>',
        'location-arrow': '<path d="m21 3-7 18-3-8-8-3 18-7Z"/><path d="m11 13 5-5"/>',
        'location-crosshairs': '<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/><path d="M12 2v2m0 12v2M2 10h2m16 0h2"/>',
        'location-dot': '<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'map-pin': '<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'magnifying-glass': '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        'lock': '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>',
        'motorcycle': '<circle cx="6" cy="17" r="3"/><circle cx="18" cy="17" r="3"/><path d="M6 17h5l3-6h3l3 6M9 10h4m-6 7 3-7m8 0h2"/>',
        'note-sticky': '<path d="M5 3h14v13l-5 5H5zM14 21v-5h5M8 8h8m-8 4h8"/>',
        'paper-plane': '<path d="m22 2-7 20-4-9-9-4 20-7ZM22 2 11 13"/>',
        'pen': '<path d="m4 20 4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z"/>',
        'pen-to-square': '<path d="M13 4H5a2 2 0 0 0-2 2v13h13a2 2 0 0 0 2-2v-7M14 5l5 5m-10 5 8-8 3 3-8 8-4 1 1-4Z"/>',
        'phone': '<path d="M7 3h3l2 5-2 2a14 14 0 0 0 4 4l2-2 5 2v3a2 2 0 0 1-2 2C10 19 5 14 5 5a2 2 0 0 1 2-2Z"/>',
        'plus': '<path d="M12 5v14m-7-7h14"/>',
        'print': '<path d="M7 8V3h10v5M7 17H4V9h16v8h-3M7 14h10v7H7zM17 11h.01"/>',
        'receipt': '<path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3Z"/><path d="M8 8h8m-8 4h8m-8 4h4"/>',
        'right-from-bracket': '<path d="M14 4h5v16h-5M10 16l4-4-4-4m4 4H3"/>',
        'rotate-left': '<path d="M3 10V4m0 0h6M3 4l4 4a9 9 0 1 1-2 8"/>',
        'route': '<circle cx="6" cy="18" r="2"/><circle cx="18" cy="6" r="2"/><path d="M8 18h4a3 3 0 0 0 3-3v-3a3 3 0 0 1 3-3"/>',
        'satellite-dish': '<path d="M5 18a10 10 0 0 1 14-14M7 14a5 5 0 0 1 7-7M4 20l8-8m-5 8h9l4-4"/>',
        'shield-halved': '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="M12 2v20"/>',
        'shield-check': '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/>',
        'shop': '<path d="M3 10h18l-1.5-6h-15L3 10ZM5 10v10h14V10M9 20v-6h6v6M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/>',
        'store': '<path d="M3 10h18l-1.5-6h-15L3 10ZM5 10v10h14V10M9 20v-6h6v6M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/>',
        'store-slash': '<path d="M3 10h18l-1.5-6h-15L3 10ZM5 10v10h14V10M9 20v-6h6v6M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0M3 3l18 18"/>',
        'sliders': '<path d="M4 21v-7m0-4V3m8 18v-9m0-4V3m8 18v-5m0-4V3M2 14h4m4-6h4m4 8h4"/>',
        'spinner': '<path d="M12 3a9 9 0 1 0 9 9"/>',
        'star': '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3Z"/>',
        'tag': '<path d="M3 12V4h8l10 10-7 7L3 12Z"/><circle cx="8" cy="8" r="1"/>',
        'trash': '<path d="M4 7h16m-10 4v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3"/>',
        'triangle-exclamation': '<path d="m12 3 10 18H2L12 3Z"/><path d="M12 9v5m0 3h.01"/>',
        'truck': '<path d="M3 6h11v12H3zM14 10h4l3 4v4h-7M7 18a2 2 0 1 0 4 0m5 0a2 2 0 1 0 4 0"/>',
        'truck-fast': '<path d="M3 6h11v12H3zM14 10h4l3 4v4h-7M7 18a2 2 0 1 0 4 0m5 0a2 2 0 1 0 4 0M1 10h5m-6 4h4"/>',
        'unlock': '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 7-2"/>',
        'user': '<circle cx="12" cy="8" r="3.5"/><path d="M4.5 21v-1.5a7.5 7.5 0 0 1 15 0V21Z"/>',
        'user-check': '<circle cx="10" cy="8" r="3.5"/><path d="M3 21v-1.5a7 7 0 0 1 12-5m1 3 2 2 4-5"/>',
        'user-group': '<circle cx="9" cy="8" r="3"/><path d="M2 20v-1a7 7 0 0 1 14 0v1M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 4 5v1"/>',
        'user-slash': '<circle cx="10" cy="8" r="3.5"/><path d="M3 21v-1.5a7 7 0 0 1 12-5M3 3l18 18"/>',
        'user-tag': '<circle cx="9" cy="8" r="3.5"/><path d="M2 21v-1.5a7 7 0 0 1 12-6m2-3h5v5l-4 4-5-5 4-4Z"/>',
        'user-tie': '<circle cx="12" cy="7" r="3.5"/><path d="M5 21v-2a7 7 0 0 1 14 0v2M10 11l2 3 2-3-1 7h-2l-1-7Z"/>',
        'users': '<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M2 20v-1a7 7 0 0 1 14 0v1m1-5a5 5 0 0 1 5 5"/>',
        'users-gear': '<circle cx="8" cy="8" r="3"/><path d="M2 20v-1a6 6 0 0 1 11-3m5-3 .7 1.4 1.5.3-.9 1.2.1 1.5-1.4-.6-1.4.6.1-1.5-.9-1.2 1.5-.3L18 13Zm0 5a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z"/>',
        'utensils': '<path d="M6 3v7M9 3v7M6 7h3M7.5 10v11M16 3v18M16 3c2 2 3 5 3 8v1h-3"/>',
        'wallet': '<path d="M4 6.5A2.5 2.5 0 0 1 6.5 4H20v16H6.5A2.5 2.5 0 0 1 4 17.5v-11Z"/><path d="M4 7h16m-5 6h5"/><circle cx="15" cy="13" r=".7"/>',
        'xmark': '<path d="m6 6 12 12M18 6 6 18"/>'
    };

    const aliases = {
        'bag-shopping': 'cart-shopping',
        'basket-shopping': 'cart-shopping',
        'bowl-food': 'bowl-food',
        'circle-check': 'check-circle',
        'circle-xmark': 'circle-xmark',
        'diamond-turn-right': 'route',
        'address-card': 'address-book',
        'calendar-days': 'calendar',
        'circle-question': 'circle-info',
        'fa-eye': 'eye',
        'fa-eye-slash': 'eye-slash'
    };

    const style = document.createElement('style');
    style.textContent = [
        '.icon-fallback-host::before,.icon-fallback-host::after{content:none!important;display:none!important}',
        '.icon-fallback-svg{display:inline-block;width:1em;height:1em;vertical-align:-.125em;overflow:visible;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}',
        '.icon-fallback-spin .icon-fallback-svg{animation:icon-fallback-spin 1s linear infinite}',
        '@keyframes icon-fallback-spin{to{transform:rotate(360deg)}}'
    ].join('');
    document.head.appendChild(style);

    function findIconName(node) {
        for (const name of node.classList) {
            if (/^fa-[a-z0-9-]+$/.test(name) && !['fa-solid', 'fa-regular', 'fa-brands', 'fa-spin'].includes(name)) {
                return name.slice(3);
            }
        }
        return 'circle-info';
    }

    function renderIcon(node) {
        if (!(node instanceof HTMLElement) || node.tagName !== 'I') return;
        const name = findIconName(node);
        const markup = shapes[aliases[name] || name] || shapes['circle-info'];
        if (node.dataset.iconFallback === name && node.querySelector('svg.icon-fallback-svg')) return;

        node.dataset.iconFallback = name;
        node.classList.add('icon-fallback-host');
        if (node.classList.contains('fa-spin')) node.classList.add('icon-fallback-spin');

        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'icon-fallback-svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        svg.innerHTML = markup;
        node.replaceChildren(svg);
    }

    function scan(root) {
        if (root instanceof Element && root.matches('i[class*="fa-"]')) renderIcon(root);
        if (root.querySelectorAll) root.querySelectorAll('i[class*="fa-"]').forEach(renderIcon);
    }

    scan(document);
    new MutationObserver(function (records) {
        for (const record of records) {
            if (record.type === 'attributes') {
                scan(record.target);
            } else {
                if (record.target instanceof HTMLElement && record.target.tagName === 'I') renderIcon(record.target);
                record.addedNodes.forEach(scan);
            }
        }
    }).observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['class'],
        childList: true,
        subtree: true
    });
})();
