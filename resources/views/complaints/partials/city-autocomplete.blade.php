@php
    $initialValid = $initialValid ?? false;
    $placeholder = $placeholder ?? 'Cari nama kota';
@endphp

@once
    @push('scripts')
        <script>
            (() => {
                document.querySelectorAll('[data-city-autocomplete]').forEach((wrapper) => {
                    if (wrapper.dataset.cityReady === 'true') return;
                    wrapper.dataset.cityReady = 'true';

                    const input = wrapper.querySelector('[data-city-input]');
                    const list = wrapper.querySelector('[data-city-list]');
                    const endpoint = wrapper.dataset.searchUrl;
                    let activeIndex = -1;
                    let timer;
                    let controller;
                    let matches = [];

                    const close = () => {
                        list.hidden = true;
                        input.setAttribute('aria-expanded', 'false');
                        input.removeAttribute('aria-activedescendant');
                        activeIndex = -1;
                    };

                    const render = (cities) => {
                        list.replaceChildren();
                        matches = cities;
                        if (!cities.length) {
                            const empty = document.createElement('div');
                            empty.className = 'city-autocomplete-empty';
                            empty.textContent = 'Kota tidak ada di master. Nama yang diketik tetap akan disimpan.';
                            list.append(empty);
                        } else {
                            cities.forEach((city, index) => {
                                const option = document.createElement('button');
                                option.type = 'button';
                                option.id = `${input.id}-option-${index}`;
                                option.className = 'city-autocomplete-option';
                                option.setAttribute('role', 'option');
                                option.setAttribute('aria-selected', 'false');
                                option.textContent = city.name;
                                option.addEventListener('mousedown', (event) => event.preventDefault());
                                option.addEventListener('click', () => {
                                    input.value = city.name;
                                    input.setCustomValidity('');
                                    input.dispatchEvent(new Event('change', { bubbles: true }));
                                    close();
                                });
                                list.append(option);
                            });
                        }
                        list.hidden = false;
                        input.setAttribute('aria-expanded', 'true');
                    };

                    const search = async () => {
                        const query = input.value.trim();
                        if (!query) {
                            close();
                            return;
                        }
                        controller?.abort();
                        controller = new AbortController();
                        try {
                            const url = new URL(endpoint, window.location.origin);
                            url.searchParams.set('q', query);
                            const response = await fetch(url, {
                                headers: { Accept: 'application/json' },
                                signal: controller.signal,
                            });
                            if (!response.ok) throw new Error('Pencarian kota gagal.');
                            const result = await response.json();
                            if (input.value.trim() === query) render(result.data || []);
                        } catch (error) {
                            if (error.name !== 'AbortError') close();
                        }
                    };

                    const setActive = (index) => {
                        const options = [...list.querySelectorAll('[role="option"]')];
                        if (!options.length) return;
                        activeIndex = (index + options.length) % options.length;
                        options.forEach((option, optionIndex) => {
                            const active = optionIndex === activeIndex;
                            option.classList.toggle('is-active', active);
                            option.setAttribute('aria-selected', String(active));
                        });
                        input.setAttribute('aria-activedescendant', options[activeIndex].id);
                        options[activeIndex].scrollIntoView({ block: 'nearest' });
                    };

                    input.addEventListener('input', () => {
                        input.setCustomValidity('');
                        clearTimeout(timer);
                        if (!input.value.trim()) {
                            controller?.abort();
                            close();
                            return;
                        }
                        timer = setTimeout(search, 180);
                    });

                    input.addEventListener('focus', () => {
                        if (input.value.trim()) search();
                    });

                    input.addEventListener('keydown', (event) => {
                        if (event.key === 'ArrowDown' && !list.hidden) {
                            event.preventDefault();
                            setActive(activeIndex + 1);
                        } else if (event.key === 'ArrowUp' && !list.hidden) {
                            event.preventDefault();
                            setActive(activeIndex < 0 ? matches.length - 1 : activeIndex - 1);
                        } else if (event.key === 'Enter' && !list.hidden && activeIndex >= 0) {
                            event.preventDefault();
                            list.querySelectorAll('[role="option"]')[activeIndex]?.click();
                        } else if (event.key === 'Escape') {
                            close();
                        }
                    });

                    document.addEventListener('pointerdown', (event) => {
                        if (!wrapper.contains(event.target)) close();
                    });

                });
            })();
        </script>
    @endpush
@endonce

<div class="complaint-field city-autocomplete" data-city-autocomplete data-search-url="{{ route('cities.search') }}">
    <label for="{{ $id }}">{{ $label }} <span>*</span></label>
    <input
        id="{{ $id }}"
        class="form-control"
        type="text"
        name="{{ $name }}"
        value="{{ $value }}"
        placeholder="{{ $placeholder }}"
        autocomplete="off"
        role="combobox"
        aria-autocomplete="list"
        aria-expanded="false"
        aria-controls="{{ $id }}-city-list"
        data-city-input
        data-initial-valid="{{ $initialValid ? 'true' : 'false' }}"
        required
    >
    <div id="{{ $id }}-city-list" class="city-autocomplete-list" role="listbox" data-city-list hidden></div>
</div>
