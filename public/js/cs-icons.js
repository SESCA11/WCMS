(() => {
    'use strict';

    const boot = () => {
        const shell = document.querySelector('.wcms-shell--cs');
        if (!shell) return;

        // Keep icon nodes decorative and prevent inherited font rules from
        // changing their baseline or creating an extra glyph.
        shell.querySelectorAll('.bi, .lucide-icon').forEach((icon) => {
            icon.setAttribute('aria-hidden', 'true');
            icon.style.flexShrink = '0';
        });

        // Give icon-only actions a Bootstrap tooltip without touching text
        // links or the custom sidebar tooltip.
        shell.querySelectorAll('.complaint-action-icon[title], .monitoring-action-button[title], .wcms-notification-link[title], .wcms-header-logout button[title]').forEach((element) => {
            element.dataset.csTooltip = '1';
        });

        // Bootstrap tooltips are opt-in here so they do not fight the custom
        // sidebar tooltip and do not duplicate visible labels.
        if (window.bootstrap?.Tooltip) {
            shell.querySelectorAll('[data-cs-tooltip]').forEach((element) => {
                if (!bootstrap.Tooltip.getInstance(element)) {
                    bootstrap.Tooltip.getOrCreateInstance(element, {
                        container: 'body',
                        boundary: 'window',
                        placement: element.dataset.csTooltipPlacement || 'top',
                    });
                }
            });
        }

        shell.classList.add('wcms-icons-ready');
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, {once: true});
    else boot();
})();
