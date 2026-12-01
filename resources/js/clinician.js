export default ({ entries, catalogue, shortcuts, dental, dentalErrors, searchUrl, labels, progress }) => ({
    entries: entries.map((entry, id) => ({
        ...entry,
        id,
        fields: shortcuts.find((shortcut) => entry.slug
            ? shortcut.slug === entry.slug
            : !shortcut.slug && shortcut.name === entry.name)?.fields ?? ['teeth', 'anaesthesia'],
    })),
    catalogue,
    nextId: entries.length,
    query: '',
    options: [],
    active: -1,
    searchOpen: false,
    searchState: '',
    searchTimer: null,
    searchRequest: null,
    selectionMessage: '',
    showAll: false,
    submitting: false,
    elapsed: 0,
    progressTimer: null,

    init() {
        this.showAll = Object.entries(dental).some(([field, value]) => value && !this.relevant(field));
        this.$nextTick(() => {
            const notice = this.$refs.form.querySelector('[aria-invalid="true"], [data-entry-error]')
                ?? document.getElementById('clinician-errors')
                ?? document.querySelector('#main > [role="status"]');
            notice?.scrollIntoView({ block: 'nearest' });
        });
    },
    get atLimit() {
        return this.entries.length >= 6;
    },
    get canSubmit() {
        return this.entries.length > 0 && this.entries.length <= 6 && !this.submitting;
    },
    get typedName() {
        return this.query.trim();
    },
    get elapsedLabel() {
        return progress.elapsed.replace(':seconds', this.elapsed);
    },
    get progressStep() {
        const index = this.elapsed >= 12 ? 3 : this.elapsed >= 7 ? 2 : this.elapsed >= 3 ? 1 : 0;
        return progress.steps[index];
    },
    get progressQuote() {
        return progress.quotes[Math.floor(this.elapsed / 5) % progress.quotes.length];
    },
    get suggestionsVisible() {
        return this.searchOpen && this.options.length > 0;
    },
    relevant(field) {
        return this.entries.some((entry) => entry.fields.includes(field));
    },
    showField(field) {
        return this.showAll || dentalErrors.includes(field) || this.relevant(field);
    },
    selectedIndex(candidate) {
        return this.entries.findIndex((entry) => candidate.slug
            ? entry.slug === candidate.slug
            : !entry.slug && entry.name?.toLowerCase() === candidate.name.toLowerCase());
    },
    toggleShortcut(shortcut) {
        const index = this.selectedIndex(shortcut);
        if (index >= 0) {
            this.remove(index);
        } else if (this.add(shortcut, shortcut.fields) && shortcut.fields.length) {
            this.$refs.dentalDetails.open = true;
        }
    },
    add(candidate, fields = ['teeth', 'anaesthesia']) {
        if (this.atLimit || this.selectedIndex(candidate) >= 0) {
            this.selectionMessage = this.atLimit ? labels.limit : labels.selected;
            return false;
        }
        this.entries.push({
            slug: candidate.slug,
            name: candidate.name,
            note: '',
            fields,
            id: this.nextId++,
        });
        this.selectionMessage = '';
        return true;
    },
    remove(index) {
        this.entries.splice(index, 1);
        this.selectionMessage = '';
    },
    addFromInput() {
        if (this.typedName.length < 2) return;

        const match = this.options[this.active] ?? this.catalogue.find(
            (procedure) => procedure.name.toLowerCase() === this.typedName.toLowerCase(),
        );

        if (this.add(match ?? { name: this.typedName })) this.queueSearch('');
        this.$refs.search.focus();
    },
    chooseOption(option) {
        if (this.add(option)) this.queueSearch('');
        this.$refs.search.focus();
    },
    queueSearch(value) {
        this.query = value;
        this.active = -1;
        this.options = [];
        this.selectionMessage = '';
        this.searchOpen = !!this.typedName;
        this.searchState = '';
        clearTimeout(this.searchTimer);
        this.searchRequest?.abort();

        if (this.typedName) {
            this.searchState = 'loading';
            this.searchTimer = setTimeout(() => this.search(this.typedName), 250);
        }
    },
    async search(query) {
        const request = new AbortController();
        this.searchRequest = request;
        const url = new URL(searchUrl, window.location.href);
        url.searchParams.set('q', query);

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
            });
            if (!response.ok) throw new Error();
            const results = await response.json();
            if (request.signal.aborted) return;
            this.options = results;
            this.searchState = results.length ? '' : 'empty';
        } catch {
            if (!request.signal.aborted) this.searchState = 'error';
        }
    },
    moveOption(event, direction) {
        if (event.isComposing || !this.options.length) return;
        event.preventDefault();
        this.searchOpen = true;
        const last = this.options.length - 1;
        this.active = this.active < 0
            ? (direction === 1 ? 0 : last)
            : Math.max(0, Math.min(last, this.active + direction));
        this.$nextTick(() => document.getElementById('procedure-option-' + this.active)
            ?.scrollIntoView({ block: 'nearest' }));
    },
    closeOptions() {
        this.searchOpen = false;
        this.active = -1;
    },
    startSubmission(event) {
        const form = event.currentTarget;
        form.elements.consent.required = Boolean(form.elements.first_name.value.trim() || form.elements.date.value.trim());
        if (!this.canSubmit || !form.reportValidity()) {
            event.preventDefault();
            form.elements.consent.required = false;
            return;
        }
        this.submitting = true;
        this.$refs.overlay.showModal();
        this.$refs.loadingTitle.focus();
        const startedAt = performance.now();
        this.progressTimer = window.setInterval(() => {
            this.elapsed = Math.floor((performance.now() - startedAt) / 1000);
        }, 200);
    },
    resetSubmission() {
        window.clearInterval(this.progressTimer);
        this.submitting = false;
        this.elapsed = 0;
        this.$refs.form.elements.consent.required = false;
        if (this.$refs.overlay.open) this.$refs.overlay.close();
    },
});
