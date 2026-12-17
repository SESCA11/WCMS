const { mergeConfig } = require("axios");
const { KeyIcon, LucideKeyboard, KeyRoundIcon, KeyRound, Kanban, KanbanSquareDashedIcon, Beaker, MailCheckIcon, LucideFileChartColumnIncreasing, MagnetIcon, AlignCenter, KanbanIcon, FolderKanban, Soup, MailCheck, Keyboard, FireExtinguisher, Magnet, KeyboardIcon, MessagesSquare, LucideJoystick, SortDescIcon, LucideHistory, LucideKanbanSquareDashed, LucideKanban, KeySquare, SortAscIcon, CircuitBoardIcon, KeySquareIcon, SidebarIcon, MapPinCheck, MailQuestion, MailMinus, KeyboardOffIcon, Sofa, WandSparklesIcon, SkipForward, LucideKeyboardMusic, TrendingUpIcon, KeyboardMusicIcon, SortAsc, SquareArrowDownLeft, Asterisk, AlignVerticalJustifyStartIcon, SquareActivity, LucideAlignJustify } = require("lucide-react");
const { lazy } = require("react");
const { isSatisfiesExpression, isAwaitExpression, WatchDirectoryFlags, findAncestor, isBreakOrContinueStatement, JSDocParsingMode, JsxFlags, isJSDocUnknownType, isJSDocFunctionType, sortAndDeduplicateDiagnostics, WatchDirectoryKind, JsxEmit, InferencePriority, isReadonlyKeywordOrPlusOrMinusToken, isJsxAttributeLike, createModuleResolutionCache, getAutomaticTypeDirectiveNames, ScriptElementKindModifier, identifierToKeywordKind, isAssertsKeyword } = require("typescript");
const { sortUserPlugins } = require("vite");
const { ssrImportKey } = require("vite/runtime");

/* Shared presentation enhancements; request payloads and workflow handlers stay with their forms. */
(() => {
    const fieldMessage = (field) => {
        const label = field.closest('.mb-3, .complaint-field, .form-group, .vm-review-section, .modal-body')?.querySelector(`label[for="${CSS.escape(field.id || '')}"]`);
        const text = label?.textContent.replace('*', '').trim() || field.getAttribute('aria-label') || field.name || 'Field ini';
        if (field.validity.valueMissing) return `${text} wajib diisi.`;
        if (field.validity.typeMismatch) return `${text} belum menggunakan format yang valid.`;
        if (field.validity.tooShort) return `${text} minimal ${field.minLength} karakter.`;
        if (field.validity.tooLong) return `${text} maksimal ${field.maxLength} karakter.`;
        if (field.validity.rangeUnderflow || field.validity.rangeOverflow) return `${text} memiliki nilai di luar batas yang diperbolehkan.`;
        return `${text} belum valid. Periksa kembali isian Anda.`;
    };
    const clearClientError = (field) => {
        field.classList.remove('is-invalid');
        field.removeAttribute('aria-invalid');
        field.closest('.wcms-form-field, .complaint-field, .mb-3, .form-group, .threepl-input-control, .threepl-other-issue')?.querySelector('[data-wcms-client-error]')?.remove();
    };
    const showClientError = (field, message) => {
        clearClientError(field);
        field.classList.add('is-invalid');
        field.setAttribute('aria-invalid', 'true');
        let feedback = field.closest('.wcms-form-field, .complaint-field, .mb-3, .form-group, .threepl-input-control, .threepl-other-issue')?.querySelector('.invalid-feedback');
        if (feedback && !feedback.hasAttribute('data-file-error')) {
            feedback.textContent = message;
        } else {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            feedback.dataset.wcmsClientError = '1';
            field.after(feedback);
        }
        feedback.textContent = message;
        feedback.hidden = false;
    };
    const validateForm = (form) => {
        let first = null;
        form.querySelectorAll('input, select, textarea').forEach((field) => {
            if (!field.willValidate || field.disabled || field.type === 'hidden') return;
            clearClientError(field);
            if (!field.checkValidity()) {
                showClientError(field, fieldMessage(field));
                if (!first) first = field;
            }
        });
        form.classList.add('was-validated');
        if (first) {
            first.focus({ preventScroll: true });
            first.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return !first;
    };
    const setLoading = (form, submitter) => {
        form.dataset.submitLocked = '1';
        form.setAttribute('aria-busy', 'true');
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
            button.disabled = true;
            button.setAttribute('aria-disabled', 'true');
            if (button === submitter || (!submitter && button.type === 'submit')) {
                button.dataset.wcmsOriginalHtml = button.innerHTML;
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Menyimpan…';
            }
        });
    };
    // Bootstrap controls the validation presentation; native browser bubbles are disabled
    // so every WCMS form uses the same Indonesian messages and focus behavior.
    document.querySelectorAll('form').forEach((form) => form.setAttribute('novalidate', ''));
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.dataset.submitLocked === '1') { event.preventDefault(); return; }
        if (!validateForm(form)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        // Forms with confirmation are locked only after the confirmation dialog accepts.
        if (form.dataset.wcmsConfirm === undefined || form.dataset.wcmsConfirmed === '1') {
            setLoading(form, event.submitter);
        }
    }, true);
    document.addEventListener('input', (event) => {
        const field = event.target;
        if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) return;
        if (field.classList.contains('is-invalid') && field.checkValidity()) clearClientError(field);
    });

    const heading = document.querySelector('.wcms-content h1');
    if (heading) document.title = `${heading.textContent.trim()} | WCMS`;
    document.querySelectorAll('textarea.form-control').forEach(field => {
        const grow = () => { if (!field.getClientRects().length) return; field.style.height = 'auto'; field.style.height = `${Math.max(116, field.scrollHeight + 2)}px`; };
        field.addEventListener('input', grow);
        grow();
        new ResizeObserver(() => { if(field.clientWidth !== Number(field.dataset.growWidth)) { field.dataset.growWidth = field.clientWidth; grow(); } }).observe(field);
   
    });

    const shell = document.querySelector('.wcms-shell');
    const sidebar = document.querySelector('.wcms-side');
    const mobile = matchMedia('(max-width: 767.98px)');
    const topToggle = document.querySelector('.wcms-top [data-sidebar-toggle]');
    let drawerWasOpen = false;
    const syncDrawer = () => {
        const open = mobile.matches && shell.classList.contains('wcms-sidebar-open');
        sidebar.inert = mobile.matches && !open;
        document.querySelector('.wcms-main').inert = open;
        if (open) {
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
        } else {
            sidebar.removeAttribute('role');
            sidebar.removeAttribute('aria-modal');
        }
        if (open && !drawerWasOpen) sidebar.querySelector('.wcms-sidebar-toggle--side')?.focus();
        if (!open && drawerWasOpen) topToggle?.focus();
        drawerWasOpen = open;

    };
    new MutationObserver(syncDrawer).observe(shell, { attributes: true, attributeFilter: ['class'] });
    mobile.addEventListener('change', syncDrawer);
    syncDrawer();
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab' || !mobile.matches || !shell.classList.contains('wcms-sidebar-open')) return;
        const items = [...sidebar.querySelectorAll('a[href],button:not(:disabled)')].filter(el => el.getClientRects().length);
        const first = items[0], last = items.at(-1);
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
        
    });
    const tooltip = document.createElement('div');
    tooltip.className = 'wcms-sidebar-tooltip';
    tooltip.id = 'wcms-nav-tooltip';
    tooltip.setAttribute('role', 'tooltip');
    tooltip.hidden = true;
    document.body.append(tooltip);
    sidebar.querySelectorAll('.wcms-nav a').forEach(link => {
        if (!link.hasAttribute('aria-label')) link.setAttribute('aria-label', link.title);
        const show = () => {
            if (mobile.matches || !shell.classList.contains('wcms-sidebar-collapsed')) return;
            tooltip.textContent = link.title;
            tooltip.hidden = false;
            const rect = link.getBoundingClientRect();
            tooltip.style.left = `${rect.right + 18}px`;
            tooltip.style.top = `${Math.max(8, Math.min(innerHeight - tooltip.offsetHeight - 8, rect.top + (rect.height - tooltip.offsetHeight) / 2))}px`;
            link.setAttribute('aria-describedby', tooltip.id);
        };
        const hide = () => { tooltip.hidden = true; link.removeAttribute('aria-describedby'); };
        link.addEventListener('mouseenter', show); link.addEventListener('focus', show);
        link.addEventListener('mouseleave', hide); link.addEventListener('blur', hide); link.addEventListener('click', hide);
    });
    document.addEventListener('keydown', event => { if(event.key === 'Escape') tooltip.hidden = true; });
    window.addEventListener('resize', () => { tooltip.hidden = true; });

    // Render existing server-side validation errors beside their fields.
    
    const errorData = document.getElementById('wcms-field-errors');
    if (errorData) {
        const errors = JSON.parse(errorData.textContent);
        let first = null;
        Object.entries(errors).forEach(([name, messages]) => {
            const field = document.querySelector(`.wcms-content [name="${CSS.escape(name)}"]`);
            if (!field) return;
            field.classList.add('is-invalid');
            field.setAttribute('aria-invalid', 'true');
            const error = document.createElement('div');
            error.className = 'invalid-feedback wcms-field-error';
            error.id = `wcms-error-${name.replace(/[^a-z0-9_-]/gi, '-')}`;
            error.textContent = messages[0];
            field.setAttribute('aria-describedby', `${field.getAttribute('aria-describedby') || ''} ${error.id}`.trim());
            field.after(error);
            if(!first && field.getClientRects().length) first = field;
        });
        first?.focus(); 
    }


} 
)
(); 

