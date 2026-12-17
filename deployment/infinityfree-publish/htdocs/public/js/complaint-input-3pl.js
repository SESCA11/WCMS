(() => {
    const form = document.querySelector('#threeplComplaintReportForm');
    if (!form) return;
    const issue = form.querySelector('[data-recipient-select]');
    const routing = form.querySelector('[data-routing-note]');
    const details = form.querySelector('#details');
    const detailHelper = form.querySelector('[data-detail-helper]');
    const otherIssue = form.querySelector('#other_issue');
    const otherIssueWrap = form.querySelector('[data-other-issue]');
    const counter = form.querySelector('[data-detail-count]');
    const dropzone = form.querySelector('[data-dropzone]');
    const fileInput = form.querySelector('[data-file-input]');
    const empty = form.querySelector('[data-dropzone-empty]');
    const preview = form.querySelector('[data-file-preview]');
    const thumb = form.querySelector('[data-file-thumb]');
    const fileName = form.querySelector('[data-file-name]');
    const fileSize = form.querySelector('[data-file-size]');
    const fileError = form.querySelector('[data-file-error]');
    const picker = form.querySelector('[data-waybill-picker]');
    const waybillSearch = form.querySelector('[data-waybill-search]');
    const waybillResults = form.querySelector('[data-waybill-results]');
    const waybillStatus = form.querySelector('[data-waybill-status]');
    const waybillClear = form.querySelector('[data-waybill-clear]');
    const csIssues = ['Alamat Tidak Ditemukan/Alamat Tidak Jelas', 'Penerima Menolak', 'Penerima Tidak Ada di Lokasi', 'Penerima Tidak Merespons'];
    let selectedFile = null;
    let searchTimer = null;
    let searchController = null;
    const recipient = () => issue.value ? (csIssues.includes(issue.value) ? 'CS · Tindak Lanjut Pelanggan' : 'VM · Monitoring Keluhan') : 'Penerima laporan ditentukan otomatis berdasarkan Jenis Kendala.';
    const updateRouting = () => { const isOther = issue.value === 'Lainnya'; if (routing) { routing.classList.remove('is-cs', 'is-vm'); if (issue.value) routing.classList.add(csIssues.includes(issue.value) ? 'is-cs' : 'is-vm'); routing.querySelector('span').textContent = recipient(); } otherIssueWrap?.classList.toggle('d-none', !isOther); if (otherIssue) { otherIssue.required = isOther; if (!isOther) otherIssue.value = ''; } };
    issue.addEventListener('change', updateRouting); updateRouting();
    const renderWaybillResults = (items) => {
        waybillResults.replaceChildren();
        if (!items.length) {
            const emptyResult = document.createElement('div');
            emptyResult.className = 'threepl-resi-picker-empty';
            emptyResult.innerHTML = '<i class="bi bi-search" aria-hidden="true"></i><span>Data resi tidak ditemukan. Silakan gunakan Input Manual.</span>';
            waybillResults.append(emptyResult);
        } else {
            items.forEach((item) => {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'threepl-resi-picker-option';
                option.setAttribute('role', 'option');
                const title = document.createElement('strong');
                title.textContent = item.waybill_no || item.vendor_waybill || item.ticket_no || 'Data resi';
                const meta = document.createElement('span');
                meta.textContent = [item.waybill_no ? `Wahana: ${item.waybill_no}` : '', item.vendor_waybill ? `Vendor: ${item.vendor_waybill}` : '', item.category || ''].filter(Boolean).join(' · ');
                option.append(title, meta);
                option.addEventListener('click', () => {
                    form.querySelector('#waybill_no').value = item.waybill_no || '';
                    form.querySelector('#vendor_waybill').value = item.vendor_waybill || '';
                    const matchingIssue = [...issue.options].find((entry) => entry.value === item.category);
                    if (matchingIssue) { issue.value = item.category; updateRouting(); }
                    if (!details.value.trim() && item.description) { details.value = item.description; updateCount(); }
                    waybillResults.hidden = true;
                    waybillSearch.setAttribute('aria-expanded', 'false');
                    waybillStatus?.classList.add('is-selected');
                    if (waybillStatus) waybillStatus.querySelector('span').textContent = 'Data resi dipilih. Nomor resi tetap dapat diedit secara manual.';
                });
                waybillResults.append(option);
            });
        }
        waybillResults.hidden = false;
        waybillSearch.setAttribute('aria-expanded', 'true');
    };
    const searchWaybills = async () => {
        const term = waybillSearch.value.trim();
        waybillClear.hidden = !term;
        if (term.length < 2) { waybillResults.hidden = true; waybillSearch.setAttribute('aria-expanded', 'false'); return; }
        searchController?.abort();
        searchController = new AbortController();
        try {
            const url = new URL(picker.dataset.searchUrl, window.location.origin);
            url.searchParams.set('q', term);
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: searchController.signal });
            if (!response.ok) throw new Error('Pencarian gagal');
            const result = await response.json();
            if (waybillSearch.value.trim() === term) renderWaybillResults(result.data || []);
        } catch (error) { if (error.name !== 'AbortError') renderWaybillResults([]); }
    };
    if (picker && waybillSearch) {
        waybillSearch.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(searchWaybills, 220); });
        waybillClear.addEventListener('click', () => { waybillSearch.value = ''; waybillClear.hidden = true; waybillResults.hidden = true; waybillSearch.setAttribute('aria-expanded', 'false'); waybillSearch.focus(); });
        document.addEventListener('click', (event) => { if (!picker.contains(event.target)) { waybillResults.hidden = true; waybillSearch.setAttribute('aria-expanded', 'false'); } });
    }
    const updateCount = () => { counter.textContent = details.value.length; if (detailHelper) detailHelper.hidden = !details.value.trim(); }; details.addEventListener('input', updateCount); updateCount();
    const readableSize = bytes => bytes < 1024 * 1024 ? `${Math.ceil(bytes / 1024)} KB` : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    const clearFile = () => { selectedFile = null; fileInput.value = ''; empty.classList.remove('d-none'); preview.classList.add('d-none'); thumb.innerHTML = '<i class="bi bi-file-earmark-text"></i>'; fileError.hidden = true; fileError.textContent = ''; };
    const setFile = file => { fileError.hidden = true; fileError.textContent = ''; if (!file) return; const allowed = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']; if (!allowed.includes(file.type) || file.size > 10 * 1024 * 1024) { fileError.hidden = false; fileError.textContent = 'File harus berupa JPG, PNG, WEBP, PDF, DOC, atau DOCX dengan ukuran maksimal 10 MB.'; clearFile(); return; } selectedFile = file; const transfer = new DataTransfer(); transfer.items.add(file); fileInput.files = transfer.files; empty.classList.add('d-none'); preview.classList.remove('d-none'); fileName.textContent = file.name; fileSize.textContent = readableSize(file.size); thumb.innerHTML = '<i class="bi bi-file-earmark-text"></i>'; if (file.type.startsWith('image/')) { const img = document.createElement('img'); img.alt = ''; img.src = URL.createObjectURL(file); thumb.replaceChildren(img); } };
    dropzone.addEventListener('click', event => { if (!event.target.closest('[data-file-remove]')) fileInput.click(); }); dropzone.addEventListener('keydown', event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); fileInput.click(); } }); fileInput.addEventListener('change', () => setFile(fileInput.files[0])); ['dragenter', 'dragover'].forEach(name => dropzone.addEventListener(name, event => { event.preventDefault(); dropzone.classList.add('is-dragging'); })); ['dragleave', 'drop'].forEach(name => dropzone.addEventListener(name, event => { event.preventDefault(); dropzone.classList.remove('is-dragging'); })); dropzone.addEventListener('drop', event => setFile(event.dataTransfer.files[0])); form.querySelector('[data-file-remove]').addEventListener('click', event => { event.stopPropagation(); clearFile(); });
    form.addEventListener('submit', event => { event.preventDefault(); form.classList.add('was-validated'); if (!form.checkValidity() || (selectedFile && selectedFile.size > 10 * 1024 * 1024)) return; document.querySelector('[data-confirm-waybill]').textContent = form.querySelector('#waybill_no').value.trim(); document.querySelector('[data-confirm-issue]').textContent = issue.value; document.querySelector('[data-confirm-details]').textContent = details.value.trim(); document.querySelector('[data-confirm-recipient]').textContent = recipient(); const modalElement = document.querySelector('#threeplReportConfirmModal'); const modal = window.bootstrap?.Modal.getOrCreateInstance(modalElement); if (modal) modal.show(); });
    document.querySelector('[data-confirm-submit]').addEventListener('click', () => { const button = document.querySelector('[data-confirm-submit]'); button.disabled = true; button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengirim...'; form.submit(); });
})();
